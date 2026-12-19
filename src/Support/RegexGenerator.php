<?php

namespace Alpayklncrsln\RuleSchema\Support;

use RuntimeException;

/**
 * Builds random strings that match a PCRE pattern, for fake data.
 *
 * Supports literals, `.`, character classes (ranges, negation, `\d \w \s`, `\p{L} \p{Ll} \p{Lu} \p{N}`,
 * POSIX `[:alpha:]`), groups (capturing, `(?:)`, named, inline flags), alternation, quantifiers
 * (`? * + {n} {n,} {n,m}`, lazy and possessive), back references and anchors. Lookarounds are
 * skipped while generating; every candidate is checked with preg_match, so an unsupported
 * construct can only make generation fail, never return a wrong value.
 */
class RegexGenerator
{
    protected const LOWER = 'abcçdefgğhıijklmnoöprsştuüvyz';

    protected const UPPER = 'ABCÇDEFGĞHIİJKLMNOÖPRSŞTUÜVYZ';

    protected const ASCII_LOWER = 'abcdefghijklmnopqrstuvwxyz';

    protected const ASCII_UPPER = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    protected const DIGITS = '0123456789';

    /** Characters tried for `.` and negated classes. */
    protected const POOL = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-_.@ çşğüöıİ';

    /** @var array<int, string> */
    protected array $chars = [];

    protected int $pos = 0;

    protected bool $caseless = false;

    protected bool $extended = false;

    /** @var array<int, string> values of capturing groups, for back references */
    protected array $captures = [];

    protected int $groupCount = 0;

    /** Extra repetitions allowed for unbounded quantifiers; adapted between attempts. */
    protected int $spread = 4;

    /**
     * @param  string|null  $notPattern  a pattern the value must not match (not_regex)
     *
     * @throws RuntimeException when no matching value is found
     */
    public function generate(string $pattern, int $minLength = 0, int $maxLength = PHP_INT_MAX, ?string $notPattern = null, int $attempts = 300): string
    {
        $tree = $this->parse($pattern);
        $this->spread = 4;

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $this->captures = [];
            $candidate = $this->render($tree);
            $length = mb_strlen($candidate);

            if ($length < $minLength) {
                $this->spread = min(512, $this->spread * 2);

                continue;
            }

            if ($length > $maxLength) {
                $this->spread = max(0, intdiv($this->spread, 2));

                continue;
            }

            if (@preg_match($pattern, $candidate) === 1 && ($notPattern === null || @preg_match($notPattern, $candidate) !== 1)) {
                return $candidate;
            }
        }

