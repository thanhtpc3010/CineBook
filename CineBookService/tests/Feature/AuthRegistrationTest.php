<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('roleid');
            $table->string('rolename')->unique();
        });
        Schema::create('membership_tiers', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('benefits')->nullable();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('userid');
            $table->integer('roleid');
            $table->integer('membership_tier_id');
            $table->string('fullname');
            $table->string('email')->unique();
            $table->string('phonenumber')->unique();
            $table->string('passwordhash');
            $table->boolean('isactive');
        });
        DB::table('roles')->insert(['rolename' => 'customer']);
        DB::table('membership_tiers')->insert(['code' => 'STANDARD', 'name' => 'Standard']);
    }

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'fullName' => 'Nguyễn Văn An',
            'email' => 'customer@example.test',
            'phoneNumber' => '0901234567',
            'password' => 'Customer123!',
            'passwordConfirmation' => 'Customer123!',
        ], $overrides);
    }

    public function test_registration_creates_a_customer_who_can_log_in(): void
    {
        $values = $this->registration(['email' => ' Customer@Example.Test ', 'roleid' => 99]);
        $this->postJson('/api/v1/auth/register', $values)->assertCreated();
        $user = DB::table('users')->sole();
        $this->assertSame('customer@example.test', $user->email);
        $this->assertSame(1, $user->roleid);
        $this->assertSame(1, $user->membership_tier_id);
        $this->assertTrue(Hash::check($values['password'], $user->passwordhash));
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $values['password']])->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $user->email)->assertJsonPath('data.isAdmin', false)->assertJsonPath('data.membership.code', 'STANDARD');
    }

    public function test_duplicate_phone_returns_a_field_error_without_creating_an_account(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->registration(['email' => 'another@example.test']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phoneNumber')
            ->assertJsonPath('errors.phoneNumber.0', 'Số điện thoại này đã được đăng ký. Vui lòng dùng số khác hoặc đăng nhập.');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_duplicate_email_is_detected_regardless_of_case(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())->assertCreated();
        $this->postJson('/api/v1/auth/register', $this->registration(['email' => 'CUSTOMER@EXAMPLE.TEST', 'phoneNumber' => '0901234568']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_mismatched_password_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['passwordConfirmation' => 'Different123!']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('users', 0);
    }
}
