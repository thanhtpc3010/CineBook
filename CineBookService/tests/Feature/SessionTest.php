<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SessionTest extends TestCase
{
    public function test_guest_session_uses_files_without_a_sessions_database_table(): void
    {
        $directory = storage_path('framework/testing/session-'.bin2hex(random_bytes(8)));
        File::makeDirectory($directory, 0755, true);
        config(['session.driver' => 'file', 'session.files' => $directory]);
        try {
            $this->assertFalse(DB::getSchemaBuilder()->hasTable('sessions'));
            $this->getJson('/api/v1/auth/csrf')->assertOk()->assertJsonStructure(['csrfToken'])->assertCookie(config('session.cookie'));
            $this->getJson('/api/v1/auth/me')->assertUnauthorized();
            $this->assertNotEmpty(File::files($directory));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
