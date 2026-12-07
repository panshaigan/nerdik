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
@endphp

<article
    id="discussion-post-{{ $post->id }}"
    wire:key="discussion-post-{{ $post->id }}"
    class="rounded-xl border border-base-300 bg-base-100/80 p-4 shadow-sm"
    data-ui="discussion-post"
>
    <div class="flex items-start gap-3">
        <x-user-badge :user="$post->user" size="sm" class="shrink-0" :contact-popover="false" />

        <div class="min-w-0 flex-1 space-y-2">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold">{{ $post->user?->displayName() }}</span>
                <time class="text-base-content/50" datetime="{{ $post->created_at?->toIso8601String() }}">
                    {{ $post->created_at?->diffForHumans() }}
                </time>
                @if ($post->edited_at)
                    <span class="text-xs text-base-content/50">{{ __('ui.discussions.edited') }}</span>
                @endif
                @if ($post->isHidden())
                    <span class="badge badge-ghost badge-sm">{{ __('ui.discussions.hidden_badge') }}</span>
                @endif
            </div>

            @if ($replyTarget)
                <a
                    href="#discussion-post-{{ $replyTarget->id }}"
                    class="block rounded-lg border border-base-300/80 bg-base-200/50 px-3 py-2 text-xs text-base-content/70 hover:border-primary/40"
                    data-ui="discussion-reply-quote"
                >
                    @if ($replyTarget->trashed() || $replyTarget->isHidden())
                        {{ __('ui.discussions.reply_target_removed') }}
                    @else
                        {{ RichText::excerpt($replyTarget->body, 120, 'discussion') }}
                    @endif
                </a>
            @endif

            <div class="prose prose-sm max-w-none text-base-content discussion-post-body">
                {!! RichText::html($post->body, false, 'discussion') !!}
            </div>

            <div class="flex flex-wrap gap-2 pt-1">
                @if ($canReply)
                    <button type="button" class="btn btn-ghost btn-xs" wire:click="startReply({{ $post->id }})">
                        {{ __('ui.discussions.reply') }}
                    </button>
                @endif
                @if ($canEdit)
                    <button type="button" class="btn btn-ghost btn-xs" wire:click="startEdit({{ $post->id }})">
                        {{ __('ui.common.edit') }}
                    </button>
                @endif
                @if ($canDelete && (int) $post->user_id === (int) $viewer?->id)
                    <button
                        type="button"
                        class="btn btn-ghost btn-xs text-error"
                        wire:click="deletePost({{ $post->id }})"
                        wire:confirm="{{ __('ui.discussions.delete_confirm') }}"
                    >
                        {{ __('ui.common.delete') }}
                    </button>
                @endif
                @if ($canModerate && ! $post->isHidden())
                    <button type="button" class="btn btn-ghost btn-xs" wire:click="hidePost({{ $post->id }})">
                        {{ __('ui.discussions.hide') }}
                    </button>
                @endif
                @if ($canReport)
                    <button type="button" class="btn btn-ghost btn-xs" wire:click="openReport({{ $post->id }})">
                        {{ __('ui.discussions.report') }}
                    </button>
                @endif
            </div>
        </div>
    </div>
</article>