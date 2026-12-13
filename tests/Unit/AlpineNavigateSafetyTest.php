<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\ActivityBadges\ActivityBadgeItem;
use App\Domain\ActivityBadges\ActivityBadgeKind;
use App\Enums\BadgeSemantic;
use App\View\Components\Ui\ActivityBadgeGroup;
use Illuminate\Support\Facades\Blade;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;
use Tests\TestCase;

final class AlpineNavigateSafetyTest extends TestCase
{
    public function test_close_modals_on_navigate_uses_wire_get_and_set(): void
    {
        $source = (string) file_get_contents(resource_path('js/close-modals-on-navigate.js'));

        $this->assertStringContainsString('component?.$wire', $source);
        $this->assertStringContainsString('wire.get(property)', $source);
        $this->assertStringContainsString('wire.set(property, false)', $source);
        $this->assertStringNotContainsString('component.get(property)', $source);
        $this->assertStringNotContainsString('component.set(property', $source);
        $this->assertStringContainsString('Alpine.destroyTree', $source);
        $this->assertStringContainsString('removeDuringNavigate', $source);
        $this->assertStringContainsString('modal-alpine-root', $source);
        $this->assertStringContainsString('alpineRoot.remove()', $source);
        $this->assertStringContainsString('_nerdikModalStopStack', $source);
        $this->assertStringContainsString('abortStackListeners', $source);
        $this->assertStringContainsString('closeMaryModalsInDocument(document, { removeDuringNavigate: true })', $source);
        $this->assertStringContainsString("dialog.id === 'ui-image-crop-modal'", $source);
        $this->assertStringContainsString('pinLivewireAlpineRuntime', $source);
        $this->assertStringContainsString('__nerdikLivewireAlpinePinned', $source);
        $this->assertStringContainsString("Object.defineProperty(window, 'Livewire'", $source);
        $this->assertStringContainsString("Object.defineProperty(window, 'Alpine'", $source);
    }

    public function test_modal_uses_data_is_open_for_morph_safe_bindings(): void
    {
        $source = (string) file_get_contents(app_path('View/Components/Modal.php'));

        $this->assertStringContainsString('data-ui="modal-alpine-root"', $source);
        $this->assertStringContainsString('x-ref="dialog"', $source);
        $this->assertStringContainsString('$refs.dialog', $source);
        $this->assertStringContainsString("\$watch('\$data.isOpen'", $source);
        $this->assertStringContainsString('listenStack', $source);
        $this->assertStringContainsString('_nerdikModalStopStack', $source);
        $this->assertStringContainsString('destroy() { $el._nerdikModalStopStack?.(); window.__nerdikOverlayModal?.forgetDialog?.($refs.dialog); }', $source);
        $this->assertStringContainsString('isReordering?.(dialog)', $source);
        $this->assertStringContainsString('recoverDialog(dialog, $nextTick)', $source);
        $this->assertStringContainsString('removeEventListener(stackEvent, onStack)', $source);
        $this->assertStringContainsString('x-bind:class="{\'modal-open !animate-none\': !!$data.isOpen}"', $source);
        $this->assertStringContainsString('x-trap="!!$data.isOpen && $data.stackTick >= 0 && window.__nerdikOverlayModal?.isTopDialog($refs.dialog) !== false"', $source);
        $this->assertStringContainsString('x-bind:inert="!$data.isOpen"', $source);
        $this->assertStringContainsString('syncDialog($data.isOpen)', $source);
        $this->assertStringContainsString('$dispatch(\'nerdik-modal-close\')', $source);
        $this->assertStringContainsString('$dispatch(\'nerdik-modal-open\')', $source);
        $this->assertStringContainsString("addEventListener('cancel'", $source);
        $this->assertStringContainsString('$wire.entangle(@js($attributes->wire(\'model\')->value())).live', $source);
        $this->assertStringNotContainsString('window.Livewire.find', $source);
        $this->assertStringNotContainsString("\$watch('isOpen'", $source);
        $this->assertStringNotContainsString(':class="{\'modal-open !animate-none\': isOpen}"', $source);
        $this->assertStringNotContainsString('x-bind:inert="!isOpen"', $source);
        $this->assertStringNotContainsString("\$dispatch('close')", $source);
        $this->assertStringNotContainsString("\$dispatch('open')", $source);
    }

