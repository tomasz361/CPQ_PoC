<?php

namespace App\Ai;

use App\Cpq\Catalogue;

/**
 * Keeps only suggestions that name a real option and quote the user's own words. Everything else is
 * dropped, whichever provider produced it. Compatibility is not judged here: the rule engine does that.
 */
final class SuggestionFilter
{
    public function filter(array $raw, string $request, Catalogue $c): array
    {
        $said = fn (mixed $quote): bool => is_string($quote) && '' !== trim($quote) && str_contains(self::plain($request), self::plain($quote));
        $choices = [];
        foreach ($raw['choices'] ?? [] as $choice) {
            $group = $choice['group'] ?? '';
            $option = $choice['option'] ?? '';
            if (is_string($group) && is_string($option) && isset($c->groups[$group]['options'][$option]) && $said($choice['quote'] ?? null)) {
                $choices[$group] ??= ['group' => $group, 'group_label' => $c->groups[$group]['label'], 'option' => $option, 'label' => $c->label($group, $option), 'quote' => trim($choice['quote'])];
            }
        }
        $quantity = $raw['quantity'] ?? null;
        $digits = str_replace(',', '', $request);
        $quantity = is_int($quantity) && $quantity >= 1 && $quantity <= 100000 && preg_match('/(?<!\d)'.$quantity.'(?!\d)/', $digits) ? $quantity : null;
        $ral = $raw['ral_code'] ?? null;
        $ral = is_string($ral) && preg_match('/^RAL ([1-9]\d{3})$/D', $ral, $m) && str_contains($request, $m[1]) ? $ral : null;

        return [
            'choices' => array_values($choices), 'quantity' => $quantity, 'ral_code' => $ral,
            'unmatched' => array_values(array_unique(array_filter($raw['unmatched'] ?? [], $said))),
        ];
    }

    private static function plain(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    }
}
