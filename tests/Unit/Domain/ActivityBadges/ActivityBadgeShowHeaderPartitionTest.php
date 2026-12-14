<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\ActivityBadges;

use App\Domain\ActivityBadges\ActivityBadgeItem;
use App\Domain\ActivityBadges\ActivityBadgeKind;
use App\Domain\ActivityBadges\ActivityBadgeShowHeaderPartition;
use App\Enums\BadgeSemantic;
use App\Models\TagCategory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ActivityBadgeShowHeaderPartitionTest extends TestCase
{
    #[Test]
    public function it_splits_decision_signals_from_taxonomy_tags(): void
    {
        $approval = new ActivityBadgeItem(
            ActivityBadgeKind::RequiresApproval,
            'meta:requires_approval',
            'Requires approval',
            BadgeSemantic::Info,
        );
        $trigger = new ActivityBadgeItem(
            ActivityBadgeKind::TaxonomyTag,
            'tag:1',
            'Character death',
            BadgeSemantic::Warning,
            tagCategoryKey: TagCategory::KEY_TRIGGER,
        );
        $genre = new ActivityBadgeItem(
            ActivityBadgeKind::TaxonomyTag,
            'tag:2',
            'Science Fiction',
            BadgeSemantic::Neutral,
            tagCategoryKey: TagCategory::KEY_GENRE,
        );
        $type = new ActivityBadgeItem(
            ActivityBadgeKind::ActivityType,
            'activity_type:1',
            'LARP',
            BadgeSemantic::Neutral,
        );

        $partition = ActivityBadgeShowHeaderPartition::partition([
            $approval,
            $trigger,
            $genre,
            $type,
        ]);

        $this->assertSame([$approval, $trigger], $partition['decision']);
        $this->assertSame([$genre, $type], $partition['taxonomy']);
    }

    #[Test]
    public function decision_signal_includes_participation_meta_kinds(): void
    {
        $lottery = new ActivityBadgeItem(
            ActivityBadgeKind::Lottery,
            'meta:lottery',
            'Lottery',
            BadgeSemantic::Info,
        );

        $this->assertTrue($lottery->isDecisionSignal());
        $this->assertFalse((new ActivityBadgeItem(
            ActivityBadgeKind::ActivityType,
            'activity_type:1',
            'RPG',
            BadgeSemantic::Neutral,
        ))->isDecisionSignal());
    }
}
