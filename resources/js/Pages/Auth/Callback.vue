<script setup>
import { onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import InputError from '@/Components/InputError.vue';
import MfaChallenge from '@/Components/MfaChallenge.vue';
import { friendlyError, getSupabase, needsSecondFactor, startLaravelSession, supabaseConfig } from '@/Lib/supabase';

// Supabase sends people here after Google sign-in, email confirmation and
// email changes. The Supabase client finishes the sign-in from the URL,
// then the session is handed to Laravel.
const config = supabaseConfig();
const error = ref('');
const client = ref(null);
const next = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('next');

const finish = async (supabase) => {
    const extra = {};
    if (next !== 'confirm') {
        extra.remember = sessionStorage.getItem('ej_remember') === '1';
        // The terms box is ticked on the register page before going to Google.
        if (sessionStorage.getItem('ej_terms_accepted') === '1') extra.terms = true;
    }
    try {
        await startLaravelSession(supabase, extra, { confirm: next === 'confirm' });
        sessionStorage.removeItem('ej_remember');
        sessionStorage.removeItem('ej_terms_accepted');
    } catch (e) {
        error.value = e.message;
    }
};

onMounted(async () => {
    const params = new URLSearchParams(window.location.search + '&' + window.location.hash.slice(1));
    if (params.get('error_description')) {
        error.value = params.get('error_description');
        return;
    }
    try {
        const supabase = await getSupabase(config);
        // Resolves once the client has exchanged the code in the URL.
        const { data, error: sessionError } = await supabase.auth.getSession();
        if (sessionError) throw sessionError;
        if (!data.session) throw new Error('This link has expired or was already used. Sign in again.');
        if (await needsSecondFactor(supabase)) {
            client.value = supabase;
            return;
        }
        await finish(supabase);
    } catch (e) {
        error.value = friendlyError(e);
    }
});
</script>

<template>
    <Head title="Signing in" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <template v-if="error">
            <h1 class="mb-2 text-2xl font-semibold text-slate-950">Sign-in didn't finish</h1>
            <InputError :message="error" />
            <p class="mt-6 text-sm">
                <Link :href="route('login')" class="font-semibold text-emerald-700">Back to sign in</Link>
                <span class="text-slate-400"> · </span>
                <Link :href="route('register')" class="font-semibold text-emerald-700">Create an account</Link>
            </p>
        </template>
        <template v-else-if="client">
            <h1 class="mb-2 text-2xl font-semibold text-slate-950">Two-step sign-in</h1>
            <MfaChallenge :supabase="client" @verified="finish(client)" />
        </template>
        <p v-else class="text-sm text-slate-600" role="status">Signing you in…</p>
    </AuthenticationCard>
</template>
