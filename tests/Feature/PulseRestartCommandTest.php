<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Laravel\Pulse\Support\CacheStoreResolver;
use Tests\TestCase;

class PulseRestartCommandTest extends TestCase
{
    public function test_pulse_restart_broadcasts_restart_signal_in_cache(): void
    {
        Cache::flush();

        $this->artisan('pulse:restart')
            ->assertSuccessful();

        $store = app(CacheStoreResolver::class)->store();

        $this->assertNotNull($store->get('laravel:pulse:restart'));
    }
}
