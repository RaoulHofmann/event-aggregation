<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import InputError from '@/Components/InputError.vue';

// Cloudflare Turnstile. Supabase Auth checks the token when CAPTCHA
// protection is turned on for the project.
const props = defineProps({ siteKey: String, action: { type: String, default: 'auth' } });
const token = defineModel({ type: String, default: '' });
const box = ref(null);
const error = ref('');
let widgetId;
let script;

const render = () => {
    if (!box.value || !window.turnstile) return;
    widgetId = window.turnstile.render(box.value, {
        sitekey: props.siteKey,
        action: props.action,
        callback: (value) => { token.value = value; error.value = ''; },
        'expired-callback': () => { token.value = ''; },
        'error-callback': () => { token.value = ''; error.value = 'The spam check failed. Reload the page to try again.'; },
    });
};

defineExpose({
    reset: () => {
        token.value = '';
        if (widgetId !== undefined) window.turnstile?.reset(widgetId);
    },
});

onMounted(() => {
    if (!props.siteKey) return;
    if (window.turnstile) return render();
    script = document.createElement('script');
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.onload = render;
    script.onerror = () => { error.value = 'The spam check could not load. Reload the page to try again.'; };
    document.head.appendChild(script);
});

onBeforeUnmount(() => {
    if (widgetId !== undefined) window.turnstile?.remove(widgetId);
    if (script) { script.onload = null; script.onerror = null; }
});
</script>

<template>
    <div v-if="siteKey" class="mt-4">
        <div ref="box" />
        <InputError class="mt-2" :message="error" />
    </div>
</template>
