<?php

namespace App\Tests;

use App\Cpq\Configuration;
use PHPUnit\Framework\TestCase;

/** Expected figures were worked out by hand from products.yaml and pricing.yaml. */
final class PricingTest extends TestCase
{
    private function run_(array $input): array
    {
        return Fixtures::configurator()->evaluate(Configuration::fromArray($input, Fixtures::catalogue()));
    }

    private static function pick(array $price): array
    {
        return array_map(fn ($k) => $price[$k], ['parts_cost', 'labour_cost', 'unit_cost', 'list_price', 'unit_price', 'net', 'vat', 'gross', 'margin']);
    }

    public function testWorkedExampleForty(): void
    {
        $p = $this->run_(Fixtures::input(quantity: 40))['price'];
        self::assertSame([2505, 560, 3065, 5575, 5408, 216320, 43264, 259584, 93720], self::pick($p));
        self::assertSame([4332, false, 'GBP'], [$p['margin_bp'], $p['below_minimum'], $p['currency']]);
    }

    public function testWorkedExampleEmergency(): void
    {
        $p = $this->run_(Fixtures::input('D150 F20 K40 R80 B60 DA IP20 FIX WHT E3H', 120))['price'];
        self::assertSame([5904, 800, 6704, 12190, 11459, 1375080, 275016, 1650096, 570600], self::pick($p));
    }

    public function testQuantityBreaksStartExactlyOnTheirQuantity(): void
    {
        $bp = fn (int $q) => $this->run_(Fixtures::input(quantity: $q))['price']['quantity_break_bp'];
        self::assertSame([0, 300, 300, 600], array_map($bp, [24, 25, 99, 100]));
    }

    public function testMinimumMarginWarning(): void
    {
        // List 55.75. 21% off gives 44.04 and a 30.4% margin; 22% off gives 43.49 (rounded) and 29.5%.
        self::assertFalse($this->run_(Fixtures::input(discount: 2100))['price']['below_minimum']);
        self::assertTrue($this->run_(Fixtures::input(discount: 2200))['price']['below_minimum']);
    }

    public function testBomPartsAndQuantities(): void
    {
        $r = $this->run_(Fixtures::input(quantity: 40));
        self::assertSame([
            'HSG-D95' => [1, 40], 'CLP-STD' => [2, 80], 'LED-F12-R80-K30' => [1, 40], 'OPT-D95-B36' => [1, 40], 'DRV-DA' => [1, 40], 'CON-5P' => [1, 40],
            'RNG-D95-FIX' => [1, 40], 'COAT-BLK' => [1, 40], 'SCR-M3' => [4, 160], 'LBL-01' => [1, 40], 'BOX-01' => [1, 40],
        ], array_map(fn ($l) => [$l['per_unit'], $l['total']], array_column($r['bom'], null, 'part')));
    }

    public function testSpecialColourReachesTheFactory(): void
    {
        $r = $this->run_(Fixtures::input('D95 F12 K30 R80 B36 DA IP20 FIX RAL NOE', 25, 0, 'ral7016'));
        self::assertSame('Powder coat, special colour RAL 7016', array_column($r['bom'], 'name', 'part')['COAT-RAL']);
        self::assertStringContainsString('RAL7016', $r['product_code']);
    }

    public function testSameInputsGiveSameResult(): void
    {
        $in = Fixtures::input(quantity: 40, discount: 750);
        $shuffled = $in;
        $shuffled['selections'] = array_reverse($in['selections'], true);
        self::assertSame(json_encode($this->run_($in)), json_encode($this->run_($shuffled)));
    }
}
