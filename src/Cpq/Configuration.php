<?php

namespace App\Cpq;

/** What the salesperson has chosen. Holds only known options; it may still be incomplete or break rules. */
final readonly class Configuration
{
    /** @param array<string, string> $selections group code => option code */
    public function __construct(public array $selections, public int $quantity = 1, public int $discountBp = 0, public string $ralCode = '')
    {
    }

    public static function fromArray(array $in, Catalogue $c): self
    {
        $chosen = $in['selections'] ?? [];
        is_array($chosen) || throw new InvalidInput('Selections must be a list of choices.');
        $selections = [];
        foreach ($c->groups as $group => $def) { // catalogue order, whatever order the browser sent
            $option = $chosen[$group] ?? null;
            unset($chosen[$group]);
            if (null === $option || '' === $option) {
                continue;
            }
            is_string($option) && isset($def['options'][$option]) || throw new InvalidInput("That isn't one of the {$def['label']} options.");
            $selections[$group] = $option;
        }
        $chosen && throw new InvalidInput('The request contains an unknown choice.');

        // A blank box arrives as null. It must be refused, not quietly quoted as 1.
        $quantity = array_key_exists('quantity', $in) ? $in['quantity'] : 1;
        is_int($quantity) && $quantity >= 1 && $quantity <= 100000 || throw new InvalidInput('Quantity must be a whole number from 1 to 100,000.');
        $discount = array_key_exists('discount_bp', $in) ? $in['discount_bp'] : 0;
        $max = $c->pricing['max_discount_bp'];
        is_int($discount) && $discount >= 0 && $discount <= $max || throw new InvalidInput('Discount must be between 0% and '.$max / 100 .'%.');
        $ral = $in['ral_code'] ?? '';
        is_string($ral) || throw new InvalidInput('The RAL number must be text.');
        // A colour typed before the finish was changed must not reach the quote.
        $ral = 'RAL' === ($selections['finish'] ?? '') ? preg_replace('/^(?:RAL)?\s*(\d{4})$/i', 'RAL $1', trim($ral)) : '';

        return new self($selections, $quantity, $discount, $ral);
    }

    public function with(string $group, string $option): self
    {
        return new self([...$this->selections, $group => $option], $this->quantity, $this->discountBp, $this->ralCode);
    }

    public function toArray(): array
    {
        return ['selections' => $this->selections, 'quantity' => $this->quantity, 'discount_bp' => $this->discountBp, 'ral_code' => $this->ralCode];
    }
}
