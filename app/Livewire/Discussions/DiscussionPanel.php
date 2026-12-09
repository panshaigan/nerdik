<?php

declare(strict_types=1);

namespace App\Livewire\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionPostBroadcastAction;
use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Services\Discussions\DiscussionAccessService;
use App\Services\Discussions\DiscussionDefaultAudienceService;
use App\Services\Discussions\DiscussionMentionSuggestionService;
use App\Services\Discussions\DiscussionPostQueryService;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use App\Services\Discussions\DiscussionSettingsService;
use App\Services\Discussions\DiscussionSubjectResolver;
use App\Support\Discussions\DiscussionContextRegistry;
use App\Support\Discussions\ProposalDiscussionPresence;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

class DiscussionPanel extends Component
{
    use Toast;

    #[Locked]
    public string $discussableType;

    #[Locked]
    public int $discussableId;

    public string $activeTab = 'discussion';

    public ?int $focusPostId = null;

    public string $composerBody = '';

    public ?int $replyToId = null;

    public ?int $editingPostId = null;

    public string $editBody = '';

    public int $discussionPage = 0;

    public string $readAudience = '';

    public string $writeAudience = '';

    public bool $showSettings = false;

    public string $reportNote = '';

    public ?int $reportingPostId = null;

    public bool $showReportModal = false;

    public int $streamTick = 0;

    public bool $compactComposer = false;

    public bool $scrollToLatestOnMount = false;

    public function mount(
        string $discussableType,
        int $discussableId,
        string $activeTab = 'discussion',
        ?int $focusPostId = null,
        bool $compactComposer = false,
        bool $scrollToLatestOnMount = false,
    ): void {
        $this->discussableType = $discussableType;
        $this->discussableId = $discussableId;
        $this->activeTab = $activeTab;
        $this->focusPostId = $focusPostId;
        $this->compactComposer = $compactComposer;
        $this->scrollToLatestOnMount = $scrollToLatestOnMount;

        $discussion = $this->discussion();
        $this->readAudience = $discussion->read_audience->value;
        $this->writeAudience = $discussion->write_audience->value;

        $this->resolveInitialPage($discussion);

        if ($this->compactComposer) {
            $this->js('window.dispatchEvent(new CustomEvent("discussion-echo-resubscribe"))');
        }

        $this->touchProposalPresence();
    }

    public function hydrate(): void
    {
        $this->touchProposalPresence();
    }

    public function touchProposalPresence(): void
    {
        if ($this->discussableType !== 'activity_proposal') {
            return;
        }

        $user = Auth::user();
        if ($user instanceof User) {
            ProposalDiscussionPresence::markViewing($user, $this->discussableId);
        }
    }

    #[On('discussion-page-changed')]
    public function syncDiscussionPage(int $page): void
    {
        $this->discussionPage = max(1, $page);
    }

    public function startReply(int $postId): void
    {
        $this->replyToId = $postId;
        $this->editingPostId = null;
        $this->js("document.querySelector('[data-ui=\"discussion-composer\"]')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })");
    }

    public function cancelReply(): void
    {
        $this->replyToId = null;
    }

    public function startEdit(int $postId): void
    {
        $post = $this->findPost($postId);
        abort_unless(app(DiscussionAccessService::class)->canEditPost($post, Auth::user()), 403);

        $this->editingPostId = $postId;
        $this->editBody = (string) $post->body;
        $this->replyToId = null;
    }

    public function cancelEdit(): void
    {
        $this->editingPostId = null;
        $this->editBody = '';
    }

    public function submitPost(DiscussionPostService $posts, string $body = ''): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if ($body !== '') {
            $this->composerBody = $body;
        }

        try {
            $posts->create(
                $this->discussion(),
                $this->subject(),
                $user,
                $this->composerBody,
                $this->replyToId,
            );
        } catch (ValidationException $exception) {
            $this->error((string) collect($exception->errors())->flatten()->first());

            return;
        }

