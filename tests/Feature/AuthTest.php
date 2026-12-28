<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_and_register_pages_render_for_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Log in')
            ->assertSee('autocomplete="email"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('New here?');

        $this->get('/register')
            ->assertOk()
            ->assertSee('Create your account')
            ->assertSee('autocomplete="email"', false)
            ->assertSee('autocomplete="new-password"', false)
            ->assertSee('Already have an account?');
    }

    public function test_user_can_register_and_password_is_hashed(): void
    {
        $email = 'NewOwner_'.Str::lower(Str::random(6)).'@Example.com';
        $plainPassword = 'Password1';

        $response = $this->post('/register', [
            'name' => 'Aarav Kulkarni',
            'email' => $email,
            'password' => $plainPassword,
            'password_confirmation' => $plainPassword,
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('status');

        $expectedEmail = Str::lower($email);
        $user = User::query()->where('email', $expectedEmail)->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Aarav Kulkarni', $user->name);
        $this->assertSame($expectedEmail, $user->email);
        $this->assertNotSame($plainPassword, $user->password);
        $this->assertTrue(Hash::check($plainPassword, $user->password));
    }

    public function test_registration_validation_rejects_duplicate_email_and_weak_or_mismatched_passwords(): void
    {
        $existing = User::factory()->create([
            'email' => 'taken@example.com',
        ]);

        $this->post('/register', [
            'name' => 'Someone Else',
            'email' => strtoupper($existing->email),
            'password' => 'StrongPass1',
            'password_confirmation' => 'StrongPass1',
        ])->assertSessionHasErrors(['email']);

        $this->post('/register', [
            'name' => 'Short Pass User',
            'email' => 'short@example.com',
            'password' => 'Ab1',
            'password_confirmation' => 'Ab1',
        ])->assertSessionHasErrors(['password']);

        $this->post('/register', [
            'name' => 'No Number User',
            'email' => 'nonumber@example.com',
            'password' => 'NoNumbersHere',
            'password_confirmation' => 'NoNumbersHere',
        ])->assertSessionHasErrors(['password']);

        $this->post('/register', [
            'name' => 'Mismatch User',
            'email' => 'mismatch@example.com',
            'password' => 'StrongPass1',
            'password_confirmation' => 'DifferentPass1',
        ])->assertSessionHasErrors(['password']);

        $this->assertGuest();
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'password' => 'ValidPass1',
        ]);

        $oldSessionId = session()->getId();

        $response = $this->post('/login', [
            'email' => 'OWNER@example.com',
            'password' => 'ValidPass1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('status');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_wrong_password_and_unknown_email_show_single_generic_error_and_keep_email(): void
    {
        $user = User::factory()->create([
            'email' => 'real@example.com',
            'password' => 'CorrectPass1',
        ]);

        $wrongResponse = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'WrongPass1',
        ]);

        $wrongResponse
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Email or password is incorrect'])
            ->assertSessionHasInput('email', $user->email);

        $this->assertGuest();

        $unknownResponse = $this->from('/login')->post('/login', [
            'email' => 'nobody@example.com',
            'password' => 'WrongPass1',
        ]);

        $unknownResponse
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Email or password is incorrect'])
            ->assertSessionHasInput('email', 'nobody@example.com');

        $this->assertGuest();
    }

    public function test_remember_me_sets_recaller_cookie_and_token(): void
    {
        $user = User::factory()->create([
            'email' => 'remember@example.com',
            'password' => 'Remember1',
            'remember_token' => null,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'Remember1',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertCookie(Auth::guard()->getRecallerName());
        $this->assertNotEmpty($user->fresh()->remember_token);
    }

    public function test_guest_is_redirected_from_dashboard_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_logged_in_user_is_redirected_away_from_login_and_register(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/login')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/register')->assertRedirect('/dashboard');
    }

    public function test_logout_invalidates_session_and_redirects_to_start(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('projects.create'))
            ->assertSessionHas('status');

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'limited@example.com',
            'password' => 'CorrectPass1',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', [
                'email' => $user->email,
                'password' => 'WrongPass1',
            ])->assertSessionHasErrors(['email' => 'Email or password is incorrect']);
        }

        $blocked = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'CorrectPass1',
        ]);

        $blocked->assertRedirect('/login');
        $errorMessage = (string) session('errors')->first('email');
        $this->assertStringContainsString('Too many login attempts', $errorMessage);
        $this->assertMatchesRegularExpression('/\d+\s+second/', $errorMessage);
        $this->assertGuest();
    }

    public function test_project_created_by_logged_in_user_saves_user_id_and_guest_project_stays_null(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->actingAs($user)->post('/projects', [
            'business_name' => 'Owned Bakery '.Str::random(5),
            'city' => 'Pune',
        ])->assertRedirect();

        $owned = Project::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertSame($user->id, $owned->user_id);

        Auth::logout();

        $guestName = 'Guest Florist '.Str::random(5);
        $this->post('/projects', [
            'business_name' => $guestName,
            'city' => 'Mumbai',
        ])->assertRedirect();

        $guestProject = Project::query()->where('business_name', $guestName)->firstOrFail();
        $this->assertNull($guestProject->user_id);
    }

    public function test_dashboard_shows_only_current_users_projects_and_empty_state(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Sharma']);
        $bob = User::factory()->create(['name' => 'Bob Verma']);

        $aliceProject = Project::create([
            'user_id' => $alice->id,
            'business_name' => 'Alice Yoga Studio',
            'city' => 'Pune',
            'status' => 'review',
        ]);

        Project::create([
            'user_id' => $bob->id,
            'business_name' => 'Bob Hardware Depot',
            'city' => 'Delhi',
            'status' => 'published',
        ]);

        Project::create([
            'user_id' => null,
            'business_name' => 'Anonymous Cafe',
            'city' => 'Goa',
            'status' => 'draft',
        ]);

        $this->actingAs($alice)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Alice Sharma')
            ->assertSee('Alice Yoga Studio')
            ->assertSee('Pune')
            ->assertSee(route('projects.show', $aliceProject->token), false)
            ->assertDontSee('Bob Hardware Depot')
            ->assertDontSee('Anonymous Cafe');

        $emptyUser = User::factory()->create(['name' => 'New User']);

        $this->actingAs($emptyUser)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Create your first website');
    }

    public function test_guest_can_still_access_start_project_token_and_published_site_routes(): void
    {
        $project = Project::create([
            'user_id' => null,
            'business_name' => 'Public Demo Bakery',
            'city' => 'Pune',
            'status' => 'reading',
        ]);

        $slug = 'public-demo-bakery-'.Str::lower(Str::random(6));
        $site = Site::create([
            'project_id' => $project->id,
            'slug' => $slug,
            'theme' => 'fresh-minimal',
            'trust_score' => 100.00,
            'published_at' => now(),
        ]);

        Section::create([
            'site_id' => $site->id,
            'type' => 'hero',
            'position' => 1,
            'visible' => true,
            'content_json' => [
                'headline' => 'Public Demo Bakery',
                'subheadline' => 'Freshly baked in Pune',
            ],
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Log in')
            ->assertSee('Register');

        $this->get("/p/{$project->token}")
            ->assertRedirect(route('projects.sources', $project->token));

        $this->get(route('projects.sources', $project->token))
            ->assertOk()
            ->assertSee('Public Demo Bakery');

        $this->get("/s/{$slug}")
            ->assertOk()
            ->assertSee('Public Demo Bakery');
    }
}