    public function test_overlay_modal_retries_show_modal_and_tracks_top_dialog(): void
    {
        $source = (string) file_get_contents(resource_path('js/overlay-modal.js'));

        $this->assertStringContainsString('function isTopOverlayDialog', $source);
        $this->assertStringContainsString('dialog.showModal()', $source);
        $this->assertStringContainsString('requestAnimationFrame(retry)', $source);
        $this->assertStringContainsString('nerdik-modal-stack', $source);
        $this->assertStringContainsString('window.__nerdikOverlayModal', $source);
        $this->assertStringContainsString('function listenOverlayModalStack', $source);
        $this->assertStringContainsString('function abortOverlayModalStackListeners', $source);
        $this->assertStringContainsString('listenStack: listenOverlayModalStack', $source);
        $this->assertStringContainsString('abortStackListeners: abortOverlayModalStackListeners', $source);
        $this->assertStringContainsString("window.Livewire.hook('morph.updating'", $source);
        $this->assertStringContainsString("toEl.setAttribute('open'", $source);
        $this->assertStringContainsString('function recoverOverlayDialog', $source);
        $this->assertStringContainsString('function replayTopLayer', $source);
        $this->assertStringContainsString('function scheduleTopLayerRestack', $source);
        $this->assertStringContainsString('function promoteOpenOverlayPopovers', $source);
        $this->assertStringContainsString('function hasOpenOverlayMenuPopover', $source);
        $this->assertStringContainsString("matches(':modal')", $source);
        $this->assertStringContainsString('recoverDialog: recoverOverlayDialog', $source);
        $this->assertStringContainsString('forgetDialog: forgetOverlayDialog', $source);
        $this->assertStringContainsString('isReordering: isReorderingOverlayDialog', $source);
    }

    public function test_tab_guards_selected_expressions(): void
    {
        $html = Blade::render('<x-tab name="events" label="Events" />');

        $this->assertStringContainsString("typeof selected !== 'undefined'", $html);
        $this->assertStringContainsString("typeof selected !== 'undefined' && selected === 'events'", $html);
        $this->assertStringContainsString("typeof tabs === 'undefined'", $html);
        $this->assertStringContainsString('! Array.isArray(tabs)', $html);
    }

    public function test_tabs_with_toolbar_guards_selected_in_tab_buttons(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.tabs-with-toolbar selected="events" label-div-class="flex gap-5 px-1">
                <x-tab name="events" label="Events" icon="o-calendar-days" />
            </x-ui.tabs-with-toolbar>
        BLADE);

