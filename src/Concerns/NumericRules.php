<?php

namespace Alpayklncrsln\RuleSchema\Concerns;

/**
 * Shared rule methods. Used by both Rule and the typed builders.
 */
trait NumericRules
{
    public function numeric(bool $check = true, ?string $message = null): static
    {
        $this->rule['numeric'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function integer(bool $check = true, ?string $message = null): static
    {
        $this->rule['integer'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function decimal(int $min, ?int $max = null, ?string $message = null): static
    {
        $this->rule['decimal'] = "$min".($max ? ",$max" : '');
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function digits(int $digits, ?string $message = null): static
    {
        $this->rule['digits'] = $digits;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function digitsBetween(int $min, int $max, ?string $message = null): static
    {
        $this->rule['digits_between'] = "$min,$max";
        $this->setMessage('digits_between', $message);

        return $this;
    }

    public function maxDigits(int $digits, ?string $message = null): static
    {
        $this->rule['max_digits'] = $digits;
        $this->setMessage('max_digits', $message);

        return $this;
    }

    public function minDigits(int $digits, ?string $message = null): static
    {
        $this->rule['min_digits'] = $digits;
        $this->setMessage('min_digits', $message);

        return $this;
    }

    public function multipleOf(string $value, ?string $message = null): static
    {
        $this->rule['multiple_of'] = $value;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function gt(string $gt, ?string $message = null): static
    {
        $this->rule['gt'] = $gt;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function lt(string $lt, ?string $message = null): static
    {
        $this->rule['lt'] = $lt;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function gte(string $gte, ?string $message = null): static
    {
        $this->rule['gte'] = $gte;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function lte(string $lte, ?string $message = null): static
    {
        $this->rule['lte'] = $lte;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }
}
