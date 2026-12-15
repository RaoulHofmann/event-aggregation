<?php

namespace Tests\Feature;

use App\Jobs\SendRegistrationAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupabaseAuthTest extends TestCase
{
    use RefreshDatabase;

    private const SUPABASE = 'https://test-ref.supabase.co';

    private const REMOTE_ID = '4f1c2b7e-5b8a-4b1e-9b6f-0c1d2e3f4a5b';

    protected function setUp(): void
    {
        parent::setUp();
        // Tokens carry the sign-in time, so keep it fixed within a test.
        $this->freezeSecond();
        config([
            'services.supabase.url' => self::SUPABASE,
            'services.supabase.publishable_key' => 'sb_publishable_test',
            'services.supabase.secret_key' => 'sb_secret_test',
        ]);
    }

    private function token(array $claims = []): string
    {
        $encode = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return $encode(['alg' => 'ES256', 'typ' => 'JWT']).'.'.$encode($claims + [
            'sub' => self::REMOTE_ID,
            'aal' => 'aal1',
            'amr' => [['method' => 'password', 'timestamp' => now()->timestamp]],
            'session_id' => 'session-1',
        ]).'.signature';
    }

    private function remoteUser(array $overrides = []): array
    {
        return $overrides + [
            'id' => self::REMOTE_ID,
            'email' => 'organiser@example.test',
            'email_confirmed_at' => '2026-12-01T00:00:00Z',
            'user_metadata' => [],
            'factors' => [],
        ];
    }

    /** What the faked Supabase answers for GET /auth/v1/user. */
    private array $remote = [];

    private int $remoteStatus = 200;

    private bool $faked = false;

    private function fakeSupabase(array $user = [], int $status = 200): void
    {
        $this->remote = $this->remoteUser($user);
        $this->remoteStatus = $status;
        if (! $this->faked) {
            $this->faked = true;
            Http::fake([self::SUPABASE.'/auth/v1/user' => fn () => Http::response(
                $this->remoteStatus === 200 ? $this->remote : ['msg' => 'invalid'],
                $this->remoteStatus,
            )]);
        }
    }

    public function test_auth_pages_render_and_fortify_password_routes_are_gone(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login')
            ->where('supabase.url', self::SUPABASE)->where('supabase.key', 'sb_publishable_test'));
        $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
        $this->get('/forgot-password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
        $this->get('/auth/callback')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Callback'));
        $this->get('/reset-password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword'));

        $this->post('/login', ['email' => 'a@example.test', 'password' => 'password'])->assertMethodNotAllowed();
        $this->post('/register', ['email' => 'a@example.test'])->assertMethodNotAllowed();
        $this->get('/two-factor-challenge')->assertNotFound();
        $this->put('/user/password')->assertNotFound();
    }

    public function test_existing_user_is_linked_by_email_and_signed_in(): void
    {
        $user = User::factory()->create(['email' => 'organiser@example.test']);
        $this->fakeSupabase();

        $this->post('/auth/session', ['access_token' => $this->token(), 'remember' => true])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(self::REMOTE_ID, $user->fresh()->supabase_id);
        $this->assertNotNull($user->fresh()->session_epoch);
        Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('apikey', 'sb_publishable_test')
            && $request->hasHeader('Authorization', 'Bearer '.$this->token()));
    }

    public function test_tokens_supabase_rejects_or_that_do_not_match_are_refused(): void
    {
        User::factory()->create(['email' => 'organiser@example.test']);

        $this->fakeSupabase(status: 401);
        $this->post('/auth/session', ['access_token' => $this->token()])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->fakeSupabase();
        $this->post('/auth/session', ['access_token' => $this->token(['sub' => 'someone-else'])])->assertSessionHasErrors('email');
        $this->post('/auth/session', ['access_token' => 'not-a-jwt'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_supabase_outage_shows_a_message_instead_of_an_error(): void
    {
        Http::fake([self::SUPABASE.'/*' => Http::failedConnection()]);

        $this->post('/auth/session', ['access_token' => $this->token()])
            ->assertSessionHasErrors(['email' => 'Sign-in is unavailable right now. Try again in a minute.']);
        $this->assertGuest();
    }

    public function test_unconfirmed_email_and_missing_second_factor_are_refused(): void
    {
        User::factory()->create(['email' => 'organiser@example.test']);

        $this->fakeSupabase(['email_confirmed_at' => null]);
        $this->post('/auth/session', ['access_token' => $this->token()])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->fakeSupabase(['factors' => [['id' => 'factor-1', 'factor_type' => 'totp', 'status' => 'verified']]]);
        $this->post('/auth/session', ['access_token' => $this->token()])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/auth/session', ['access_token' => $this->token(['aal' => 'aal2'])])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_new_people_need_to_accept_the_terms_and_start_pending(): void
    {
        Queue::fake();
        config(['services.resend.key' => 'test-only-resend-key']);

        $this->fakeSupabase(['user_metadata' => ['full_name' => 'Google Person']]);
        $this->post('/auth/session', ['access_token' => $this->token()])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
        Queue::assertNothingPushed();

        $this->post('/auth/session', ['access_token' => $this->token(), 'terms' => true])
            ->assertRedirect(route('account.status'));

        $user = User::sole();
        $this->assertSame('Google Person', $user->name);
        $this->assertSame(User::PENDING, $user->account_status);
        $this->assertSame(self::REMOTE_ID, $user->supabase_id);
        $this->assertNull($user->getRawOriginal('password'));
        Queue::assertPushed(SendRegistrationAlert::class, fn ($job) => $job->userId === $user->id);
    }

    public function test_terms_accepted_at_email_sign_up_creates_the_account(): void
    {
        $this->fakeSupabase(['user_metadata' => ['name' => 'Email Person', 'terms_accepted' => true]]);

        $this->post('/auth/session', ['access_token' => $this->token()])->assertRedirect(route('account.status'));
        $this->assertSame('Email Person', User::sole()->name);
    }

    public function test_email_linked_to_another_supabase_user_is_refused(): void
    {
        User::factory()->create(['email' => 'organiser@example.test'])
            ->forceFill(['supabase_id' => '00000000-0000-4000-8000-000000000000'])->save();
        $this->fakeSupabase();

        $this->post('/auth/session', ['access_token' => $this->token(), 'terms' => true])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_confirmed_email_changes_are_copied_on_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'old@example.test']);
        $user->forceFill(['supabase_id' => self::REMOTE_ID])->save();
        $this->fakeSupabase(['email' => 'New@Example.test']);

        $this->post('/auth/session', ['access_token' => $this->token()])->assertRedirect();
        $this->assertSame('new@example.test', $user->fresh()->email);
    }

    public function test_a_fresh_sign_in_confirms_identity(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['supabase_id' => self::REMOTE_ID])->save();
        $this->actingAs($user);
        $this->fakeSupabase();

        $this->getJson('/user/confirmed-password-status')->assertJson(['confirmed' => false]);

        $stale = $this->token(['amr' => [['method' => 'password', 'timestamp' => now()->subMinutes(30)->timestamp]]]);
        $this->postJson('/user/confirm-password', ['access_token' => $stale])->assertJsonValidationErrors('password');
        $this->postJson('/user/confirm-password', ['access_token' => $this->token(['sub' => 'someone-else'])])->assertJsonValidationErrors('password');

        $this->postJson('/user/confirm-password', ['access_token' => $this->token()])->assertCreated();
        $this->getJson('/user/confirmed-password-status')->assertJson(['confirmed' => true]);
    }

    public function test_logout_ends_the_session(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_signing_out_other_browsers_ends_their_sessions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/user/profile')->assertOk();
        $epoch = $user->fresh()->session_epoch;
        $this->assertNotNull($epoch);

        $rememberToken = $user->fresh()->getRememberToken();
        $this->delete('/user/other-browser-sessions')->assertSessionHasNoErrors();
        $this->assertNotSame($epoch, $user->fresh()->session_epoch);
        $this->assertNotSame($rememberToken, $user->fresh()->getRememberToken());
        $this->get('/user/profile')->assertOk();

        // Another browser still holding the old epoch is signed out.
        $this->withSession(['session_epoch' => $user->id.'|'.$epoch])->get('/user/profile')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_account_deletion_needs_a_recent_confirmation_and_removes_the_supabase_user(): void
    {
        Http::fake([self::SUPABASE.'/auth/v1/admin/users/*' => Http::response([], 200)]);
        $user = User::factory()->create();
        $user->forceFill(['supabase_id' => self::REMOTE_ID])->save();
        $this->actingAs($user);

        $this->delete('/user')->assertSessionHasErrors('password');
        $this->assertNotNull($user->fresh());
        Http::assertNothingSent();

        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->delete('/user');
        $this->assertNull($user->fresh());
        $this->assertGuest();
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'DELETE'
            && $request->url() === self::SUPABASE.'/auth/v1/admin/users/'.self::REMOTE_ID
            && $request->hasHeader('apikey', 'sb_secret_test')
            && ! $request->hasHeader('Authorization'));
    }

    public function test_account_is_kept_when_supabase_cannot_delete_it(): void
    {
        Http::fake([self::SUPABASE.'/auth/v1/admin/users/*' => Http::response(['msg' => 'error'], 500)]);
        $user = User::factory()->create();
        $user->forceFill(['supabase_id' => self::REMOTE_ID])->save();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])->delete('/user')->assertServerError();
        $this->assertNotNull($user->fresh());
    }

    public function test_profile_updates_change_the_name_but_not_the_email(): void
    {
        $this->actingAs($user = User::factory()->create(['email' => 'kept@example.test']));

        $this->put('/user/profile-information', ['name' => 'Test Name', 'email' => 'changed@example.test'])->assertSessionHasNoErrors();

        $this->assertSame('Test Name', $user->fresh()->name);
        $this->assertSame('kept@example.test', $user->fresh()->email);
    }
}
