<script setup>
import { computed, nextTick, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import axios from "axios";
import { X } from "lucide-vue-next";
import { integrationGuides } from "@/Lib/integrationGuides";
import ImportTemplateFields from "@/Components/ImportTemplateFields.vue";
import ColourPicker from "@/Components/ColourPicker.vue";
import Modal from "@/Components/Modal.vue";
import { importTimezones, localTimezone } from "@/Lib/importTimezones";

// The setup and edit form for calendar feeds, Trumba, CSV, WordPress and Eventbrite. The page opens it with open().
const props = defineProps({
    eventTemplates: Array,
    fieldTemplates: Array,
    starterTemplates: Object,
    colours: { type: Object, default: () => ({}) },
});

const providers = {
    ics: integrationGuides.ics,
    trumba: integrationGuides.trumba,
    csv: integrationGuides.csv,
    wordpress: integrationGuides.wordpress,
    eventbrite: integrationGuides.eventbrite,
};
// Presets are calendar feeds whose address is built from a short identifier.
const presets = { trumba: "ics" };
const backend = (key) => presets[key] ?? key;
const editing = ref(null);
const settingsHeading = ref(null);
const provider = ref(null);
const showForm = ref(false);
const preview = ref(null);
const previewError = ref("");
const previewing = ref(false);
const form = useForm({
    name: "",
    timezone: localTimezone,
    feed_url: "",
    api_key: "",
    organization_id: "",
    template_id: "",
    field_mapping: {},
    colour: null,
    file: null,
});
const zones = computed(() => importTimezones(form.timezone));
const sourceFields = computed(() => props.starterTemplates[backend(provider.value)] ?? {});
const canCreateTemplate = computed(() => Object.keys(sourceFields.value).length > 0
    && !props.eventTemplates.some((template) => template.id === editing.value?.settings?.starter_template_id));
const starterTemplateId = (existing) => {
    const id = existing?.settings?.starter_template_id;
    return props.eventTemplates.some((template) => template.id === id) ? id : "";
};

async function open(key, existing = null) {
    form.reset();
    form.clearErrors();
    preview.value = null;
    previewError.value = "";
    editing.value = existing;
    provider.value = key;
    showForm.value = true;
    if (existing) {
        form.name = existing.name;
        form.timezone = existing.settings?.timezone || localTimezone;
        form.organization_id = existing.settings?.organization_id || "";
        form.template_id = existing.template_id || starterTemplateId(existing);
        form.field_mapping = { ...(existing.field_mapping || {}) };
        form.colour = existing.colour || null;
    } else if (key !== "csv") {
        form.name = providers[key].label;
    }
    await nextTick();
    settingsHeading.value?.focus();
}

function close() {
    if (form.processing || previewing.value) return;
    showForm.value = false;
    form.reset();
    form.clearErrors();
}

function submit() {
    const preset = presets[provider.value] && !editing.value ? { preset: provider.value } : {};
    form.transform(({ colour, ...data }) => ({
        ...data,
        ...(provider.value === "csv" ? {} : { colour }),
        ...preset,
        ...(data.template_id === "new" ? { template_id: null, create_template: true } : {}),
    }));
    const options = { preserveScroll: true, onSuccess: close };
    if (provider.value === "csv") {
        form.post(route("integrations.imports.csv.store"), { ...options, forceFormData: true });
    } else if (editing.value) {
        form.put(route("integrations.imports.update", editing.value.id), options);
    } else {
        form.post(route("integrations.imports.store", backend(provider.value)), options);
    }
}

async function inspectCsv() {
    if (!form.file || previewing.value) return;
    const data = new FormData();
    data.append("file", form.file);
    data.append("timezone", form.timezone);
    previewError.value = "";
    preview.value = null;
    previewing.value = true;
    try {
        const response = await axios.post(route("integrations.imports.csv.preview"), data, {
            headers: { Accept: "application/json" },
        });
        preview.value = response.data;
    } catch (error) {
        previewError.value = error.response?.data?.message || "Could not preview the file.";
    } finally {
        previewing.value = false;
    }
}

defineExpose({ open });
</script>

<template>
    <Modal :show="showForm" max-width="2xl" :closeable="!form.processing && !previewing" @close="close">
        <form v-if="provider" id="import-settings" class="bg-white" aria-labelledby="import-settings-heading" @submit.prevent="submit">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 sm:px-7">
                <div>
                    <h2 id="import-settings-heading" ref="settingsHeading" tabindex="-1" class="text-lg font-semibold focus:outline-none">{{ editing ? 'Edit' : 'Set up' }} {{ providers[provider].label }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ provider === 'csv' ? 'Rows are imported as draft events.' : 'Imports are read-only. New events arrive as drafts.' }}</p>
                </div>
                <button type="button" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Close" :disabled="form.processing || previewing" @click="close"><X class="size-5" /></button>
            </div>
            <div class="max-h-[65vh] space-y-5 overflow-y-auto px-5 py-5 sm:px-7">
                <label v-if="provider !== 'csv'" class="block font-medium">
                    Connection name
                    <input v-model="form.name" maxlength="255" required class="workspace-input mt-1 block w-full" />
                </label>
                <template v-if="provider === 'eventbrite'">
                    <label class="block font-medium">
                        Eventbrite organisation ID
                        <input v-model="form.organization_id" inputmode="numeric" required :readonly="!!editing" class="workspace-input mt-1 block w-full" />
                    </label>
                    <label class="block font-medium">
                        Personal OAuth token
                        <input v-model="form.api_key" type="password" autocomplete="off" :required="!editing || editing.status === 'disconnected'" class="workspace-input mt-1 block w-full" />
                    </label>
                </template>
                <label v-else-if="provider === 'trumba'" class="block font-medium">
                    Trumba calendar web name or address
                    <input v-model="form.feed_url" type="text" autocomplete="off" spellcheck="false" placeholder="sea_campus" :required="!editing || editing.status === 'disconnected'" class="workspace-input mt-1 block w-full" />
                    <span class="mt-1 block text-sm font-normal text-slate-600">For <code>trumba.com/calendars/sea_campus</code>, enter <code>sea_campus</code>. A full Trumba feed address also works.</span>
                </label>
                <label v-else-if="provider !== 'csv'" class="block font-medium">
                    {{ provider === 'ics' ? 'Calendar feed URL' : 'WordPress site URL' }}
                    <input v-model="form.feed_url" type="url" autocomplete="off" placeholder="https://" :required="!editing || editing.status === 'disconnected'" class="workspace-input mt-1 block w-full" />
                </label>
                <p v-if="editing" class="text-sm text-slate-600">Leave the connection address or token blank to keep the saved value.</p>
                <label v-if="provider === 'csv'" class="block font-medium">
                    CSV file
                    <input type="file" accept=".csv,text/csv" required class="workspace-input mt-1 block w-full" :disabled="previewing || form.processing" @change="form.file = $event.target.files[0] ?? null; preview = null; previewError = ''" />
                    <span class="mt-1 block text-sm font-normal text-slate-600"><code>title</code> is required. Optional columns are <code>starts_at</code>, <code>ends_at</code>, <code>timezone</code>, <code>location</code>, <code>description</code>, <code>all_day</code> and <code>external_id</code>. Use ISO dates.</span>
                </label>
                <label v-if="provider !== 'eventbrite'" class="block font-medium">
                    Timezone when the source doesn’t specify one
                    <select v-model="form.timezone" class="workspace-input mt-1 block w-full" :disabled="previewing || form.processing" @change="preview = null; previewError = ''">
                        <option v-for="zone in zones" :key="zone">{{ zone }}</option>
                    </select>
                </label>
                <ImportTemplateFields
                    v-model:template-id="form.template_id"
                    v-model:mapping="form.field_mapping"
                    :event-templates="eventTemplates"
                    :field-templates="fieldTemplates"
                    :source-fields="sourceFields"
                    :can-create-template="canCreateTemplate"
                    :require-template="provider !== 'csv'"
                />
                <ColourPicker v-if="provider !== 'csv'" v-model="form.colour" :colours="colours" name="import-colour" />

                <p v-for="(message, key) in form.errors" :key="key" role="alert" class="text-sm text-red-700">{{ message }}</p>
                <p v-if="previewError" role="alert" class="text-sm text-red-700">{{ previewError }}</p>
                <div v-if="preview" aria-live="polite" class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <h3 class="font-semibold">{{ preview.count }} valid rows</h3>
                    <ul v-if="preview.errors.length" class="mt-2 list-disc pl-5 text-sm text-red-700">
                        <li v-for="error in preview.errors" :key="error">{{ error }}</li>
                    </ul>
                    <ul v-else class="mt-2 divide-y divide-slate-200 text-sm">
                        <li v-for="(row, index) in preview.sample" :key="index" class="py-2">
                            <strong>{{ row.title }}</strong>
                            <span class="block text-slate-600">{{ row.starts_at ? row.starts_at.replace('T', ' ') + ' · ' + row.timezone : 'No date' }}</span>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-7">
                <button type="button" class="workspace-secondary" :disabled="form.processing || previewing" @click="close">Cancel</button>
                <button v-if="provider === 'csv'" type="button" class="workspace-secondary" :disabled="!form.file || previewing || form.processing" @click="inspectCsv">{{ previewing ? 'Checking file…' : 'Preview CSV' }}</button>
                <button type="submit" class="workspace-primary" :disabled="form.processing || (provider === 'csv' && (!preview?.count || preview.errors.length))">
                    {{ form.processing ? 'Saving…' : provider === 'csv' ? 'Import drafts' : 'Save and queue import' }}
                </button>
            </div>
        </form>
    </Modal>
</template>
