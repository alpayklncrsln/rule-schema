<?php

// config for Alpayklncrsln/RuleSchema
return [

    /*
    |--------------------------------------------------------------------------
    | MCP server
    |--------------------------------------------------------------------------
    |
    | When laravel/mcp is installed, a local MCP server named "rule-schema" is
    | registered so AI assistants can list your schemas, inspect compiled rules,
    | validate payloads and convert classic rules. Start it with:
    |
    |     php artisan mcp:start rule-schema
    |
    | Set 'enabled' to false to skip registering it.
    |
    */

    'mcp' => [
        'enabled' => true,
    ],

];
