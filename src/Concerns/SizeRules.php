<?php

namespace Alpayklncrsln\RuleSchema\Concerns;

/**
 * Shared rule methods. Used by both Rule and the typed builders.
 */
trait SizeRules
{
    public function max(int $max, ?string $message = null): static
    {
        $this->rule['max'] = $max;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function min(int $min, ?string $message = null): static
    {
        $this->rule['min'] = $min;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function between(int $min, int $max, ?string $message = null): static
    {
        $this->rule['between'] = "$min,$max";
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function size(int $size, ?string $message = null): static
    {
        $this->rule['size'] = $size;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }
}
