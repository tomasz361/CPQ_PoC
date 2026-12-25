<?php

namespace App\Cpq;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

#[AsAlias(CatalogueSource::class)]
final class YamlCatalogueSource implements CatalogueSource
{
    private ?Catalogue $loaded = null;

    public function __construct(#[Autowire('%kernel.project_dir%/config/catalogue')] private readonly string $dir)
    {
    }

    public function load(): Catalogue
    {
        if ($this->loaded) {
            return $this->loaded;
        }
        $raw = array_map(fn (string $f) => file_get_contents("$this->dir/$f.yaml"), ['products', 'rules', 'pricing']);
        [$products, $rules, $pricing] = array_map(Yaml::parse(...), $raw);

        return $this->loaded = new Catalogue(
            substr(hash('sha256', implode("\0", $raw)), 0, 8),
            $products['family'], $products['groups'], $products['common_parts'], $products['parts'], $rules['rules'], $pricing,
        );
    }
}
