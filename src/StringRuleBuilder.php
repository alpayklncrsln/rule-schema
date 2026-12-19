<?php

namespace Alpayklncrsln\RuleSchema;

use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class StringRuleBuilder extends BaseRuleBuilder
{
    use Concerns\SizeRules {
        Concerns\StringRules::max insteadof Concerns\SizeRules;
        Concerns\StringRules::min insteadof Concerns\SizeRules;
    }
    use Concerns\StringRules;

    public function __construct(string $attribute = '')
    {
        parent::__construct($attribute);
        $this->string();
    }

    public function alphaDashOrSpace(?string $message = null): self
    {
        return $this->regex('/^[\pL\pM\pN_-]+(?:\s+[\pL\pM\pN_-]+)*$/u', $message);
    }

    public function noHtml(?string $message = null): self
    {
        return $this->notRegex('/<[^>]*>/', $message);
    }

    public function passwordSecurity(
        int $min = 8,
        bool $mixedCase = false,
        bool $letters = false,
        bool $numbers = false,
        bool $symbols = false,
        bool $uncompromised = false,
        ?string $message = null
    ): self {
        $passwordRule = Password::min($min);

        if ($mixedCase) {
            $passwordRule->mixedCase();
        }
        if ($letters) {
            $passwordRule->letters();
        }
        if ($numbers) {
            $passwordRule->numbers();
        }
        if ($symbols) {
            $passwordRule->symbols();
        }
        if ($uncompromised) {
            $passwordRule->uncompromised();
        }

        $this->rule['password_security'] = $passwordRule;
        $this->setMessage('password_security', $message);

        return $this;
    }

    public function trim(): self
    {
        return $this->sanitize(fn ($val) => is_string($val) ? trim($val) : $val);
    }

    public function lower(): self
    {
        return $this->sanitize(fn ($val) => is_string($val) ? mb_strtolower($val) : $val);
    }

    public function upper(): self
    {
        return $this->sanitize(fn ($val) => is_string($val) ? mb_strtoupper($val) : $val);
    }

    public function stripTags(): self
    {
        return $this->sanitize(fn ($val) => is_string($val) ? strip_tags($val) : $val);
    }

    public function slug(): self
    {
        return $this->sanitize(fn ($val) => is_string($val) ? Str::slug($val) : $val);
    }
}
