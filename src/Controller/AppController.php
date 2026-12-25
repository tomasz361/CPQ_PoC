<?php

namespace App\Controller;

use App\Ai\InterpreterFactory;
use App\Ai\InterpreterUnavailable;
use App\Ai\SuggestionFilter;
use App\Cpq\Configuration;
use App\Cpq\Configurator;
use App\Cpq\InvalidInput;
use App\Quote\PdfRenderer;
use App\Quote\QuoteStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class AppController extends AbstractController
{
    public function __construct(private readonly Configurator $configurator, private readonly QuoteStore $quotes)
    {
    }

    #[Route('/login', name: 'login')]
    public function login(AuthenticationUtils $auth): Response
    {
        $error = $auth->getLastAuthenticationError();

        return $this->render('login.html.twig', ['error' => (bool) $error, 'throttled' => $error instanceof TooManyLoginAttemptsAuthenticationException, 'last' => $auth->getLastUsername()]);
    }

    #[Route('/logout', name: 'logout')]
    public function logout(): never
    {
        throw new \LogicException('Handled by the firewall.');
    }

    #[Route('/', name: 'configure', methods: ['GET'])]
    public function configure(Request $request, InterpreterFactory $ai): Response
    {
        $c = $this->configurator->catalogue();
        $from = $request->query->getInt('from') ? $this->quotes->find($request->query->getInt('from')) : null;

        return $this->render('configure.html.twig', [
            'groups' => $c->groups, 'interpreter' => $ai->create()->name(), 'max_discount' => $c->pricing['max_discount_bp'] / 100,
            'start' => $from ? $from['snapshot']['configuration'] + ['customer' => $from['customer'], 'project' => $from['project']] : null,
        ]);
    }

    #[Route('/api/evaluate', methods: ['POST'])]
    public function evaluate(Request $request): JsonResponse
    {
        return $this->api($request, fn (array $in) => $this->configurator->evaluate(Configuration::fromArray($in, $this->configurator->catalogue())));
    }

    #[Route('/api/interpret', methods: ['POST'])]
    public function interpret(Request $request, InterpreterFactory $factory, SuggestionFilter $filter): JsonResponse
    {
        return $this->api($request, function (array $in) use ($factory, $filter) {
            $text = is_string($in['request'] ?? null) ? trim($in['request']) : '';
            '' !== $text || throw new InvalidInput('Describe what the customer needs first.');
            mb_strlen($text) <= 2000 || throw new InvalidInput('Keep the request to 2,000 characters.');
            $c = $this->configurator->catalogue();
            $found = $filter->filter($factory->create()->interpret($text, $c), $text, $c);
            // Judged by the same rules as a manual choice, before the user sees the suggestion.
            $config = new Configuration(array_column($found['choices'], 'option', 'group'), $found['quantity'] ?? 1, 0, $found['ral_code'] ?? '');
            $result = $this->configurator->evaluate($config);

            return $found + ['conflicts' => array_column($result['violations'], 'message'), 'missing' => array_map(fn ($g) => $c->groups[$g]['label'], $result['missing'])];
        });
    }

    #[Route('/api/quotes', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        return $this->api($request, fn (array $in) => ['url' => $this->generateUrl('quote', ['id' => $this->quotes->save($in, $this->getUser()->getUserIdentifier())])]);
    }

    #[Route('/quotes', name: 'quotes', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('quotes.html.twig', ['quotes' => $this->quotes->latest()]);
    }

    #[Route('/quotes/{id<\d{1,9}>}', name: 'quote', methods: ['GET'])]
    public function show(int $id): Response
    {
        return $this->render('quote.html.twig', ['quote' => $this->get($id)]);
    }

    #[Route('/quotes/{id<\d{1,9}>}/{kind<quotation|bom>}.pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(int $id, string $kind, PdfRenderer $pdf): Response
    {
        $quote = $this->get($id);

        return new Response('bom' === $kind ? $pdf->bom($quote) : $pdf->quotation($quote), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$quote['number']}-$kind.pdf\"",
        ]);
    }

    #[Route('/quotes/{id<\d{1,9}>}/bom.csv', name: 'bom_csv', methods: ['GET'])]
    public function csv(int $id): Response
    {
        $quote = $this->get($id);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Part number', 'Description', 'Per fitting', 'Total'], escape: '');
        foreach ($quote['snapshot']['bom'] as $l) {
            fputcsv($out, [$l['part'], $l['name'], $l['per_unit'], $l['total']], escape: '');
        }
        rewind($out);

        return new Response("\u{FEFF}".stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"{$quote['number']}-bom.csv\""]);
    }

    private function get(int $id): array
    {
        return $this->quotes->find($id) ?? throw $this->createNotFoundException('No such quote.');
    }

    private function api(Request $request, callable $do): JsonResponse
    {
        if (!$this->isCsrfTokenValid('api', $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'Your session has expired. Reload the page and sign in again.'], 403);
        }
        try {
            $in = json_decode($request->getContent(), true);
            is_array($in) || throw new InvalidInput('The request could not be read.');

            return $this->json($do($in));
        } catch (InvalidInput $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        } catch (InterpreterUnavailable $e) {
            return $this->json(['error' => $e->getMessage()], 503);
        }
    }
}
