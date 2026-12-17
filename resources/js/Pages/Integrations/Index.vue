<script setup>
import { ref, computed } from "vue";
import { useForm, usePoll } from "@inertiajs/vue3";
import {
    CalendarDays,
    CalendarRange,
    FileSpreadsheet,
    Globe,
    HeartHandshake,
    Pencil,
    Plus,
    RefreshCw,
    Rss,
    Ticket,
    Unplug,
    X,
} from "lucide-vue-next";
import AppLayout from "@/Layouts/AppLayout.vue";
import InboundImports from "@/Components/InboundImports.vue";
import WebsiteEventImport from "@/Components/WebsiteEventImport.vue";
import ProviderSetupGuide from "@/Components/ProviderSetupGuide.vue";
import ColourPicker from "@/Components/ColourPicker.vue";
import Modal from "@/Components/Modal.vue";
import ConfirmationModal from "@/Components/ConfirmationModal.vue";
import { integrationGuides } from "@/Lib/integrationGuides";
const props = defineProps({
    connections: Array,
    googleConfigured: Boolean,
    canManage: Boolean,
    eventTemplates: Array,
    fieldTemplates: Array,
    starterTemplates: Object,
    colours: { type: Object, default: () => ({}) },
});
usePoll(10000, { only: ["connections"] });

// Every source shares one look: an icon tile, its name and what it imports.
const sources = {
    humanitix: { icon: HeartHandshake, tile: "bg-orange-50 text-orange-700" },
    google_calendar: { icon: CalendarDays, tile: "bg-blue-50 text-blue-700" },
    ics: { icon: Rss, tile: "bg-amber-50 text-amber-800" },
    trumba: { icon: CalendarRange, tile: "bg-rose-50 text-rose-700" },
    wordpress: { icon: Globe, tile: "bg-sky-50 text-sky-700" },
    eventbrite: { icon: Ticket, tile: "bg-orange-50 text-orange-800" },
    csv: { icon: FileSpreadsheet, tile: "bg-emerald-50 text-emerald-800" },
};
const inboundProviders = ["ics", "wordpress", "eventbrite"];
// CSV and website imports are one-off uploads, so they have no connection to manage.
const listed = computed(() =>
    props.connections.filter((c) => ["humanitix", "google_calendar", ...inboundProviders].includes(c.provider)),
);
const kind = (c) => c.settings?.preset ?? c.provider;
const templateName = (c) =>
    props.eventTemplates.find((t) => t.id === c.template_id)?.name || "Template created on next sync";
const lastSynced = (c) =>
    c.last_synced_at
        ? `Last synced ${new Date(c.last_synced_at).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" })}`
        : "Not synced yet";
const statuses = {
    pending: ["Not yet synced", "bg-slate-100 text-slate-700"],
    needs_configuration: ["Choose calendars", "bg-amber-50 text-amber-800"],
    reconnect_required: ["Reconnect required", "bg-red-50 text-red-700"],
    queued: ["Sync queued", "bg-sky-50 text-sky-800"],
    syncing: ["Syncing", "bg-sky-50 text-sky-800"],
    connected: ["Up to date", "bg-emerald-50 text-emerald-800"],
    error: ["Needs attention", "bg-red-50 text-red-700"],
    disconnected: ["Disconnected", "bg-slate-100 text-slate-600"],
};
const status = (c) => statuses[c.status] ?? [c.status, "bg-slate-100 text-slate-700"];
const canSync = (c) => !["disconnected", "reconnect_required", "needs_configuration"].includes(c.status);
const busy = (c) => ["queued", "syncing"].includes(c.status);

const inbound = ref(null);
const showForm = ref(false),
    selected = ref(null),
    disconnecting = ref(null),
    form = useForm({
        name: "",
        api_key: "",
        template_id: "",
        field_mapping: {},
        colour: null,
    }),
    action = useForm({});
