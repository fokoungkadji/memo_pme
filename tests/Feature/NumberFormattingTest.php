<?php

namespace Tests\Feature;

use App\Livewire\Admin\ShowUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les nombres de quatre chiffres et plus sont écrits à la française (« 1 960 », espace
 * fine insécable) partout où l'utilisateur les lit : soldes, fiche admin, messages d'erreur.
 */
class NumberFormattingTest extends TestCase
{
    use RefreshDatabase;

    private const THOUSANDS = "\u{202F}";

    public function test_the_credits_page_groups_the_thousands_of_each_balance(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => 10, 'credits_balance' => 1950])->save();

        $this->actingAs($user)
            ->get(route('credits.index'))
            ->assertOk()
            ->assertSeeInOrder(['Requêtes disponibles', '1'.self::THOUSANDS.'960'])
            ->assertSeeInOrder(['Requêtes achetées', '1'.self::THOUSANDS.'950']);
    }

    public function test_the_admin_account_page_groups_the_thousands_of_the_credits(): void
    {
        $account = User::factory()->create();
        $account->forceFill(['credits_balance' => 1650, 'free_requests_left' => 1200])->save();

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertSee('1'.self::THOUSANDS.'650')
            ->assertSee('1'.self::THOUSANDS.'200');
    }

    public function test_validation_messages_group_the_thousands_of_their_limits(): void
    {
        $validator = Validator::make(
            ['description' => str_repeat('a', 2001), 'title' => str_repeat('a', 256)],
            ['description' => ['max:2000'], 'title' => ['max:255']],
        );

        $this->assertSame('Le champ description ne doit pas dépasser 2'.self::THOUSANDS.'000 caractères.', $validator->errors()->first('description'));
        $this->assertSame('Le champ titre ne doit pas dépasser 255 caractères.', $validator->errors()->first('title'));
    }

    public function test_a_decimal_limit_is_left_as_it_is(): void
    {
        $validator = Validator::make(['amount' => 20], ['amount' => ['numeric', 'max:10.5']]);

        $this->assertStringContainsString('10.5', $validator->errors()->first('amount'));
    }
}
