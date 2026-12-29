<?php

namespace Alpayklncrsln\RuleSchema\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class AuthAllCommand extends Command
{
    protected $signature = 'rule-schema:auth:all {--force : Overwrite the four generated Auth requests; other files in the folder are kept}';

    protected $description = 'RuleSchema Auth All request creation';

    public function handle(): int
    {
        if ($this->option('force')) {
            foreach (['Login', 'Register', 'ResetPassword', 'UpdatePassword'] as $type) {
                File::delete(base_path("app/Http/Requests/Auth/{$type}Request.php"));
            }
        }

        $this->call('rule-schema:auth:login');
        $this->call('rule-schema:auth:register');
        $this->call('rule-schema:auth:reset-password');
        $this->call('rule-schema:auth:update-password');
        $this->info('All requests created successfully.');

        return self::SUCCESS;
    }
}
