<?php

namespace App\Cpq;

/** Product data, rules and pricing policy as they stood at one moment. Refuses to exist if they contradict each other. */
final readonly class Catalogue
{
    public function __construct(
        public string $version,
        public array $family,
        public array $groups,
        public array $commonParts,
        public array $parts,
        public array $rules,
        public array $pricing,
    ) {
        foreach ($rules as $rule) {
            $id = $rule['id'] ?? '(no id)';
            foreach (($rule['deny'] ?? []) + ($rule['when'] ?? []) as $group => $options) {
                foreach ($options as $option) {
                    isset($groups[$group]['options'][$option]) || throw new \LogicException("Rule $id refers to unknown option $group.$option.");
                }
            }
            if (isset($rule['compare'])) {
                in_array($rule['compare']['op'], ['lte', 'gte'], true) || throw new \LogicException("Rule $id has an unknown comparison.");
                foreach (['left', 'right'] as $side) {
                    [$group, $attribute] = explode('.', $rule['compare'][$side]);
                    foreach ($groups[$group]['options'] ?? throw new \LogicException("Rule $id refers to unknown group $group.") as $code => $option) {
                        isset($option[$attribute]) || throw new \LogicException("Rule $id needs $attribute on $group.$code.");
                    }
                }
            }
            if (1 !== count(array_intersect(['compare', 'deny', 'field', 'min_qty'], array_keys($rule)))) {
                throw new \LogicException("Rule $id must have exactly one of compare, deny, field or min_qty.");
            }
        }
        foreach (array_keys($pricing['labour']['extra_minutes']) as $key) {
            [$group, $option] = explode('.', $key);
            isset($groups[$group]['options'][$option]) || throw new \LogicException("Labour time refers to unknown option $key.");
        }
    }

    public function label(string $group, string $option): string
    {
        return $this->groups[$group]['options'][$option]['label'];
    }
}
