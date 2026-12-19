<?php

namespace Alpayklncrsln\RuleSchema\Concerns;

/**
 * Shared rule methods. Used by both Rule and the typed builders.
 */
trait DateRules
{
    public function date(bool $check = true, ?string $message = null): static
    {
        $this->rule['date'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function dateEquals(string $value, ?string $message = null): static
    {
        $this->date();
        $this->rule['date_equals'] = $value;
        $this->setMessage('date_equals', $message);

        return $this;
    }

    public function dateFormat(string $format, ?string $message = null): static
    {
        if (! $this->isRuleCheck('date')) {
            $this->date();
        }
        $this->rule['date_format'] = $format;
        $this->setMessage('date_format', $message);

        return $this;
    }

    public function dateTime(?string $message = null): static
    {
        $this->date(true, $message);

        return $this;
    }

    public function after(string $after, ?string $message = null): static
    {
        $this->rule['after'] = $after;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function afterDate(string $value, ?string $message = null): static
    {
        $this->date();
        $this->after($value);
        $this->setMessage('after', $message);

        return $this;
    }

    public function afterDateYesterday(?string $message = null): static
    {
        $this->date();
        $this->after('yesterday');
        $this->setMessage('after', $message);

        return $this;
    }

    public function afterDateTomorrow(?string $message = null): static
    {
        $this->date();
        $this->after('tomorrow');
        $this->setMessage('after', $message);

        return $this;
    }

    public function before(string $before, ?string $message = null): static
    {
        $this->rule['before'] = $before;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function beforeDate(string $value, ?string $message = null): static
    {
        $this->date();
        $this->before($value);
        $this->setMessage('before', $message);

        return $this;
    }

    public function beforeDateYesterday(?string $message = null): static
    {
        $this->date();
        $this->before('yesterday');
        $this->setMessage('before', $message);

        return $this;
    }

    public function beforeDateTomorrow(?string $message = null): static
    {
        $this->date();
        $this->setMessage('before', $message);
        $this->before('tomorrow');

        return $this;
    }
}
