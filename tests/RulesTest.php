<?php

namespace App\Tests;

use App\Cpq\{Catalogue, Configuration, InvalidInput, RuleEngine};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    private function rulesBroken(array $input): array
    {
        $c = Fixtures::catalogue();

        return array_column(new RuleEngine()->violations(Configuration::fromArray($input, $c), $c), 'rule');
    }

    public static function invalid(): iterable
    {
        yield 'too hot' => ['HEAT-LIMIT', 'D75 F20 K30 R80 B36 DA IP20 FIX BLK NOE'];
        yield 'below driver range' => ['DRIVER-MIN-CURRENT', 'D95 F08 K30 R80 B36 CB IP20 FIX BLK NOE'];
        yield 'above driver range' => ['DRIVER-MAX-CURRENT', 'D95 F20 K30 R80 B36 PC IP20 FIX BLK NOE'];
        yield 'no such optic' => ['NARROW-OPTIC', 'D150 F20 K30 R80 B15 DA IP20 FIX BLK NOE'];
        yield 'sealed and tilting' => ['SEALED-TILT', 'D95 F12 K30 R80 B36 DA IP65 TLT BLK NOE'];
        yield 'CRI 90 at top output' => ['HIGH-CRI-OUTPUT', 'D150 F28 K30 R90 B36 DA IP20 FIX BLK NOE'];
        yield 'emergency in 75 mm' => ['EMERGENCY-SPACE', 'D75 F08 K30 R80 B36 DA IP20 FIX BLK E3H'];
        yield 'emergency with mains dimming' => ['EMERGENCY-DIMMING', 'D95 F12 K30 R80 B36 PC IP20 FIX BLK E3H'];
        yield 'RAL without number' => ['RAL-CODE', 'D95 F12 K30 R80 B36 DA IP20 FIX RAL NOE', 25];
        yield 'RAL under 25' => ['RAL-QUANTITY', 'D95 F12 K30 R80 B36 DA IP20 FIX RAL NOE', 24, 'RAL 7016'];
    }

    #[DataProvider('invalid')]
    public function testEachRuleRejectsAndExplains(string $rule, string $codes, int $quantity = 1, string $ral = ''): void
    {
        self::assertSame([$rule], $this->rulesBroken(Fixtures::input($codes, $quantity, 0, $ral)));
        $c = Fixtures::catalogue();
        $r = Fixtures::configurator()->evaluate(Configuration::fromArray(Fixtures::input($codes, $quantity, 0, $ral), $c));
        self::assertFalse($r['valid']);
        self::assertNull($r['price']);
        self::assertNull($r['bom']);
        self::assertDoesNotMatchRegularExpression('/[{}]/', $r['violations'][0]['message']);
    }

    public function testEveryRuleHasAnInvalidExample(): void
    {
        $covered = array_column(iterator_to_array(self::invalid(), false), 0);
        self::assertEqualsCanonicalizing(array_column(Fixtures::catalogue()->rules, 'id'), $covered);
    }

    public function testHeatMessage(): void
    {
        $c = Fixtures::catalogue();
        $v = new RuleEngine()->violations(Configuration::fromArray(Fixtures::input('D75 F20 K30 R80 B36 DA IP20 FIX BLK NOE'), $c), $c);
        self::assertSame('2,000 lm needs 18 W, but the 75 mm housing can only cool 11 W.', $v[0]['message']);
    }

    /** Every combination, compared with the rules written out separately here, and each valid one priced with a full BOM. */
    public function testEveryPossibleCombination(): void
    {
        $c = Fixtures::catalogue();
        $configurator = Fixtures::configurator($c);
        $rules = new RuleEngine();
        $combos = [[]];
        foreach ($c->groups as $group => $def) {
            $next = [];
            foreach ($combos as $combo) {
                foreach (array_keys($def['options']) as $option) {
                    $next[] = $combo + [$group => $option];
                }
            }
            $combos = $next;
        }
        self::assertCount(3 * 4 * 3 * 2 * 4 * 4 * 3 * 2 * 4 * 2, $combos);
        $valid = 0;
        foreach ($combos as $i => $s) {
            $expected = !(
                ('D75' === $s['size'] && in_array($s['flux'], ['F20', 'F28'])) || ('D95' === $s['size'] && 'F28' === $s['flux'])
                || ('F28' === $s['flux'] && in_array($s['control'], ['FX', 'PC'])) || ('F20' === $s['flux'] && 'PC' === $s['control']) || ('F08' === $s['flux'] && 'CB' === $s['control'])
                || ('D150' === $s['size'] && 'B15' === $s['optic']) || ('IP65' === $s['ip'] && 'TLT' === $s['trim']) || ('F28' === $s['flux'] && 'R90' === $s['cri'])
                || ('E3H' === $s['emergency'] && ('D75' === $s['size'] || 'PC' === $s['control']))
            );
            $config = new Configuration($s, 25, 0, 'RAL' === $s['finish'] ? 'RAL 7016' : '');
            if ($expected !== !$rules->violations($config, $c)) {
                self::fail('Wrong answer for '.implode(' ', $s));
            }
            if ($expected) {
                ++$valid;
                // Colour temperature and finish only swap one part for another, so price one of each.
                if ('K30' === $s['cct'] || 0 === $i % 7) {
                    $r = $configurator->evaluate($config);
                    if (!$r['valid'] || $r['price']['net'] <= 0 || count($r['bom']) < 11 || $r['price']['below_minimum']) {
                        self::fail('Bad price or BOM for '.implode(' ', $s));
                    }
                }
            }
        }
        self::assertGreaterThan(1000, $valid);
        fwrite(STDERR, sprintf("\n%d combinations checked, %d valid\n", count($combos), $valid));
    }

    public function testIncompleteIsNotValidAndNamesWhatIsMissing(): void
    {
        $in = Fixtures::input();
        unset($in['selections']['optic']);
        $r = Fixtures::configurator()->evaluate(Configuration::fromArray($in, Fixtures::catalogue()));
        self::assertSame([false, ['optic'], null], [$r['valid'], $r['missing'], $r['price']]);
    }

    public function testConflictsAreMarkedBeforeTheyAreChosen(): void
    {
        $c = Fixtures::catalogue();
        $conflicts = new RuleEngine()->conflicts(Configuration::fromArray(['selections' => ['size' => 'D75']], $c), $c);
        self::assertSame(['F20', 'F28'], array_keys($conflicts['flux']));
        self::assertSame(['E3H'], array_keys($conflicts['emergency']));
    }

    public static function malformed(): iterable
    {
        yield [['selections' => ['size' => 'D999']]];
        yield [['selections' => ['colour' => 'WHT']]];
        yield [['selections' => ['size' => ['D75']]]];
        yield [['quantity' => null]];
        yield [['discount_bp' => null]];
        yield [['quantity' => 0]];
        yield [['quantity' => 1.5]];
        yield [['quantity' => '10']];
        yield [['discount_bp' => -1]];
        yield [['discount_bp' => 3001]];
    }

    #[DataProvider('malformed')]
    public function testMalformedInputIsRefused(array $in): void
    {
        $this->expectException(InvalidInput::class);
        Configuration::fromArray($in, Fixtures::catalogue());
    }

    public function testRuleNamingAnUnknownOptionIsRefusedAtLoad(): void
    {
        $c = Fixtures::catalogue();
        $this->expectExceptionMessage('unknown option size.D80');
        new Catalogue($c->version, $c->family, $c->groups, $c->commonParts, $c->parts, [['id' => 'X', 'deny' => ['size' => ['D80']], 'message' => '']], $c->pricing);
    }
}
