<script setup>
import { computed, ref } from 'vue';
import ActionMessage from '@/Components/ActionMessage.vue';
import ConfirmsPassword from '@/Components/ConfirmsPassword.vue';
import FormSection from '@/Components/FormSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { friendlyError, getSupabase, supabaseConfig } from '@/Lib/supabase';

// Passwords live in Supabase. If you sign in with Google, this adds a
// password so you can also sign in with your email.
const config = supabaseConfig();
const password = ref('');
const confirmation = ref('');
const error = ref('');
const saved = ref(false);
const busy = ref(false);
const mismatch = computed(() => confirmation.value !== '' && password.value !== confirmation.value);

const updatePassword = async () => {
    if (mismatch.value || password.value.length < 8) {
        error.value = mismatch.value ? 'The passwords do not match.' : 'Use at least 8 characters.';
        return;
    }
    busy.value = true;
    error.value = '';
    saved.value = false;
    try {
        const supabase = await getSupabase(config);
        const { data } = await supabase.auth.getSession();
        if (!data.session) throw new Error('Sign out and sign in again before changing your password.');
        const { error: updateError } = await supabase.auth.updateUser({ password: password.value });
        if (updateError) throw updateError;
        password.value = '';
        confirmation.value = '';
        saved.value = true;
    } catch (e) {
        error.value = friendlyError(e);
    }
    busy.value = false;
};
</script>

<template>
    <FormSection @submitted="() => {}">
        <template #title>
            Update Password
        </template>

        <template #description>
            Use a long, random password. If you sign in with Google, this adds a password to your account.
        </template>

        <template #form>
            <div class="col-span-6 sm:col-span-4">
                <InputLabel for="password" value="New Password" />
                <TextInput id="password" v-model="password" type="password" class="mt-1 block w-full" minlength="8" autocomplete="new-password" />
            </div>

            <div class="col-span-6 sm:col-span-4">
                <InputLabel for="password_confirmation" value="Confirm Password" />
                <TextInput id="password_confirmation" v-model="confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                <InputError :message="error" class="mt-2" />
            </div>
        </template>

        <template #actions>
            <ActionMessage :on="saved" class="me-3">
                Saved.
            </ActionMessage>

            <ConfirmsPassword @confirmed="updatePassword">
                <PrimaryButton type="button" :class="{ 'opacity-25': busy }" :disabled="busy || !password">
                    Save
                </PrimaryButton>
            </ConfirmsPassword>
        </template>
    </FormSection>
</template>
