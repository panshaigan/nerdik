<?php

namespace App\Domain\ActivityBadges;

use App\Enums\BadgeSemantic;
use App\Models\TagCategory;

final readonly class ActivityBadgeItem
{
    public function __construct(
        public ActivityBadgeKind $kind,
        public string $key,
        public string $label,
        public BadgeSemantic $semantic,
        public ?string $icon = null,
        public bool $outline = false,
        public bool $normalWrap = false,
        public ?string $dataUi = null,
        public ?string $title = null,
        public ?string $tagCategoryKey = null,
    ) {}

    public function isDecisionSignal(): bool
    {
        if ($this->kind === ActivityBadgeKind::TaxonomyTag) {
            return $this->tagCategoryKey === TagCategory::KEY_TRIGGER;
        }

        return match ($this->kind) {
            ActivityBadgeKind::RequiresApproval,
            ActivityBadgeKind::Lottery,
            ActivityBadgeKind::AllowsObservers,
            ActivityBadgeKind::CollectFamiliarity,
            ActivityBadgeKind::MinimumAge => true,
            default => false,
        };
    }
}
