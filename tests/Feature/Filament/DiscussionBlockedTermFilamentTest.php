<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\DiscussionBlockedTerms\Pages\ManageDiscussionBlockedTerms;
use App\Models\DiscussionBlockedTerm;
use App\Models\User;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DiscussionBlockedTermFilamentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_list_blocked_words(): void
    {
        $admin = User::factory()->admin()->create();
        $terms = DiscussionBlockedTerm::factory()->count(2)->create();

        Livewire::actingAs($admin)
            ->test(ManageDiscussionBlockedTerms::class)
            ->assertCanSeeTableRecords($terms);
    }

    #[Test]
    public function admin_can_create_blocked_word(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(ManageDiscussionBlockedTerms::class)
            ->callAction(CreateAction::class, [
                'word' => 'BadWord',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertDatabaseHas('discussion_blocked_terms', [
            'word' => 'badword',
        ]);
    }
}
