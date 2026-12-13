<?php

namespace Tests\Feature;

use Tests\TestCase;

class BrowseMapsInitBootTest extends TestCase
{
    public function test_browse_map_boot_does_not_call_catch_on_sync_init_return(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps-init.js'));

        $this->assertStringNotContainsString(
            'initBrowseEventsMap().catch',
            $source,
            'initBrowseEventsMap() is synchronous; .catch on its return value throws TypeError in the browser.',
        );

        $this->assertMatchesRegularExpression(
            '/import\(\s*[\'"]\.\/maps\/browse-events-map\.js[\'"]\s*\)\s*\.then\s*\(/',
            $source,
        );

        $this->assertMatchesRegularExpression(
            '/import\(\s*[\'"]\.\/maps\/browse-events-map\.js[\'"]\s*\)[\s\S]*?\.catch\s*\(/',
            $source,
            'Import failures should still be handled on the dynamic import promise.',
        );
    }

    public function test_init_browse_events_map_is_synchronous(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps/browse-events-map.js'));

        $this->assertMatchesRegularExpression(
            '/export\s+function\s+initBrowseEventsMap\s*\(/',
            $source,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/export\s+async\s+function\s+initBrowseEventsMap\s*\(/',
            $source,
        );
    }

    public function test_browse_map_init_always_kicks_without_waiting_for_visible_event(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps/browse-events-map.js'));

        $this->assertStringContainsString(
            'function kickStartBrowseEventsMap()',
            $source,
            'Browse map must expose a reusable kick that re-queries the live DOM root.',
        );

        $this->assertMatchesRegularExpression(
            '/export\s+function\s+initBrowseEventsMap\s*\([\s\S]*?kickStartBrowseEventsMap\(\)/',
            $source,
            'initBrowseEventsMap must start the long rAF kick itself; visible events often fire before the lazy chunk loads.',
        );

        $this->assertStringContainsString(
            "document.querySelector('[data-browse-events-map]')",
            $source,
        );

        $this->assertDoesNotMatchRegularExpression(
            '/addEventListener\(\s*[\'"]browse-events-map:visible[\'"]\s*,\s*kickStart\s*\)/',
            $source,
            'Do not bind a per-root kickStart closure that can capture a detached map node.',
        );
    }

    public function test_browse_map_morph_hook_boots_uninitialized_roots(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps/browse-events-map.js'));

        $this->assertMatchesRegularExpression(
            '/leafletBrowseMapInit\s*!==\s*[\'"]1[\'"][\s\S]*?kickStartBrowseEventsMap\(\)/',
            $source,
            'After Map Filter morph, an uninitialized root must kick-start without waiting for a missed visible event.',
        );
    }

    public function test_map_load_guards_are_released_when_init_does_not_stick(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps-init.js'));

        $this->assertStringContainsString('function releaseLoadGuardIfNotReady', $source);
        $this->assertStringContainsString("releaseLoadGuardIfNotReady(root, 'epLoadStarted', 'epInitialized')", $source);
        $this->assertStringContainsString(
            "releaseLoadGuardIfNotReady(root, 'plmLoadStarted', 'plmInitialized', 'plmPending')",
            $source,
        );
        $this->assertStringContainsString(
            "releaseLoadGuardIfNotReady(root, 'pamLoadStarted', 'pamInitialized', 'pamPending')",
            $source,
        );
        $this->assertStringContainsString(
            "releaseLoadGuardIfNotReady(root, 'eventShowMapLoadStarted', 'eventShowMapInit')",
            $source,
        );
    }

    public function test_play_area_map_defers_mount_until_container_is_measurable(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps/play-area-map.js'));

        $this->assertStringContainsString("from './map-mount.js'", $source);
        $this->assertStringContainsString('whenContainerReady(mapEl', $source);
        $this->assertStringContainsString("root.dataset.pamPending = '1'", $source);
        $this->assertStringContainsString('attachMapVisibilityInvalidation(map, mapEl, root)', $source);
    }

    public function test_place_location_map_defers_mount_until_container_is_measurable(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps/place-location-map.js'));

        $this->assertStringContainsString("from './map-mount.js'", $source);
        $this->assertStringContainsString('whenContainerReady(mapEl', $source);
        $this->assertStringContainsString("root.dataset.plmPending = '1'", $source);
        $this->assertStringContainsString('attachMapVisibilityInvalidation(map, mapEl, root)', $source);
    }

    public function test_event_show_map_does_not_set_init_flag_before_children_exist(): void
    {
        $source = (string) file_get_contents(resource_path('js/maps/event-show-map.js'));

        $this->assertMatchesRegularExpression(
            '/if\s*\(\s*!cfgEl\s*\|\|\s*!mapEl\s*\)\s*\{\s*return;\s*\}/',
            $source,
        );

        // Init flag must be assigned only after the early return for missing children.
        $earlyReturnPos = strpos($source, 'if (!cfgEl || !mapEl)');
        $initFlagPos = strpos($source, "root.dataset.eventShowMapInit = '1'");

        $this->assertNotFalse($earlyReturnPos);
        $this->assertNotFalse($initFlagPos);
        $this->assertGreaterThan(
            $earlyReturnPos,
            $initFlagPos,
            'Setting eventShowMapInit before validating children permanently blocks retries.',
        );
    }
}
