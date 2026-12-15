<script setup>
import { ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import GoogleSignInButton from '@/Components/GoogleSignInButton.vue';
import InputError from '@/Components/InputError.vue';
import MfaChallenge from '@/Components/MfaChallenge.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { callbackUrl, friendlyError, getSupabase, needsSecondFactor, startLaravelSession, supabaseConfig } from '@/Lib/supabase';

// Confirms who the signed-in person is by signing in to Supabase again,
// with their password or with Google. Laravel accepts the fresh sign-in
// as a password confirmation.
const props = defineProps({ button: { type: String, default: 'Confirm' }, inline: Boolean });
const emit = defineEmits(['confirmed']);

const page = usePage();
const config = supabaseConfig();
const password = ref('');
const captchaToken = ref('');
const captcha = ref(null);
const error = ref('');
const busy = ref(false);
const client = ref(null);
const passwordInput = ref(null);

const report = async (supabase) => {
    busy.value = true;
    try {
        if (props.inline) {
            const { data } = await supabase.auth.getSession();
            await axios.post(route('password.confirm.store'), { access_token: data.session?.access_token });
            emit('confirmed');
        } else {
            await startLaravelSession(supabase, {}, { confirm: true });
        }
    } catch (e) {
        error.value = e.response?.data?.errors?.password?.[0] ?? e.message;
    }
    busy.value = false;
};

const confirm = async () => {
    busy.value = true;
    error.value = '';
    try {
        const supabase = await getSupabase(config);
        const { error: signInError } = await supabase.auth.signInWithPassword({
            email: page.props.auth.user.email,
            password: password.value,
            options: captchaToken.value ? { captchaToken: captchaToken.value } : undefined,
        });
        captcha.value?.reset();
        password.value = '';
        if (signInError) throw signInError;
        if (await needsSecondFactor(supabase)) {
            client.value = supabase;
            busy.value = false;
            return;
        }
        await report(supabase);
    } catch (e) {
        error.value = friendlyError(e);
        busy.value = false;
        passwordInput.value?.focus();
    }
};

const google = async () => {
    busy.value = true;
    try {
        const supabase = await getSupabase(config);
        const { error: oauthError } = await supabase.auth.signInWithOAuth({
            provider: 'google',
            options: { redirectTo: callbackUrl('confirm'), queryParams: { login_hint: page.props.auth.user.email } },
        });
        if (oauthError) throw oauthError;
    } catch (e) {
        error.value = friendlyError(e);
        busy.value = false;
    }
};

defineExpose({ focus: () => passwordInput.value?.focus() });
</script>

<template>
    <div>
        <MfaChallenge v-if="client" :supabase="client" @verified="report(client)" />
        <template v-else>
            <form @submit.prevent="confirm">
                <TextInput
                    ref="passwordInput"
                    v-model="password"
                    type="password"
                    class="mt-1 block w-full"
                    placeholder="Password"
                    aria-label="Password"
                    autocomplete="current-password"
                    required
                />
                <TurnstileWidget ref="captcha" v-model="captchaToken" :site-key="page.props.turnstileSiteKey" action="confirm" />
                <div class="mt-4 flex justify-end">
                    <PrimaryButton :class="{ 'opacity-25': busy }" :disabled="busy || (page.props.turnstileSiteKey && !captchaToken)">{{ button }}</PrimaryButton>
                </div>
            </form>
            <p class="my-4 text-center text-xs uppercase tracking-wide text-gray-400">or, if you sign in with Google</p>
            <GoogleSignInButton :disabled="busy" @click="google" />
        </template>
        <InputError class="mt-3" :message="error" />
    </div>
</template>
