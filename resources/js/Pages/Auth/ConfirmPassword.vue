<script setup>
import { Head } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import ConfirmIdentityForm from '@/Components/ConfirmIdentityForm.vue';
</script>

<template>
    <Head title="Confirm it’s you" />

    <AuthenticationCard>
        <template #logo>
            <AuthenticationCardLogo />
        </template>

        <h1 class="mb-2 text-2xl font-semibold text-slate-950">Confirm it’s you</h1>
        <p class="mb-4 text-sm text-gray-600">This is a secure area. Sign in again to continue.</p>
        <ConfirmIdentityForm />
    </AuthenticationCard>
</template>