const mappingFields = computed(() =>
    props.fieldTemplates.filter((f) =>
        props.eventTemplates
            .find((t) => t.id === Number(form.template_id))
            ?.fields?.includes(f.id),
    ),
);
const sourceFields = computed(() => ({
    title: "Event title",
    description: "Description",
    starts_at: "Start date/time",
    ends_at: "End date/time",
    timezone: "Timezone",
    location: "Location",
    status: "Status",
    ...Object.fromEntries(
        Object.entries(props.starterTemplates?.humanitix || {}).map(
            ([key, field]) => [key, field.label],
        ),
    ),
}));
// The Humanitix starter template, once created, appears in eventTemplates like any other.
const starterTemplateId = (record) => {
    const id = record?.settings?.starter_template_id;
    return props.eventTemplates.some((t) => t.id === id) ? id : "";
};
const canCreateTemplate = computed(() => !starterTemplateId(selected.value));
const openHumanitix = (record = null) => {
    selected.value = record;
    form.reset();
    form.clearErrors();
    form.name = record?.name || "My Humanitix account";
    form.template_id = record?.template_id || starterTemplateId(record);
    form.field_mapping = { ...(record?.field_mapping || {}) };
    form.colour = record?.colour || null;
    showForm.value = true;
};
const edit = (c) => {
    if (c.provider === "humanitix") openHumanitix(c);
    else inbound.value.open(kind(c), c);
};
const save = () =>
        form[selected.value ? "put" : "post"](
            route(
                selected.value ? "integrations.update" : "integrations.store",
                selected.value?.id,
            ),
            {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset("api_key");
                    showForm.value = false;
                },
            },
        ),
    close = () => {
        if (form.processing) return;
        form.reset("api_key");
        showForm.value = false;
    },
    sync = (c) => action.post(route("integrations.sync", c.id), { preserveScroll: true }),
    disconnect = () =>
        action.delete(route("integrations.destroy", disconnecting.value.id), {
            preserveScroll: true,
            onSuccess: () => (disconnecting.value = null),
        });
