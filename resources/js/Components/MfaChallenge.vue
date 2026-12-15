<script setup>
import { onMounted, ref } from 'vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { friendlyError } from '@/Lib/supabase';

// Asks for a code from the user's authenticator app (Supabase MFA).
const props = defineProps({ supabase: { type: Object, required: true } });
const emit = defineEmits(['verified']);
const code = ref('');
const error = ref('');
const busy = ref(false);
const factorId = ref(null);

onMounted(async () => {
    const { data, error: listError } = await props.supabase.auth.mfa.listFactors();
    factorId.value = data?.totp?.find((factor) => factor.status === 'verified')?.id ?? null;
    if (listError || !factorId.value) error.value = 'No authenticator app is set up for this account.';
});

const verify = async () => {
    busy.value = true;
    error.value = '';
    const { error: verifyError } = await props.supabase.auth.mfa.challengeAndVerify({ factorId: factorId.value, code: code.value.trim() });
    busy.value = false;
    if (verifyError) {
        error.value = friendlyError(verifyError);
        code.value = '';
        return;
    }
    emit('verified');
};
</script>

<template>
    <form @submit.prevent="verify">
        <p class="mb-4 text-sm text-gray-600">Enter the 6-digit code from your authenticator app.</p>
        <InputLabel for="mfa-code" value="Code" />
        <TextInput id="mfa-code" v-model="code" type="text" inputmode="numeric" class="mt-1 block w-full" autofocus autocomplete="one-time-code" required />
        <InputError class="mt-2" :message="error" />
        <div class="mt-4 flex justify-end">
            <PrimaryButton :disabled="busy || !factorId || code.trim().length < 6">Continue</PrimaryButton>
        </div>
    </form>
</template>
