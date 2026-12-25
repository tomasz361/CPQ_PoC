<?php

namespace App\Cpq;

/**
 * Where product data comes from. The demo reads YAML files. In the real system a Pimcore
 * implementation reads the product objects and returns the same Catalogue, so nothing else changes.
 */
interface CatalogueSource
{
    public function load(): Catalogue;
}
