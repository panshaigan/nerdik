<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class PageHeaderComponentTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_header_renders_title(): void
    {
        $html = Blade::render('<x-page-header title="Szept w Ciemności" />');

        $this->assertStringContainsString('<h1', $html);
        $this->assertStringContainsString('Szept w Ciemności', $html);
    }

    public function test_page_header_renders_user_badge_when_user_is_provided(): void
    {
        $user = User::factory()->create();

        $html = Blade::render('<x-page-header title="Test" :user="$user" />', [
            'user' => $user,
        ]);

        $this->assertStringContainsString($user->nickname, $html);
        $this->assertStringContainsString('data-ui="activity-show-host"', $html);
    }

    public function test_page_header_renders_back_button_when_back_url_is_set(): void
    {
        $html = Blade::render('<x-page-header title="Test" back-url="/events" />');

        $this->assertStringContainsString('data-ui="page-header-back"', $html);
        $this->assertStringContainsString('href="/events"', $html);
    }

    public function test_page_header_renders_subtitle_slot_inside_wrapper(): void
    {
        $html = Blade::render('
            <x-page-header title="Test">
                <x-slot:subtitle>TTRPG 3H</x-slot:subtitle>
            </x-page-header>
        ');

        $this->assertStringContainsString('TTRPG 3H', $html);
    }

    public function test_page_header_renders_subtitle_before_user_badge(): void
    {
        $user = User::factory()->create(['nickname' => 'HeaderBadgeNick']);

        $html = Blade::render('
            <x-page-header title="Test" :user="$user">
                <x-slot:subtitle>Under the title</x-slot:subtitle>
            </x-page-header>
        ', [
            'user' => $user,
        ]);

        $subtitlePos = strpos($html, 'Under the title');
        $badgePos = strpos($html, 'HeaderBadgeNick');

        $this->assertNotFalse($subtitlePos);
        $this->assertNotFalse($badgePos);
        $this->assertLessThan($badgePos, $subtitlePos);
    }

    public function test_page_header_renders_info_slot(): void
    {
        $html = Blade::render('
            <x-page-header title="Test">
                <x-slot:info>Header info tiles</x-slot:info>
            </x-page-header>
        ');

        $this->assertStringContainsString('data-ui="page-header-info"', $html);
        $this->assertStringContainsString('Header info tiles', $html);
    }

    public function test_page_header_omits_info_when_info_slot_is_missing(): void
    {
        $html = Blade::render('<x-page-header title="Test" />');

        $this->assertStringNotContainsString('data-ui="page-header-info"', $html);
    }

    public function test_page_header_can_omit_title_when_sticky_title_is_used(): void
    {
        $html = Blade::render('<x-page-header><x-slot:subtitle>Only meta</x-slot:subtitle></x-page-header>');

        $this->assertStringNotContainsString('<h1', $html);
        $this->assertStringContainsString('Only meta', $html);
    }

    public function test_page_header_renders_act_slot_in_aside(): void
    {
        $html = Blade::render('
            <x-page-header title="Test">
                <x-slot:act>Act controls</x-slot:act>
            </x-page-header>
        ');

        $this->assertStringContainsString('data-ui="page-header-act"', $html);
        $this->assertStringContainsString('Act controls', $html);
        $this->assertStringContainsString('data-ui="page-header-aside"', $html);
    }

    public function test_page_header_uses_three_columns_when_info_and_aside_are_present(): void
    {
        $html = Blade::render('
            <x-page-header title="Test">
                <x-slot:info>Middle chips</x-slot:info>
                <x-slot:act>Act controls</x-slot:act>
            </x-page-header>
        ');

        $this->assertStringContainsString('md:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto]', $html);
        $infoPos = strpos($html, 'data-ui="page-header-info"');
        $asidePos = strpos($html, 'data-ui="page-header-aside"');
        $this->assertNotFalse($infoPos);
        $this->assertNotFalse($asidePos);
        $this->assertLessThan($asidePos, $infoPos);
    }

    public function test_page_header_keeps_info_in_primary_column_without_aside(): void
    {
        $html = Blade::render('
            <x-page-header title="Test">
                <x-slot:info>Only info</x-slot:info>
            </x-page-header>
        ');

        $this->assertStringNotContainsString('md:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto]', $html);
        $this->assertStringContainsString('data-ui="page-header-info"', $html);
        $this->assertStringContainsString('Only info', $html);
    }

    public function test_page_header_heading_slot_wraps_summary_shell(): void
    {
        $html = Blade::render('
            <x-page-header class="ui-content-card ui-show-summary-card">
                <x-slot:heading><div data-ui="sticky-heading">Sticky</div></x-slot:heading>
                <x-slot:subtitle>Body meta</x-slot:subtitle>
            </x-page-header>
        ');

        $this->assertStringContainsString('ui-show-summary-shell', $html);
        $this->assertStringContainsString('ui-show-summary-body', $html);
        $this->assertStringContainsString('data-ui="sticky-heading"', $html);
        $this->assertStringContainsString('Body meta', $html);
    }
}
