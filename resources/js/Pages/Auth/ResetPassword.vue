<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import MfaChallenge from '@/Components/MfaChallenge.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { friendlyError, getSupabase, needsSecondFactor, startLaravelSession, supabaseConfig } from '@/Lib/supabase';

// The reset email links here. Supabase signs the person in from the link,
// then they choose a new password and continue into the app.
const config = supabaseConfig();
const password = ref('');
const confirmation = ref('');
const error = ref('');
const busy = ref(true);
const ready = ref(false);
const client = ref(null);
const needsCode = ref(false);
const mismatch = computed(() => confirmation.value !== '' && password.value !== confirmation.value);

onMounted(async () => {
    try {
        client.value = await getSupabase(config);
        const { data } = await client.value.auth.getSession();
        if (!data.session) throw new Error('This reset link has expired or was already used. Request a new one.');
        // Supabase asks for the authenticator code before a password change.
        needsCode.value = await needsSecondFactor(client.value);
        ready.value = true;
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
});

const submit = async () => {
    if (mismatch.value) return;
    busy.value = true;
    error.value = '';
    try {
        const { error: updateError } = await client.value.auth.updateUser({ password: password.value });
        if (updateError) throw updateError;
        await startLaravelSession(client.value);
    } catch (e) {
        error.value = friendlyError(e);
        busy.value = false;
    }
};
</script>

<template>
    <Head title="Reset Password" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <InputError class="mb-4" :message="error" />
        <p v-if="!ready && !error" class="text-sm text-slate-600" role="status">Checking your link…</p>
        <p v-if="!ready && error" class="text-sm"><Link :href="route('password.request')" class="font-semibold text-emerald-700">Request a new link</Link></p>

        <MfaChallenge v-if="ready && needsCode" :supabase="client" @verified="needsCode = false" />

        <form v-else-if="ready" @submit.prevent="submit">
            <div>
                <InputLabel for="password" value="New password" />
                <TextInput id="password" v-model="password" type="password" class="mt-1 block w-full" required minlength="8" autofocus autocomplete="new-password" />
            </div>

            <div class="mt-4">
                <InputLabel for="password_confirmation" value="Confirm Password" />
                <TextInput id="password_confirmation" v-model="confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                <InputError class="mt-2" :message="mismatch ? 'The passwords do not match.' : ''" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <PrimaryButton :class="{ 'opacity-25': busy }" :disabled="busy || mismatch">Reset Password</PrimaryButton>
            </div>
        </form>
    </AuthenticationCard>
</template>
