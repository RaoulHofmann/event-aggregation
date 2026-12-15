<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Supabase Auth asks for a Turnstile token on these forms when CAPTCHA protection is on.
            'turnstileSiteKey' => fn () => $request->routeIs('login', 'register', 'password.request', 'password.confirm', 'profile.show')
                ? config('services.turnstile.site_key') : null,
            // Public values: the browser uses them to talk to Supabase Auth.
            'supabase' => fn () => [
                'url' => config('services.supabase.url'),
                'key' => config('services.supabase.publishable_key'),
            ],
            'legal' => fn () => $request->routeIs('policy.show', 'terms.show') ? [
                'updated' => config($request->routeIs('policy.show') ? 'public-site.privacy_updated' : 'public-site.legal_updated'),
                'email' => filter_var(config('public-site.contact_email'), FILTER_VALIDATE_EMAIL) ?: null,
            ] : null,
            'flash' => ['success' => fn () => $request->session()->get('success'), 'error' => fn () => $request->session()->get('error')],
        ]);
    }
}
