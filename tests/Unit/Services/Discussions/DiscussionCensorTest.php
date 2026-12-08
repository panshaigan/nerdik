<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Discussions;

use App\Models\DiscussionBlockedTerm;
use App\Services\Discussions\DiscussionCensor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DiscussionCensorTest extends TestCase
{
    use RefreshDatabase;

    public function test_masks_whole_words_keeping_first_and_last_letters(): void
    {
        DiscussionBlockedTerm::factory()->create(['word' => 'badword']);

        $masked = app(DiscussionCensor::class)->maskPlainText('This contains BadWord here');

        $this->assertSame('This contains B*****d here', $masked);
    }

    public function test_does_not_mask_substrings_inside_other_words(): void
    {
        DiscussionBlockedTerm::factory()->create(['word' => 'ass']);

        $masked = app(DiscussionCensor::class)->maskPlainText('classic class pass');

        $this->assertSame('classic class pass', $masked);
    }

    public function test_never_masks_wtf(): void
    {
        DiscussionBlockedTerm::factory()->create(['word' => 'wtf']);
        DiscussionBlockedTerm::factory()->create(['word' => 'fuck']);

        $masked = app(DiscussionCensor::class)->maskPlainText('WTF, what the fuck');

        $this->assertSame('WTF, what the f**k', $masked);
    }

    public function test_masks_polish_whole_words(): void
    {
        DiscussionBlockedTerm::factory()->create(['word' => 'kurwa']);

        $masked = app(DiscussionCensor::class)->maskHtml('<p>O kurwa, naprawdę?</p>');

        $this->assertSame('<p>O k***a, naprawdę?</p>', $masked);
    }

    public function test_masks_html_text_nodes_only(): void
    {
        DiscussionBlockedTerm::factory()->create(['word' => 'badword']);

        $masked = app(DiscussionCensor::class)->maskHtml('<p class="badword">badword</p>');

        $this->assertSame('<p class="badword">b*****d</p>', $masked);
    }
}
