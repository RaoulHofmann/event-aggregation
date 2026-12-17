<script setup>
import { Check } from "lucide-vue-next";

defineProps({
    colours: { type: Object, default: () => ({}) },
    name: { type: String, default: "event-colour" },
});
const colour = defineModel({ type: String, default: null });
</script>

<template>
    <fieldset>
        <legend class="font-medium">Event colour</legend>
        <p class="mt-1 text-sm text-slate-600">Events from this connection use this colour in your calendar and website widget.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <label
                class="relative flex size-9 cursor-pointer items-center justify-center rounded-full border border-dashed border-slate-300 bg-white text-slate-400 has-[:checked]:border-solid has-[:checked]:border-slate-700 has-[:checked]:text-slate-700 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-emerald-700"
                title="No colour"
            >
                <input v-model="colour" class="sr-only" type="radio" :name="name" :value="null" />
                <span class="sr-only">No colour</span>
                <span aria-hidden="true" class="block h-px w-5 rotate-45 bg-current"></span>
            </label>
            <label
                v-for="(info, key) in colours"
                :key="key"
                class="relative flex size-9 cursor-pointer items-center justify-center rounded-full text-white ring-offset-2 has-[:checked]:ring-2 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-4 has-[:focus-visible]:outline-emerald-700"
                :style="{ backgroundColor: info.hex, '--tw-ring-color': info.hex }"
                :title="info.label"
            >
                <input v-model="colour" class="sr-only" type="radio" :name="name" :value="key" />
                <span class="sr-only">{{ info.label }}</span>
                <Check v-if="colour === key" class="size-4" aria-hidden="true" />
            </label>
        </div>
    </fieldset>
</template>
