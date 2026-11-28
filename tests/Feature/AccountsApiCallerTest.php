<?php

namespace Tests\Feature;

use Tests\TestCase;

class AccountsApiCallerTest extends TestCase
{
    public function test_catalog_stays_open_when_the_secret_is_unset_outside_production(): void
    {
        config(['api.caller_secret' => '']);

        $this->getJson('/api/games/featured')->assertOk();
    }

    public function test_catalog_rejects_a_missing_or_wrong_caller_header(): void
    {
        config(['api.caller_secret' => 'caller-secret-value']);

        $this->getJson('/api/games/featured')->assertForbidden();
        $this->getJson('/api/games/featured', ['X-Accounts-Caller' => 'wrong'])->assertForbidden();
    }

    public function test_catalog_accepts_the_shared_caller_header(): void
    {
        config(['api.caller_secret' => 'caller-secret-value']);

        $this->getJson('/api/games/featured', ['X-Accounts-Caller' => 'caller-secret-value'])->assertOk();
    }

    public function test_production_rejects_api_calls_when_the_secret_is_empty(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['api.caller_secret' => '']);

        $this->getJson('/api/games/featured')->assertForbidden();
    }
}
