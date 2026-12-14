@php
    use App\Support\RichText;
    use App\Services\Discussions\DiscussionAccessService;

    $access = app(DiscussionAccessService::class);
    $viewer = auth()->user();
    $canEdit = $access->canEditPost($post, $viewer);
    $canDelete = $access->canDeletePost($post, $viewer);
    $canModerate = $access->canModeratePost($post, $viewer);
    $canReport = $access->canReportPost($post, $viewer);
    $canReply = $canWrite;
    $replyTarget = $post->replyTo;
    $isOwnPost = (int) $post->user_id === (int) $viewer?->id;
    $showActions = $canReply
        || $canEdit
        || ($canDelete && $isOwnPost)
        || $canModerate
        || $canReport;
@endphp

<article
    id="discussion-post-{{ $post->id }}"
    wire:key="discussion-post-{{ $post->id }}"
    @class([
        'overflow-visible rounded-2xl border',
        'border-warning/45' => $post->isHidden(),
        'border-base-300/80' => ! $post->isHidden(),
    ])
    data-ui="discussion-post"
    @if ($post->isHidden()) data-state="hidden" @endif
>
    <header
        class="flex flex-wrap items-center gap-x-3 gap-y-1 overflow-visible rounded-t-2xl border-b border-base-content/10 px-4 py-2.5"
        data-ui="discussion-post-header"
    >
        <div class="flex min-w-0 items-center gap-2">
            @auth
                <livewire:activities.user-badge-contact
                    :user="$post->user"
                    size="sm"
                    name-class="text-sm font-semibold text-base-content"
                    container-class="inline-flex min-w-0 max-w-full shrink-0"
                    wire:key="discussion-post-author-{{ $post->id }}"
                />
            @else
                <x-user-badge
                    :user="$post->user"
                    size="sm"
                    :contact-popover="false"
                    name-class="text-sm font-semibold text-base-content"
                    class="shrink-0"
                />
            @endauth
            @if ($post->isHidden())
                <span class="badge badge-warning badge-sm">{{ __('ui.discussions.hidden_badge') }}</span>
            @endif
        </div>
        <div class="ml-auto flex shrink-0 items-center gap-2">
            @if ($post->edited_at)
                <span class="text-xs text-base-content/45">{{ __('ui.discussions.edited') }}</span>
            @endif
            <time class="text-xs tabular-nums text-base-content/60" datetime="{{ $post->created_at?->toIso8601String() }}">
                {{ $post->created_at?->diffForHumans() }}
            </time>
        </div>
    </header>

    <div
        @class([
            'space-y-3 px-4 py-4 sm:px-5',
            'rounded-b-2xl' => ! $showActions,
        ])
        data-ui="discussion-post-body"
    >
        @if ($replyTarget)
            <a
                href="#discussion-post-{{ $replyTarget->id }}"
                class="flex items-start gap-2.5 rounded-lg border border-primary/20 bg-primary/10 px-3 py-2 text-xs leading-relaxed text-base-content/75 hover:border-primary/40"
                data-ui="discussion-reply-quote"
            >
                <span class="mt-0.5 w-0.5 self-stretch rounded-full bg-primary/70" aria-hidden="true"></span>
                <span class="min-w-0">
                    @if ($replyTarget->trashed() || $replyTarget->isHidden())
                        {{ __('ui.discussions.reply_target_removed') }}
                    @else
                        {{ RichText::excerpt($replyTarget->body, 120, 'discussion') }}
                    @endif
                </span>
            </a>
        @endif

        <div @class([
            'prose prose-sm max-w-none text-base-content discussion-post-body prose-p:leading-relaxed [&_p:first-child]:mt-0 [&_p:last-child]:mb-0',
            'opacity-60' => $post->isHidden(),
        ])>
            {!! RichText::html($post->body, false, 'discussion') !!}
        </div>
    </div>

    @if ($showActions)
        <footer
            class="flex items-center justify-end overflow-visible rounded-b-2xl border-t border-base-content/10 px-2.5 py-1.5"
            data-ui="discussion-post-footer"
        >
            <div class="flex flex-wrap items-center justify-end gap-1 overflow-visible" data-ui="discussion-post-actions">
            @if ($canReply)
                <x-button
                    icon="o-arrow-uturn-left"
                    class="btn-ghost btn-square h-11 w-11 min-h-11 discussion-action-tooltip"
                    :tooltip="__('ui.discussions.reply')"
                    :aria-label="__('ui.discussions.reply')"
                    wire:click="$parent.startReply({{ $post->id }})"
                />
            @endif
            @if ($canEdit)
                <x-button
                    icon="o-pencil"
                    class="btn-ghost btn-square h-11 w-11 min-h-11 discussion-action-tooltip"
                    :tooltip="__('ui.common.edit')"
                    :aria-label="__('ui.common.edit')"
                    wire:click="$parent.startEdit({{ $post->id }})"
                />
            @endif
            @if ($canDelete && $isOwnPost)
                <x-button
                    icon="o-trash"
                    class="btn-ghost btn-square h-11 w-11 min-h-11 text-error discussion-action-tooltip"
                    :tooltip="__('ui.common.delete')"
                    :aria-label="__('ui.common.delete')"
                    wire:click="$parent.deletePost({{ $post->id }})"
                    wire:confirm="{{ __('ui.discussions.delete_confirm') }}"
                />
            @endif
            @if ($canModerate && ! $post->isHidden())
                <x-button
                    icon="o-eye-slash"
                    class="btn-ghost btn-square h-11 w-11 min-h-11 discussion-action-tooltip"
                    :tooltip="__('ui.discussions.hide')"
                    :aria-label="__('ui.discussions.hide')"
                    wire:click="$parent.hidePost({{ $post->id }})"
                />
            @endif
            @if ($canModerate && $post->isHidden())
                <x-button
                    icon="o-eye"
                    class="btn-ghost btn-square h-11 w-11 min-h-11 discussion-action-tooltip"
                    :tooltip="__('ui.discussions.unhide')"
                    :aria-label="__('ui.discussions.unhide')"
                    wire:click="$parent.unhidePost({{ $post->id }})"
                />
            @endif
            @if ($canReport)
                <x-button
                    icon="o-flag"
                    class="btn-ghost btn-square h-11 w-11 min-h-11 discussion-action-tooltip"
                    :tooltip="__('ui.discussions.report')"
                    :aria-label="__('ui.discussions.report')"
                    wire:click="$parent.openReport({{ $post->id }})"
                />
            @endif
            </div>
        </footer>
    @endif
</article>