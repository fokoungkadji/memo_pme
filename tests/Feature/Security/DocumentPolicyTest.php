<?php

namespace Tests\Feature\Security;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_can_do_everything_with_their_document(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create();

        $this->assertTrue($owner->can('viewAny', Document::class));
        $this->assertTrue($owner->can('create', Document::class));
        $this->assertTrue($owner->can('view', $document));
        $this->assertTrue($owner->can('update', $document));
        $this->assertTrue($owner->can('delete', $document));
    }

    public function test_another_user_cannot_touch_the_document(): void
    {
        $document = Document::factory()->create();
        $intruder = User::factory()->create();

        $this->assertFalse($intruder->can('view', $document));
        $this->assertFalse($intruder->can('update', $document));
        $this->assertFalse($intruder->can('delete', $document));
    }

    public function test_an_active_admin_can_view_and_delete_but_not_edit_a_document(): void
    {
        $document = Document::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->assertTrue($admin->can('view', $document));
        $this->assertTrue($admin->can('delete', $document));
        $this->assertFalse($admin->can('update', $document));
    }

    public function test_an_inactive_admin_has_no_rights_on_other_documents(): void
    {
        $document = Document::factory()->create();
        $admin = User::factory()->admin()->inactive()->create();

        $this->assertFalse($admin->can('view', $document));
        $this->assertFalse($admin->can('delete', $document));
    }

    public function test_an_inactive_owner_loses_access_to_their_documents(): void
    {
        $owner = User::factory()->inactive()->create();
        $document = Document::factory()->for($owner)->create();

        $this->assertFalse($owner->can('viewAny', Document::class));
        $this->assertFalse($owner->can('view', $document));
        $this->assertFalse($owner->can('delete', $document));
    }

    public function test_an_unverified_user_cannot_add_documents(): void
    {
        $this->assertFalse(User::factory()->unverified()->create()->can('create', Document::class));
    }
}
