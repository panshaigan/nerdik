<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublishedVendorOverridesTest extends TestCase
{
    public function test_custom_postgres_image_context_exists(): void
    {
        $this->assertFileExists(base_path('docker/pgsql/Dockerfile'));
        $this->assertFileExists(base_path('docker/pgsql/init-polish-fts.sql'));
    }

    public function test_theme_aware_livewire_pagination_views_exist(): void
    {
        $this->assertFileExists(resource_path('views/vendor/livewire/tailwind.blade.php'));
        $this->assertFileExists(resource_path('views/vendor/livewire/simple-tailwind.blade.php'));
    }

    public function test_pulse_dashboard_override_exists(): void
    {
        $this->assertFileExists(resource_path('views/vendor/pulse/dashboard.blade.php'));
    }
}
