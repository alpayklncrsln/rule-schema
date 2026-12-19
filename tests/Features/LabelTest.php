<?php

use Alpayklncrsln\RuleSchema\R;
use Alpayklncrsln\RuleSchema\RuleSchema;
use Alpayklncrsln\RuleSchema\RuleSchemaRequest;
use Alpayklncrsln\RuleSchema\Traits\InteractsWithRuleSchema;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

test('label() is used in validation messages of a schema', function () {
    $schema = RuleSchema::create(
        R::string('product_name')->required()->label('Ürün adı'),
        R::numeric('qty')->required(),
    );

    expect($schema->getAttributes())->toBe(['product_name' => 'Ürün adı']);

    try {
        $schema->validate([]);
        $this->fail('Validation should fail.');
    } catch (ValidationException $e) {
        expect($e->errors()['product_name'][0])->toBe('The Ürün adı field is required.')
            ->and($e->errors()['qty'][0])->toBe('The qty field is required.');
    }
});

test('labels of children() and each() get the full path', function () {
    $schema = RuleSchema::create(
        R::array('address')->children([
            R::string('city')->required()->label('Şehir'),
        ]),
        R::array('items')->each(
            R::array()->children([R::numeric('qty')->required()->label('Adet')])
        ),
        R::array('tags')->each(R::string()->max(3)->label('Etiket')),
    );

    expect($schema->getAttributes())->toBe([
        'address.city' => 'Şehir',
        'items.*.qty' => 'Adet',
        'tags.*' => 'Etiket',
    ]);

    try {
        $schema->validate(['address' => [], 'items' => [[]], 'tags' => ['toolong']]);
        $this->fail('Validation should fail.');
    } catch (ValidationException $e) {
        expect($e->errors()['address.city'][0])->toBe('The Şehir field is required.')
            ->and($e->errors()['items.0.qty'][0])->toBe('The Adet field is required.')
            ->and($e->errors()['tags.0'][0])->toBe('The Etiket field must not be greater than 3 characters.');
    }
});

test('labels() sets or overrides labels on the schema', function () {
    $schema = RuleSchema::create(R::string('email')->required()->label('Mail'))
        ->labels(['email' => 'E-posta', 'name' => 'Ad']);

    expect($schema->getAttributes())->toBe(['email' => 'E-posta', 'name' => 'Ad']);
});

test('a single builder uses its label in validate() and passes()', function () {
    $builder = R::string('city')->required()->label('Şehir');

    expect($builder->passes(''))->toBeFalse();

    try {
        $builder->validate('');
        $this->fail('Validation should fail.');
    } catch (ValidationException $e) {
        expect($e->errors()['city'][0])->toBe('The Şehir field is required.');
    }
});

test('a RuleSchemaRequest exposes labels through attributes()', function () {
    $request = new class extends RuleSchemaRequest
    {
        public function ruleSchema(): RuleSchema
        {
            return RuleSchema::create(R::string('title')->required()->label('Başlık'));
        }
    };

    expect($request->attributes())->toBe(['title' => 'Başlık']);

    Route::post('/label-test', fn (LabelTestRequest $r) => 'ok');
    $this->postJson('/label-test', [])->assertJsonValidationErrors(['title' => 'The Başlık field is required.']);
});

test('labels survive the schema cache', function () {
    $builder = unserialize(serialize(R::string('city')->label('Şehir')));

    expect($builder->getAttributes())->toBe(['city' => 'Şehir']);
});

class LabelTestRequest extends RuleSchemaRequest
{
    public function ruleSchema(): RuleSchema
    {
        return RuleSchema::create(R::string('title')->required()->label('Başlık'));
    }
}

test('Livewire components get labels through validationAttributes()', function () {
    $component = new class
    {
        use InteractsWithRuleSchema;

        public function ruleSchema(): RuleSchema
        {
            return RuleSchema::create(R::string('form.title')->required()->label('Başlık'));
        }
    };

    expect($component->validationAttributes())->toBe(['form.title' => 'Başlık']);
});
