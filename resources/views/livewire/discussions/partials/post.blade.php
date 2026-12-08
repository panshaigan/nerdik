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
@endphp

<article
    id="discussion-post-{{ $post->id }}"
    wire:key="discussion-post-{{ $post->id }}"
    @class([
        'overflow-visible rounded-2xl border shadow-sm transition-colors',
        'border-warning/40 bg-warning/5' => $post->isHidden(),
        'border-base-300/80 bg-base-100/90' => ! $post->isHidden(),
    ])
    data-ui="discussion-post"
>
    <div class="overflow-visible border-b border-base-300/60 px-4 py-3">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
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
            <span class="text-base-content/30" aria-hidden="true">·</span>
            <time class="text-xs text-base-content/55" datetime="{{ $post->created_at?->toIso8601String() }}">
                {{ $post->created_at?->diffForHumans() }}
            </time>
            @if ($post->edited_at)
                <span class="text-xs text-base-content/45">{{ __('ui.discussions.edited') }}</span>
            @endif
            @if ($post->isHidden())
                <span class="badge badge-ghost badge-sm">{{ __('ui.discussions.hidden_badge') }}</span>
            @endif
        </div>
    </div>

    <div class="space-y-3 px-4 py-3">
        @if ($replyTarget)
            <a
                href="#discussion-post-{{ $replyTarget->id }}"
                class="block rounded-xl border border-primary/15 bg-base-200/60 px-3 py-2 text-xs text-base-content/70 hover:border-primary/35"
                data-ui="discussion-reply-quote"
            >
                @if ($replyTarget->trashed() || $replyTarget->isHidden())
                    {{ __('ui.discussions.reply_target_removed') }}
                @else
                    {{ RichText::excerpt($replyTarget->body, 120, 'discussion') }}
                @endif
            </a>
        @endif

        <div @class([
            'prose prose-sm max-w-none text-base-content discussion-post-body',
            'opacity-60' => $post->isHidden(),
        ])>
            {!! RichText::html($post->body, false, 'discussion') !!}
        </div>

        <div class="flex flex-wrap items-center gap-1 overflow-visible pt-1" data-ui="discussion-post-actions">
            @if ($canReply)
                <x-button
                    icon="o-arrow-uturn-left"
                    class="btn-ghost btn-xs btn-square discussion-action-tooltip"
                    :tooltip="__('ui.discussions.reply')"
                    :aria-label="__('ui.discussions.reply')"
                    wire:click="startReply({{ $post->id }})"
                />
            @endif
            @if ($canEdit)
                <x-button
                    icon="o-pencil"
                    class="btn-ghost btn-xs btn-square discussion-action-tooltip"
                    :tooltip="__('ui.common.edit')"
                    :aria-label="__('ui.common.edit')"
                    wire:click="startEdit({{ $post->id }})"
                />
            @endif
            @if ($canDelete && $isOwnPost)
                <x-button
                    icon="o-trash"
                    class="btn-ghost btn-xs btn-square text-error discussion-action-tooltip"
                    :tooltip="__('ui.common.delete')"
                    :aria-label="__('ui.common.delete')"
                    wire:click="deletePost({{ $post->id }})"
                    wire:confirm="{{ __('ui.discussions.delete_confirm') }}"
                />
            @endif
            @if ($canModerate && ! $post->isHidden())
                <x-button
                    icon="o-eye-slash"
                    class="btn-ghost btn-xs btn-square discussion-action-tooltip"
                    :tooltip="__('ui.discussions.hide')"
                    :aria-label="__('ui.discussions.hide')"
                    wire:click="hidePost({{ $post->id }})"
                />
            @endif
            @if ($canModerate && $post->isHidden())
                <x-button
                    icon="o-eye"
                    class="btn-ghost btn-xs btn-square discussion-action-tooltip"
                    :tooltip="__('ui.discussions.unhide')"
                    :aria-label="__('ui.discussions.unhide')"
                    wire:click="unhidePost({{ $post->id }})"
                />
            @endif
            @if ($canReport)
                <x-button
                    icon="o-flag"
                    class="btn-ghost btn-xs btn-square discussion-action-tooltip"
                    :tooltip="__('ui.discussions.report')"
                    :aria-label="__('ui.discussions.report')"
                    wire:click="openReport({{ $post->id }})"
                />
            @endif
        </div>
    </div>
</article>