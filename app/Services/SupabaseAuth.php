<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to Supabase Auth (GoTrue).
 *
 * Access tokens are checked by asking Supabase for the user they belong to,
 * so a token is only trusted once Supabase has accepted it. This also catches
 * sessions that were signed out or users that were deleted.
 */
class SupabaseAuth
{
    public function configured(): bool
    {
        return filled(config('services.supabase.url')) && filled(config('services.supabase.publishable_key'));
    }

    /**
     * Verify an access token with Supabase and return its user and claims.
     *
     * @return array{user: array<string, mixed>, claims: array<string, mixed>}|null
     */
    public function verify(string $accessToken): ?array
    {
        if (! $this->configured() || strlen($accessToken) > 8192 || substr_count($accessToken, '.') !== 2) {
            return null;
        }

        $response = $this->request(config('services.supabase.publishable_key'))
            ->withToken($accessToken)
            ->get('/auth/v1/user');

        if (! $response->successful() || ! is_string($response->json('id'))) {
            return null;
        }

        $claims = $this->claims($accessToken);
        if ($claims === null || ($claims['sub'] ?? null) !== $response->json('id')) {
            return null;
        }

        return ['user' => $response->json(), 'claims' => $claims];
    }

    /**
     * Read a token's payload. Only call this for a token Supabase has accepted.
     *
     * @return array<string, mixed>|null
     */
    public function claims(string $accessToken): ?array
    {
        $payload = explode('.', $accessToken)[1] ?? '';
        $json = base64_decode(strtr($payload, '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) ? $claims : null;
    }

    /**
     * When the user most recently proved who they are (password, OAuth, OTP…).
     */
    public function lastAuthenticatedAt(array $claims): ?int
    {
        $times = array_filter(array_map(
            fn ($entry) => is_array($entry) && is_int($entry['timestamp'] ?? null) ? $entry['timestamp'] : null,
            is_array($claims['amr'] ?? null) ? $claims['amr'] : [],
        ));

        return $times ? max($times) : null;
    }

    /**
     * Whether the user has a verified second factor, so sign-in must reach aal2.
     */
    public function requiresSecondFactor(array $user): bool
    {
        foreach (is_array($user['factors'] ?? null) ? $user['factors'] : [] as $factor) {
            if (is_array($factor) && ($factor['status'] ?? null) === 'verified') {
                return true;
            }
        }

        return false;
    }

    /**
     * Create a user with the admin API. Returns the response so callers can
     * report why a user was skipped.
     */
    public function createUser(array $attributes): Response
    {
        return $this->admin()->post('/auth/v1/admin/users', $attributes);
    }

    public function deleteUser(string $id): void
    {
        $response = $this->admin()->delete('/auth/v1/admin/users/'.rawurlencode($id));

        if (! $response->successful() && $response->status() !== 404) {
            throw new RuntimeException('Supabase could not delete the user ('.$response->status().').');
        }
    }

    public function hasSecretKey(): bool
    {
        return filled(config('services.supabase.url')) && filled(config('services.supabase.secret_key'));
    }

    private function admin(): PendingRequest
    {
        throw_unless($this->hasSecretKey(), RuntimeException::class, 'SUPABASE_SECRET_KEY is not set.');
        $key = config('services.supabase.secret_key');
        $request = $this->request($key);

        // Legacy service_role keys are JWTs and also go in the Authorization header.
        // New sb_secret_ keys are sent in the apikey header only.
        return str_starts_with($key, 'sb_secret_') ? $request : $request->withToken($key);
    }

    private function request(string $key): PendingRequest
    {
        $url = rtrim((string) config('services.supabase.url'), '/');
        throw_unless(preg_match('~^https://[a-z0-9-]+\.supabase\.co$~D', $url), RuntimeException::class, 'SUPABASE_URL is invalid.');

        return Http::baseUrl($url)
            ->withHeaders(['apikey' => $key])
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(3)
            ->timeout(8);
    }
}
