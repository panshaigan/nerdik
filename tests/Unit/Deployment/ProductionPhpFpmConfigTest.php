<?php

declare(strict_types=1);

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('infra')]
final class ProductionPhpFpmConfigTest extends TestCase
{
    public function test_pool_is_sized_for_shared_8gb_vps(): void
    {
        $configuration = $this->poolConfiguration();

        $this->assertMatchesRegularExpression('/^\[www\]/m', $configuration);
        $this->assertMatchesRegularExpression('/^pm\s*=\s*dynamic$/m', $configuration);
        $this->assertMatchesRegularExpression('/^pm\.max_children\s*=\s*20$/m', $configuration);
        $this->assertMatchesRegularExpression('/^pm\.start_servers\s*=\s*4$/m', $configuration);
        $this->assertMatchesRegularExpression('/^pm\.min_spare_servers\s*=\s*2$/m', $configuration);
        $this->assertMatchesRegularExpression('/^pm\.max_spare_servers\s*=\s*8$/m', $configuration);
        $this->assertMatchesRegularExpression('/^pm\.max_requests\s*=\s*500$/m', $configuration);
        $this->assertMatchesRegularExpression('/^request_terminate_timeout\s*=\s*120s$/m', $configuration);
    }

    public function test_pool_override_does_not_redefine_listen(): void
    {
        $configuration = $this->poolConfiguration();

        $this->assertDoesNotMatchRegularExpression('/^\s*listen\s*=/m', $configuration);
    }

    public function test_dockerfile_installs_pool_override_after_php_conf_d(): void
    {
        $dockerfile = file_get_contents(dirname(__DIR__, 3).'/docker/production/Dockerfile');

        $this->assertIsString($dockerfile);
        $this->assertStringContainsString(
            'COPY docker/production/php-fpm/zz-nerdik.conf /usr/local/etc/php-fpm.d/zz-nerdik.conf',
            $dockerfile,
        );
    }

    private function poolConfiguration(): string
    {
        $configuration = file_get_contents(
            dirname(__DIR__, 3).'/docker/production/php-fpm/zz-nerdik.conf',
        );

        $this->assertIsString($configuration);

        return $configuration;
    }
}
