<div data-ui="event-show-my-player-game-requests-host">
    @if ($requests->isNotEmpty())
        <div class="mb-3 rounded-xl border border-base-content/10 bg-base-200/40 p-3">
            <h3 class="text-sm font-semibold text-base-content">
                {{ __('ui.player_proposals.your_requests_title') }}
            </h3>
            <ul class="mt-2 space-y-2">
                @foreach ($requests as $request)
                    @php
                        $gameLabel = $request->displaySubjectName();
                    @endphp
                    <li
                        wire:key="my-player-game-request-{{ $request->id }}"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="min-w-0 truncate text-base-content/90">{{ $gameLabel }}</span>
                        <x-button
                            type="button"
                            class="btn-ghost btn-xs ui-tooltip-elevated shrink-0 text-error"
                            wire:click="withdraw({{ (int) $request->id }})"
                            wire:confirm="{{ __('ui.player_proposals.withdraw_confirm') }}"
                            wire:loading.attr="disabled"
                            wire:target="withdraw"
                            :tooltip="__('ui.player_proposals.withdraw')"
                            :aria-label="__('ui.player_proposals.withdraw')"
                            data-ui="event-show-withdraw-player-game-request"
                        >
                            {{ __('ui.player_proposals.withdraw') }}
                        </x-button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>