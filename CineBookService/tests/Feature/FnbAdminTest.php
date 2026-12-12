<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FnbAdminTest extends TestCase
{
    private ?string $schema = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CINEBOOK_TEST_PG') !== '1') {
            $this->markTestSkipped('Requires isolated local PostgreSQL fixture.');
        }
        $this->schema = 'fnb_test_'.bin2hex(random_bytes(8));
        config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 55432, 'database' => 'cinebook_test',
            'username' => 'cinebook_test', 'password' => '', 'charset' => 'utf8', 'prefix' => '', 'search_path' => $this->schema, 'sslmode' => 'disable',
        ]]);
        DB::purge('pgsql');
        DB::statement('CREATE SCHEMA '.$this->schema);
        DB::unprepared(file_get_contents(base_path('tests/Support/schema.sql')));
        DB::table('roles')->insert([['roleid' => 1, 'rolename' => 'customer'], ['roleid' => 2, 'rolename' => 'admin']]);
        foreach ([1, 2] as $id) {
            DB::table('users')->insert(['userid' => $id, 'roleid' => $id, 'fullname' => 'User', 'email' => "user$id@test.local", 'passwordhash' => Hash::make('password')]);
        }
    }

    protected function tearDown(): void
    {
        try {
            if ($this->schema) {
                DB::statement('DROP SCHEMA '.$this->schema.' CASCADE');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_admin_crud_and_public_visibility(): void
    {
        $item = ['itemname' => 'Popcorn', 'category' => 'Food', 'price' => 35000, 'imageurl' => null, 'isactive' => true];
        $this->postJson('/api/v1/admin/fnb/items', $item)->assertUnauthorized();
        $this->actingAs(User::findOrFail(1))->postJson('/api/v1/admin/fnb/items', $item)->assertForbidden();
        $this->actingAs(User::findOrFail(2))->postJson('/api/v1/admin/fnb/items', $item)->assertOk();
        $id = DB::table('fooditems')->value('foodid');
        $combo = ['comboname' => 'Combo', 'price' => 50000, 'imageurl' => null, 'isactive' => true, 'items' => [['foodid' => $id, 'quantity' => 1]]];
        $this->postJson('/api/v1/admin/fnb/combos', $combo)->assertOk();
        $comboId = DB::table('combos')->value('comboid');
        $this->deleteJson('/api/v1/admin/fnb/items/'.$id)->assertUnprocessable();
        $item['isactive'] = false;
        $this->putJson('/api/v1/admin/fnb/items/'.$id, $item)->assertOk();
        $this->getJson('/api/v1/fnb/menu')->assertJsonCount(0, 'data.items')->assertJsonCount(0, 'data.combos');
        $this->putJson('/api/v1/admin/fnb/combos/'.$comboId, $combo)->assertUnprocessable();
        $this->deleteJson('/api/v1/admin/fnb/combos/'.$comboId)->assertOk();
        $this->deleteJson('/api/v1/admin/fnb/items/'.$id)->assertOk();
    }

    public function test_booked_combo_cannot_be_deleted_or_have_its_contents_changed(): void
    {
        $this->actingAs(User::findOrFail(2));
        $item = ['itemname' => 'Popcorn', 'category' => 'Food', 'price' => 35000, 'imageurl' => null, 'isactive' => true];
        $this->postJson('/api/v1/admin/fnb/items', $item)->assertOk();
        $id = DB::table('fooditems')->value('foodid');
        $combo = ['comboname' => 'Combo', 'price' => 50000, 'imageurl' => null, 'isactive' => true, 'items' => [['foodid' => $id, 'quantity' => 1]]];
        $this->postJson('/api/v1/admin/fnb/combos', $combo)->assertOk();
        $comboId = DB::table('combos')->value('comboid');
        DB::table('bookingfnb')->insert(['bookingid' => null, 'comboid' => $comboId, 'quantity' => 1, 'unitprice' => 50000]);
        $this->deleteJson('/api/v1/admin/fnb/combos/'.$comboId)->assertUnprocessable();
        $combo['items'][0]['quantity'] = 2;
        $this->putJson('/api/v1/admin/fnb/combos/'.$comboId, $combo)->assertUnprocessable();
        $item['itemname'] = 'New name';
        $this->putJson('/api/v1/admin/fnb/items/'.$id, $item)->assertUnprocessable();
    }
}