</script>
<template>
    <AppLayout title="Integrations">
        <header class="mb-8 max-w-2xl">
            <h1 class="text-3xl font-semibold">Integrations</h1>
            <p class="mt-2 text-slate-600">
                Bring events in from the tools you already use. Imports are read-only, so nothing is changed at the source.
            </p>
        </header>

        <section aria-labelledby="connections-heading">
            <h2 id="connections-heading" class="mb-3 text-lg font-semibold">Your connections</h2>
            <div v-if="!listed.length" class="workspace-panel p-6 text-sm text-slate-600">
                {{
                    canManage
                        ? "Nothing connected yet. Choose a source below to start importing events."
                        : "Ask your workspace owner to connect Humanitix or Google Calendar."
                }}
            </div>
            <ul v-else class="workspace-panel divide-y divide-slate-200">
                <li v-for="c in listed" :key="c.id" class="flex flex-wrap items-start gap-4 p-5">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl"
                        :class="sources[kind(c)]?.tile"
                        aria-hidden="true"
                    >
                        <component :is="sources[kind(c)]?.icon" class="size-5" />
                    </span>
                    <div class="min-w-[12rem] flex-1">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h3 class="break-words font-semibold">{{ c.name }}</h3>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="status(c)[1]">{{ status(c)[0] }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ integrationGuides[kind(c)]?.label }}
                            <template v-if="c.provider === 'google_calendar'">
                                · {{ c.settings?.calendars?.map((calendar) => calendar.name).join(", ") || "No calendars selected" }}
                            </template>
                        </p>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                            <span v-if="colours[c.colour]" class="inline-flex items-center gap-1.5">
                                <span class="size-2.5 rounded-full" :style="{ backgroundColor: colours[c.colour].hex }" aria-hidden="true"></span>
                                {{ colours[c.colour].label }} events
                                <span aria-hidden="true">·</span>
                            </span>
                            <span>{{ templateName(c) }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ lastSynced(c) }}</span>
                        </p>
                        <p v-if="c.last_error" role="alert" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">
                            {{ c.last_error }}
                        </p>
                    </div>
                    <div v-if="canManage" class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                        <template v-if="c.provider === 'google_calendar' && ['disconnected', 'reconnect_required'].includes(c.status)">
                            <a :href="route('integrations.google.connect', { connection: c.id })" class="workspace-secondary">Reconnect Google</a>
                        </template>
                        <template v-else>
                            <button
                                v-if="canSync(c)"
                                type="button"
                                class="workspace-secondary"
                                :disabled="busy(c) || action.processing"
                                @click="sync(c)"
                            >
                                <RefreshCw class="size-4" :class="{ 'animate-spin': c.status === 'syncing' }" aria-hidden="true" />Sync now
                            </button>
                            <a
                                v-if="c.provider === 'google_calendar'"
                                :href="route('integrations.google.edit', c.id)"
                                class="workspace-secondary"
                                ><Pencil class="size-4" aria-hidden="true" />{{ c.status === "needs_configuration" ? "Choose calendars" : "Edit" }}</a
                            >
                            <button v-else type="button" class="workspace-secondary" aria-haspopup="dialog" @click="edit(c)">
                                <Pencil class="size-4" aria-hidden="true" />{{ c.status === "disconnected" ? "Reconnect" : "Edit" }}
                            </button>
                        </template>
                        <button
                            v-if="c.status !== 'disconnected'"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="disconnecting = c"
                        >
                            <Unplug class="size-4" aria-hidden="true" />Disconnect
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <section v-if="canManage" id="event-imports" class="mt-10 scroll-mt-6" aria-labelledby="add-source-heading">
            <h2 id="add-source-heading" class="text-lg font-semibold">Add a source</h2>
            <p class="mb-4 mt-1 text-sm text-slate-600">New events arrive as drafts, so you can check them before they are published.</p>
            <div class="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="(source, key) in sources" :key="key" class="workspace-panel flex min-w-0 flex-col p-5">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl" :class="source.tile" aria-hidden="true">
                            <component :is="source.icon" class="size-5" />
                        </span>
                        <h3 class="font-semibold">{{ integrationGuides[key].label }}</h3>
                    </div>
                    <p class="mt-3 text-sm leading-6 text-slate-600">{{ integrationGuides[key].text }}</p>
                    <div class="mt-4">
                        <template v-if="key === 'google_calendar'">
                            <a v-if="googleConfigured" :href="route('integrations.google.connect')" class="workspace-secondary"><Plus class="size-4" aria-hidden="true" />Connect Google</a>
                            <p v-else class="text-sm text-slate-500">Google setup is needed on this installation.</p>
                        </template>
                        <button v-else-if="key === 'humanitix'" type="button" class="workspace-secondary" aria-haspopup="dialog" @click="openHumanitix()">
                            <Plus class="size-4" aria-hidden="true" />Connect Humanitix
                        </button>
                        <button v-else type="button" class="workspace-secondary" aria-haspopup="dialog" @click="inbound.open(key)">
                            <Plus v-if="key !== 'csv'" class="size-4" aria-hidden="true" />{{ key === "csv" ? "Choose file" : "Add connection" }}
                        </button>
                    </div>
                    <ProviderSetupGuide class="mt-4" :provider="key" />
                </article>
            </div>
            <div class="mt-4">
                <WebsiteEventImport :event-templates="eventTemplates" :field-templates="fieldTemplates" />
            </div>
        </section>

        <InboundImports
            v-if="canManage"
            ref="inbound"
            :event-templates="eventTemplates"
            :field-templates="fieldTemplates"
            :starter-templates="starterTemplates"
            :colours="colours"
        />
        <Modal :show="showForm" max-width="2xl" :closeable="!form.processing" @close="close"
            ><form class="bg-white" aria-labelledby="humanitix-form-heading" @submit.prevent="save">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 sm:px-7">
                    <div>
                        <h2 id="humanitix-form-heading" class="text-lg font-semibold">
                            {{ selected ? "Edit Humanitix" : "Connect Humanitix" }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-600">Imports are read-only. New events arrive as drafts.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Close"
                        @click="close"
                    >
                        <X class="size-5" />
                    </button>
                </div>
                <div class="max-h-[65vh] space-y-5 overflow-y-auto px-5 py-5 sm:px-7">
                    <div>
                        <label for="connection-name" class="workspace-label"
                            >Connection name</label
                        ><input
                            id="connection-name"
                            v-model="form.name"
                            required
                            class="workspace-input"
                            maxlength="255"
                        />
                    </div>
                    <div>
                        <label for="humanitix-key" class="workspace-label"
                            >Humanitix API key</label
                        ><input
                            id="humanitix-key"
                            v-model="form.api_key"
                            type="password"
                            autocomplete="off"
                            :required="
                                !selected || selected.status === 'disconnected'
                            "
                            class="workspace-input"
                        />
                        <p class="mt-2 text-xs leading-5 text-slate-500">
                            EventJunction only reads from Humanitix.
                            <template v-if="selected">Leave the key blank to keep the current one.</template>
                        </p>
                    </div>
                    <div>
                        <label for="import-template" class="workspace-label"
                            >Import into template</label
                        ><select
                            id="import-template"
                            v-model="form.template_id"
                            class="workspace-input"
                            @change="form.field_mapping = {}"
                        >
                            <option v-if="canCreateTemplate" value="">
                                Create a Humanitix template
                            </option>
                            <option
                                v-for="t in eventTemplates"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.name }}
                            </option>
                        </select>
                        <p
                            v-if="form.template_id === ''"
                            class="mt-2 text-xs text-slate-500"
                        >
                            Your workspace gets an editable template with
                            {{
                                Object.values(starterTemplates?.humanitix || {})
                                    .map((field) => field.label)
                                    .join(", ")
                            }}, filled in from Humanitix.
                        </p>
                        <p class="mt-2 text-xs text-slate-500">
                            Title, dates, timezone, status and location are
                            imported automatically. Map any other template
                            fields below. Mapping changes also apply to events
                            already imported on the next sync, keeping your
                            local edits.
                        </p>
                    </div>
                    <fieldset v-if="mappingFields.length" class="space-y-3">
                        <legend class="workspace-label">
                            Match template fields to Humanitix
                        </legend>
                        <div v-for="f in mappingFields" :key="f.id">
                            <label
                                :for="`mapping-${f.id}`"
                                class="workspace-label"
                                >{{ f.label
                                }}{{
                                    f.required ? " (required when editing)" : ""
                                }}</label
                            ><select
                                :id="`mapping-${f.id}`"
                                v-model="form.field_mapping[f.field_id]"
                                class="workspace-input"
                            >
                                <option value="">
                                    Leave empty / fill locally
                                </option>
                                <option
                                    v-for="(label, key) in sourceFields"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </div>
                    </fieldset>
                    <ColourPicker v-model="form.colour" :colours="colours" name="humanitix-colour" />
                    <p
                        v-for="(error, key) in form.errors"
                        :key="key"
                        role="alert"
                        class="text-sm text-red-700"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="flex justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-7">
                    <button
                        type="button"
                        class="workspace-secondary"
                        :disabled="form.processing"
                        @click="close"
                    >
                        Cancel</button
                    ><button
                        class="workspace-primary"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? "Saving…" : "Save and sync" }}
                    </button>
                </div>
            </form></Modal
        ><ConfirmationModal
            :show="!!disconnecting"
            @close="disconnecting = null"
            ><template #title>Disconnect {{ disconnecting?.name }}?</template
            ><template #content
                >Syncing will stop and the saved credentials will be removed.
                Events already imported stay in EventJunction.</template
            ><template #footer
                ><button
                    class="workspace-secondary"
                    @click="disconnecting = null"
                >
                    Cancel</button
                ><button
                    class="workspace-primary ml-3"
                    :disabled="action.processing"
                    @click="disconnect"
                >
                    Disconnect
                </button></template
            ></ConfirmationModal
        ></AppLayout
    >
</template>
