<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\UserIndex;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Principal', 'email' => 'admin@example.com']);
    }

    public function test_it_lists_every_account_with_its_status_and_number_of_documents(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        Document::factory()->count(3)->for($alice)->create();
        User::factory()->inactive()->create(['name' => 'Bruno Désactivé']);
        User::factory()->unverified()->create(['name' => 'Chloé Nouvelle']);

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->assertSee('Alice Martin')
            ->assertSee('Bruno Désactivé')
            ->assertSee('Chloé Nouvelle')
            ->assertSee('Désactivé')
            ->assertSee('Email non validé')
            ->assertSee('Administrateur')
            ->assertSee(route('admin.users.show', $alice), false)
            ->assertViewHas('users', fn ($users): bool => $users->firstWhere('id', $alice->id)?->documents_count === 3);
    }

    public function test_it_searches_by_name_or_email(): void
    {
        User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.com']);
        User::factory()->create(['name' => 'Bruno Petit', 'email' => 'bruno@exemple.fr']);

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->set('search', 'martin')
            ->assertSee('Alice Martin')
            ->assertDontSee('Bruno Petit')
            ->set('search', 'exemple.fr')
            ->assertSee('Bruno Petit')
            ->assertDontSee('Alice Martin');
    }

    public function test_a_search_that_looks_like_a_number_is_kept_as_typed_in_the_url(): void
    {
        User::factory()->create(['name' => 'Agence 2.0']);
        User::factory()->create(['name' => 'Agence 20']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['q' => '2.0']))
            ->assertOk()
            ->assertSee('Agence 2.0')
            ->assertDontSee('Agence 20');
    }

    public function test_sql_wildcards_in_the_search_are_taken_literally(): void
    {
        User::factory()->create(['name' => 'Alice Martin']);

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->set('search', '%')
            ->assertDontSee('Alice Martin')
            ->assertSee('Aucun compte ne correspond');
    }

    public function test_it_filters_by_role_status_and_email_verification(): void
    {
        User::factory()->create(['name' => 'Alice Active']);
        User::factory()->inactive()->create(['name' => 'Bruno Inactif']);
        User::factory()->unverified()->create(['name' => 'Chloe Nonvalidee']);

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->set('role', 'admin')
            ->assertSee('Admin Principal')
            ->assertDontSee('Alice Active')
            ->set('role', '')
            ->set('status', 'inactive')
            ->assertSee('Bruno Inactif')
            ->assertDontSee('Alice Active')
            ->set('status', '')
            ->set('verification', 'unverified')
            ->assertSee('Chloe Nonvalidee')
            ->assertDontSee('Alice Active');
    }

    public function test_it_sorts_by_name_and_by_number_of_documents(): void
    {
        $zoe = User::factory()->create(['name' => 'Zoe Derniere']);
        User::factory()->create(['name' => 'Aline Premiere']);
        Document::factory()->count(2)->for($zoe)->create();

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->set('sort', 'name')
            ->assertSeeInOrder(['Admin Principal', 'Aline Premiere', 'Zoe Derniere'])
            ->set('sort', 'documents')
            ->assertSeeInOrder(['Zoe Derniere', 'Admin Principal']);
    }

    public function test_unknown_filter_or_sort_values_are_ignored(): void
    {
        User::factory()->create(['name' => 'Alice Martin']);

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->set('sort', 'password desc; DROP TABLE users')
            ->set('role', 'superadmin')
            ->set('status', 'x')
            ->set('verification', 'y')
            ->assertOk()
            ->assertSee('Alice Martin')
            ->assertSee('Admin Principal');
    }

    public function test_filters_are_read_from_the_url(): void
    {
        User::factory()->inactive()->create(['name' => 'Bruno Inactif']);
        User::factory()->create(['name' => 'Alice Active']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['statut' => 'inactive', 'q' => 'bruno']))
            ->assertOk()
            ->assertSee('Bruno Inactif')
            ->assertDontSee('Alice Active');
    }

    public function test_the_list_is_paginated(): void
    {
        User::factory()->count(UserIndex::PER_PAGE + 5)->create();

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->assertViewHas('users', fn ($users): bool => $users->count() === UserIndex::PER_PAGE && $users->total() === UserIndex::PER_PAGE + 6);
    }

    public function test_no_password_hash_or_token_is_sent_to_the_browser(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(UserIndex::class)
            ->assertDontSee($user->password, false)
            ->assertDontSee((string) $user->remember_token, false);
    }
}
