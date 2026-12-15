@php
    use Filament\Support\Icons\Heroicon;

    $stats = $this->getStats();
    $categoryIcons = [
        'game' => Heroicon::OutlinedPuzzlePiece,
        'genre' => Heroicon::OutlinedBookOpen,
        'subgenre' => Heroicon::OutlinedBookmark,
        'topic' => Heroicon::OutlinedChatBubbleLeftRight,
        'setting' => Heroicon::OutlinedGlobeAlt,
        'mechanic' => Heroicon::OutlinedCog6Tooth,
    ];
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            {{ __('ui.tag_stats.platform_heading') }}
        </x-slot>

        @if ($stats->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('ui.tag_stats.empty') }}</p>
        @else
            {{-- Filament ships a prebuilt CSS bundle; custom Tailwind utilities from this view
                 are not scanned, so layout/visuals use scoped CSS + inline widths. --}}
            <style>
                .fi-tag-stats-grid {
                    display: grid;
                    grid-template-columns: 1fr;
                    gap: 1rem;
                }

                @media (min-width: 768px) {
                    .fi-tag-stats-grid {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                    }
                }

                .fi-tag-stats-card {
                    border-radius: 0.75rem;
                    border: 1px solid rgba(var(--gray-950), 0.1);
                    background: rgba(var(--gray-50), 0.9);
                    padding: 1rem;
                }

                .dark .fi-tag-stats-card,
                html.dark .fi-tag-stats-card {
                    border-color: rgba(255, 255, 255, 0.12);
                    background: rgba(255, 255, 255, 0.04);
                }

                .fi-tag-stats-card-header {
                    display: flex;
                    align-items: center;
                    gap: 0.625rem;
                    margin-bottom: 1rem;
                }

                .fi-tag-stats-card-icon {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 2.25rem;
                    height: 2.25rem;
                    border-radius: 0.5rem;
                    background: color-mix(in oklab, var(--primary-500) 18%, transparent);
                    color: var(--primary-600);
                }

                .dark .fi-tag-stats-card-icon,
                html.dark .fi-tag-stats-card-icon {
                    color: var(--primary-400);
                }

                .fi-tag-stats-card-title {
                    margin: 0;
                    font-size: 0.875rem;
                    font-weight: 600;
                }

                .fi-tag-stats-list {
                    list-style: none;
                    margin: 0;
                    padding: 0;
                    display: flex;
                    flex-direction: column;
                    gap: 0.75rem;
                }

                .fi-tag-stats-row {
                    display: flex;
                    flex-direction: column;
                    gap: 0.375rem;
                }

                .fi-tag-stats-row-meta {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 0.75rem;
                    font-size: 0.875rem;
                }

                .fi-tag-stats-label {
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                    opacity: 0.8;
                }

                .fi-tag-stats-count {
                    flex-shrink: 0;
                    border-radius: 0.375rem;
                    padding: 0.125rem 0.375rem;
                    font-size: 0.75rem;
                    font-weight: 600;
                    font-variant-numeric: tabular-nums;
                    background: rgba(var(--gray-950), 0.06);
                }

                .dark .fi-tag-stats-count,
                html.dark .fi-tag-stats-count {
                    background: rgba(255, 255, 255, 0.1);
                }

                .fi-tag-stats-track {
                    height: 0.375rem;
                    overflow: hidden;
                    border-radius: 9999px;
                    background: rgba(var(--gray-950), 0.1);
                }

                .dark .fi-tag-stats-track,
                html.dark .fi-tag-stats-track {
                    background: rgba(255, 255, 255, 0.12);
                }

                .fi-tag-stats-fill {
                    height: 100%;
                    border-radius: 9999px;
                    background: color-mix(in oklab, var(--primary-500) 85%, transparent);
                }
            </style>

            <div class="fi-tag-stats-grid">
                @foreach ($stats->categoryKeys() as $categoryKey)
                    @php $rows = $stats->forCategory($categoryKey); @endphp
                    @continue($rows === [])
                    @php $maxCount = max(1, ...array_column($rows, 'count')); @endphp

                    <div class="fi-tag-stats-card">
                        <div class="fi-tag-stats-card-header">
                            <span class="fi-tag-stats-card-icon">
                                <x-filament::icon
                                    :icon="$categoryIcons[$categoryKey] ?? Heroicon::OutlinedTag"
                                    class="h-5 w-5"
                                />
                            </span>
                            <h3 class="fi-tag-stats-card-title">
                                {{ __('ui.tag_stats.categories.'.$categoryKey) }}
                            </h3>
                        </div>

                        <ul class="fi-tag-stats-list">
                            @foreach ($rows as $row)
                                @php $pct = (int) round(($row['count'] / $maxCount) * 100); @endphp
                                <li class="fi-tag-stats-row">
                                    <div class="fi-tag-stats-row-meta">
                                        <span class="fi-tag-stats-label">{{ $row['label'] }}</span>
                                        <span class="fi-tag-stats-count">{{ $row['count'] }}</span>
                                    </div>
                                    <div class="fi-tag-stats-track" aria-hidden="true">
                                        <div class="fi-tag-stats-fill" style="width: {{ $pct }}%"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
