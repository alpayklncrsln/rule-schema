<?php

namespace Alpayklncrsln\RuleSchema\Tests;

use Alpayklncrsln\RuleSchema\RuleSchemaServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Alpayklncrsln\\RuleSchema\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return array_values(array_filter([
            class_exists(McpServiceProvider::class) ? McpServiceProvider::class : null,
            RuleSchemaServiceProvider::class,
        ]));
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');

        /*
        $migration = include __DIR__.'/../database/migrations/create_rule-schema_table.php.stub';
        $migration->up();
        */
    }
}
