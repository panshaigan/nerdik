<?php

namespace App\View\Components\Ui;

use App\Domain\ActivityBadges\ActivityBadgeItem;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class ActivityBadgeGroup extends Component
{
    public int $collapseAfter;

    /**
     * @param  array<int, ActivityBadgeItem>  $items
     * @param  int|null  $collapseAfter  Max badges before show more/less; null uses config; 0 disables.
     * @param  bool  $pinDecisionSignals  When collapsing, never hide decision/rule chips (count only discovery chips).
     */
    public function __construct(
        public array $items = [],
        public ?string $dataUi = null,
        ?int $collapseAfter = null,
        public bool $pinDecisionSignals = false,
    ) {
        $this->collapseAfter = $collapseAfter ?? (int) config('activity-badges.collapse_after', 6);
    }

    public function shouldCollapse(): bool
    {
        if ($this->collapseAfter <= 0) {
            return false;
        }

        if ($this->pinDecisionSignals) {
            $discoveryCount = 0;
            foreach ($this->items as $item) {
                if (! $item->isDecisionSignal()) {
                    $discoveryCount++;
                }
            }

            return $discoveryCount > $this->collapseAfter;
        }

        return count($this->items) > $this->collapseAfter;
    }

    /**
     * @return list<bool> Parallel to $items — true when the chip is in the collapsed overflow.
     */
    public function overflowFlags(): array
    {
        if (! $this->shouldCollapse()) {
            return array_fill(0, count($this->items), false);
        }

        if (! $this->pinDecisionSignals) {
            $flags = [];
            foreach ($this->items as $index => $_item) {
                $flags[] = $index >= $this->collapseAfter;
            }

            return $flags;
        }

        $flags = [];
        $discoverySeen = 0;
        foreach ($this->items as $item) {
            if ($item->isDecisionSignal()) {
                $flags[] = false;

                continue;
            }

            $flags[] = $discoverySeen >= $this->collapseAfter;
            $discoverySeen++;
        }

        return $flags;
    }

    #[\Override]
    public function render(): View|Closure|string
    {
        return view('components.activity-badges.group');
    }
}