        $this->composerBody = '';
        $this->replyToId = null;
        $this->goToLastPage();
        $this->notifyStreamChanged(DiscussionPostBroadcastAction::Created, forceLastPage: true);
        $this->success(__('ui.discussions.post_created'));
    }

    public function saveEdit(DiscussionPostService $posts, string $body = ''): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        abort_unless($this->editingPostId !== null, 404);

        if ($body !== '') {
            $this->editBody = $body;
        }

        try {
            $post = $this->findPost($this->editingPostId);
            $posts->update($post, $this->subject(), $user, $this->editBody);
        } catch (ValidationException $exception) {
            $this->error((string) collect($exception->errors())->flatten()->first());

            return;
        }

        $this->cancelEdit();
        $this->notifyStreamChanged(DiscussionPostBroadcastAction::Updated);
        $this->success(__('ui.discussions.post_updated'));
    }

    public function deletePost(int $postId, DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $posts->delete($this->findPost($postId), $user);
        $this->notifyStreamChanged(DiscussionPostBroadcastAction::Deleted);
        $this->success(__('ui.discussions.post_deleted'));
    }

    public function hidePost(int $postId, DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $posts->hide($this->findPost($postId), $user);
        $this->notifyStreamChanged(DiscussionPostBroadcastAction::Hidden);
        $this->info(__('ui.discussions.post_hidden'));
    }

    public function unhidePost(int $postId, DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $posts->restore($this->findPost($postId), $user);
        $this->notifyStreamChanged(DiscussionPostBroadcastAction::Restored);
        $this->success(__('ui.discussions.post_unhidden'));
    }

    public function reportPost(DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        abort_unless($this->reportingPostId !== null, 404);

        $posts->report($this->findPost($this->reportingPostId), $user, $this->reportNote !== '' ? $this->reportNote : null);
        $this->closeReport();
        $this->success(__('ui.discussions.report_submitted'));
    }

    public function openReport(int $postId): void
    {
        $this->reportingPostId = $postId;
        $this->reportNote = '';
        $this->showReportModal = true;
    }

    public function closeReport(): void
    {
        $this->showReportModal = false;
        $this->reportingPostId = null;
        $this->reportNote = '';
    }

    public function saveSettings(DiscussionSettingsService $settings): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $read = DiscussionAudience::from($this->readAudience);
        $write = DiscussionAudience::from($this->writeAudience);

        $discussion = $settings->updateAudiences($this->discussion(), $this->subject(), $user, $read, $write);
        $this->readAudience = $discussion->read_audience->value;
        $this->writeAudience = $discussion->write_audience->value;
        $this->showSettings = false;
        $this->success(__('ui.discussions.settings_saved'));
    }

    public function toggleLock(DiscussionSettingsService $settings): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $discussion = $this->discussion();
        $wasLocked = $discussion->isLocked();
        $settings->setLocked($discussion, $this->subject(), $user, ! $wasLocked);
        $this->success($wasLocked
            ? __('ui.discussions.unlocked')
            : __('ui.discussions.locked'));
    }

    /**
     * @return list<array{id: string, name: string, type: string}>
     */
    public function mentionSuggestions(string $query = ''): array
    {
        $user = Auth::user();

        return app(DiscussionMentionSuggestionService::class)->suggestions(
            $this->subject(),
            $this->discussion(),
            $user,
            $query,
        );
    }

    public function render()
    {
        $subject = $this->subject();
        $discussion = $this->discussion();
        $viewer = Auth::user();
        $access = app(DiscussionAccessService::class);
        $defaults = app(DiscussionDefaultAudienceService::class);
        $registry = app(DiscussionContextRegistry::class);

        $replyPreview = null;
        if ($this->replyToId !== null) {
            $replyPost = DiscussionPost::query()
                ->where('discussion_id', $discussion->id)
                ->whereKey($this->replyToId)
                ->first();

            if ($replyPost !== null && ! $replyPost->isHidden()) {
                $replyPreview = RichText::excerpt($replyPost->body, 96, 'discussion');
            }
        }

        return view('livewire.discussions.discussion-panel', [
            'subject' => $subject,
            'discussion' => $discussion,
            'canRead' => $access->canReadDiscussion($discussion, $viewer),
            'canWrite' => $access->canWriteDiscussion($discussion, $viewer),
            'canManage' => $access->canManageSettings($subject, $viewer),
            'canShowAudienceSettings' => $registry->supportsContext($subject),
            'canOfferEveryoneRead' => $defaults->canOfferEveryoneRead($subject),
            'supportsContext' => $registry->supportsContext($subject),
            'discussionEditorConfig' => $this->discussionEditorConfig(),
            'replyPreview' => $replyPreview,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function discussionEditorConfig(): array
    {
        $height = $this->compactComposer ? 140 : 220;
        $mobileHeight = $this->compactComposer ? 200 : 360;

        return [
            'height' => $height,
            'menubar' => false,
            'statusbar' => false,
            'toolbar' => 'bold italic underline | bullist numlist | link blockquote removeformat',
            'toolbar_mode' => 'wrap',
            'quickbars_selection_toolbar' => false,
            'plugins' => 'lists link autolink',
            'mobile' => [
                'height' => $mobileHeight,
                'menubar' => false,
                'statusbar' => false,
                'toolbar' => 'bold italic underline | bullist numlist',
                'toolbar_mode' => 'wrap',
                'quickbars_selection_toolbar' => false,
                'plugins' => 'lists autolink',
            ],
        ];
    }

    private function discussion(): Discussion
    {
        return app(DiscussionProvisionerService::class)->defaultFor($this->subject());
    }

    private function subject(): Model
    {
        return app(DiscussionSubjectResolver::class)->resolve($this->discussableType, $this->discussableId);
    }

    private function findPost(int $postId): DiscussionPost
    {
        return DiscussionPost::query()
            ->where('discussion_id', $this->discussion()->id)
            ->whereKey($postId)
            ->firstOrFail();
    }

    private function resolveInitialPage(Discussion $discussion): void
    {
        $postQuery = app(DiscussionPostQueryService::class);

        if ($this->focusPostId !== null) {
            $this->discussionPage = $postQuery->pageForPostId($discussion, Auth::user(), $this->focusPostId);

            return;
        }

        $this->discussionPage = $postQuery->lastPageNumber($discussion, Auth::user());
    }

    private function goToLastPage(): void
    {
        $this->discussionPage = app(DiscussionPostQueryService::class)->lastPageNumber(
            $this->discussion(),
            Auth::user(),
        );
    }

    private function notifyStreamChanged(DiscussionPostBroadcastAction $action, bool $forceLastPage = false): void
    {
        $this->streamTick++;

        $this->dispatch(
            'discussion-posts-changed',
            discussionId: $this->discussion()->id,
            action: $action->value,
            forceLastPage: $forceLastPage,
        );
    }
}
