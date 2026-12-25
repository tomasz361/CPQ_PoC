<?php

namespace App\Cpq;

/**
 * The only code that decides whether a configuration is allowed. It has no clock, database, network
 * or AI access, so the same configuration and catalogue always give the same answer.
 */
final class RuleEngine
{
    /** @return list<array{rule: string, message: string, groups: list<string>}> */
    public function violations(Configuration $config, Catalogue $c): array
    {
        $found = [];
        foreach ($c->rules as $rule) {
            if ($this->breaks($rule, $config, $c)) {
                $found[] = ['rule' => $rule['id'], 'message' => $this->message($rule['message'], $config, $c), 'groups' => $this->groups($rule)];
            }
        }

        return $found;
    }

    /** @return list<string> group codes still to be chosen */
    public function missing(Configuration $config, Catalogue $c): array
    {
        return array_keys(array_diff_key($c->groups, $config->selections));
    }

    /**
     * For each option, why choosing it now would break a rule. Options with no conflict are left out.
     *
     * @return array<string, array<string, string>>
     */
    public function conflicts(Configuration $config, Catalogue $c): array
    {
        $out = [];
        foreach ($c->groups as $group => $def) {
            foreach (array_keys($def['options']) as $option) {
                $try = $config->with($group, $option);
                foreach ($c->rules as $rule) {
                    // Order quantity and colour number are filled in afterwards, so they don't rule an option out.
                    if ((isset($rule['deny']) || isset($rule['compare'])) && in_array($group, $this->groups($rule), true) && $this->breaks($rule, $try, $c)) {
                        $out[$group][$option] = $this->message($rule['message'], $try, $c);
                        break;
                    }
                }
            }
        }

        return $out;
    }

    private function breaks(array $rule, Configuration $config, Catalogue $c): bool
    {
        $matches = function (array $conditions) use ($config): bool {
            foreach ($conditions as $group => $options) {
                if (!in_array($config->selections[$group] ?? null, $options, true)) {
                    return false;
                }
            }

            return true;
        };
        if (isset($rule['deny'])) {
            return $matches($rule['deny']);
        }
        if (isset($rule['compare'])) {
            $left = $this->attribute($rule['compare']['left'], $config, $c);
            $right = $this->attribute($rule['compare']['right'], $config, $c);

            return null !== $left && null !== $right && !('lte' === $rule['compare']['op'] ? $left <= $right : $left >= $right);
        }
        if (!$matches($rule['when'] ?? [])) {
            return false;
        }

        return isset($rule['min_qty']) ? $config->quantity < $rule['min_qty'] : !preg_match('/'.$rule['field']['pattern'].'/D', $config->ralCode);
    }

    private function attribute(string $path, Configuration $config, Catalogue $c): int|float|null
    {
        [$group, $attribute] = explode('.', $path);
        $option = $config->selections[$group] ?? null;

        return null === $option ? null : $c->groups[$group]['options'][$option][$attribute];
    }

    /** @return list<string> */
    private function groups(array $rule): array
    {
        return isset($rule['compare'])
            ? [explode('.', $rule['compare']['left'])[0], explode('.', $rule['compare']['right'])[0]]
            : array_keys($rule['deny'] ?? $rule['when'] ?? []);
    }

    private function message(string $template, Configuration $config, Catalogue $c): string
    {
        return preg_replace_callback('/\{(\w+)(?:\.(\w+))?\}/', function (array $m) use ($config, $c) {
            return isset($m[2]) ? (string) $this->attribute("$m[1].$m[2]", $config, $c) : $c->label($m[1], $config->selections[$m[1]]);
        }, $template);
    }
}
