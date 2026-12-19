<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_is_persisted_in_the_database(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseHas('users', ['email' => $user->email]);
    }

    public function test_the_database_supports_the_vector_type(): void
    {
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The VECTOR type needs MariaDB.');
        }

        $row = DB::selectOne('SELECT VEC_ToText(VEC_FromText(?)) AS vector_text', ['[1,2,3]']);

        $this->assertSame('[1,2,3]', $row->vector_text);
    }
}
