<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_added_to_application_responses(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
    }

    public function test_internal_project_documents_require_authentication(): void
    {
        $this->get('/companies-house/sandbox-requirements/download')->assertRedirect('/login');
        $this->get('/companies-house/project-clarifications/download')->assertRedirect('/login');
    }

    public function test_session_data_is_encrypted_and_cookie_flags_are_secure_by_default(): void
    {
        $this->assertTrue(config('session.encrypt'));
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    public function test_privileged_user_roles_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();
        $user->fill(['is_admin' => true, 'is_accountant' => true])->save();

        $this->assertFalse($user->fresh()->is_admin);
        $this->assertFalse($user->fresh()->is_accountant);
    }

    public function test_authenticated_pages_are_not_cached(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }
}
