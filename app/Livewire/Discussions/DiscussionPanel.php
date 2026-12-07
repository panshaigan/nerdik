<?php

declare(strict_types=1);

namespace App\Livewire\Discussions;

use App\Enums\DiscussionAudience;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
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

    public int $postsLimit = 0;

    public bool $hasMoreOlder = false;

    public string $readAudience = '';

    public string $writeAudience = '';

    public bool $showSettings = false;

    public string $reportNote = '';

    public ?int $reportingPostId = null;

    public bool $showReportModal = false;

    /** @var list<int> */
    public array $loadedPostIds = [];

    protected $listeners = [];

    public function mount(
        string $discussableType,
        int $discussableId,
        string $activeTab = 'discussion',
        ?int $focusPostId = null,
    ): void {
        $this->discussableType = $discussableType;
        $this->discussableId = $discussableId;
        $this->activeTab = $activeTab;
        $this->focusPostId = $focusPostId;

        $discussion = $this->discussion();
        $this->readAudience = $discussion->read_audience->value;
        $this->writeAudience = $discussion->write_audience->value;

        $this->postsLimit = (int) config('discussions.posts_page_size', 25);
        $this->refreshPostWindow();
    }

    public function loadOlder(): void
    {
        $this->postsLimit += (int) config('discussions.posts_page_size', 25);
        $this->refreshPostWindow();
    }

    public function startReply(int $postId): void
    {
        $this->replyToId = $postId;
        $this->editingPostId = null;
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

    public function submitPost(DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $subject = $this->subject();
        $discussion = $this->discussion();

        $posts->create($discussion, $subject, $user, $this->composerBody, $this->replyToId);

        $this->composerBody = '';
        $this->replyToId = null;
        $this->refreshPostWindow();
        $this->success(__('ui.discussions.post_created'));
    }

    public function saveEdit(DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);
        abort_unless($this->editingPostId !== null, 404);

        $post = $this->findPost($this->editingPostId);
        $posts->update($post, $this->subject(), $user, $this->editBody);

        $this->cancelEdit();
        $this->refreshPostWindow();
        $this->success(__('ui.discussions.post_updated'));
    }

    public function deletePost(int $postId, DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $posts->delete($this->findPost($postId), $user);
        $this->refreshPostWindow();
        $this->success(__('ui.discussions.post_deleted'));
    }

    public function hidePost(int $postId, DiscussionPostService $posts): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $posts->hide($this->findPost($postId), $user);
        $this->refreshPostWindow();
        $this->info(__('ui.discussions.post_hidden'));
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
        $settings->setLocked($discussion, $this->subject(), $user, ! $discussion->isLocked());
        $this->success($discussion->fresh()->isLocked()
            ? __('ui.discussions.locked')
            : __('ui.discussions.unlocked'));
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

        return view('livewire.discussions.discussion-panel', [
            'subject' => $subject,
            'discussion' => $discussion,
            'posts' => $this->visiblePosts(),
            'canRead' => $access->canReadDiscussion($discussion, $viewer),
            'canWrite' => $access->canWriteDiscussion($discussion, $viewer),
            'canManage' => $access->canManageSettings($subject, $viewer),
            'canOfferEveryoneRead' => $defaults->canOfferEveryoneRead($subject),
            'supportsContext' => app(DiscussionContextRegistry::class)->supportsContext($subject),
            'discussionEditorConfig' => $this->discussionEditorConfig(),
        ]);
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

    /**
     * @return Collection<int, DiscussionPost>
     */
    private function visiblePosts()
    {
        return app(DiscussionPostQueryService::class)->visiblePostsForViewer(
            $this->discussion(),
            Auth::user(),
            $this->postsLimit,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function discussionEditorConfig(): array
    {
        return [
            'height' => 220,
            'menubar' => false,
            'statusbar' => false,
            'toolbar' => 'bold italic underline | bullist numlist | link blockquote removeformat',
            'toolbar_mode' => 'wrap',
            'quickbars_selection_toolbar' => false,
            'plugins' => 'lists link autolink',
        ];
    }

    private function refreshPostWindow(): void
    {
        $posts = $this->visiblePosts();
        $this->loadedPostIds = $posts->map(static fn (DiscussionPost $post): int => (int) $post->id)->all();

        $query = app(DiscussionPostQueryService::class);
        $this->hasMoreOlder = $query->totalPostCount($this->discussion()) > $posts->count()
            && $posts->count() >= $this->postsLimit;
    }
}
