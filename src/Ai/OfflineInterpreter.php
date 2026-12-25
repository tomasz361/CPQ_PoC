<?php

namespace App\Ai;

use App\Cpq\Catalogue;

/** Keyword matching, not AI. Lets the demo run without an API key, and serves as the tests' fixed baseline. */
final class OfflineInterpreter implements RequestInterpreter
{
    private const PATTERNS = [
        'cct' => ['K27' => '2700\s*k|extra warm(?: white)?', 'K30' => '3000\s*k|(?<!extra )warm white', 'K40' => '4000\s*k|(?:neutral|cool) white'],
        'cri' => ['R90' => 'cri\s*(?:of\s*)?[>≥]?\s*90\+?|90\+?\s*cri|high cri', 'R80' => 'cri\s*(?:of\s*)?[>≥]?\s*80\+?|80\+?\s*cri'],
        'size' => ['D75' => '75\s*mm', 'D95' => '95\s*mm', 'D150' => '150\s*mm'],
        'optic' => ['B15' => '15\s*(?:°|deg(?:ree)?s?)', 'B24' => '24\s*(?:°|deg(?:ree)?s?)', 'B36' => '36\s*(?:°|deg(?:ree)?s?)', 'B60' => '60\s*(?:°|deg(?:ree)?s?)|wide beam'],
        'control' => ['DA' => 'dali(?:-?2)?', 'CB' => 'casambi', 'PC' => 'phase[- ]cut|mains[- ]dimm(?:ing|able|ed)|triac', 'FX' => 'on\/off|non[- ]dimm(?:ing|able|ed)|switched only'],
        'ip' => ['IP65' => 'ip\s*65', 'IP44' => 'ip\s*44', 'IP20' => 'ip\s*20'],
        'trim' => ['TLT' => 'tilt(?:ing|able)?|adjustable', 'FIX' => 'fixed'],
        'finish' => ['BLK' => 'black', 'BRS' => '(?:brushed )?brass', 'WHT' => '(?<!warm )(?<!cool )(?<!neutral )white', 'RAL' => 'ral\s*\d{4}'],
        'emergency' => ['NOE' => '(?:no|non|without)[- ]emergency', 'E3H' => '(?<!no )(?<!non )(?<!non-)(?<!without )emergency'],
    ];

    public function name(): string
    {
        return 'Keyword matching (no AI key set)';
    }

    public function interpret(string $request, Catalogue $c): array
    {
        $choices = [];
        foreach (self::PATTERNS as $group => $options) {
            foreach ($options as $option => $pattern) {
                if (preg_match("/(?<![\w.])(?<!not )(?:$pattern)(?!\w)/iu", $request, $m)) {
                    $choices[] = ['group' => $group, 'option' => $option, 'quote' => $m[0]];
                    break;
                }
            }
        }
        if (preg_match('/(?<!\d)(\d[\d,]*)\s*(?:lm|lumens?)\b/iu', $request, $m)) {
            $wanted = (int) str_replace(',', '', $m[1]);
            $options = array_map(fn ($o) => abs($o["lumens"] - $wanted), $c->groups['flux']['options']);
            $options = array_reverse($options); // stable sort: when two are equally close, the brighter one wins
            asort($options);
            $choices[] = ['group' => 'flux', 'option' => array_key_first($options), 'quote' => $m[0]];
        }
        $quantity = preg_match('/(?<![\w,.])(\d[\d,]*)\s*(?:x\b|off\b|no\.|pcs|pieces|units|fittings|downlights|(?:[\w-]+ ){1,3}(?:downlights|fittings))/iu', $request, $q)
            || preg_match('/(?:qty|quantity)\s*:?\s*(\d[\d,]*)/iu', $request, $q) ? (int) str_replace(',', '', $q[1]) : null;

        return [
            'choices' => $choices, 'quantity' => $quantity,
            'ral_code' => preg_match('/ral\s*(\d{4})/i', $request, $r) ? "RAL $r[1]" : null,
            'unmatched' => [],
        ];
    }
}
