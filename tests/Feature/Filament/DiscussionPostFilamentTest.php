<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\DiscussionPosts\Pages\ListDiscussionPosts;
use App\Filament\Admin\Resources\DiscussionPosts\Pages\ViewDiscussionPost;
use App\Models\DiscussionPost;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DiscussionPostFilamentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_list_discussion_posts(): void
    {
        $admin = User::factory()->admin()->create();
        $post = DiscussionPost::factory()->create([
            'body' => '<p>Listable discussion message</p>',
        ]);

        Livewire::actingAs($admin)
            ->test(ListDiscussionPosts::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$post])
            ->assertSee('Listable discussion message');
    }

    #[Test]
    public function admin_can_view_discussion_post(): void
    {
        $admin = User::factory()->admin()->create();
        $post = DiscussionPost::factory()->create([
            'body' => '<p>Unique viewable discussion body</p>',
        ]);

        Livewire::actingAs($admin)
            ->test(ViewDiscussionPost::class, ['record' => $post->id])
            ->assertOk()
            ->assertSee('Unique viewable discussion body');
    }

    #[Test]
    public function admin_can_hide_discussion_post_from_table(): void
    {
        $admin = User::factory()->admin()->create();
        $post = DiscussionPost::factory()->create([
            'hidden_at' => null,
        ]);

        Livewire::actingAs($admin)
            ->test(ListDiscussionPosts::class)
            ->callAction(TestAction::make('hide')->table($post))
            ->assertNotified();

        $this->assertNotNull($post->fresh()->hidden_at);
        $this->assertSame($admin->id, $post->fresh()->hidden_by_id);
    }
}
