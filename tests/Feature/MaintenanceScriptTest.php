<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\TestCase;

#[Group('infra')]
class MaintenanceScriptTest extends TestCase
{
    public function test_maintenance_script_exists_and_is_executable(): void
    {
        $path = base_path('scripts/maintenance.sh');

        $this->assertFileExists($path);
        $this->assertTrue(is_executable($path));
    }

    public function test_maintenance_script_on_off_status_round_trip(): void
    {
        $stateDir = sys_get_temp_dir().'/nerdik-maintenance-test-'.uniqid('', true);
        mkdir($stateDir, 0755, true);

        try {
            $env = array_merge($_ENV, ['NERDIK_MAINTENANCE_STATE_DIR' => $stateDir]);

            $statusOff = new Process(
                [base_path('scripts/maintenance.sh'), 'status'],
                base_path(),
                $env,
            );
            $statusOff->run();
            $this->assertTrue($statusOff->isSuccessful());
            $this->assertSame("OFF\n", $statusOff->getOutput());

            $on = new Process(
                [base_path('scripts/maintenance.sh'), 'on'],
                base_path(),
                $env,
            );
            $on->run();
            $this->assertTrue($on->isSuccessful(), $on->getErrorOutput().$on->getOutput());
            $this->assertFileExists($stateDir.'/maintenance');

            $statusOn = new Process(
                [base_path('scripts/maintenance.sh'), 'status'],
                base_path(),
                $env,
            );
            $statusOn->run();
            $this->assertTrue($statusOn->isSuccessful());
            $this->assertSame("ON\n", $statusOn->getOutput());

            $off = new Process(
                [base_path('scripts/maintenance.sh'), 'off'],
                base_path(),
                $env,
            );
            $off->run();
            $this->assertTrue($off->isSuccessful(), $off->getErrorOutput().$off->getOutput());
            $this->assertFileDoesNotExist($stateDir.'/maintenance');
        } finally {
            if (is_dir($stateDir)) {
                $files = glob($stateDir.'/*') ?: [];
                foreach ($files as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
                rmdir($stateDir);
            }
        }
    }

    public function test_caddy_entrypoint_includes_production_maintenance_matcher(): void
    {
        $caddyfilePath = sys_get_temp_dir().'/nerdik-caddyfile-test-'.uniqid('', true);

        $process = new Process(
            [
                'sh',
                '-c',
                'sed "s|/etc/caddy/Caddyfile|'.$caddyfilePath.'|" docker/caddy/entrypoint.sh | sed "s/^exec caddy.*/:/" | sh',
            ],
            base_path(),
            [
                'APP_DOMAIN' => 'example.test',
                'STAGING_DOMAIN' => 'staging.example.test',
                'ACME_EMAIL' => 'ops@example.test',
            ],
        );

        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertFileExists($caddyfilePath);

        $caddyfile = file_get_contents($caddyfilePath);

        $this->assertIsString($caddyfile);
        $this->assertStringContainsString('@maintenance file /etc/caddy/state/maintenance', $caddyfile);
        $this->assertStringContainsString('root /', $caddyfile);
        $this->assertStringContainsString('error 503', $caddyfile);
        $this->assertStringContainsString('lb_try_duration 3s', $caddyfile);
        $this->assertStringContainsString('lb_try_interval 250ms', $caddyfile);
        $this->assertStringContainsString('dial_timeout 1s', $caddyfile);
        $this->assertStringNotContainsString('header Refresh', $caddyfile);
        $this->assertStringContainsString('status 503', $caddyfile);
        $this->assertStringContainsString('root * /etc/caddy/maintenance', $caddyfile);
        $this->assertStringContainsString('handle_errors {', $caddyfile);
        $this->assertStringContainsString('www.example.test {', $caddyfile);
        $this->assertStringContainsString('redir https://example.test{uri} permanent', $caddyfile);

        unlink($caddyfilePath);
    }

    public function test_maintenance_page_exists(): void
    {
        $path = base_path('docker/caddy/maintenance/index.html');

        $this->assertFileExists($path);

        $html = file_get_contents($path);

        $this->assertIsString($html);
        $this->assertStringContainsString('We\'ll be right back', $html);
        $this->assertStringContainsString('updating Nerdik', $html);
        $this->assertStringNotContainsString('http-equiv="refresh"', $html);
        $this->assertStringContainsString("checkUrl = '/up'", $html);
        $this->assertStringContainsString('topWindow.location.reload()', $html);
        $this->assertStringContainsString('viewBox="0 0 1271 1180"', $html);
        $this->assertStringContainsString('fill="#021A2A"', $html);
        $this->assertStringNotContainsString('viewBox="271 153 827 809"', $html);
    }

    public function test_deploy_script_enables_maintenance_before_pull_and_disables_after(): void
    {
        $script = file_get_contents(base_path('scripts/deploy.sh'));

        $this->assertIsString($script);

        $onPos = strpos($script, 'scripts/maintenance.sh" on');
        $stopConsumersPos = strpos($script, 'stop "${DB_CONSUMERS[@]}"');
        $pullPos = strpos($script, 'pull --ignore-buildable');
        $pgsqlReadyPos = strpos($script, '# Keep running Postgres/Redis containers');
        $migratePos = strpos($script, 'migrate --force');
        $startConsumersPos = strpos($script, 'up -d "${DB_CONSUMERS[@]}"');
        $offPos = strpos($script, 'scripts/maintenance.sh" off');

        $this->assertNotFalse($onPos);
        $this->assertNotFalse($stopConsumersPos);
        $this->assertNotFalse($pullPos);
        $this->assertNotFalse($pgsqlReadyPos);
        $this->assertNotFalse($migratePos);
        $this->assertNotFalse($startConsumersPos);
        $this->assertNotFalse($offPos);

        $this->assertLessThan($pullPos, $onPos, 'Maintenance must turn on before image pull/build.');
        $this->assertLessThan($pullPos, $stopConsumersPos, 'DB consumers must stop before image pull/build.');
        $this->assertLessThan($pgsqlReadyPos, $stopConsumersPos, 'Consumers must stop before pgsql up.');
        $this->assertLessThan($migratePos, $pgsqlReadyPos, 'Postgres must be up before migrate.');
        $this->assertLessThan($startConsumersPos, $migratePos, 'Migrate must finish before consumers start.');
        $this->assertLessThan($offPos, $startConsumersPos, 'Maintenance must stay on until consumers are back.');
        $this->assertStringContainsString('PULL_ONLY" != "1"', $script);
        $this->assertStringContainsString('DB_CONSUMERS=(worker scheduler reverb pulse)', $script);
        $this->assertStringContainsString('wait_for_pgsql', $script);
        $this->assertStringContainsString('wait_for_redis', $script);
        $this->assertStringContainsString("grep -vxE 'pgsql|redis'", $script);
        $this->assertStringContainsString('pull caddy app redis', $script);
        $this->assertStringContainsString('up -d --no-recreate --wait --wait-timeout', $script);
        $this->assertDoesNotMatchRegularExpression('/\bwait --timeout\b/', $script);
    }
}
