<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import Checkbox from '@/Components/Checkbox.vue';
import GoogleSignInButton from '@/Components/GoogleSignInButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import MfaChallenge from '@/Components/MfaChallenge.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { callbackUrl, friendlyError, getSupabase, needsSecondFactor, startLaravelSession, supabaseConfig } from '@/Lib/supabase';

defineProps({ status: String, turnstileSiteKey: String });

const config = supabaseConfig();
const email = ref('');
const password = ref('');
const remember = ref(false);
const captchaToken = ref('');
const captcha = ref(null);
const error = ref('');
const busy = ref(false);
const client = ref(null);

const finish = async (supabase) => {
    try {
        await startLaravelSession(supabase, { remember: remember.value });
    } catch (e) {
        error.value = e.message;
        busy.value = false;
    }
};

const submit = async () => {
    busy.value = true;
    error.value = '';
    try {
        const supabase = await getSupabase(config);
        const { error: signInError } = await supabase.auth.signInWithPassword({
            email: email.value,
            password: password.value,
            options: captchaToken.value ? { captchaToken: captchaToken.value } : undefined,
        });
        captcha.value?.reset();
        if (signInError) throw signInError;
        password.value = '';
        if (await needsSecondFactor(supabase)) {
            client.value = supabase;
            busy.value = false;
            return;
        }
        await finish(supabase);
    } catch (e) {
        error.value = friendlyError(e);
        busy.value = false;
    }
};

const google = async () => {
    busy.value = true;
    error.value = '';
    try {
        sessionStorage.setItem('ej_remember', remember.value ? '1' : '');
        const supabase = await getSupabase(config);
        const { error: oauthError } = await supabase.auth.signInWithOAuth({
            provider: 'google',
            options: { redirectTo: callbackUrl('login') },
        });
        if (oauthError) throw oauthError;
    } catch (e) {
        error.value = friendlyError(e);
        busy.value = false;
    }
};
</script>

<template>
    <Head title="Log in" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <div v-if="status" class="mb-4 font-medium text-sm text-green-600">
            {{ status }}
        </div>

        <template v-if="client">
            <h1 class="mb-2 text-2xl font-semibold text-slate-950">Two-step sign-in</h1>
            <MfaChallenge :supabase="client" @verified="busy = true; finish(client)" />
            <InputError class="mt-2" :message="error" />
        </template>
        <template v-else>
            <h1 class="mb-2 text-2xl font-semibold text-slate-950">Welcome back</h1>
            <p class="mb-7 text-sm text-slate-500">Log in to your EventJunction workspace.</p>

            <GoogleSignInButton :disabled="busy" @click="google" />
            <p class="my-5 flex items-center gap-3 text-xs uppercase tracking-wide text-slate-400">
                <span class="h-px flex-1 bg-slate-200" />or<span class="h-px flex-1 bg-slate-200" />
            </p>

            <form @submit.prevent="submit">
                <InputError class="mb-4" :message="error" />
                <div>
                    <InputLabel for="email" value="Email" />
                    <TextInput id="email" v-model="email" type="email" class="mt-1 block w-full" required autofocus autocomplete="username" />
                </div>

                <div class="mt-4">
                    <InputLabel for="password" value="Password" />
                    <TextInput id="password" v-model="password" type="password" class="mt-1 block w-full" required autocomplete="current-password" />
                </div>

                <div class="block mt-4">
                    <label class="flex items-center">
                        <Checkbox v-model:checked="remember" name="remember" />
                        <span class="ms-2 text-sm text-gray-600">Remember me</span>
                    </label>
                </div>

                <TurnstileWidget ref="captcha" v-model="captchaToken" :site-key="turnstileSiteKey" action="login" />

                <div class="flex items-center justify-end mt-4">
                    <Link
                        :href="route('password.request')"
                        class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500"
                    >
                        Forgot your password?
                    </Link>

                    <PrimaryButton class="ms-4" :class="{ 'opacity-25': busy }" :disabled="busy || (turnstileSiteKey && !captchaToken)">
                        Log in
                    </PrimaryButton>
                </div>
            </form>
            <p class="mt-6 text-center text-sm text-slate-500">
                New to EventJunction?
                <Link :href="route('register')" class="font-semibold text-emerald-700">Create an account</Link>
            </p>
        </template>
    </AuthenticationCard>
</template>
