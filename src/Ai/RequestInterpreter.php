<?php

namespace App\Ai;

use App\Cpq\Catalogue;

/**
 * Reads a plain-language request and proposes choices. This is the whole AI surface: to change
 * provider, write another implementation. Nothing returned here is trusted; see SuggestionFilter.
 */
interface RequestInterpreter
{
    public function name(): string;

    /**
     * @return array{choices: list<array{group: string, option: string, quote: string}>, quantity: ?int, ral_code: ?string, unmatched: list<string>}
     *
     * @throws InterpreterUnavailable
     */
    public function interpret(string $request, Catalogue $c): array;
}
