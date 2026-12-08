<div class="flex min-h-0 flex-col gap-4 overflow-visible p-4 sm:p-6" data-ui="discussion-panel">
    @if (! $canRead)
        <p class="text-sm text-base-content/70">{{ __('ui.discussions.cannot_read') }}</p>
    @else
        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2 overflow-visible border-b border-base-300 pb-3" data-ui="discussion-toolbar">
                @if ($canShowAudienceSettings)
                    <x-button
                        size="sm"
                        class="btn-ghost discussion-action-tooltip"
                        icon="o-cog-6-tooth"
                        :tooltip="$showSettings ? __('ui.common.close') : __('ui.discussions.settings')"
                        :aria-label="$showSettings ? __('ui.common.close') : __('ui.discussions.settings')"
                        wire:click="$toggle('showSettings')"
                        data-ui="discussion-settings-toggle"
                    />
                @endif
                <x-button
                    size="sm"
                    class="btn-ghost discussion-action-tooltip"
                    :icon="$discussion->isLocked() ? 'o-lock-open' : 'o-lock-closed'"
                    :tooltip="$discussion->isLocked() ? __('ui.discussions.unlock') : __('ui.discussions.lock')"
                    :aria-label="$discussion->isLocked() ? __('ui.discussions.unlock') : __('ui.discussions.lock')"
                    wire:click="toggleLock"
                    data-ui="discussion-lock-toggle"
                />
            </div>

            @if ($canShowAudienceSettings && $showSettings)
                <form wire:submit="saveSettings" class="card card-border bg-base-200/40 p-4" data-ui="discussion-settings">
                    <div class="grid gap-4 sm:grid-cols-2">
                        @php
                            $audienceOptions = collect([
                                ['id' => 'everyone', 'name' => __('ui.discussions.audience_everyone')],
                                ['id' => 'context', 'name' => __('ui.discussions.audience_context')],
                            ])
                                ->when(! $canOfferEveryoneRead, fn ($c) => $c->where('id', '!=', 'everyone'))
                                ->when(! $supportsContext, fn ($c) => $c->where('id', '!=', 'context'))
                                ->values()
                                ->all();
                        @endphp
                        <x-select
                            wire:model="readAudience"
                            :label="__('ui.discussions.read_audience')"
                            :options="$audienceOptions"
                            option-value="id"
                            option-label="name"
                        />
                        <x-select
                            wire:model="writeAudience"
                            :label="__('ui.discussions.write_audience')"
                            :options="$audienceOptions"
                            option-value="id"
                            option-label="name"
                        />
                    </div>
                    <div class="mt-3">
                        <x-button type="submit" class="btn-primary btn-sm" :label="__('ui.common.save')" spinner="saveSettings" />
                    </div>
                </form>
            @endif
        @endif

        @if ($discussion->isLocked() && ! $canManage)
            <x-alert icon="o-lock-closed" class="alert-warning text-sm">
                {{ __('ui.discussions.locked_read_only') }}
            </x-alert>
        @endif

        @if ($posts->currentPage() > 1)
            <div class="flex justify-center">
                <x-button
                    size="sm"
                    class="btn-ghost"
                    :label="__('ui.discussions.load_older')"
                    wire:click="loadOlder"
                    spinner="loadOlder"
                    data-ui="discussion-load-older"
                />
            </div>
        @endif

        <div class="space-y-4 overflow-visible" data-ui="discussion-posts">
            @forelse ($posts as $post)
                @include('livewire.discussions.partials.post', ['post' => $post, 'canWrite' => $canWrite])
            @empty
                <p class="text-sm text-base-content/60">{{ __('ui.discussions.empty') }}</p>
            @endforelse
        </div>

        @if ($posts->lastPage() > 1)
            <div class="flex flex-wrap items-center justify-center gap-2 overflow-visible" data-ui="discussion-pagination">
                @if ($posts->onFirstPage())
                    <span class="btn btn-ghost btn-sm btn-disabled">{{ __('ui.discussions.page_prev') }}</span>
                @else
                    <x-button
                        size="sm"
                        class="btn-ghost"
                        :label="__('ui.discussions.page_prev')"
                        wire:click="setDiscussionPage({{ $posts->currentPage() - 1 }})"
                    />
                @endif
                <span class="text-xs text-base-content/60">
                    {{ __('ui.discussions.page_indicator', ['current' => $posts->currentPage(), 'last' => $posts->lastPage()]) }}
                </span>
                @if ($posts->hasMorePages())
                    <x-button
                        size="sm"
                        class="btn-ghost"
                        :label="__('ui.discussions.page_next')"
                        wire:click="setDiscussionPage({{ $posts->currentPage() + 1 }})"
                    />
                @else
                    <span class="btn btn-ghost btn-sm btn-disabled">{{ __('ui.discussions.page_next') }}</span>
                @endif
            </div>
        @endif

        @auth
            @if ($canWrite)
                <div
                    class="overflow-visible border-t border-base-300 pt-4"
                    data-ui="discussion-composer"
                    x-data="{
                        syncComposerBody(wire) {
                            const el = document.getElementById(@js('discussion-composer-editor-'.$discussableType.'-'.$discussableId));
                            if (!el?.id || typeof tinymce === 'undefined') {
                                return;
                            }

                            const editor = tinymce.get(el.id);
                            if (editor) {
                                wire.set('composerBody', editor.getContent());
                            }
                        },
                        syncEditBody(wire) {
                            const host = document.querySelector('[data-ui=discussion-edit-editor]');
                            const el = host?.querySelector('[id^=discussion-edit-editor]');
                            if (!el?.id || typeof tinymce === 'undefined') {
                                return;
                            }

                            const editor = tinymce.get(el.id);
                            if (editor) {
                                wire.set('editBody', editor.getContent());
                            }
                        },
                    }"
                >
                    @if ($replyToId)
                        <div class="mb-2 flex items-start justify-between gap-2 text-xs text-base-content/70">
                            <div class="min-w-0">
                                <span class="font-medium text-base-content/80">{{ __('ui.discussions.replying') }}</span>
                                @if (filled($replyPreview ?? null))
                                    <span class="mt-0.5 block truncate text-base-content/55">{{ $replyPreview }}</span>
                                @endif
                            </div>
                            <button type="button" class="link shrink-0" wire:click="cancelReply">{{ __('ui.common.cancel') }}</button>
                        </div>
                    @endif

                    @if ($editingPostId)
                        <div wire:key="discussion-edit-shell-{{ $editingPostId }}">
                            <div class="mb-2 text-xs font-semibold text-base-content/70">{{ __('ui.discussions.editing_post') }}</div>
                            <x-editor
                                id="discussion-edit-editor-{{ $discussableType }}-{{ $discussableId }}-{{ $editingPostId }}"
                                wire:model="editBody"
                                :gpl-license="true"
                                :config="$discussionEditorConfig"
                                data-ui="discussion-edit-editor"
                            />
                            <div class="mt-2 flex gap-2">
                                <x-button
                                    type="button"
                                    class="btn-primary btn-sm"
                                    :label="__('ui.common.save')"
                                    x-on:click="syncEditBody($wire)"
                                    wire:click="saveEdit"
                                    spinner="saveEdit"
                                />
                                <x-button type="button" class="btn-ghost btn-sm" :label="__('ui.common.cancel')" wire:click="cancelEdit" />
                            </div>
                        </div>
                    @else
                        <div wire:key="discussion-compose-shell-{{ $discussableType }}-{{ $discussableId }}">
                            <x-editor
                                id="discussion-composer-editor-{{ $discussableType }}-{{ $discussableId }}"
                                wire:model="composerBody"
                                :gpl-license="true"
                                :config="$discussionEditorConfig"
                                data-ui="discussion-composer-editor"
                            />
                            <div class="mt-2 flex justify-end">
                                <x-button
                                    type="button"
                                    class="btn-primary"
                                    :label="__('ui.discussions.post_submit')"
                                    x-on:click="syncComposerBody($wire)"
                                    wire:click="submitPost"
                                    spinner="submitPost"
                                    data-ui="discussion-submit"
                                />
                            </div>
                        </div>
                    @endif
                </div>

                @include('livewire.discussions.partials.mention-autocomplete-script')
            @elseif ($discussion->isLocked())
                <p class="text-sm text-base-content/60">{{ __('ui.discussions.locked_cannot_post') }}</p>
            @endif
        @else
            <p class="text-sm text-base-content/60">{{ __('ui.discussions.login_to_post') }}</p>
        @endauth
    @endif

    @if ($focusPostId)
        <script>
            document.getElementById('discussion-post-{{ $focusPostId }}')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        </script>
    @endif

    <x-modal wire:model="showReportModal" :title="__('ui.discussions.report_title')" class="backdrop-blur">
        <x-textarea wire:model="reportNote" :label="__('ui.discussions.report_note')" rows="3" />
        <x-slot:actions>
            <x-button :label="__('ui.common.cancel')" wire:click="closeReport" />
            <x-button class="btn-primary" :label="__('ui.discussions.report_submit')" wire:click="reportPost" spinner="reportPost" />
        </x-slot:actions>
    </x-modal>
</div>