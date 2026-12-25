<?php

namespace Tests\Feature\Security;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConversationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_can_read_continue_and_delete_their_conversation(): void
    {
        $owner = User::factory()->create();
        $conversation = Conversation::factory()->for($owner)->create();

        $this->assertTrue($owner->can('viewAny', Conversation::class));
        $this->assertTrue($owner->can('view', $conversation));
        $this->assertTrue($owner->can('update', $conversation));
        $this->assertTrue($owner->can('delete', $conversation));
    }

    public function test_another_user_cannot_read_continue_or_delete_it(): void
    {
        $conversation = Conversation::factory()->create();
        $intruder = User::factory()->create();

        $this->assertFalse($intruder->can('view', $conversation));
        $this->assertFalse($intruder->can('update', $conversation));
        $this->assertFalse($intruder->can('delete', $conversation));
    }

    public function test_an_administrator_has_no_right_on_the_conversations_of_others(): void
    {
        $conversation = Conversation::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->assertFalse($admin->can('view', $conversation));
        $this->assertFalse($admin->can('update', $conversation));
        $this->assertFalse($admin->can('delete', $conversation));
    }

    public function test_an_inactive_owner_loses_access_to_their_conversations(): void
    {
        $owner = User::factory()->inactive()->create();
        $conversation = Conversation::factory()->for($owner)->create();

        $this->assertFalse($owner->can('viewAny', Conversation::class));
        $this->assertFalse($owner->can('view', $conversation));
        $this->assertFalse($owner->can('update', $conversation));
        $this->assertFalse($owner->can('delete', $conversation));
    }
}
