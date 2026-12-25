<?php

namespace App\Tests;

use App\Cpq\{Catalogue, InvalidInput};
use App\Quote\{Database, PdfRenderer, QuoteStore, Schema};
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class QuoteTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        // CI also runs this class against Postgres, on an empty database made for it.
        $this->db = Database::connect((string) getenv('TEST_POSTGRES_URL'), ':memory:');
        getenv('TEST_POSTGRES_URL') && $this->db->executeStatement('DROP TABLE IF EXISTS cpq_quote, sessions');
        Schema::create($this->db);
    }

    public function testSavedQuoteIgnoresLaterPriceAndPartChanges(): void
    {
        $old = Fixtures::catalogue();
        $id = new QuoteStore($this->db, Fixtures::configurator($old))->save(Fixtures::input(quantity: 40) + ['customer' => 'A'], 'sales');
        $parts = array_map(fn ($p) => ['name' => 'Renamed', 'cost_pence' => $p['cost_pence'] * 2], $old->parts);
        $new = new QuoteStore($this->db, Fixtures::configurator(new Catalogue('new', $old->family, $old->groups, $old->commonParts, $parts, $old->rules, $old->pricing)));

        $saved = $new->find($id)['snapshot'];
        self::assertSame([216320, 3065, $old->version], [$saved['price']['net'], $saved['price']['unit_cost'], $saved['catalogue_version']]);
        self::assertStringContainsString('housing', $saved['bom'][0]['name']);
        $second = $new->find($new->save(Fixtures::input(quantity: 40) + ['customer' => 'A'], 'sales'))['snapshot'];
        self::assertGreaterThan(216320, $second['price']['net'], 'The new catalogue really was in use');
    }

    #[TestWith(["UPDATE cpq_quote SET customer = 'B'"])]
    #[TestWith(['DELETE FROM cpq_quote'])]
    public function testDatabaseRefusesChanges(string $sql): void
    {
        new QuoteStore($this->db, Fixtures::configurator())->save(Fixtures::input() + ['customer' => 'A'], 'sales');
        $this->expectExceptionMessage('Saved quotes cannot be changed');
        $this->db->executeStatement($sql);
    }

    public function testInvalidOrUnnamedQuotesAreRefused(): void
    {
        $store = new QuoteStore($this->db, Fixtures::configurator());
        $bad = ['D75 F20 K30 R80 B36 DA IP20 FIX BLK NOE' => 'can only cool', Fixtures::GOOD => 'Customer is needed'];
        foreach ($bad as $codes => $reason) {
            try {
                $store->save(Fixtures::input($codes) + (str_starts_with($codes, 'D75') ? ['customer' => 'A'] : []), 'sales');
                self::fail('Saved');
            } catch (InvalidInput $e) {
                self::assertStringContainsString($reason, $e->getMessage());
            }
        }
        self::assertSame([], $store->latest());
    }

    public function testPriceSentByTheBrowserIsIgnored(): void
    {
        $store = new QuoteStore($this->db, Fixtures::configurator());
        $id = $store->save(Fixtures::input(quantity: 40) + ['customer' => 'A', 'price' => ['net' => 1], 'unit_price' => 1], 'sales');
        self::assertSame(216320, $store->find($id)['snapshot']['price']['net']);
    }

    public function testCustomerDocumentNeverReceivesInternalFigures(): void
    {
        $store = new QuoteStore($this->db, Fixtures::configurator());
        $view = json_encode(PdfRenderer::customerView($store->find($store->save(Fixtures::input() + ['customer' => 'A'], 'sales'))));
        foreach (['cost', 'margin', 'bom', 'HSG-', 'labour'] as $word) {
            self::assertStringNotContainsStringIgnoringCase($word, $view);
        }
    }
}
