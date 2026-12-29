<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->requests = app_path('Http/Requests');
    $this->clean = function () {
        File::deleteDirectory($this->requests.'/GeneratorTest');
        File::deleteDirectory($this->requests.'/Auth');
    };
    ($this->clean)();
});

afterEach(fn () => ($this->clean)());

test('make:rule-schema uses the folder as namespace', function (string $name, string $file, string $namespace) {
    $this->artisan('make:rule-schema', ['name' => $name])->assertSuccessful();

    $path = $this->requests.'/'.$file;
    expect(File::exists($path))->toBeTrue()
        ->and(File::get($path))->toContain("namespace {$namespace};");

    // the class must be found under the name its path promises
    require_once $path;
    $class = $namespace.'\\'.basename($file, '.php');
    expect(class_exists($class, false))->toBeTrue()
        ->and((new $class)->rules())->toBe([]);
})->with([
    'one folder' => ['GeneratorTest/Item', 'GeneratorTest/ItemRequest.php', 'App\Http\Requests\GeneratorTest'],
    'nested folders' => ['GeneratorTest/Shop/Item', 'GeneratorTest/Shop/ItemRequest.php', 'App\Http\Requests\GeneratorTest\Shop'],
    'backslashes' => ['GeneratorTest\Blog\PostRequest', 'GeneratorTest/Blog/PostRequest.php', 'App\Http\Requests\GeneratorTest\Blog'],
]);

test('rule-schema:auth:all --force replaces only the generated requests', function () {
    File::ensureDirectoryExists($this->requests.'/Auth/Social');
    File::put($this->requests.'/Auth/TwoFactorRequest.php', 'mine');
    File::put($this->requests.'/Auth/Social/GoogleRequest.php', 'mine');
    File::put($this->requests.'/Auth/LoginRequest.php', 'old');

    $this->artisan('rule-schema:auth:all', ['--force' => true])->assertSuccessful();

    expect(File::get($this->requests.'/Auth/TwoFactorRequest.php'))->toBe('mine')
        ->and(File::get($this->requests.'/Auth/Social/GoogleRequest.php'))->toBe('mine');

    foreach (['Login', 'Register', 'ResetPassword', 'UpdatePassword'] as $type) {
        expect(File::get($this->requests."/Auth/{$type}Request.php"))
            ->toContain("class {$type}Request extends RuleSchemaRequest");
    }
});

test('rule-schema:auth:all without --force keeps existing requests', function () {
    File::ensureDirectoryExists($this->requests.'/Auth');
    File::put($this->requests.'/Auth/LoginRequest.php', 'old');

    $this->artisan('rule-schema:auth:all')->assertSuccessful();

    expect(File::get($this->requests.'/Auth/LoginRequest.php'))->toBe('old');
});
