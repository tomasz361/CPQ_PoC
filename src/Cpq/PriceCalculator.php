<?php

namespace App\Cpq;

/** Cost, price and margin. Whole pence throughout: no floating-point money. */
final class PriceCalculator
{
    /** @param list<array{per_unit: int, unit_cost: int}> $bom */
    public function price(Configuration $config, array $bom, Catalogue $c): array
    {
        $p = $c->pricing;
        $minutes = $p['labour']['base_minutes'];
        foreach ($p['labour']['extra_minutes'] as $key => $extra) {
            [$group, $option] = explode('.', $key);
            $minutes += ($config->selections[$group] ?? null) === $option ? $extra : 0;
        }
        $parts = array_sum(array_map(fn ($l) => $l['per_unit'] * $l['unit_cost'], $bom));
        $labour = self::divide($minutes * $p['labour']['rate_pence_per_hour'], 60);
        $cost = $parts + $labour;

        // Rounded up in one step, so a part-penny is never lost before rounding.
        $step = $p['round_to_pence'];
        $divisor = (10000 - $p['target_margin_bp']) * $step;
        $list = intdiv($cost * 10000 + $divisor - 1, $divisor) * $step;

        $break = 0;
        foreach ($p['quantity_breaks'] as $from => $bp) {
            $break = $config->quantity >= $from ? $bp : $break;
        }
        $unit = self::divide($list * (10000 - $break) * (10000 - $config->discountBp), 100_000_000);
        $net = $unit * $config->quantity;
        $vat = self::divide($net * $p['vat_bp'], 10000);
        $marginBp = self::divide(($net - $cost * $config->quantity) * 10000, $net);

        return [
            'currency' => $p['currency'], 'parts_cost' => $parts, 'labour_minutes' => $minutes, 'labour_cost' => $labour, 'unit_cost' => $cost,
            'list_price' => $list, 'quantity_break_bp' => $break, 'discount_bp' => $config->discountBp, 'unit_price' => $unit,
            'net' => $net, 'vat_bp' => $p['vat_bp'], 'vat' => $vat, 'gross' => $net + $vat,
            'total_cost' => $cost * $config->quantity, 'margin' => $net - $cost * $config->quantity, 'margin_bp' => $marginBp,
            'minimum_margin_bp' => $p['minimum_margin_bp'],
            'below_minimum' => ($net - $cost * $config->quantity) * 10000 < $p['minimum_margin_bp'] * $net,
        ];
    }

    /** Integer division, halves rounded away from zero. */
    private static function divide(int $a, int $b): int
    {
        return $a < 0 ? -intdiv(-2 * $a + $b, 2 * $b) : intdiv(2 * $a + $b, 2 * $b);
    }
}
