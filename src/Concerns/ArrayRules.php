<?php

namespace Alpayklncrsln\RuleSchema\Concerns;

/**
 * Shared rule methods. Used by both Rule and the typed builders.
 */
trait ArrayRules
{
    public function array(bool $check = true, ?string $message = null): static
    {
        $this->rule['array'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    /** The array must not contain any of the given values. Laravel 12+. */
    public function doesntContain(array $values, ?string $message = null): static
    {
        $this->rule['doesnt_contain'] = $values;
        $this->setMessage('doesnt_contain', $message);

        return $this;
    }

    /** The array must have at least one of the given keys. Laravel 12+. */
    public function inArrayKeys(array $keys, ?string $message = null): static
    {
        $this->rule['in_array_keys'] = $keys;
        $this->setMessage('in_array_keys', $message);

        return $this;
    }
}