        throw new RuntimeException("No value matching {$pattern} found".($minLength > 0 || $maxLength < PHP_INT_MAX ? " with a length of {$minLength}-".($maxLength === PHP_INT_MAX ? '∞' : $maxLength) : '').'.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function parse(string $pattern): array
    {
        $delimiter = $pattern[0] ?? '/';
        $closing = ['(' => ')', '{' => '}', '[' => ']', '<' => '>'][$delimiter] ?? $delimiter;
        $end = strrpos($pattern, $closing);
        if ($end === false || $end === 0) {
            throw new RuntimeException("Invalid pattern {$pattern}.");
        }

        $flags = substr($pattern, $end + 1);
        $this->caseless = str_contains($flags, 'i');
        $this->extended = str_contains($flags, 'x');
        $this->chars = preg_split('//u', substr($pattern, 1, $end - 1), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $this->pos = 0;
        $this->groupCount = 0;

        return $this->alternation();
    }

    /**
     * @return array<string, mixed>
     */
    protected function alternation(): array
    {
        $branches = [$this->sequence()];

        while ($this->peek() === '|') {
            $this->pos++;
            $branches[] = $this->sequence();
        }

        return ['type' => 'alt', 'branches' => $branches];
    }

    /**
     * @return array<string, mixed>
     */
    protected function sequence(): array
    {
        $items = [];

        while (($char = $this->peek()) !== null && $char !== '|' && $char !== ')') {
            if ($this->extended && (trim($char) === '' || $char === '#')) {
                $this->skipExtended();

                continue;
            }

            $atom = $this->atom();
            $items[] = $this->quantifier($atom);
        }

        return ['type' => 'seq', 'items' => $items];
    }

    protected function skipExtended(): void
    {
        if ($this->peek() === '#') {
            while (($char = $this->peek()) !== null && $char !== "\n") {
                $this->pos++;
            }
        }
        $this->pos++;
    }

    /**
     * @return array<string, mixed>
     */
    protected function atom(): array
    {
        $char = $this->chars[$this->pos++];

        return match ($char) {
            '(' => $this->group(),
            '[' => $this->charClass(),
            '.' => ['type' => 'set', 'chars' => $this->split(self::ASCII_LOWER.self::DIGITS)],
            '^', '$' => ['type' => 'empty'],
            '\\' => $this->escape(false),
            default => ['type' => 'lit', 'value' => $char],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function group(): array
    {
        $capturing = true;
        $skip = false;

        if ($this->peek() === '?') {
            $this->pos++;
            $next = $this->peek();

            if ($next === ':' || $next === '>' || $next === '|') {
                $this->pos++;
                $capturing = false;
            } elseif ($next === '=' || $next === '!') {
                $this->pos++;
                $skip = true;
            } elseif ($next === '<' && in_array($this->chars[$this->pos + 1] ?? '', ['=', '!'], true)) {
                $this->pos += 2;
                $skip = true;
            } elseif ($next === '<' || $next === "'" || $next === 'P') {
                // named group: (?<name> (?'name' (?P<name>
                while (($char = $this->peek()) !== null && $char !== '>' && ! ($char === "'" && $this->pos > 0 && $this->chars[$this->pos - 1] !== '?')) {
                    $this->pos++;
                }
                $this->pos++;
            } else {
                // inline flags: (?i) or (?i:...)
                $flags = '';
                while (($char = $this->peek()) !== null && $char !== ')' && $char !== ':') {
                    $flags .= $char;
                    $this->pos++;
                }
                if (str_contains(explode('-', $flags)[0], 'i')) {
                    $this->caseless = true;
                }
                if ($this->peek() === ')') {
                    $this->pos++;

                    return ['type' => 'empty'];
                }
                $this->pos++;
                $capturing = false;
            }
        }

        $index = $capturing ? ++$this->groupCount : null;
        $body = $this->alternation();
        $this->pos++; // ")"

        return $skip ? ['type' => 'empty'] : ['type' => 'group', 'body' => $body, 'index' => $index];
    }

    /**
     * @return array<string, mixed>
     */
    protected function charClass(): array
    {
        $negated = false;
        if ($this->peek() === '^') {
            $negated = true;
            $this->pos++;
        }

        $chars = [];
        $first = true;

        while (($char = $this->peek()) !== null && ($char !== ']' || $first)) {
            $first = false;
            $this->pos++;

            if ($char === '[' && $this->peek() === ':') {
                $name = '';
                $this->pos++;
                while (($c = $this->peek()) !== null && $c !== ':') {
                    $name .= $c;
                    $this->pos++;
                }
                $this->pos += 2; // ":]"
                $chars = array_merge($chars, $this->split(match ($name) {
                    'alpha' => self::ASCII_LOWER.self::ASCII_UPPER,
                    'digit' => self::DIGITS,
                    'alnum' => self::ASCII_LOWER.self::ASCII_UPPER.self::DIGITS,
                    'lower' => self::ASCII_LOWER,
                    'upper' => self::ASCII_UPPER,
                    'space' => ' ',
                    'xdigit' => '0123456789abcdef',
                    'punct' => '-_.!',
                    default => self::ASCII_LOWER,
                }));

                continue;
            }

            if ($char === '\\') {
                $escaped = $this->escape(true);
                if ($escaped['type'] === 'set') {
                    $chars = array_merge($chars, $escaped['chars']);

                    continue;
                }
                $char = $escaped['value'];
            }

            if ($this->peek() === '-' && ($this->chars[$this->pos + 1] ?? ']') !== ']') {
                $this->pos++;
                $to = $this->chars[$this->pos++];
                if ($to === '\\') {
                    $to = $this->escape(true)['value'] ?? $to;
                }
                $chars = array_merge($chars, $this->range($char, $to));

                continue;
            }

            $chars[] = $char;
        }

        $this->pos++; // "]"

        if ($negated) {
            $chars = array_values(array_diff($this->split(self::POOL), $chars));
        }

        return ['type' => 'set', 'chars' => array_values(array_unique($chars)) ?: ['a']];
    }

    /**
     * @return array<string, mixed>
     */
    protected function escape(bool $inClass): array
    {
        $char = $this->chars[$this->pos++] ?? '\\';

        $set = fn (string $chars) => ['type' => 'set', 'chars' => $this->split($chars)];

        switch ($char) {
            case 'd': return $set(self::DIGITS);
            case 'D': return $set(self::ASCII_LOWER);
            case 'w': return $set(self::ASCII_LOWER.self::ASCII_UPPER.self::DIGITS.'_');
            case 'W': return $set('-.@ ');
            case 's': return $set(' ');
            case 'S': return $set(self::ASCII_LOWER);
            case 'h': return $set(' ');
            case 'v': return $set("\n");
            case 'n': return ['type' => 'lit', 'value' => "\n"];
            case 't': return ['type' => 'lit', 'value' => "\t"];
            case 'r': return ['type' => 'lit', 'value' => "\r"];
            case 'b': case 'B': case 'A': case 'z': case 'Z': case 'G':
                return $inClass ? ['type' => 'lit', 'value' => $char === 'b' ? "\x08" : $char] : ['type' => 'empty'];
            case 'p': case 'P':
                $name = '';
                if ($this->peek() === '{') {
                    $this->pos++;
                    while (($c = $this->peek()) !== null && $c !== '}') {
                        $name .= $c;
                        $this->pos++;
                    }
                    $this->pos++;
                } else {
                    $name = $this->chars[$this->pos++] ?? 'L';
                }
                if ($char === 'P' || str_starts_with($name, '^')) {
                    return $set('-_. ');
                }

                return $set(match ($name) {
                    'Ll' => self::LOWER,
                    'Lu', 'Lt' => self::UPPER,
                    'N', 'Nd' => self::DIGITS,
                    'Zs', 'Z' => ' ',
                    'P', 'Pd' => '-',
                    default => self::LOWER.self::UPPER,
                });
            case 'x':
                $hex = '';
                if ($this->peek() === '{') {
                    $this->pos++;
                    while (($c = $this->peek()) !== null && $c !== '}') {
                        $hex .= $c;
                        $this->pos++;
                    }
                    $this->pos++;
                } else {
                    $hex = ($this->chars[$this->pos++] ?? '0').($this->chars[$this->pos++] ?? '0');
                }

                return ['type' => 'lit', 'value' => mb_chr((int) hexdec($hex)) ?: '?'];
        }

        if (! $inClass && ctype_digit($char)) {
            return ['type' => 'backref', 'index' => (int) $char];
        }

        return ['type' => 'lit', 'value' => $char];
    }

    /**
     * @param  array<string, mixed>  $atom
     * @return array<string, mixed>
     */
    protected function quantifier(array $atom): array
    {
        $char = $this->peek();
        [$min, $max] = match ($char) {
            '?' => [0, 1],
            '*' => [0, null],
            '+' => [1, null],
            default => [null, null],
        };

        if ($char === '{' && preg_match('/^\{(\d*)(,?)(\d*)\}/', implode('', array_slice($this->chars, $this->pos, 24)), $m) && ($m[1] !== '' || $m[3] !== '')) {
            $min = (int) $m[1];
            $max = $m[2] === '' ? $min : ($m[3] === '' ? null : (int) $m[3]);
            $this->pos += mb_strlen($m[0]) - 1;
        } elseif ($min === null) {
            return $atom;
        }

        $this->pos++;
        if (in_array($this->peek(), ['?', '+'], true)) {
            $this->pos++;
        }

        return ['type' => 'repeat', 'atom' => $atom, 'min' => $min, 'max' => $max];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    protected function render(array $node): string
    {
        switch ($node['type']) {
            case 'alt':
                return $this->render($node['branches'][random_int(0, count($node['branches']) - 1)]);
            case 'seq':
                return implode('', array_map(fn (array $item) => $this->render($item), $node['items']));
            case 'group':
                $value = $this->render($node['body']);
                if ($node['index'] !== null) {
                    $this->captures[$node['index']] = $value;
                }

                return $value;
            case 'set':
                $char = $node['chars'][random_int(0, count($node['chars']) - 1)];

                return $this->caseless && random_int(0, 3) === 0 ? mb_strtoupper($char) : $char;
            case 'lit':
                return $node['value'];
            case 'backref':
                return $this->captures[$node['index']] ?? '';
            case 'repeat':
                $max = $node['max'] ?? $node['min'] + $this->spread;
                $count = random_int($node['min'], max($node['min'], min($max, $node['min'] + max(1, $this->spread))));
                $value = '';
                for ($i = 0; $i < $count; $i++) {
                    $value .= $this->render($node['atom']);
                }

                return $value;
        }

        return '';
    }

    protected function peek(): ?string
    {
        return $this->chars[$this->pos] ?? null;
    }

    /**
     * @return array<int, string>
     */
    protected function split(string $chars): array
    {
        return preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * @return array<int, string>
     */
    protected function range(string $from, string $to): array
    {
        if ($from === '' || $to === '') {
            return [$from, $to];
        }

        $start = mb_ord($from);
        $end = mb_ord($to);
        if ($end < $start) {
            return [$from, $to];
        }

        $chars = [];
        for ($code = $start; $code <= $end && count($chars) < 512; $code++) {
            $chars[] = (string) mb_chr($code);
        }

        return $chars;
    }
}
