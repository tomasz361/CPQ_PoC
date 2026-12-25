<?php

namespace App\Quote;

use App\Cpq\Configuration;
use App\Cpq\Configurator;
use App\Cpq\InvalidInput;
use Doctrine\DBAL\Connection;

/**
 * Quotes are written once. Each holds everything needed to show it again, so later changes to products,
 * rules or prices can't alter it. Database triggers refuse any update or delete.
 */
final readonly class QuoteStore
{
    public function __construct(private Connection $db, private Configurator $configurator)
    {
    }

    public function save(array $input, string $user, \DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $c = $this->configurator->catalogue();
        $customer = $this->text($input, 'customer', 'Customer');
        $project = $this->text($input, 'project', 'Project', false);
        $config = Configuration::fromArray($input, $c);
        // Always worked out again here. Prices and parts sent by the browser are never read.
        $result = $this->configurator->evaluate($config);
        if (!$result['valid']) {
            $reasons = array_column($result['violations'], 'message');
            $result['missing'] && $reasons[] = 'Still to choose: '.implode(', ', array_map(fn ($g) => $c->groups[$g]['label'], $result['missing'])).'.';
            throw new InvalidInput(implode(' ', $reasons));
        }
        $spec = [];
        foreach ($config->selections as $group => $option) {
            $label = $c->label($group, $option);
            $spec[] = ['label' => $c->groups[$group]['label'], 'value' => 'RAL' === $option ? $config->ralCode : $label];
        }
        $snapshot = json_encode([
            'family' => $c->family['name'], 'catalogue_version' => $c->version, 'product_code' => $result['product_code'],
            'configuration' => $config->toArray(), 'specification' => $spec, 'bom' => $result['bom'], 'price' => $result['price'],
            'valid_until' => $now->modify("+{$c->pricing['quote_valid_days']} days")->format('Y-m-d'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->db->insert('cpq_quote', [
            'customer' => $customer, 'project' => $project, 'created_by' => $user, 'created_at' => $now->format('Y-m-d H:i:s'),
            'snapshot' => $snapshot, 'sha256' => hash('sha256', $snapshot),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM cpq_quote WHERE id = ?', [$id]);

        return $row ? $this->hydrate($row) : null;
    }

    /** @return list<array> newest first */
    public function latest(int $limit = 100): array
    {
        return array_map($this->hydrate(...), $this->db->fetchAllAssociative('SELECT * FROM cpq_quote ORDER BY id DESC LIMIT '.$limit));
    }

    private function hydrate(array $row): array
    {
        hash_equals($row['sha256'], hash('sha256', $row['snapshot'])) || throw new \RuntimeException("Quote {$row['id']} doesn't match its checksum.");

        return ['number' => sprintf('Q-%s-%04d', substr($row['created_at'], 0, 4), $row['id']), 'snapshot' => json_decode($row['snapshot'], true)] + $row;
    }

    private function text(array $input, string $key, string $label, bool $required = true): string
    {
        $v = $input[$key] ?? '';
        $v = is_string($v) ? trim($v) : '';
        !$required || '' !== $v || throw new InvalidInput("$label is needed before the quote can be saved.");
        mb_strlen($v) <= 120 || throw new InvalidInput("$label must be 120 characters or fewer.");

        return $v;
    }
}
