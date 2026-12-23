<?php

namespace Tests\Feature\Documents;

use App\Livewire\Documents\DocumentIndex;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_is_shown_to_a_verified_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertOk()
            ->assertSeeLivewire(DocumentIndex::class);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('documents.index'))->assertRedirect(route('login'));
    }

    public function test_an_unverified_user_must_validate_their_email_first(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('documents.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_a_user_only_sees_their_own_documents(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Mon contrat']);
        Document::factory()->create(['title' => 'Contrat du voisin']);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->assertSee('Mon contrat')
            ->assertDontSee('Contrat du voisin');
    }

    public function test_a_friendly_message_is_shown_when_there_is_no_document(): void
    {
        Document::factory()->create();

        Livewire::actingAs(User::factory()->create())
            ->test(DocumentIndex::class)
            ->assertSee('Vous n’avez encore aucun document');
    }

    public function test_documents_can_be_searched_by_title(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Contrat de maintenance']);
        Document::factory()->for($user)->create(['title' => 'Facture de janvier']);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->set('search', 'contrat')
            ->assertSee('Contrat de maintenance')
            ->assertDontSee('Facture de janvier');
    }

    public function test_the_search_never_reaches_documents_of_other_users(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Facture de janvier']);
        Document::factory()->create(['title' => 'Contrat du voisin']);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->set('search', 'Contrat')
            ->assertDontSee('Contrat du voisin')
            ->assertSee('Aucun document ne correspond à votre recherche.');
    }

    public function test_like_wildcards_in_the_search_are_taken_literally(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Remise 10% clients']);
        Document::factory()->for($user)->create(['title' => 'Remise 100 euros']);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->set('search', '10%')
            ->assertSee('Remise 10% clients')
            ->assertDontSee('Remise 100 euros');
    }

    public function test_documents_are_sorted_newest_first_by_default(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Ancien', 'created_at' => now()->subDays(3)]);
        Document::factory()->for($user)->create(['title' => 'Nouveau', 'created_at' => now()]);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->assertSeeInOrder(['Nouveau', 'Ancien']);
    }

    public function test_documents_can_be_sorted_oldest_first(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Ancien', 'created_at' => now()->subDays(3)]);
        Document::factory()->for($user)->create(['title' => 'Nouveau', 'created_at' => now()]);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->set('sort', 'oldest')
            ->assertSeeInOrder(['Ancien', 'Nouveau']);
    }

    public function test_an_unknown_sort_falls_back_to_newest_first(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Ancien', 'created_at' => now()->subDays(3)]);
        Document::factory()->for($user)->create(['title' => 'Nouveau', 'created_at' => now()]);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->set('sort', 'title; DROP TABLE documents')
            ->assertSeeInOrder(['Nouveau', 'Ancien']);
    }

    public function test_the_list_is_paginated(): void
    {
        config(['documents.per_page' => 2]);
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Document A', 'created_at' => now()->subDays(3)]);
        Document::factory()->for($user)->create(['title' => 'Document B', 'created_at' => now()->subDays(2)]);
        Document::factory()->for($user)->create(['title' => 'Document C', 'created_at' => now()->subDay()]);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->assertSee(['Document C', 'Document B'])
            ->assertDontSee('Document A')
            ->call('gotoPage', 2)
            ->assertSee('Document A')
            ->assertDontSee('Document C');
    }

    public function test_a_new_search_goes_back_to_the_first_page(): void
    {
        config(['documents.per_page' => 1]);
        $user = User::factory()->create();
        Document::factory()->for($user)->count(2)->create(['title' => 'Contrat']);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->call('gotoPage', 2)
            ->set('search', 'Contrat')
            ->assertSet('paginators.page', 1);
    }

    public function test_a_page_past_the_last_one_shows_the_last_page(): void
    {
        config(['documents.per_page' => 2]);
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['title' => 'Document A', 'created_at' => now()->subDays(3)]);
        Document::factory()->for($user)->create(['title' => 'Document B', 'created_at' => now()->subDays(2)]);
        Document::factory()->for($user)->create(['title' => 'Document C', 'created_at' => now()->subDay()]);

        Livewire::actingAs($user)
            ->test(DocumentIndex::class)
            ->call('gotoPage', 5)
            ->assertSee('Document A')
            ->assertDontSee('Vous n’avez encore aucun document');
    }

    public function test_the_pagination_is_in_french(): void
    {
        config(['documents.per_page' => 2]);
        $user = User::factory()->create();
        Document::factory()->for($user)->count(3)->create();

        $this->actingAs($user)
            ->get(route('documents.index'))
            ->assertOk()
            ->assertSee('Résultats 1 à 2 sur 3')
            ->assertSee('aria-label="Pagination"', false)
            ->assertSee('aria-label="Aller à la page 2"', false)
            ->assertSee('aria-label="Page suivante"', false)
            ->assertDontSee(['Showing', 'results', 'Go to page', 'Pagination Navigation']);
    }

    public function test_the_pagination_follows_the_light_theme_of_the_application(): void
    {
        config(['documents.per_page' => 2]);
        $user = User::factory()->create();
        Document::factory()->for($user)->count(3)->create();

        $html = (string) $this->actingAs($user)->get(route('documents.index'))->getContent();

        $this->assertStringNotContainsString('dark:', $html);
        $this->assertStringNotContainsString('&amp;laquo;', $html);
        $this->assertStringNotContainsString('&amp;raquo;', $html);
    }

    public function test_a_very_long_file_name_cannot_widen_the_page_on_a_phone(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create(['original_name' => str_repeat('nom-de-fichier-tres-long-', 9).'.pdf']);

        $html = (string) $this->actingAs($user)->get(route('documents.index'))->getContent();

        // Colonne unique en minmax(0, 1fr) et enfants min-w-0 : le nom tronqué (truncate) ne
        // peut plus imposer sa largeur à la grille.
        $this->assertStringContainsString('class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3"', $html);
        $this->assertMatchesRegularExpression('/<section class="min-w-0 lg:col-span-2"/', $html);
        $this->assertMatchesRegularExpression('/class="[^"]*min-w-0[^"]*lg:col-span-1/', $html);
    }
}
