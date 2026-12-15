<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { friendlyError, getSupabase, supabaseConfig } from '@/Lib/supabase';

defineProps({ turnstileSiteKey: String });

const config = supabaseConfig();
const email = ref('');
const captchaToken = ref('');
const captcha = ref(null);
const error = ref('');
const status = ref('');
const busy = ref(false);

const submit = async () => {
    busy.value = true;
    error.value = '';
    try {
        const supabase = await getSupabase(config);
        const { error: resetError } = await supabase.auth.resetPasswordForEmail(email.value, {
            redirectTo: route('password.reset'),
            ...(captchaToken.value ? { captchaToken: captchaToken.value } : {}),
        });
        captcha.value?.reset();
        if (resetError) throw resetError;
        status.value = 'If that email has an account, we have sent a link to reset the password.';
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
};
</script>

<template>
    <Head title="Forgot Password" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <div class="mb-4 text-sm text-gray-600">
            Forgot your password? Enter your email address and we will send you a link to choose a new one.
        </div>

        <div v-if="status" class="mb-4 font-medium text-sm text-green-600" role="status">{{ status }}</div>

        <form @submit.prevent="submit">
            <InputError class="mb-4" :message="error" />
            <div>
                <InputLabel for="email" value="Email" />
                <TextInput id="email" v-model="email" type="email" class="mt-1 block w-full" required autofocus autocomplete="username" />
            </div>

            <TurnstileWidget ref="captcha" v-model="captchaToken" :site-key="turnstileSiteKey" action="reset" />

            <div class="flex items-center justify-between mt-4">
                <Link :href="route('login')" class="underline text-sm text-gray-600 hover:text-gray-900">Back to sign in</Link>
                <PrimaryButton :class="{ 'opacity-25': busy }" :disabled="busy || (turnstileSiteKey && !captchaToken)">
                    Email reset link
                </PrimaryButton>
            </div>
        </form>
    </AuthenticationCard>
</template>
