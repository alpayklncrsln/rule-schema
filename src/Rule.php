<?php

namespace Alpayklncrsln\RuleSchema;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

class Rule extends BaseRuleBuilder
{
    use Concerns\ArrayRules;
    use Concerns\DateRules;
    use Concerns\FileRules;
    use Concerns\NumericRules;
    use Concerns\SizeRules {
        Concerns\StringRules::max insteadof Concerns\SizeRules;
        Concerns\StringRules::min insteadof Concerns\SizeRules;
    }
    use Concerns\StringRules;

    public static function make(string $attribute = ''): self
    {
        return new self($attribute);
    }

    public function exists(Model|string|Exists $table, ?string $column = null, ?string $message = null): static
    {
        if ($table instanceof Exists) {
            $this->rule['exists'] = $table;
        } else {
            $this->rule['exists'] = $table.(! is_null($column) ? ','.$column : '');
        }
        $this->setMessage('exists', $message);

        return $this;
    }

    public function unique(Model|string|Unique $table, ?string $column = null, ?string $value = null, ?string $message = null): static
    {
        if ($table instanceof Unique) {
            $this->rule['unique'] = $table;
        } else {
            $this->rule['unique'] = "$table".(! is_null($column) ? ','.$column : '').(! is_null($value) ? ','.$value : '');
        }
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function json(bool $check = true, ?string $message = null): static
    {
        $this->rule['json'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function ip(bool $check = true, ?string $message = null): static
    {
        $this->rule['ip'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function macAddress(bool $check = true, ?string $message = null): static
    {
        $this->rule['mac_address'] = $check;
        $this->setMessage('mac_address', $message);

        return $this;
    }

    public function ipv4(bool $check = true, ?string $message = null): static
    {
        $this->rule['ipv4'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function ipv6(bool $check = true, ?string $message = null): static
    {
        $this->rule['ipv6'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }
}
