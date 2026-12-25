<?php

namespace App\Quote;

use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

final readonly class PdfRenderer
{
    public function __construct(private Environment $twig)
    {
    }

    public function quotation(array $quote): string
    {
        return $this->render('pdf/quotation.html.twig', self::customerView($quote));
    }

    public function bom(array $quote): string
    {
        return $this->render('pdf/bom.html.twig', ['quote' => $quote]);
    }

    /** Only what the customer may see. The template never receives costs, margins or parts. */
    public static function customerView(array $quote): array
    {
        $s = $quote['snapshot'];
        $keys = ['currency', 'list_price', 'quantity_break_bp', 'discount_bp', 'unit_price', 'net', 'vat_bp', 'vat', 'gross'];

        return [
            'number' => $quote['number'], 'customer' => $quote['customer'], 'project' => $quote['project'], 'created_at' => $quote['created_at'],
            'valid_until' => $s['valid_until'], 'family' => $s['family'], 'product_code' => $s['product_code'], 'specification' => $s['specification'],
            'quantity' => $s['configuration']['quantity'], 'price' => array_intersect_key($s['price'], array_flip($keys)),
        ];
    }

    private function render(string $template, array $context): string
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true]));
        $pdf->loadHtml($this->twig->render($template, $context), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }
}