        $this->assertStringContainsString("typeof selected !== 'undefined' && selected === tab.name", $html);
    }

    public function test_tabs_with_toolbar_places_tab_buttons_inside_tablist(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.tabs-with-toolbar selected="description" label-div-class="flex gap-5 px-1">
                <x-tab name="description" label="Description" icon="o-document-text" />
            </x-ui.tabs-with-toolbar>
        BLADE);

        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('data-ui="tabs-panels"', $html);
        $this->assertStringContainsString('role="tab"', $html);
        $this->assertStringContainsString(':aria-selected=', $html);
        $this->assertStringContainsString('role="tabpanel"', $html);
        $this->assertStringContainsString('data-tab-panel=', $html);
        $this->assertStringContainsString('syncTabAria()', $html);
        $this->assertStringContainsString('x-effect="typeof syncTabAria === \'function\' && syncTabAria()"', $html);
        $this->assertDoesNotMatchRegularExpression('/role="tablist"[^>]*>\s*<div[^>]*role="tabpanel"/', $html);
    }

    public function test_tabs_with_toolbar_uses_wire_entangle_instead_of_livewire_find(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.tabs-with-toolbar wire:model="tab" label-div-class="flex gap-5 px-1">
                <x-tab name="events" label="Events" icon="o-calendar-days" />
            </x-ui.tabs-with-toolbar>
        BLADE);

        $this->assertStringContainsString('$wire.entangle', $html);
        $this->assertStringContainsString("typeof syncTabAria === 'function' && syncTabAria()", $html);
        $this->assertStringContainsString("typeof tabs === 'undefined' ? [] : tabs", $html);
        $this->assertStringNotContainsString('window.Livewire.find', $html);
    }

    public function test_entangle_directive_compiles_to_wire_magic(): void
    {
        $html = Blade::render("@entangle('tab')");

        $this->assertStringContainsString("\$wire.entangle('tab')", $html);
        $this->assertStringNotContainsString('window.Livewire.find', $html);
    }

    public function test_livewire_script_tag_is_not_deferred(): void
    {
        $assets = app(FrontendAssets::class);
        $assets->hasRenderedScripts = false;

        $html = FrontendAssets::scripts();

        $this->assertStringContainsString('data-navigate-once', $html);
        $this->assertStringNotContainsString('defer="', $html);
    }

    public function test_toast_script_is_outside_persist_and_navigate_once(): void
    {
        $source = (string) file_get_contents(resource_path('views/components/toast.blade.php'));

        $this->assertStringContainsString('<script data-navigate-once>', $source);
        $this->assertStringContainsString('__nerdikToastLivewireHook', $source);
        $this->assertStringContainsString('encodeURIComponent(notificationId)', $source);
        $this->assertStringContainsString('popover="manual"', $source);
        $this->assertStringContainsString('promoteToTopLayer', $source);
        $this->assertStringContainsString('showPopover', $source);
        $this->assertMatchesRegularExpression('/@endpersist\s*<script data-navigate-once>/', $source);

        $html = Blade::render('<x-toast />');

        $this->assertStringContainsString('popover="manual"', $html);
        $this->assertStringContainsString('promoteToTopLayer', $html);
        $this->assertStringNotContainsString('delay for DOM initiation', $html);
    }

    public function test_collapse_associates_heading_with_checkbox(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-collapse>
                <x-slot:heading>Section title</x-slot:heading>
                <x-slot:content>Body</x-slot:content>
            </x-collapse>
        BLADE);

        $this->assertStringContainsString('id="checkbox-', $html);
        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('<label', $html);
        $this->assertStringContainsString('for="checkbox-', $html);
        $this->assertStringContainsString('collapse-title', $html);
        $this->assertStringContainsString('Section title', $html);
    }

    public function test_popover_uses_data_is_open_for_morph_safe_bindings(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-popover>
                <x-slot:trigger><button type="button">Trigger</button></x-slot:trigger>
                <x-slot:content>Tip</x-slot:content>
            </x-popover>
        BLADE);

        $this->assertStringContainsString('isOpen: false', $html);
        $this->assertStringContainsString('x-show="!!$data.isOpen"', $html);
        $this->assertStringNotContainsString('x-show="isOpen"', $html);
        $this->assertStringNotContainsString('x-show="open"', $html);
    }

    public function test_overflow_menu_uses_data_is_open_for_morph_safe_bindings(): void
    {
        $html = Blade::render(
            '<x-ui.overflow-menu icon="o-share" label="Share"><span>item</span></x-ui.overflow-menu>'
        );
        $script = (string) file_get_contents(resource_path('js/ui-overflow-menu.js'));

        $this->assertStringContainsString('uiOverflowMenu(', $html);
        $this->assertStringContainsString('x-bind:aria-expanded="!!$data.isOpen"', $html);
        $this->assertStringContainsString('x-bind:style="$data.menuStyle"', $html);
        $this->assertStringContainsString('popover="manual"', $html);
        $this->assertStringContainsString('data-ui-overflow-menu-panel', $html);
        $this->assertStringContainsString('forceHide', $html);
        $this->assertStringContainsString('onModalClose', $html);
        $this->assertStringContainsString('onPanelActivate', $html);
        $this->assertStringContainsString('nerdik-modal-stack', $html);
        $this->assertStringContainsString('nerdik-modal-close', $html);
        $this->assertStringContainsString('onPointerDownOutside', $html);
        $this->assertStringContainsString('hideOpenOverflowMenuPopovers', $script);
        $this->assertStringContainsString('setTimeout', $script);
        $this->assertStringNotContainsString('x-teleport="body"', $html);
        $this->assertStringNotContainsString(':aria-expanded="isOpen"', $html);
        $this->assertStringNotContainsString(':aria-expanded="open"', $html);
        $this->assertStringNotContainsString('x-bind:style="menuStyle"', $html);
        $this->assertStringNotContainsString("x-bind:class=\"\$data.isOpen ? 'flex' : 'hidden'\"", $html);
    }

    public function test_late_announce_menu_uses_data_is_open_for_morph_safe_bindings(): void
    {
        $html = Blade::render('<x-ui.late-announce-menu />');

        $this->assertStringContainsString('uiOverflowMenu(', $html);
        $this->assertStringContainsString('x-bind:aria-expanded="!!$data.isOpen"', $html);
        $this->assertStringContainsString('x-bind:style="$data.menuStyle"', $html);
        $this->assertStringContainsString('popover="manual"', $html);
        $this->assertStringContainsString('data-ui-overflow-menu-panel', $html);
        $this->assertStringContainsString('forceHide', $html);
        $this->assertStringContainsString('nerdik-modal-close', $html);
        $this->assertStringNotContainsString('x-teleport="body"', $html);
        $this->assertStringNotContainsString(':aria-expanded="isOpen"', $html);
        $this->assertStringNotContainsString('x-bind:style="menuStyle"', $html);
        $this->assertStringNotContainsString("x-bind:class=\"\$data.isOpen ? 'flex' : 'hidden'\"", $html);
    }

    public function test_close_modals_on_navigate_does_not_close_modals_after_landing(): void
    {
        $source = (string) file_get_contents(resource_path('js/close-modals-on-navigate.js'));

        $this->assertMatchesRegularExpression(
            "/document\\.addEventListener\\('livewire:navigated',[\\s\\S]*?unmarkNavigating\\(\\);/",
            $source,
        );
        $this->assertDoesNotMatchRegularExpression(
            "/document\\.addEventListener\\('livewire:navigated',[\\s\\S]*?closeMaryModalsInDocument/",
            $source,
        );
    }

    public function test_close_modals_on_navigate_forces_full_page_load_for_ops_panels(): void
    {
        $source = (string) file_get_contents(resource_path('js/close-modals-on-navigate.js'));

        $this->assertStringContainsString('__nerdikSpaFullPagePrefixes', $source);
        $this->assertStringContainsString('forceFullPageLoadForOpsPanels', $source);
        $this->assertStringContainsString('window.location.assign(url.href)', $source);
        $this->assertStringContainsString('event.preventDefault()', $source);
    }

    public function test_sentry_skips_expected_livewire_model_not_found_failures(): void
    {
        $source = (string) file_get_contents(resource_path('js/sentry.js'));

        $this->assertStringContainsString('isExpectedLivewireModelNotFound', $source);
        $this->assertStringContainsString("body.includes('No query results for model')", $source);
        $this->assertStringContainsString('if (isExpectedLivewireModelNotFound(status, body))', $source);
    }

    public function test_activity_badge_group_always_provides_expanded_scope(): void
    {
        config(['activity-badges.collapse_after' => 6]);

        $html = Blade::renderComponent(new ActivityBadgeGroup(
            items: [
                new ActivityBadgeItem(
                    ActivityBadgeKind::TaxonomyTag,
                    'tag:1',
                    'One',
                    BadgeSemantic::Neutral,
                ),
            ],
        ));

        $this->assertStringContainsString('x-data="{ expanded: false }"', $html);
        $this->assertStringNotContainsString('data-ui="activity-badge-group-toggle"', $html);
    }

    public function test_activity_badge_group_guards_expanded_during_morph(): void
    {
        config(['activity-badges.collapse_after' => 2]);

        $items = [];
        for ($i = 1; $i <= 4; $i++) {
            $items[] = new ActivityBadgeItem(
                ActivityBadgeKind::TaxonomyTag,
                "tag:{$i}",
                "Tag {$i}",
                BadgeSemantic::Neutral,
            );
        }

        $html = Blade::renderComponent(new ActivityBadgeGroup(items: $items));

        $this->assertStringContainsString("typeof expanded !== 'undefined' && expanded", $html);
        $this->assertStringContainsString("typeof expanded === 'undefined' || !expanded", $html);
        $this->assertStringContainsString("typeof expanded !== 'undefined' && (expanded = !expanded)", $html);
        $this->assertStringNotContainsString('x-show="expanded"', $html);
        $this->assertStringNotContainsString('x-show="! expanded"', $html);
        $this->assertStringNotContainsString('x-on:click="expanded = ! expanded"', $html);
    }
}
