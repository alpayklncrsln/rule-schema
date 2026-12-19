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
}
