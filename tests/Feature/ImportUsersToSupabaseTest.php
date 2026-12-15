<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportUsersToSupabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.supabase.url' => 'https://test-ref.supabase.co', 'services.supabase.secret_key' => 'legacy.service.jwt']);
    }

    public function test_dry_run_changes_nothing(): void
    {
        Http::fake();
        User::factory()->create(['email' => 'one@example.test']);

        $this->artisan('eventjunction:import-users-to-supabase --dry-run')
            ->expectsOutputToContain('Would import #')
            ->assertSuccessful();
        Http::assertNothingSent();
        $this->assertNull(User::sole()->supabase_id);
    }

    public function test_users_are_imported_with_their_password_hash(): void
    {
        $linked = User::factory()->create(['email' => 'linked@example.test']);
        $linked->forceFill(['supabase_id' => '11111111-1111-4111-8111-111111111111'])->save();
        $user = User::factory()->create(['email' => 'one@example.test', 'name' => 'One']);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $existing = User::factory()->create(['email' => 'exists@example.test']);
        Http::fake(['https://test-ref.supabase.co/auth/v1/admin/users' => Http::sequence()
            ->push(['id' => '22222222-2222-4222-8222-222222222222'], 200)
            ->push(['error_code' => 'email_exists', 'msg' => 'exists'], 422)]);

        $this->artisan('eventjunction:import-users-to-supabase')
            ->expectsOutputToContain('Imported #'.$user->id)
            ->expectsOutputToContain('already in Supabase')
            ->expectsOutputToContain('one@example.test')
            ->assertSuccessful();

        $this->assertSame('22222222-2222-4222-8222-222222222222', $user->fresh()->supabase_id);
        $this->assertNull($existing->fresh()->supabase_id);
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request) => $request['email'] === 'one@example.test'
            && $request['password_hash'] === $user->getRawOriginal('password')
            && $request['email_confirm'] === true
            && $request['user_metadata']['name'] === 'One'
            && $request->hasHeader('Authorization', 'Bearer legacy.service.jwt'));
    }

    public function test_it_needs_the_secret_key(): void
    {
        config(['services.supabase.secret_key' => null]);
        User::factory()->create();

        $this->artisan('eventjunction:import-users-to-supabase')->assertFailed();
    }
}
