<?php

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\Rule;
use Alpayklncrsln\RuleSchema\Rules\Iban;
use Alpayklncrsln\RuleSchema\Rules\TurkishIdentityNumber;
use Alpayklncrsln\RuleSchema\Rules\TurkishTaxNumber;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Illuminate\Validation\ValidationException;

test('turkish identity number checks both checksum digits', function () {
    $rule = R::string('tc')->turkishIdentityNumber();

    expect($rule->passes('10000000146'))->toBeTrue()
        ->and($rule->passes('10000000147'))->toBeFalse()   // wrong 11th digit
        ->and($rule->passes('10000000156'))->toBeFalse()   // wrong 10th digit
        ->and($rule->passes('00000000146'))->toBeFalse()   // starts with 0
        ->and($rule->passes('1000000014'))->toBeFalse()    // 10 digits
        ->and($rule->passes('1000000014a'))->toBeFalse();

    foreach (range(1, 50) as $i) {
        expect($rule->passes(TurkishIdentityNumber::generate()))->toBeTrue();
    }
});

test('turkish tax number checks its checksum digit', function () {
    $rule = R::string('vkn')->turkishTaxNumber();

    foreach (range(1, 50) as $i) {
        $valid = TurkishTaxNumber::generate();
        $wrong = substr($valid, 0, 9).(((int) $valid[9] + 1) % 10);

        expect($rule->passes($valid))->toBeTrue()
            ->and($rule->passes($wrong))->toBeFalse();
    }

    expect($rule->passes('123456789'))->toBeFalse()
        ->and($rule->passes('12345678901'))->toBeFalse();
});

test('iban validates length per country and the mod-97 checksum', function () {
    $any = R::string('iban')->iban();
    $turkish = R::string('iban')->iban('TR');

    expect($any->passes('TR330006100519786457841326'))->toBeTrue()
        ->and($any->passes('TR33 0006 1005 1978 6457 8413 26'))->toBeTrue()
        ->and($any->passes('tr330006100519786457841326'))->toBeTrue()
        ->and($any->passes('DE89370400440532013000'))->toBeTrue()
        ->and($any->passes('GB82WEST12345698765432'))->toBeTrue()
        ->and($any->passes('TR330006100519786457841327'))->toBeFalse()  // checksum
        ->and($any->passes('TR33000610051978645784132'))->toBeFalse()   // length
        ->and($turkish->passes('DE89370400440532013000'))->toBeFalse()   // wrong country
        ->and($turkish->passes('TR330006100519786457841326'))->toBeTrue();

    foreach (['TR', 'DE', 'GB', 'FR', 'NL'] as $country) {
        expect($any->passes(Iban::generate($country)))->toBeTrue();
    }
});

test('turkish phone accepts common formats', function (string $number, bool $any, bool $mobile) {
    expect(R::string('phone')->turkishPhone()->passes($number))->toBe($any)
        ->and(R::string('phone')->turkishPhone(mobileOnly: true)->passes($number))->toBe($mobile);
})->with([
    ['05321234567', true, true],
    ['5321234567', true, true],
    ['+905321234567', true, true],
    ['+90 532 123 45 67', true, true],
    ['0 (532) 123-45-67', true, true],
    ['00905321234567', true, true],
    ['02121234567', true, false],
    ['0850 123 45 67', true, false],
    ['01231234567', false, false],
    ['0532123456', false, false],
    ['+1 532 123 45 67', false, false],
]);

test('turkish license plate accepts the official formats', function (string $plate, bool $valid) {
    expect(R::string('plate')->turkishLicensePlate()->passes($plate))->toBe($valid);
})->with([
    ['34 A 1234', true], ['34A12345', true], ['06 AB 123', true], ['06AB1234', true],
    ['35 ABC 12', true], ['35abc123', true], ['81 Z 1234', true],
    ['00 A 1234', false], ['82 A 1234', false], ['34 ABCD 12', false], ['34 A 123', false], ['34 ABC 1234', false],
]);

test('messages are translated and custom messages win', function () {
    $schema = RuleSchema::create(
        R::string('tc')->turkishIdentityNumber()->label('T.C. kimlik no'),
        R::string('iban')->iban(message: 'IBAN hatalı.'),
    );

    try {
        $schema->validate(['tc' => '123', 'iban' => 'x']);
    } catch (ValidationException $e) {
        expect($e->errors()['tc'][0])->toBe('The T.C. kimlik no field must be a valid Turkish identity number.')
            ->and($e->errors()['iban'][0])->toBe('IBAN hatalı.');
    }

    app()->setLocale('tr');

    try {
        $schema->validate(['tc' => '123', 'iban' => 'TR330006100519786457841326']);
    } catch (ValidationException $e) {
        expect($e->errors()['tc'][0])->toBe('T.C. kimlik no geçerli bir T.C. kimlik numarası olmalıdır.');
    }
});

test('the rules work on the classic Rule builder and are not duplicated', function () {
    $rules = Rule::make('tc')->required()->turkishIdentityNumber()->turkishIdentityNumber()->getRule()['tc'];

    expect($rules)->toHaveCount(2)
        ->and($rules[1])->toBeInstanceOf(TurkishIdentityNumber::class);
});
