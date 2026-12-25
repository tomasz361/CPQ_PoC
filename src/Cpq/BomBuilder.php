<?php

namespace App\Cpq;

/** Turns a complete, valid configuration into the parts the factory needs. */
final class BomBuilder
{
    /** @return list<array{part: string, name: string, per_unit: int, total: int, unit_cost: int}> */
    public function build(Configuration $config, Catalogue $c): array
    {
        $codes = [];
        foreach ($config->selections as $group => $option) {
            $codes['{'.$group.'}'] = $option;
        }
        $need = [];
        foreach ($config->selections as $group => $option) {
            foreach ($c->groups[$group]['options'][$option]['parts'] ?? [] as $part => $each) {
                $part = strtr($part, $codes);
                $need[$part] = ($need[$part] ?? 0) + $each;
            }
        }
        foreach ($c->commonParts as $part => $each) {
            $need[$part] = ($need[$part] ?? 0) + $each;
        }
        $lines = [];
        foreach ($need as $part => $each) {
            $def = $c->parts[$part] ?? throw new \LogicException("Part $part isn't in the catalogue.");
            $name = 'COAT-RAL' === $part ? "{$def['name']} {$config->ralCode}" : $def['name'];
            $lines[] = ['part' => $part, 'name' => $name, 'per_unit' => $each, 'total' => $each * $config->quantity, 'unit_cost' => $def['cost_pence']];
        }

        return $lines;
    }
}
