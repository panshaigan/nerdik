<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class GenerateVapidKeysCommandTest extends TestCase
{
    public function test_webpush_vapid_prints_keys_when_env_file_is_missing(): void
    {
        $environmentDirectory = storage_path('framework/testing-env-'.uniqid());
        mkdir($environmentDirectory, 0755, true);

        $this->app->useEnvironmentPath($environmentDirectory);

        $exitCode = Artisan::call('webpush:vapid', ['--force' => true]);

        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('VAPID_PUBLIC_KEY=', $output);
        $this->assertStringContainsString('VAPID_PRIVATE_KEY=', $output);
        $this->assertStringContainsString('No writable .env file', $output);
    }

    public function test_webpush_vapid_show_option_still_prints_keys(): void
    {
        $exitCode = Artisan::call('webpush:vapid', ['--show' => true]);

        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('VAPID_PUBLIC_KEY=', $output);
        $this->assertStringContainsString('VAPID_PRIVATE_KEY=', $output);
    }
}
