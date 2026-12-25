<?php

namespace App\Cpq;

/** Checks a configuration and, only if it is complete and valid, prices it and builds its BOM. */
final readonly class Configurator
{
    public function __construct(private CatalogueSource $source, private RuleEngine $rules, private BomBuilder $bom, private PriceCalculator $prices)
    {
    }

    public function catalogue(): Catalogue
    {
        return $this->source->load();
    }

    public function evaluate(Configuration $config): array
    {
        $c = $this->catalogue();
        $violations = $this->rules->violations($config, $c);
        $missing = $this->rules->missing($config, $c);
        $valid = !$violations && !$missing;
        $bom = $valid ? $this->bom->build($config, $c) : null;

        return [
            'valid' => $valid,
            'violations' => $violations,
            'missing' => $missing,
            'conflicts' => $this->rules->conflicts($config, $c),
            'product_code' => $valid ? $c->family['code'].'-'.str_replace('RAL', str_replace(' ', '', $config->ralCode), implode('-', $config->selections)) : null,
            'bom' => $bom,
            'price' => $bom ? $this->prices->price($config, $bom, $c) : null,
        ];
    }
}
