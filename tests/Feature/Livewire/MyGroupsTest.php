<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Groups\MyGroups;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MyGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_query_param_opens_create_modal(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->withQueryParams(['create' => '1'])
            ->test(MyGroups::class)
            ->assertSet('createModalOpen', true);
    }

    public function test_create_modal_stays_closed_without_query_param(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(MyGroups::class)
            ->assertSet('createModalOpen', false);
    }
}
