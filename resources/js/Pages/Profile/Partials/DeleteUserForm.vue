<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import ActionSection from '@/Components/ActionSection.vue';
import ConfirmsPassword from '@/Components/ConfirmsPassword.vue';
import DangerButton from '@/Components/DangerButton.vue';
import DialogModal from '@/Components/DialogModal.vue';
import InputError from '@/Components/InputError.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { getSupabase, supabaseConfig } from '@/Lib/supabase';

const config = supabaseConfig();
const confirming = ref(false);
const busy = ref(false);
const error = ref('');

const deleteUser = () => {
    busy.value = true;
    error.value = '';
    router.delete(route('current-user.destroy'), {
        preserveScroll: true,
        onBefore: () => {
            // The account is removed from Supabase on the server; clear this browser's copy too.
            getSupabase(config).then((supabase) => supabase.auth.signOut({ scope: 'local' })).catch(() => {});
        },
        onError: (errors) => { error.value = Object.values(errors)[0] ?? 'Your account could not be deleted. Try again.'; },
        onFinish: () => { busy.value = false; },
    });
};
</script>

<template>
    <ActionSection>
        <template #title>
            Delete Account
        </template>

        <template #description>
            Permanently delete your account.
        </template>

        <template #content>
            <div class="max-w-xl text-sm text-gray-600">
                Once your account is deleted, all of its resources and data will be permanently deleted. Before deleting your account, please download any data or information that you wish to retain.
            </div>

            <div class="mt-5">
                <ConfirmsPassword @confirmed="confirming = true">
                    <DangerButton>
                        Delete Account
                    </DangerButton>
                </ConfirmsPassword>
            </div>

            <DialogModal :show="confirming" @close="confirming = false">
                <template #title>
                    Delete Account
                </template>

                <template #content>
                    Are you sure you want to delete your account? This permanently deletes your workspaces and their data, and you will no longer be able to sign in.
                    <InputError :message="error" class="mt-2" />
                </template>

                <template #footer>
                    <SecondaryButton @click="confirming = false">
                        Cancel
                    </SecondaryButton>

                    <DangerButton class="ms-3" :class="{ 'opacity-25': busy }" :disabled="busy" @click="deleteUser">
                        Delete Account
                    </DangerButton>
                </template>
            </DialogModal>
        </template>
    </ActionSection>
</template>
