import { router, usePage } from '@inertiajs/vue3';

// Supabase Auth runs in the browser. Laravel never sees passwords: after a
// sign-in the browser posts the Supabase access token to /auth/session once,
// and Laravel starts its own session from it.

let clientPromise;

export function supabaseConfig() {
    return usePage().props.supabase ?? {};
}

export function getSupabase(config) {
    if (!config?.url || !config?.key) {
        return Promise.reject(new Error('Sign-in is not set up yet. Try again later.'));
    }

    // Loaded on demand so public pages do not download the client.
    clientPromise ??= import('@supabase/supabase-js').then(({ createClient }) =>
        createClient(config.url, config.key, {
            auth: { flowType: 'pkce', persistSession: true, autoRefreshToken: true, detectSessionInUrl: true },
        }),
    );

    return clientPromise;
}

// True when the session still needs a code from an authenticator app.
export async function needsSecondFactor(supabase) {
    const { data, error } = await supabase.auth.mfa.getAuthenticatorAssuranceLevel();
    if (error) throw error;

    return data.nextLevel === 'aal2' && data.currentLevel !== 'aal2';
}

// Hand the current Supabase session to Laravel.
export async function startLaravelSession(supabase, extra = {}, options = {}) {
    const { data } = await supabase.auth.getSession();
    if (!data.session) throw new Error('Your sign-in has expired. Sign in again.');

    return new Promise((resolve, reject) => {
        router.post(route(options.confirm ? 'password.confirm.store' : 'auth.session'), {
            access_token: data.session.access_token,
            ...extra,
        }, {
            onSuccess: resolve,
            onError: (errors) => reject(new Error(Object.values(errors)[0] ?? 'Sign-in failed. Try again.')),
        });
    });
}

// The address Supabase sends people back to after Google or an email link.
export function callbackUrl(next) {
    const url = new URL(route('auth.callback'));
    if (next) url.searchParams.set('next', next);

    return url.toString();
}

// Sign out of Supabase in this browser, then end the Laravel session.
export async function signOut(config) {
    try {
        const supabase = await getSupabase(config);
        await supabase.auth.signOut({ scope: 'local' });
    } catch {
        // Still end the Laravel session if Supabase is unreachable.
    }
    router.post(route('logout'));
}

export function friendlyError(error) {
    const messages = {
        invalid_credentials: 'That email and password do not match.',
        email_not_confirmed: 'Confirm your email address first. Check your inbox for the link.',
        captcha_failed: 'Complete the spam check and try again.',
        over_email_send_rate_limit: 'Too many emails sent. Wait a few minutes and try again.',
        over_request_rate_limit: 'Too many attempts. Wait a few minutes and try again.',
        weak_password: 'Choose a longer password that is harder to guess.',
        same_password: 'Choose a password you have not used here before.',
        mfa_verification_failed: 'That code did not work. Check your authenticator app and try again.',
        reauthentication_needed: 'Sign in again before changing your password.',
    };

    return messages[error?.code] ?? error?.message ?? 'Something went wrong. Try again.';
}
