<?php

namespace Alpayklncrsln\RuleSchema\Support;

use Alpayklncrsln\RuleSchema\Rules\Iban;
use Alpayklncrsln\RuleSchema\Rules\TurkishIdentityNumber;
use Alpayklncrsln\RuleSchema\Rules\TurkishTaxNumber;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;

/**
 * Generates data that passes a schema: for tests, seeders and API examples.
 *
 * Every field is generated from its rules (type, length, range, format, enum, pattern, dates,
 * files, nested arrays, confirmed/same). Rules that depend on the database (exists, unique)
 * or on other requests cannot be guaranteed: override those values.
 */
class FakeDataGenerator
{
    protected int $sequence = 0;

    /** @var array<string, mixed> */
    protected array $overrides = [];

    /** Dot path of the field being generated, for error messages. */
    protected string $path = '';

    public function __construct(protected SchemaAnalyzer $analyzer = new SchemaAnalyzer) {}

    /**
     * @param  array<string, mixed>  $overrides  dot-notation paths => values
     * @return array<string, mixed>
     */
    public function generate(RuleSchema $schema, array $overrides = []): array
    {
        $this->overrides = $overrides;
        $data = $this->object($this->analyzer->analyze($schema));

        foreach ($overrides as $path => $value) {
            data_set($data, $path, $value);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function object(array $node, string $path = ''): array
    {
        $data = [];

        foreach ($node['properties'] ?? [] as $name => $child) {
            if (! empty($child['prohibited']) || (! empty($child['conditionallyProhibited']) && empty($child['required']))) {
                continue;
            }

            $childPath = ($path === '' ? '' : $path.'.').$name;

            // Overridden: don't generate (a pattern we cannot satisfy must not fail here).
            if (array_key_exists($childPath, $this->overrides)) {
                $data[$name] = $this->overrides[$childPath];

                continue;
            }

            $data[$name] = $this->value($child, $childPath);

            if (! empty($child['confirmed'])) {
                $data[is_string($child['confirmed']) ? $child['confirmed'] : $name.'_confirmation'] = $data[$name];
            }
        }

        // Second pass: rules that refer to sibling fields.
        foreach ($node['properties'] ?? [] as $name => $child) {
            if (! array_key_exists($name, $data)) {
                continue;
            }

            if (isset($child['same']) && array_key_exists($child['same'], $data)) {
                $data[$name] = $data[$child['same']];
            }

            if (isset($child['different']) && ($data[$child['different']] ?? null) === $data[$name] && is_string($data[$name])) {
                $data[$name] .= 'x';
            }

            foreach (['after' => 1, 'before' => -1] as $rule => $direction) {
                $other = $child[$rule] ?? null;
                if (is_string($other) && isset($data[$other]) && is_string($data[$other]) && ($otherDate = $this->parseDate($data[$other], $node['properties'][$other] ?? [])) !== null) {
                    $data[$name] = $this->formatDate($otherDate->addDays($direction * 7), $child);
                }
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function value(array $node, string $path = ''): mixed
    {
        $this->sequence++;
        $this->path = $path;

        if (isset($node['oneOf'][0])) {
            return $this->value($node['oneOf'][0], $path);
        }

        if (! empty($node['map'])) {
            return $this->map($node, $path);
        }

        if (isset($node['enum']) && $node['enum'] !== []) {
            return $node['enum'][0];
        }

        if (! empty($node['accepted'])) {
            return ($node['type'] ?? null) === 'string' ? 'yes' : true;
        }

        if (! empty($node['declined'])) {
            return ($node['type'] ?? null) === 'string' ? 'no' : false;
        }

        return match ($node['type'] ?? null) {
            'object' => $this->object($node, $path),
            'array' => $this->list($node, $path),
            'boolean' => true,
            'integer' => $this->integer($node),
            'number' => $this->number($node),
            'file' => $this->file($node),
            default => $this->string($node),
        };
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected function map(array $node, string $path): array
    {
        $count = max(1, (int) ($node['min'] ?? 2));
        if (isset($node['max'])) {
            $count = min($count, (int) $node['max']);
        }

        $map = [];
        for ($i = 0; count($map) < $count && $i < $count * 5; $i++) {
            $key = isset($node['keys']) ? (string) $this->value(['type' => 'string'] + $node['keys'], $path.'.<key>') : 'key_'.($i + 1);
            $map[$key] = isset($node['items']) ? $this->value($node['items'], $path.'.'.$key) : 'value';
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int|string, mixed>
     */
    protected function list(array $node, string $path = ''): array
    {
        if (isset($node['anyKeys']) && ! isset($node['items'])) {
            return array_fill_keys(array_unique(array_merge($node['requiredKeys'] ?? [], [$node['anyKeys'][0]])), 'value');
        }

        if (isset($node['requiredKeys']) && ! isset($node['items'])) {
            return array_fill_keys($node['requiredKeys'], 'value');
        }

        $count = (int) ($node['size'] ?? max(1, (int) ($node['min'] ?? 1)));
        if (isset($node['max'])) {
            $count = min($count, (int) $node['max']);
        }

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = isset($node['items']) ? $this->value($node['items'], $path.'.'.$i) : 'item'.(++$this->sequence);
        }

        foreach ($node['contains'] ?? [] as $i => $required) {
            $items[$i] = $required;
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function integer(array $node): int
    {
        if (isset($node['digits'])) {
            $length = max(1, $node['digits'][0]);

            return (int) ('1'.str_repeat('0', $length - 1)) + ($length > 1 ? $this->sequence % 9 : 0);
        }

        [$min, $max] = $this->range($node);
        $value = (int) max(ceil($min), min((int) floor($max), (int) ceil($min) + $this->sequence % 10));

        if (isset($node['multipleOf']) && $node['multipleOf'] > 0) {
            $step = (int) $node['multipleOf'];
            $value = (int) (ceil($value / max(1, $step)) * max(1, $step));
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function number(array $node): int|float
    {
        if (isset($node['digits'])) {
            return $this->integer($node);
        }

        [$min, $max] = $this->range($node);
        $places = $node['decimals'][1] ?? 2;
        $value = round(min($max, $min + 1.5 + $this->sequence % 7), $places);

        if (isset($node['multipleOf']) && $node['multipleOf'] > 0) {
            $value = ceil($value / $node['multipleOf']) * $node['multipleOf'];
        }

        if (isset($node['decimals']) && $node['decimals'][0] > 0 && $places > 0) {
            $value = round($value, $places) + 1 / (10 ** $places); // ensure the minimum number of places
        }

        return $places === 0 || ! isset($node['decimals']) && floor($value) == $value ? (int) $value : $value;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array{0: float, 1: float}
     */
    protected function range(array $node): array
    {
        $min = (float) ($node['size'] ?? $node['min'] ?? $node['gte'] ?? (isset($node['gt']) ? $node['gt'] + 1 : 1));
        $max = (float) ($node['size'] ?? $node['max'] ?? $node['lte'] ?? (isset($node['lt']) ? $node['lt'] - 1 : $min + 100));

        return [$min, max($min, $max)];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function email(array $node): string
    {
        $email = "user{$this->sequence}@example.com";

        if (isset($node['max']) && mb_strlen($email) > $node['max']) {
            $email = substr("u{$this->sequence}", 0, max(1, (int) $node['max'] - 4)).'@x.io';
        }

        return $email;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function string(array $node): string
    {
        $value = match ($node['format'] ?? null) {
            'email' => $this->email($node),
            'uri' => (in_array('http', $node['protocols'] ?? ['https'], true) && ! in_array('https', $node['protocols'] ?? ['https'], true) ? 'http' : 'https')."://example.com/page-{$this->sequence}",
            'uuid' => (string) Str::uuid(),
            'ulid' => (string) Str::ulid(),
            'ipv4', 'ip' => '192.168.1.'.($this->sequence % 250 + 1),
            'ipv6' => '2001:db8::'.dechex($this->sequence + 1),
            'mac' => sprintf('00:1A:2B:3C:4D:%02X', $this->sequence % 256),
            'hex-color' => '#1a2b3c',
            'timezone' => 'Europe/Istanbul',
            'json' => '{"key":"value"}',
            'date', 'date-time', 'date-format' => $this->formatDate($this->date($node), $node),
            'turkish-identity-number' => TurkishIdentityNumber::generate(),
            'turkish-tax-number' => TurkishTaxNumber::generate(),
            'iban' => Iban::generate($node['country'] ?? 'TR'),
            'turkish-phone', 'turkish-mobile-phone' => '0532'.str_pad((string) (1000000 + $this->sequence), 7, '0', STR_PAD_LEFT),
            'turkish-license-plate' => '34 ABC '.(100 + $this->sequence % 900),
            default => null,
        };

        if ($value !== null) {
            return $value;
        }

        if (isset($node['password'])) {
            return $this->password($node);
        }

        if (isset($node['digits'])) {
            return (string) $this->integer($node);
        }

        if (isset($node['pattern'])) {
            return $this->fromPattern($node, $node['pattern']);
        }

        $text = $this->text($node);

        if (isset($node['notPattern']) && @preg_match($node['notPattern'], $text) === 1) {
            return $this->fromPattern($node, '/^[a-z]+$/');
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function text(array $node): string
    {
        $min = (int) ($node['size'] ?? $node['min'] ?? 1);
        $max = (int) ($node['size'] ?? $node['max'] ?? max($min, 255));
        $prefix = (string) ($node['startsWith'][0] ?? '');
        $suffix = (string) ($node['endsWith'][0] ?? '');

        $base = match ($node['alpha'] ?? null) {
            'alpha' => 'sampletext',
            'alpha_num' => 'sample'.$this->sequence,
            'alpha_dash' => 'sample-text_'.$this->sequence,
            default => 'Sample text '.$this->sequence,
        };

        // Laravel measures strings with mb_strlen: so does this.
        $length = max($min, min($max, mb_strlen($prefix.$base.$suffix)));
        $body = mb_str_pad($base, max(0, $length - mb_strlen($prefix) - mb_strlen($suffix)), 'x');
        $value = mb_substr($prefix.$body, 0, max(mb_strlen($prefix), $length - mb_strlen($suffix))).$suffix;

        return match (true) {
            ! empty($node['uppercase']) => mb_strtoupper($value),
            ! empty($node['lowercase']) => mb_strtolower($value),
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function password(array $node): string
    {
        $length = max(12, (int) ($node['min'] ?? 8));

        return str_pad('Aa1!Secret', $length, 'x').$this->sequence;
    }

    /**
     * A random value that matches the field's regex, length rules and not_regex.
     *
     * @param  array<string, mixed>  $node
     */
    protected function fromPattern(array $node, string $pattern): string
    {
        $min = (int) ($node['size'] ?? $node['min'] ?? 0);
        $max = (int) ($node['size'] ?? $node['max'] ?? PHP_INT_MAX);

        try {
            return (new RegexGenerator)->generate($pattern, $min, $max, $node['notPattern'] ?? null);
        } catch (RuntimeException $e) {
            $field = $this->path !== '' ? $this->path : 'a field';

            throw new RuntimeException("Cannot generate fake data for [{$field}]: {$e->getMessage()} Pass a value instead: fake(['{$field}' => '...']).", 0, $e);
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function date(array $node): Carbon
    {
        $date = Carbon::create(2030, 6, 15, 10, 30, 0);

        if (isset($node['date_equals']) && ($equals = $this->parseLiteralDate($node['date_equals'])) !== null) {
            return $equals;
        }

        if (isset($node['after']) && ($after = $this->parseLiteralDate($node['after'])) !== null) {
            $date = $after->copy()->addDays(30);
        }

        if (isset($node['before']) && ($before = $this->parseLiteralDate($node['before'])) !== null) {
            $date = isset($after) ? $after->copy()->addSeconds((int) (($before->getTimestamp() - $after->getTimestamp()) / 2)) : $before->copy()->subDays(30);
        }

        return $date;
    }

    protected function parseLiteralDate(string $value): ?Carbon
    {
        try {
            return preg_match('/^[a-z_][a-z0-9_.]*$/i', $value) && ! in_array($value, ['today', 'tomorrow', 'yesterday', 'now'], true)
                ? null // refers to another field
                : Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function parseDate(string $value, array $node): ?Carbon
    {
        try {
            return isset($node['dateFormat']) ? Carbon::createFromFormat($node['dateFormat'], $value) ?: null : Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function formatDate(Carbon $date, array $node): string
    {
        return $date->format($node['dateFormat'] ?? (($node['format'] ?? null) === 'date-time' ? 'Y-m-d\TH:i:sP' : 'Y-m-d'));
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function file(array $node): UploadedFile
    {
        $mimes = $node['mimes'] ?? [];
        $imageTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
        $extension = $this->extension($mimes) ?? (! empty($node['image']) || isset($node['dimensions']) ? 'png' : 'pdf');
        $kilobytes = (int) ($node['size'] ?? max(1, min($node['max'] ?? 10, max($node['min'] ?? 1, 10))));

        $wantsImage = ! empty($node['image']) || isset($node['dimensions']) || in_array($extension, $imageTypes, true);

        if ($wantsImage && ! isset($node['size']) && function_exists('imagecreatetruecolor')) {
            $extension = in_array($extension, $imageTypes, true) ? $extension : 'png';
            [$width, $height] = $this->imageSize($node['dimensions'] ?? []);

            return UploadedFile::fake()->image("file{$this->sequence}.{$extension}", $width, $height);
        }

        return UploadedFile::fake()->create("file{$this->sequence}.{$extension}", $kilobytes);
    }

    /**
     * The first allowed extension that Laravel's mimes rule recognises: guessExtension() returns
     * the first extension of the file's MIME type, so it has to be this one.
     *
     * @param  array<int, string>  $mimes
     */
    protected function extension(array $mimes): ?string
    {
        $types = MimeTypes::getDefault();

        foreach ($mimes as $extension) {
            $mime = $types->getMimeTypes($extension)[0] ?? null;
            if ($mime !== null && ($types->getExtensions($mime)[0] ?? null) === $extension) {
                return $extension;
            }
        }

        return $mimes[0] ?? null;
    }

    /**
     * @param  array<string, string>  $dimensions
     * @return array{0: int, 1: int}
     */
    protected function imageSize(array $dimensions): array
    {
        $width = (int) ($dimensions['width'] ?? max(120, (int) ($dimensions['min_width'] ?? 0)));
        if (isset($dimensions['max_width'])) {
            $width = min($width, (int) $dimensions['max_width']);
        }

        if (isset($dimensions['ratio'])) {
            [$w, $h] = array_pad(explode('/', $dimensions['ratio']), 2, 1);
            $ratio = (float) $w / max(0.0001, (float) $h);
            $width = (int) (ceil($width / max(1, (int) $w)) * max(1, (int) $w));

            return [$width, (int) round($width / $ratio)];
        }

        $height = (int) ($dimensions['height'] ?? max(120, (int) ($dimensions['min_height'] ?? 0)));
        if (isset($dimensions['max_height'])) {
            $height = min($height, (int) $dimensions['max_height']);
        }

        return [$width, $height];
    }
}
