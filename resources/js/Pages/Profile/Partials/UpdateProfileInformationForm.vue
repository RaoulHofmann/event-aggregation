<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ActionMessage from '@/Components/ActionMessage.vue';
import FormSection from '@/Components/FormSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { callbackUrl, friendlyError, getSupabase, supabaseConfig } from '@/Lib/supabase';

const props = defineProps({ user: Object });

const config = supabaseConfig();
const form = useForm({ _method: 'PUT', name: props.user.name });
const email = ref(props.user.email);
const emailError = ref('');
const emailStatus = ref('');
const savingEmail = ref(false);

const updateName = () => {
    form.post(route('user-profile-information.update'), {
        errorBag: 'updateProfileInformation',
        preserveScroll: true,
    });
};

// Supabase emails a confirmation link. The new address is copied to
// EventJunction the next time the person signs in through that link.
const updateEmail = async () => {
    savingEmail.value = true;
    emailError.value = '';
    emailStatus.value = '';
    try {
        const supabase = await getSupabase(config);
        const { data } = await supabase.auth.getSession();
        if (!data.session) throw new Error('Sign out and sign in again before changing your email.');
        const { error } = await supabase.auth.updateUser({ email: email.value }, { emailRedirectTo: callbackUrl('email') });
        if (error) throw error;
        emailStatus.value = 'Check your inbox. Open the link we sent to confirm the new address.';
    } catch (e) {
        emailError.value = friendlyError(e);
    }
    savingEmail.value = false;
};
</script>

<template>
    <FormSection @submitted="updateName">
        <template #title>
            Profile Information
        </template>

        <template #description>
            Update your name and email address.
        </template>

        <template #form>
            <div class="col-span-6 sm:col-span-4">
                <InputLabel for="name" value="Name" />
                <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required maxlength="255" autocomplete="name" />
                <InputError :message="form.errors.name" class="mt-2" />
            </div>

            <div class="col-span-6 sm:col-span-4">
                <InputLabel for="email" value="Email" />
                <div class="mt-1 flex flex-wrap gap-3">
                    <TextInput id="email" v-model="email" type="email" class="block min-w-0 flex-1" required autocomplete="username" />
                    <button
                        type="button"
                        class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50 disabled:opacity-50"
                        :disabled="savingEmail || email === user.email"
                        @click="updateEmail"
                    >
                        Change email
                    </button>
                </div>
                <InputError :message="emailError" class="mt-2" />
                <p v-if="emailStatus" class="mt-2 text-sm text-green-700" role="status">{{ emailStatus }}</p>
            </div>
        </template>

        <template #actions>
            <ActionMessage :on="form.recentlySuccessful" class="me-3">
                Saved.
            </ActionMessage>

            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                Save
            </PrimaryButton>
        </template>
    </FormSection>
</template>
