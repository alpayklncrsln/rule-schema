<?php

use Alpayklncrsln\RuleSchema\Enums\FileMime;
use Alpayklncrsln\RuleSchema\R;
use Illuminate\Http\UploadedFile;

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

test('dimension helpers use laravel syntax and really check image size', function () {
    $exact = R::file('photo')->dimensionsImageWidthHeight(80, 60);
    $minimum = R::file('photo')->dimensionsImageMinWidthMinHeight(50, 50);

    expect($exact->getRule()['photo'])->toContain('dimensions:width=80,height=60')
        ->and($minimum->getRule()['photo'])->toContain('dimensions:min_width=50,min_height=50');

    $ok = UploadedFile::fake()->image('a.png', 80, 60);
    $small = UploadedFile::fake()->image('b.png', 40, 40);

    expect($exact->passes($ok))->toBeTrue()
        ->and($exact->fails($small))->toBeTrue()
        ->and($minimum->passes($ok))->toBeTrue()
        ->and($minimum->fails($small))->toBeTrue();
});
