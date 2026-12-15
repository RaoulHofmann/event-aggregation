<script setup>
import { onMounted, ref } from 'vue';
import ActionSection from '@/Components/ActionSection.vue';
import ConfirmsPassword from '@/Components/ConfirmsPassword.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { friendlyError, getSupabase, supabaseConfig } from '@/Lib/supabase';

// Two-factor sign-in with an authenticator app, using Supabase MFA (TOTP).
const config = supabaseConfig();
const loading = ref(true);
const noSession = ref(false);
const busy = ref(false);
const error = ref('');
const factor = ref(null);
const enrolment = ref(null);
const code = ref('');

const supabase = () => getSupabase(config);

const load = async () => {
    loading.value = true;
    error.value = '';
    try {
        const client = await supabase();
        const { data: session } = await client.auth.getSession();
        noSession.value = !session.session;
        if (noSession.value) return;
        const { data, error: listError } = await client.auth.mfa.listFactors();
        if (listError) throw listError;
        factor.value = data.totp.find((item) => item.status === 'verified') ?? null;
        // Clear set-ups that were started but never finished.
        await Promise.all(data.all
            .filter((item) => item.factor_type === 'totp' && item.status !== 'verified')
            .map((item) => client.auth.mfa.unenroll({ factorId: item.id })));
    } catch (e) {
        error.value = friendlyError(e);
    } finally {
        loading.value = false;
    }
};

onMounted(load);

const enable = async () => {
    busy.value = true;
    error.value = '';
    try {
        const client = await supabase();
        const { data, error: enrolError } = await client.auth.mfa.enroll({ factorType: 'totp', friendlyName: `Authenticator ${new Date().toISOString().slice(0, 10)}` });
        if (enrolError) throw enrolError;
        enrolment.value = data;
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
};

const confirm = async () => {
    busy.value = true;
    error.value = '';
    try {
        const client = await supabase();
        const { error: verifyError } = await client.auth.mfa.challengeAndVerify({ factorId: enrolment.value.id, code: code.value.trim() });
        if (verifyError) throw verifyError;
        enrolment.value = null;
        code.value = '';
        await load();
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
};

const cancel = async () => {
    const client = await supabase();
    if (enrolment.value) await client.auth.mfa.unenroll({ factorId: enrolment.value.id });
    enrolment.value = null;
    code.value = '';
};

const disable = async () => {
    busy.value = true;
    error.value = '';
    try {
        const client = await supabase();
        const { error: unenrolError } = await client.auth.mfa.unenroll({ factorId: factor.value.id });
        if (unenrolError) throw unenrolError;
        await client.auth.refreshSession();
        await load();
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
};
</script>

<template>
    <ActionSection>
        <template #title>
            Two Factor Authentication
        </template>

        <template #description>
            Add additional security to your account using two factor authentication.
        </template>

        <template #content>
            <p v-if="loading" class="text-sm text-gray-600" role="status">Checking your settings…</p>

            <div v-else-if="noSession" class="max-w-xl text-sm text-gray-600">
                <p>Sign in again to manage two factor authentication.</p>
                <div class="mt-5">
                    <ConfirmsPassword @confirmed="load">
                        <SecondaryButton>Sign in again</SecondaryButton>
                    </ConfirmsPassword>
                </div>
            </div>

            <template v-else-if="enrolment">
                <h3 class="text-lg font-medium text-gray-900">Finish enabling two factor authentication.</h3>
                <p class="mt-3 max-w-xl text-sm text-gray-600">
                    Scan this QR code with your authenticator app, or enter the setup key, then type the 6-digit code it shows.
                </p>
                <img :src="enrolment.totp.qr_code" alt="QR code for your authenticator app" class="mt-4 inline-block size-48 bg-white p-2" />
                <p class="mt-4 max-w-xl text-sm text-gray-600">
                    Setup key: <code class="select-all font-semibold">{{ enrolment.totp.secret }}</code>
                </p>
                <form class="mt-4" @submit.prevent="confirm">
                    <InputLabel for="mfa-setup-code" value="Code" />
                    <TextInput id="mfa-setup-code" v-model="code" type="text" inputmode="numeric" class="mt-1 block w-1/2" autofocus autocomplete="one-time-code" required />
                    <div class="mt-5 flex gap-3">
                        <PrimaryButton :class="{ 'opacity-25': busy }" :disabled="busy || code.trim().length < 6">Confirm</PrimaryButton>
                        <SecondaryButton type="button" @click="cancel">Cancel</SecondaryButton>
                    </div>
                </form>
            </template>

            <template v-else>
                <h3 class="text-lg font-medium text-gray-900">
                    {{ factor ? 'You have enabled two factor authentication.' : 'You have not enabled two factor authentication.' }}
                </h3>
                <p class="mt-3 max-w-xl text-sm text-gray-600">
                    When two factor authentication is on, you will be asked for a code from your authenticator app (such as Google Authenticator or 1Password) when you sign in.
                    There are no recovery codes, so keep the app backed up.
                </p>
                <div class="mt-5">
                    <ConfirmsPassword v-if="factor" @confirmed="disable">
                        <DangerButton :class="{ 'opacity-25': busy }" :disabled="busy">Disable</DangerButton>
                    </ConfirmsPassword>
                    <ConfirmsPassword v-else @confirmed="enable">
                        <PrimaryButton type="button" :class="{ 'opacity-25': busy }" :disabled="busy">Enable</PrimaryButton>
                    </ConfirmsPassword>
                </div>
            </template>
            <InputError :message="error" class="mt-3" />
        </template>
    </ActionSection>
</template>
