<?php

declare(strict_types=1);

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('infra')]
final class ProductionRedisStackTest extends TestCase
{
    public function test_stack_defines_healthy_redis_without_host_ports(): void
    {
        $stack = $this->readRepoFile('compose.stack.yaml');

        $this->assertMatchesRegularExpression('/^\s+redis:\s*$/m', $stack);
        $this->assertStringContainsString('image: redis:7-alpine', $stack);
        $this->assertStringContainsString('redis_data:/data', $stack);
        $this->assertStringContainsString('redis-cli', $stack);
        $this->assertStringContainsString('--appendonly', $stack);
        $this->assertStringNotContainsString('6379:6379', $stack);
    }

    public function test_app_layer_waits_for_redis_health(): void
    {
        $stack = $this->readRepoFile('compose.stack.yaml');

        foreach (['app', 'worker', 'scheduler', 'reverb', 'pulse'] as $service) {
            $this->assertMatchesRegularExpression(
                '/^\s+'.$service.':[\s\S]*?redis:\s*\n\s+condition:\s+service_healthy/m',
                $stack,
                "Expected {$service} to depend on healthy redis.",
            );
        }
    }

    public function test_prod_and_staging_name_redis_volumes(): void
    {
        $prod = $this->readRepoFile('compose.prod.yaml');
        $staging = $this->readRepoFile('compose.staging.yaml');

        $this->assertStringContainsString('name: nerdik_redis_data', $prod);
        $this->assertStringContainsString('name: nerdik_staging_redis_data', $staging);
    }

    public function test_production_image_installs_phpredis(): void
    {
        $dockerfile = $this->readRepoFile('docker/production/Dockerfile');

        $this->assertStringContainsString('pecl install redis', $dockerfile);
        $this->assertStringContainsString('docker-php-ext-enable redis', $dockerfile);
    }

    public function test_env_templates_point_at_compose_redis_but_keep_database_drivers(): void
    {
        foreach (['.env.production.example', '.env.staging.example', '.env.example'] as $path) {
            $env = $this->readRepoFile($path);

            $this->assertMatchesRegularExpression('/^REDIS_HOST=redis$/m', $env, $path);
            $this->assertMatchesRegularExpression('/^CACHE_STORE=database$/m', $env, $path);
            $this->assertMatchesRegularExpression('/^SESSION_DRIVER=database$/m', $env, $path);
            $this->assertMatchesRegularExpression('/^QUEUE_CONNECTION=database$/m', $env, $path);
        }
    }

    private function readRepoFile(string $relativePath): string
    {
        $contents = file_get_contents(dirname(__DIR__, 3).'/'.$relativePath);

        $this->assertIsString($contents);

        return $contents;
    }
}
