<?php

namespace App\Tests;

use App\Quote\Schema;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebTest extends WebTestCase
{
    private KernelBrowser $web;
    private string $token;

    protected function setUp(): void
    {
        $file = dirname(__DIR__).'/var/test.sqlite'; // created by this test only
        is_file($file) && unlink($file);
        $this->web = self::createClient();
        Schema::create(self::getContainer()->get('test.service_container')->get(Connection::class));
    }

    private function signIn(string $password = 'test-pass'): void
    {
        $this->web->request('GET', '/login');
        $this->web->submitForm('Sign in', ['_username' => 'sales', '_password' => $password]);
        $page = $this->web->followRedirect();
        $this->token = $page->filter('#app')->count() ? $page->filter('#app')->attr('data-csrf') : '';
    }

    private function post(string $url, array $body, ?string $token = null): array
    {
        $this->web->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token ?? $this->token], content: json_encode($body));

        return json_decode($this->web->getResponse()->getContent(), true) ?? [];
    }

    public function testEverythingNeedsSignIn(): void
    {
        foreach (['/', '/quotes', '/quotes/1', '/quotes/1/bom.pdf', '/quotes/1/bom.csv', '/api/evaluate'] as $url) {
            $this->web->request(str_starts_with($url, '/api') ? 'POST' : 'GET', $url);
            self::assertResponseRedirects(null, null, $url);
            self::assertStringEndsWith('/login', $this->web->getResponse()->headers->get('Location'));
        }
        $this->signIn('wrong');
        self::assertSelectorTextContains('[role=alert]', "don't match");
    }

    public function testRepeatedWrongPasswordsAreBlocked(): void
    {
        $this->web->setServerParameter('REMOTE_ADDR', long2ip(random_int(0x0A000001, 0x0AFFFFFE))); // attempts are counted per address
        for ($i = 0; $i < 5; ++$i) {
            $this->signIn('wrong');
        }
        $this->signIn();
        self::assertSelectorTextContains('[role=alert]', 'Too many attempts');
    }

    public function testQuoteFromStartToFinish(): void
    {
        $this->signIn();
        $r = $this->post('/api/evaluate', Fixtures::input(quantity: 40));
        self::assertSame([true, 216320], [$r['valid'], $r['price']['net']]);
        $url = $this->post('/api/quotes', Fixtures::input(quantity: 40) + ['customer' => '<b>O\'Neill & Co</b>'])['url'];
        $this->web->request('GET', $url);
        self::assertSelectorTextContains('.title p', "<b>O'Neill & Co</b>");
        self::assertSelectorTextContains('main', '£2,163.20');
        foreach (['quotation', 'bom'] as $kind) {
            $this->web->request('GET', "$url/$kind.pdf");
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringStartsWith('%PDF-', $this->web->getResponse()->getContent());
        }
        $this->web->request('GET', "$url/bom.csv");
        self::assertStringContainsString('SCR-M3,"Screw, M3 x 8",4,160', $this->web->getResponse()->getContent());
        $this->web->request('GET', '/quotes/999');
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidQuoteAndMissingTokenAreRefused(): void
    {
        $this->signIn();
        $bad = Fixtures::input('D95 F12 K30 R80 B36 DA IP65 TLT BLK NOE') + ['customer' => 'A'];
        self::assertStringContainsString("can't be sealed", $this->post('/api/quotes', $bad)['error']);
        self::assertResponseStatusCodeSame(422);
        $this->post('/api/quotes', Fixtures::input() + ['customer' => 'A'], 'forged');
        self::assertResponseStatusCodeSame(403);
        $this->web->request('GET', '/quotes');
        self::assertSelectorTextContains('main', 'No quotes yet');
    }

    public function testSuggestionsAreCheckedByTheRules(): void
    {
        $this->signIn();
        $r = $this->post('/api/interpret', ['request' => '95mm, IP65, tilting']);
        self::assertSame(["A tilting trim can't be sealed to IP65."], $r['conflicts']);
        self::assertContains('Beam angle', $r['missing']);
    }
}
