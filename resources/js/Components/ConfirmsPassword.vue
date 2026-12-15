<script setup>
import { nextTick, ref } from 'vue';
import ConfirmIdentityForm from './ConfirmIdentityForm.vue';
import DialogModal from './DialogModal.vue';
import SecondaryButton from './SecondaryButton.vue';

const emit = defineEmits(['confirmed']);

defineProps({
    title: { type: String, default: 'Confirm it’s you' },
    content: { type: String, default: 'For your security, sign in again to continue.' },
    button: { type: String, default: 'Confirm' },
});

const open = ref(false);
const form = ref(null);

const start = () => {
    axios.get(route('password.confirmation')).then((response) => {
        if (response.data.confirmed) {
            emit('confirmed');
        } else {
            open.value = true;
            setTimeout(() => form.value?.focus(), 250);
        }
    });
};

const confirmed = () => {
    open.value = false;
    nextTick().then(() => emit('confirmed'));
};
</script>

<template>
    <span>
        <span @click="start">
            <slot />
        </span>

        <DialogModal :show="open" @close="open = false">
            <template #title>{{ title }}</template>

            <template #content>
                {{ content }}
                <ConfirmIdentityForm v-if="open" ref="form" class="mt-4" :button="button" inline @confirmed="confirmed" />
            </template>

            <template #footer>
                <SecondaryButton @click="open = false">Cancel</SecondaryButton>
            </template>
        </DialogModal>
    </span>
</template>
