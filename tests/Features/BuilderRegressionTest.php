<?php

use Alpayklncrsln\RuleSchema\Enums\FileMime;
use Alpayklncrsln\RuleSchema\R;

test('string builder email joins flags with commas', function () {
    expect(R::string('f')->email(true, true)->getRule()['f'])->toContain('email:rfc,dns')
        ->and(R::string('f')->email(extra: 'filter')->getRule()['f'])->toContain('email:filter');
});

test('string builder doesnt start/end with uses laravel rule names', function () {
    $rule = R::string('f')->doesntStartWith(['a'], 'S')->doesntEndWith(['b'], 'E');

    expect($rule->getRule()['f'])->toContain('doesnt_start_with:a', 'doesnt_end_with:b')
        ->and($rule->getMessage())->toBe(['f.doesnt_start_with' => 'S', 'f.doesnt_end_with' => 'E']);
});

test('date builder dateTime produces the date rule', function () {
    expect(R::date('f')->dateTime()->getRule()['f'])->toContain('date')->not->toContain('datetime');
});

test('file builder image accepts a message', function () {
    expect(R::file('f')->image(message: 'MSG')->getMessage())->toBe(['f.image' => 'MSG']);
});

test('file builder mimeAndMimetypes keeps every mime and registers messages', function () {
    $rule = R::file('f')->mimeAndMimetypes('MSG', FileMime::PNG, FileMime::JPG);

    expect($rule->getRule()['f'])->toContain('mimes:png,jpg')
        ->and($rule->getMessage())->toBe(['f.mimes' => 'MSG', 'f.mimetypes' => 'MSG']);
});

test('camelCase message keys are stored in snake_case on builders', function () {
    expect(R::string('f')->notRegex('/a/', 'MSG')->getMessage())->toBe(['f.not_regex' => 'MSG']);
});
