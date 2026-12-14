<?php

declare(strict_types=1);

namespace App\Livewire\ActivityProposals;

use App\Models\Event;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Services\PlayerProposalService;
use App\Services\TagSelectionService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Mounted on event show when proposal UI is available.
 *
 * Must stay eager: {@see propose-activity-menu} opens this via
 * `Livewire.dispatch('open-player-proposal')`, and Livewire does not register
 * `#[On]` listeners on a component until after deferred/lazy mount finishes —
 * so `#[Defer]` made "Propose as a player" a no-op.
 */
class CreatePlayerProposalForm extends Component
{
    use Toast;

    #[Locked]
    public int $eventId = 0;

    public bool $modalOpen = false;

    /** @var list<int> */
    public array $tag_ids = [];

    /** @var list<array<string, mixed>> */
    public array $new_tags = [];

    public int $pickerBootKey = 0;

    public function mount(int $eventId = 0): void
    {
        if ($eventId > 0) {
            $this->eventId = $eventId;
        }
    }

    #[On('open-player-proposal')]
    public function handleOpen(int $eventId = 0): void
    {
        if ($eventId <= 0) {
            return;
        }

        $this->eventId = $eventId;
        $this->openModal();
    }

    public function openModal(): void
    {
        abort_unless(auth()->check(), 403);

        $event = Event::query()->visibleTo(auth()->user())->whereKey($this->eventId)->firstOrFail();
        abort_if($event->isCancelled(), 403);
        abort_unless($event->allowsActivityProposalUi(), 403);

        $this->resetForm();
        $this->modalOpen = true;
        $this->pickerBootKey++;
    }

    public function closeModal(): void
    {
        $this->modalOpen = false;
    }

    public function save(PlayerProposalService $playerProposals): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $event = Event::query()->visibleTo($user)->whereKey($this->eventId)->firstOrFail();

        if ($this->selectedGameTagCount() > 1) {
            $this->error(__('ui.player_proposals.single_game_only'));

            return;
        }

        $tagId = $this->selectedGameTagId();
        $newLabel = $this->selectedNewGameLabel();

        try {
            $playerProposals->submit(
                $event,
                $user,
                $tagId,
                $newLabel,
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();
            $this->error(is_string($message) ? $message : __('ui.player_proposals.game_required'));

            return;
        }

        $this->closeModal();
        $this->success(__('ui.player_proposals.submitted'));
        $this->dispatch('event-show-shell-refresh');
    }

    public function render(TagSelectionService $tagSelection): View
    {
        $locale = app()->getLocale();
        $gameCategory = TagCategory::query()->where('key', TagCategory::KEY_GAME)->first();

        $activityTagPickerConfig = [
            'locale' => $locale,
            'semanticByTagCategory' => config('activity-badges.semantic_by_tag_category', []),
            'defaultTaxonomySemantic' => config('activity-badges.semantic_by_kind.taxonomy_tag', 'neutral'),
            'ignoreActivityTypeContexts' => true,
            'attachRelatedTags' => false,
            'limitSyncedTagIdsToCategoryRows' => true,
            'maxTagsPerCategory' => 1,
            'categories' => $gameCategory !== null
                ? [[
                    'id' => (int) $gameCategory->id,
                    'key' => TagCategory::KEY_GAME,
                    'name' => (string) $gameCategory->name($locale),
                ]]
                : [],
            'tags' => $tagSelection->tagsPayloadForActivityPicker(
                Tag::query()->games()->forActivityFormPicker()->get(),
                $locale,
            ),
            'initialSelectedIds' => $this->tag_ids,
            'initialNewTags' => $this->new_tags,
            'strings' => [
                'createTag' => __('Create tag'),
                'auto' => __('ui.tags.auto'),
            ],
        ];

        return view('livewire.activity-proposals.create-player-proposal-form', [
            'activityTagPickerConfig' => $activityTagPickerConfig,
        ]);
    }

    private function resetForm(): void
    {
        $this->tag_ids = [];
        $this->new_tags = [];
        $this->resetValidation();
    }

    private function selectedGameTagCount(): int
    {
        $gameCategoryId = TagCategory::idByKey(TagCategory::KEY_GAME);
        if ($gameCategoryId === null) {
            return 0;
        }

        $count = 0;
        foreach ($this->tag_ids as $rawId) {
            $id = (int) $rawId;
            if ($id <= 0) {
                continue;
            }

            if (Tag::query()->whereKey($id)->where('tag_category_id', $gameCategoryId)->exists()) {
                $count++;
            }
        }

        foreach ($this->new_tags as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ((int) ($row['category_id'] ?? 0) !== $gameCategoryId) {
                continue;
            }

            if (trim((string) ($row['label'] ?? '')) !== '') {
                $count++;
            }
        }

        return $count;
    }

    private function selectedGameTagId(): ?int
    {
        $gameCategoryId = TagCategory::idByKey(TagCategory::KEY_GAME);
        if ($gameCategoryId === null) {
            return null;
        }

        foreach ($this->tag_ids as $rawId) {
            $id = (int) $rawId;
            if ($id <= 0) {
                continue;
            }

            $isGameTag = Tag::query()
                ->whereKey($id)
                ->where('tag_category_id', $gameCategoryId)
                ->exists();

            if ($isGameTag) {
                return $id;
            }
        }

        return null;
    }

    private function selectedNewGameLabel(): ?string
    {
        $gameCategoryId = TagCategory::idByKey(TagCategory::KEY_GAME);
        if ($gameCategoryId === null) {
            return null;
        }

        foreach ($this->new_tags as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ((int) ($row['category_id'] ?? 0) !== $gameCategoryId) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));
            if ($label !== '') {
                return $label;
            }
        }

        return null;
    }
}
