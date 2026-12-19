<?php

namespace Alpayklncrsln\RuleSchema\Concerns;

use Alpayklncrsln\RuleSchema\Rules\Iban;
use Alpayklncrsln\RuleSchema\Rules\TurkishIdentityNumber;
use Alpayklncrsln\RuleSchema\Rules\TurkishLicensePlate;
use Alpayklncrsln\RuleSchema\Rules\TurkishPhone;
use Alpayklncrsln\RuleSchema\Rules\TurkishTaxNumber;

/**
 * Shared rule methods. Used by both Rule and the typed builders.
 */
trait StringRules
{
    public function alpha(string|bool $value = true, ?string $message = null): static
    {
        $this->rule['alpha'] = $value;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function alphaAscii(?string $message = null): static
    {
        $this->alpha('ascii', $message);

        return $this;
    }

    public function alphaNumeric(string|bool $value = true, ?string $message = null): static
    {
        $this->rule['alpha_num'] = $value;
        $this->setMessage('alpha_num', $message);

        return $this;
    }

    public function alphaNumericAscii(?string $message = null): static
    {
        $this->alphaNumeric('ascii', $message);

        return $this;
    }

    public function alphaDash(string|bool $value = true, ?string $message = null): static
    {
        $this->rule['alpha_dash'] = $value;
        $this->setMessage('alpha_dash', $message);

        return $this;
    }

    public function contains(array $contains, ?string $message = null): static
    {
        $this->rule['contains'] = $contains;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function currentPassword(bool|string $guard = true, ?string $message = null): static
    {
        $this->rule['current_password'] = $guard;
        $this->setMessage('current_password', $message);

        return $this;
    }

    public function doesntStartWith(array $starts, ?string $message = null): static
    {
        $this->rule['doesnt_start_with'] = $starts;
        $this->setMessage('doesnt_start_with', $message);

        return $this;
    }

    public function doesntEndWith(array $ends, ?string $message = null): static
    {
        $this->rule['doesnt_end_with'] = $ends;
        $this->setMessage('doesnt_end_with', $message);

        return $this;
    }

    public function email(bool $dnsCheck = false, bool $rfcCheck = false, bool $spoofCheck = false, bool $strictCheck = false,
        bool|string $extra = false, ?string $message = null): static
    {
        $flags = array_keys(array_filter([
            'rfc' => $rfcCheck,
            'strict' => $strictCheck,
            'dns' => $dnsCheck,
            'spoof' => $spoofCheck,
        ]));
        if (is_string($extra) && $extra !== '') {
            $flags[] = $extra;
        }

        $this->rule['email'] = $flags === [] ? true : implode(',', $flags);
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function endsWith(array $ends, ?string $message = null): static
    {
        $this->rule['ends_with'] = $ends;
        $this->setMessage('ends_with', $message);

        return $this;
    }

    public function hexColor(bool $check = true, ?string $message = null): static
    {
        $this->rule['hex_color'] = $check;
        $this->setMessage('hex_color', $message);

        return $this;
    }

    public function string(bool $check = true, ?string $message = null): static
    {
        $this->rule['string'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function activeUrl(bool $check = true, ?string $message = null): static
    {
        $this->rule['active_url'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function regex(string $pattern, ?string $message = null): static
    {
        $this->rule['regex'] = $pattern;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function notRegex(string $pattern, ?string $message = null): static
    {
        $this->rule['not_regex'] = $pattern;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function startsWith(array $value, ?string $message = null): static
    {
        $this->rule['starts_with'] = $value;
        $this->setMessage('starts_with', $message);

        return $this;
    }

    public function timezone(string $timezone = 'all', ?string $message = null): static
    {
        $this->rule['timezone'] = $timezone;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function uppercase(bool $check = true, ?string $message = null): static
    {
        $this->rule['uppercase'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function lowercase(bool $check = true, ?string $message = null): static
    {
        $this->rule['lowercase'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function url(array $value, ?string $message = null): static
    {
        $this->rule['url'] = $value;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function urlHttp(?string $message = null): static
    {
        $this->url(['http'], $message);

        return $this;
    }

    public function urlHttps(?string $message = null): static
    {
        $this->url(['https'], $message);

        return $this;
    }

    public function urlHttpAndHttps(?string $message = null): static
    {
        $this->url(['http', 'https'], $message);

        return $this;
    }

    public function ulid(bool $check = true, ?string $message = null): static
    {
        $this->rule['ulid'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function uuid(bool $check = true, ?string $message = null): static
    {
        $this->rule['uuid'] = $check;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    /** String length bounds; defaults suit typical VARCHAR columns. */
    public function max(int $max = 255, ?string $message = null): static
    {
        $this->rule['max'] = $max;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    public function min(int $min = 1, ?string $message = null): static
    {
        $this->rule['min'] = $min;
        $this->setMessage(__FUNCTION__, $message);

        return $this;
    }

    // Turkey and banking:

    /** T.C. Kimlik No with its checksum digits. */
    public function turkishIdentityNumber(?string $message = null): static
    {
        return $this->ruleObject('turkish_identity_number', new TurkishIdentityNumber($message));
    }

    /** Vergi Kimlik No (10 digits) with its checksum digit. */
    public function turkishTaxNumber(?string $message = null): static
    {
        return $this->ruleObject('turkish_tax_number', new TurkishTaxNumber($message));
    }

    /** IBAN with country length and mod-97 checksum; pass a country code ('TR') to accept only that country. */
    public function iban(?string $country = null, ?string $message = null): static
    {
        return $this->ruleObject('iban', new Iban($country, $message));
    }

    /** Turkish landline or mobile number, with or without +90 / 0 and separators. */
    public function turkishPhone(bool $mobileOnly = false, ?string $message = null): static
    {
        return $this->ruleObject('turkish_phone', new TurkishPhone($mobileOnly, $message));
    }

    /** Turkish vehicle plate: "34 ABC 123", "06AB1234", ... */
    public function turkishLicensePlate(?string $message = null): static
    {
        return $this->ruleObject('turkish_license_plate', new TurkishLicensePlate($message));
    }

    protected function ruleObject(string $key, object $rule): static
    {
        $this->rule[$key] = $rule;
        $this->setMessage($key);

        return $this;
    }
}
