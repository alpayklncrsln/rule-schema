<?php

namespace Alpayklncrsln\RuleSchema;

use Alpayklncrsln\RuleSchema\Commands\AuthAllCommand;
use Alpayklncrsln\RuleSchema\Commands\AuthCommand;
use Alpayklncrsln\RuleSchema\Commands\AuthLoginCommand;
use Alpayklncrsln\RuleSchema\Commands\AuthRegisterCommand;
use Alpayklncrsln\RuleSchema\Commands\AuthResetPasswordCommand;
use Alpayklncrsln\RuleSchema\Commands\AuthUpdatePasswordCommand;
use Alpayklncrsln\RuleSchema\Commands\ConvertRulesCommand;
use Alpayklncrsln\RuleSchema\Commands\ExportSchemaCommand;
use Alpayklncrsln\RuleSchema\Commands\FakeDataCommand;
use Alpayklncrsln\RuleSchema\Commands\RuleSchemaCommand;
use Alpayklncrsln\RuleSchema\Commands\ShowRulesCommand;
use Alpayklncrsln\RuleSchema\Commands\TypeScriptCommand;
use Alpayklncrsln\RuleSchema\Mcp\RuleSchemaServer;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Registrar;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class RuleSchemaServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('rule-schema')
            ->hasConfigFile()
            ->hasTranslations()
            ->hasCommands([
                RuleSchemaCommand::class,
                AuthCommand::class,
                AuthAllCommand::class,
                AuthRegisterCommand::class,
                AuthLoginCommand::class,
                AuthUpdatePasswordCommand::class,
                AuthResetPasswordCommand::class,
                ShowRulesCommand::class,
                ConvertRulesCommand::class,
                ExportSchemaCommand::class,
                TypeScriptCommand::class,
                FakeDataCommand::class,
            ]);
    }

    public function packageBooted(): void
    {
        if (class_exists(Registrar::class) && $this->app->bound(Registrar::class)
            && config('rule-schema.mcp.enabled', true)) {
            Mcp::local('rule-schema', RuleSchemaServer::class);
        }
    }
}
