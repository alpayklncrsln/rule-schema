<?php

use App\Http\Requests\GadgetRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('gadgets', function (Blueprint $t) {
        $t->id();
        $t->string('name', 120);
        $t->text('description')->nullable();
        $t->integer('stock');
        $t->decimal('price', 8, 2);
        $t->boolean('active');
        $t->date('released_at')->nullable();
        $t->string('email');
        $t->timestamps();
    });

    if (! class_exists('App\Models\Gadget')) {
        eval('namespace App\Models; class Gadget extends \Illuminate\Database\Eloquent\Model {}');
    }

    File::delete(app_path('Http/Requests/GadgetRequest.php'));
    File::delete(app_path('Http/Requests/PlainRequest.php'));
});

afterEach(function () {
    File::delete(app_path('Http/Requests/GadgetRequest.php'));
    File::delete(app_path('Http/Requests/PlainRequest.php'));
});

test('make:rule-schema --m generates rules from the model table', function () {
    $this->artisan('make:rule-schema', ['name' => 'Gadget', '--m' => true])->assertSuccessful();

    $code = File::get(app_path('Http/Requests/GadgetRequest.php'));

    expect($code)
        ->toContain('class GadgetRequest extends RuleSchemaRequest')
        ->toContain("Rule::make('name')->required()->string()")
        ->toContain("Rule::make('description')->nullable()->string()")
        ->toContain("Rule::make('stock')->required()->integer()")
        ->toContain("Rule::make('price')->required()->numeric()")
        ->toContain("Rule::make('active')->required()->boolean()")
        ->toContain("Rule::make('released_at')->nullable()->date()")
        ->toContain("Rule::make('email')->required()->string()->email()")
        ->not->toContain("'id'")
        ->not->toContain('created_at');

    // the generated class must be valid PHP that returns working rules
    require_once app_path('Http/Requests/GadgetRequest.php');
    $rules = (new GadgetRequest)->rules();
    expect($rules['price'])->toBe(['required', 'numeric'])
        ->and($rules['active'])->toBe(['required', 'boolean']);
});

test('make:rule-schema without --m creates an empty request', function () {
    $this->artisan('make:rule-schema', ['name' => 'PlainRequest'])->assertSuccessful();

    expect(File::get(app_path('Http/Requests/PlainRequest.php')))->toContain('class PlainRequest extends RuleSchemaRequest');
});

test('make:rule-schema --m fails for an unknown model', function () {
    $this->artisan('make:rule-schema', ['name' => 'Nope', '--m' => true])->assertFailed();
});
