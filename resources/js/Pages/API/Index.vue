<script setup>
import ApiTokenManager from '@/Pages/API/Partials/ApiTokenManager.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    tokens: Array,
    availablePermissions: Array,
    workspaceName: String,
});
</script>

<template>
    <AppLayout title="API Access">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
            <h1 class="text-3xl font-semibold">API Access</h1>
            <Link :href="route('developers.api')" class="text-sm font-medium text-emerald-800 underline">Try requests in the API docs</Link>
        </div>
        <div>
            <div class="max-w-4xl">
                <ApiTokenManager
                    :tokens="tokens"
                    :available-permissions="availablePermissions"
                    :workspace-name="workspaceName"
                />
            </div>
        </div>
    </AppLayout>
</template>
