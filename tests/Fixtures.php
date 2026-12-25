<?php

namespace App\Tests;

use App\Cpq\{BomBuilder, Catalogue, CatalogueSource, Configurator, PriceCalculator, RuleEngine, YamlCatalogueSource};

final class Fixtures
{
    public const GROUPS = ['size', 'flux', 'cct', 'cri', 'optic', 'control', 'ip', 'trim', 'finish', 'emergency'];
    public const GOOD = 'D95 F12 K30 R80 B36 DA IP20 FIX BLK NOE';

    public static function catalogue(): Catalogue
    {
        return new YamlCatalogueSource(dirname(__DIR__).'/config/catalogue')->load();
    }

    public static function input(string $codes = self::GOOD, int $quantity = 1, int $discount = 0, string $ral = ''): array
    {
        return ['selections' => array_combine(self::GROUPS, explode(' ', $codes)), 'quantity' => $quantity, 'discount_bp' => $discount, 'ral_code' => $ral];
    }

    public static function configurator(?Catalogue $c = null): Configurator
    {
        $source = new class($c ?? self::catalogue()) implements CatalogueSource {
            public function __construct(private Catalogue $c)
            {
            }

            public function load(): Catalogue
            {
                return $this->c;
            }
        };

        return new Configurator($source, new RuleEngine(), new BomBuilder(), new PriceCalculator());
    }
}
