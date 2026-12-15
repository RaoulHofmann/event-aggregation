<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import Checkbox from '@/Components/Checkbox.vue';
import GoogleSignInButton from '@/Components/GoogleSignInButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { callbackUrl, friendlyError, getSupabase, startLaravelSession, supabaseConfig } from '@/Lib/supabase';

defineProps({ turnstileSiteKey: String });

const config = supabaseConfig();
const form = ref({ name: '', email: '', password: '', password_confirmation: '', terms: false });
const captchaToken = ref('');
const captcha = ref(null);
const error = ref('');
const busy = ref(false);
const sent = ref(false);
const mismatch = computed(() => form.value.password_confirmation !== '' && form.value.password !== form.value.password_confirmation);

const submit = async () => {
    if (mismatch.value) return;
    busy.value = true;
    error.value = '';
    try {
        const supabase = await getSupabase(config);
        const { data, error: signUpError } = await supabase.auth.signUp({
            email: form.value.email,
            password: form.value.password,
            options: {
                data: { name: form.value.name.trim(), terms_accepted: true },
                emailRedirectTo: callbackUrl('register'),
                ...(captchaToken.value ? { captchaToken: captchaToken.value } : {}),
            },
        });
        captcha.value?.reset();
        if (signUpError) throw signUpError;
        if (data.session) {
            // Email confirmation is off for this Supabase project.
            await startLaravelSession(supabase, { terms: true });
            return;
        }
        sent.value = true;
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
};

const google = async () => {
    if (!form.value.terms) {
        error.value = 'Agree to the Terms of Service and Privacy Policy first.';
        return;
    }
    busy.value = true;
    error.value = '';
    try {
        // Read on the callback page when the new account is created.
        sessionStorage.setItem('ej_terms_accepted', '1');
        const supabase = await getSupabase(config);
        const { error: oauthError } = await supabase.auth.signInWithOAuth({
            provider: 'google',
            options: { redirectTo: callbackUrl('register') },
        });
        if (oauthError) throw oauthError;
    } catch (e) {
        error.value = friendlyError(e);
        busy.value = false;
    }
};
</script>

<template>
    <Head title="Register" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <template v-if="sent">
            <h1 class="mb-2 text-2xl font-semibold text-slate-950">Check your email</h1>
            <p class="text-sm text-slate-600">
                We sent a link to <strong>{{ form.email }}</strong>. Open it to confirm your address.
                An administrator will then review your registration before you can open a workspace.
            </p>
        </template>
        <template v-else>
            <h1 class="mb-2 text-2xl font-semibold text-slate-950">Your events start here</h1>
            <p class="mb-7 text-sm text-slate-500">Request an account. An administrator will review your registration before you can open a workspace.</p>

            <div class="mb-5">
                <label class="flex items-start gap-2 text-sm text-gray-600">
                    <Checkbox id="terms" v-model:checked="form.terms" name="terms" class="mt-0.5" />
                    <span>
                        I agree to the
                        <a target="_blank" :href="route('terms.show')" class="underline hover:text-gray-900">Terms of Service</a>
                        and
                        <a target="_blank" :href="route('policy.show')" class="underline hover:text-gray-900">Privacy Policy</a>
                    </span>
                </label>
            </div>

            <GoogleSignInButton :disabled="busy" label="Sign up with Google" @click="google" />
            <p class="my-5 flex items-center gap-3 text-xs uppercase tracking-wide text-slate-400">
                <span class="h-px flex-1 bg-slate-200" />or with email<span class="h-px flex-1 bg-slate-200" />
            </p>

            <form @submit.prevent="submit">
                <InputError class="mb-4" :message="error" />
                <div>
                    <InputLabel for="name" value="Name" />
                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required maxlength="255" autocomplete="name" />
                </div>

                <div class="mt-4">
                    <InputLabel for="email" value="Email" />
                    <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required autocomplete="username" />
                </div>

                <div class="mt-4">
                    <InputLabel for="password" value="Password" />
                    <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required minlength="8" autocomplete="new-password" />
                </div>

                <div class="mt-4">
                    <InputLabel for="password_confirmation" value="Confirm Password" />
                    <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                    <InputError class="mt-2" :message="mismatch ? 'The passwords do not match.' : ''" />
                </div>

                <TurnstileWidget ref="captcha" v-model="captchaToken" :site-key="turnstileSiteKey" action="register" />

                <div class="flex items-center justify-end mt-4">
                    <Link :href="route('login')" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Already registered?
                    </Link>

                    <PrimaryButton class="ms-4" :class="{ 'opacity-25': busy }" :disabled="busy || !form.terms || mismatch || (turnstileSiteKey && !captchaToken)">
                        Request access
                    </PrimaryButton>
                </div>
            </form>
        </template>
    </AuthenticationCard>
</template>
