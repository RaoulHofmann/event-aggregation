<script setup>
import { computed, ref, watch, onMounted } from "vue";
import { Link, router, useForm, usePage } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/Layouts/AppLayout.vue";
import Modal from "@/Components/Modal.vue";
import ConfirmationModal from "@/Components/ConfirmationModal.vue";
import { Copy, ExternalLink, MapPin, Pencil, Trash2 } from "lucide-vue-next";
import Handler from "./Handler.vue";
import BulkActions from "./BulkActions.vue";
const props = defineProps({
    events: Object,
    eventTemplates: Array,
    fieldTemplates: Array,
    openCreate: Boolean,
    filters: Object,
    undatedCount: Number,
    bulkLimit: Number,
    focusEvent: Object,
});
const page = usePage();
const bulkSelected = ref(new Set());
const bulkIds = computed(() => Array.from(bulkSelected.value));
const visibleSelected = computed(() => props.events.data.filter((event) => bulkSelected.value.has(event.id)).length);
const pageSelected = computed(() => props.events.data.length > 0 && visibleSelected.value === props.events.data.length);
const bulkLimitReached = computed(() => bulkSelected.value.size >= props.bulkLimit);

function toggleSelection(id, checked) {
    if (!checked) bulkSelected.value.delete(id);
    else if (!bulkLimitReached.value) bulkSelected.value.add(id);
}

function togglePage(input) {
    const checked = input.checked && !bulkLimitReached.value;
    for (const event of props.events.data) {
        toggleSelection(event.id, checked);
    }
    input.checked = pageSelected.value;
    input.indeterminate = visibleSelected.value > 0 && !pageSelected.value;
}

function clearSelection() {
    bulkSelected.value.clear();
}

function bulkFinished() {
    clearSelection();
    if (props.events.current_page > props.events.last_page) {
        router.visit(props.events.last_page_url, { preserveState: true, preserveScroll: true, replace: true });
    }
    load();
}

watch([() => page.props.auth.user.current_team_id, () => props.filters.undated], clearSelection);
const view = ref(window.innerWidth < 768 ? "agenda" : "month"),
    anchor = ref(new Date()),
    displayZone = ref(
        Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC",
    );
const zones = [
    ...new Set([
        displayZone.value,
        "UTC",
        "Australia/Perth",
        "Australia/Sydney",
        "Europe/London",
        "America/New_York",
        ...(Intl.supportedValuesOf?.("timeZone") || []),
    ]),
].sort();
const search = ref(props.filters.search || ""),
    source = ref(props.filters.source || ""),
    template = ref(props.filters.template || ""),
    status = ref(props.filters.status || "");
const occurrences = ref([]),
    loading = ref(false),
    error = ref(""),
    selected = ref(null),
    showForm = ref(props.openCreate),
    details = ref(null),
    initialDate = ref("");
const action = useForm({}),
    occurrenceForm = useForm({
        occurrence_date: "",
        cancelled: false,
        starts_at: "",
        ends_at: "",
    });
const pad = (n) => String(n).padStart(2, "0"),
    key = (d) =>
        `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const first = computed(
    () => new Date(anchor.value.getFullYear(), anchor.value.getMonth(), 1),
);
const gridStart = computed(() => {
    const d = new Date(view.value === "week" ? anchor.value : first.value);
    d.setDate(d.getDate() - ((d.getDay() + 6) % 7));
    return d;
});
const days = computed(() =>
    Array.from({ length: view.value === "week" ? 7 : 42 }, (_, i) => {
        const d = new Date(gridStart.value);
        d.setDate(d.getDate() + i);
        return d;
    }),
);
const label = computed(() =>
    anchor.value.toLocaleDateString(undefined, {
        month: "long",
        year: "numeric",
    }),
);
const sourceNames = {
    eventnest: "EventJunction",
    humanitix: "Humanitix",
    google_calendar: "Google Calendar",
    ics: "Calendar feed",
    csv: "CSV import",
    wordpress: "WordPress",
    eventbrite: "Eventbrite",
    website: "Website",
};
const sourceName = (source) => sourceNames[source] || source;
// Events imported from a connection with a chosen colour use it; the rest keep the default green.
const chipStyle = (e) => (e.colour ? { borderLeftColor: e.colour, backgroundColor: `${e.colour}1a` } : {});
const matches = (e) =>
    (!source.value || e.source === source.value) &&
    (!template.value || e.template_id === Number(template.value)) &&
    (!status.value || e.status === status.value) &&
    (e.title || "").toLowerCase().includes(search.value.toLowerCase());
const filtered = computed(() => occurrences.value.filter(matches));
const dayKey = (iso) =>
    new Intl.DateTimeFormat("sv-SE", {
        timeZone: displayZone.value,
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).format(new Date(iso));
const onDay = (d) =>
    filtered.value.filter((e) => {
        const date = key(d),
            start = e.all_day ? e.start_date : dayKey(e.starts_at);
        const end = e.all_day
            ? e.end_date
            : dayKey(
                  new Date(
                      Math.max(
                          new Date(e.starts_at).getTime(),
                          new Date(e.ends_at).getTime() - 1,
                      ),
                  ).toISOString(),
              );
        return (
            date >= start &&
            (e.all_day && end > start ? date < end : date <= end)
        );
    });
const agendaDays = computed(() =>
    days.value
        .filter((d) => d.getMonth() === anchor.value.getMonth())
        .map((date) => ({ date, items: onDay(date) }))
        .filter((g) => g.items.length),
);
let requestId = 0;
const load = async () => {
    const id = ++requestId;
    loading.value = true;
    error.value = "";
    const end = new Date(gridStart.value);
    end.setDate(end.getDate() + (view.value === "week" ? 7 : 42));
    try {
        const { data } = await axios.get(route("api.v1.occurrences"), {
            params: {
                from: new Date(
                    gridStart.value.getTime() - 172800000,
                ).toISOString(),
                to: new Date(end.getTime() + 172800000).toISOString(),
                search: search.value,
                source: source.value,
                template: template.value,
                status: status.value,
            },
        });
        if (id === requestId) occurrences.value = data.data;
    } catch {
        if (id === requestId) {
            occurrences.value = [];
            error.value =
                "Unable to load this calendar. Try again or choose the table view.";
        }
    } finally {
        if (id === requestId) loading.value = false;
    }
};
const move = (n) => {
    if (view.value === "week") {
        const d = new Date(anchor.value);
        d.setDate(d.getDate() + n * 7);
        anchor.value = d;
    } else
        anchor.value = new Date(
            anchor.value.getFullYear(),
            anchor.value.getMonth() + n,
            1,
        );
};
const tableFilters = () => {
    router.get(
        route("events.index"),
        {
            search: search.value,
            source: source.value,
            template: template.value,
            status: status.value,
            undated: props.filters.undated || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};
const setUndated = (undated) =>
    router.get(
        route("events.index"),
        {
            search: search.value,
            source: source.value,
            template: template.value,
            status: status.value,
            undated: undated ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
let timer;
watch([search, source, template, status], () => {
    clearSelection();
    clearTimeout(timer);
    timer = setTimeout(() => {
        tableFilters();
        load();
    }, 300);
});
watch([anchor, view], load);
onMounted(() => {
    if (props.focusEvent) {
        if (props.focusEvent.starts_at) anchor.value = new Date(props.focusEvent.starts_at);
        showDetails(props.focusEvent);
        // Drop ?event= so a refresh after closing the modal does not reopen it.
        const url = new URL(window.location.href);
        url.searchParams.delete("event");
        window.history.replaceState(window.history.state, "", url);
    }
    load();
});
const open = (event = null, date = "") => {
    selected.value = event;
    initialDate.value = date;
    showForm.value = true;
    details.value = null;
};
const finished = () => {
    showForm.value = false;
    load();
};
const time = (e) =>
    e.all_day
        ? "All day"
        : new Date(e.starts_at).toLocaleTimeString(undefined, {
              hour: "numeric",
              minute: "2-digit",
              timeZone: displayZone.value,
          });
const showDetails = (e) => {
    details.value = e;
    showFullDescription.value = false;
    occurrenceForm.reset();
    occurrenceForm.clearErrors();
    occurrenceForm.occurrence_date = e.occurrence_date;
};
const editSeries = async (duplicate = false) => {
    try {
        const { data } = await axios.get(
            route("events.show", details.value.event_id),
        );
        open(
            duplicate
                ? {
                      ...data,
                      id: null,
                      title: `${data.title || "Event"} (copy)`,
                  }
                : data,
        );
    } catch {
        error.value = "Could not load this event.";
    }
};
const saveOccurrence = (cancelled) => {
    occurrenceForm.cancelled = cancelled;
    occurrenceForm.post(route("events.exceptions", details.value.event_id), {
        preserveScroll: true,
        onSuccess: () => {
            details.value = null;
            load();
        },
    });
};
// Imported descriptions (Google Calendar especially) carry boilerplate and long tracking links.
const BOILERPLATE = [
    /^To see detailed information for automatically created events like this one/i,
    /^This event was created from an email that you received in Gmail/i,
    /^Invitation from Google Calendar/i,
    /^You are receiving this (courtesy )?email/i,
    /^Forwarding this invitation could allow any recipient/i,
    /^Learn more https:\/\/support\.google\.com\/calendar/i,
];
const cleanDescription = (text) => {
    if (!text) return [];
    let plain = String(text)
        .replace(/<br\s*\/?>/gi, "\n")
        .replace(/<\/(p|div|li|h\d)>/gi, "\n\n");
    if (/<[a-z][\s\S]*>/i.test(plain))
        plain = new DOMParser().parseFromString(plain, "text/html").body.textContent || "";
    plain = plain.replace(/-::~[:~]+::~-[\s\S]*?-::~[:~]+::~-/g, "");
    return plain
        .split(/\n\s*\n/)
        .map((p) => p.replace(/[ \t]+\n/g, "\n").trim())
        .filter((p) => p && !BOILERPLATE.some((r) => r.test(p)));
};
const URL_PATTERN = /(https?:\/\/[^\s<>"')\]]+)/g;
const linkParts = (paragraph) =>
    paragraph.split(URL_PATTERN).filter(Boolean).map((text) => {
        if (!/^https?:\/\//.test(text)) return { text };
        let label = text;
        try {
            label = new URL(text).hostname.replace(/^www\./, "");
        } catch {}
        return { href: text, text: label };
    });
const showFullDescription = ref(false);
const descriptionParagraphs = computed(() => cleanDescription(details.value?.description));
const descriptionIsLong = computed(
    () => descriptionParagraphs.value.length > 2 || descriptionParagraphs.value.join(" ").length > 280,
);
const visibleParagraphs = computed(() =>
    showFullDescription.value || !descriptionIsLong.value
        ? descriptionParagraphs.value
        : descriptionParagraphs.value.slice(0, 2),
);
const HIDDEN_FIELDS = ["title", "name", "description", "location"];
const extraFields = computed(() =>
    Object.entries(details.value?.custom_fields || {}).filter(
        ([k, v]) => !HIDDEN_FIELDS.includes(k) && v !== null && v !== "" && typeof v !== "object",
    ),
);
const fieldLabel = (k) => props.fieldTemplates.find((f) => f.field_id === k)?.label || k;
const dateOnly = (ymd) => {
    const [y, m, d] = ymd.split("-").map(Number);
    return new Date(Date.UTC(y, m - 1, d));
};
const when = (e) => {
    if (!e.starts_at) return "No date set";
    if (e.all_day) {
        const start = dateOnly(e.start_date);
        const last = new Date(Math.max(start, dateOnly(e.end_date) - 86400000));
        const fmt = (d, year) =>
            d.toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short", ...(year ? { year: "numeric" } : {}), timeZone: "UTC" });
        return last.getTime() === start.getTime()
            ? `${fmt(start, true)} · All day`
            : `${fmt(start, start.getUTCFullYear() !== last.getUTCFullYear())} – ${fmt(last, true)} · All day`;
    }
    const opts = { timeZone: displayZone.value };
    const start = new Date(e.starts_at),
        end = e.ends_at ? new Date(e.ends_at) : null;
    const day = (d) => d.toLocaleDateString(undefined, { ...opts, weekday: "short", day: "numeric", month: "short", year: "numeric" });
    const clock = (d) => d.toLocaleTimeString(undefined, { ...opts, hour: "numeric", minute: "2-digit" });
    if (!end || end <= start) return `${day(start)}, ${clock(start)}`;
    return day(start) === day(end)
        ? `${day(start)}, ${clock(start)} – ${clock(end)}`
        : `${day(start)}, ${clock(start)} – ${day(end)}, ${clock(end)}`;
};
const sourceLinkLabel = (e) =>
    e.source === "google_calendar"
        ? "Open in Google Calendar"
        : e.source === "humanitix"
          ? "Open in Humanitix"
          : "Open source";
const pendingDelete = ref(null);
const remove = (event) => {
    pendingDelete.value = {
        id: event.event_id ?? event.id,
        title: event.title || event.event_data?.title || event.event_data?.name || "this event",
        recurring: !!(event.recurring || event.recurrence),
        imported: event.source && event.source !== "eventnest",
    };
};
const confirmRemove = () =>
    action.delete(route("events.destroy", pendingDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            pendingDelete.value = null;
            details.value = null;
            load();
        },
    });
</script>
<template>
    <AppLayout title="Events" wide>
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <h1 class="text-3xl font-semibold">Events</h1>
            <div class="flex flex-wrap gap-3">
                <button class="workspace-primary" @click="open()">Create event</button>
            </div>
        </div>
        <section class="workspace-panel overflow-hidden">
            <div class="flex flex-wrap gap-3 border-b p-4">
                <input
                    v-model="search"
                    aria-label="Search events"
                    type="search"
                    placeholder="Search events…"
                    class="workspace-input sm:max-w-xs"
                />
                <select
                    v-model="source"
                    aria-label="Filter by source"
                    class="workspace-input sm:w-40"
                >
                    <option value="">All sources</option>
                    <option v-for="(name, key) in sourceNames" :key="key" :value="key">{{ name }}</option>
                </select>
                <select
                    v-model="template"
                    aria-label="Filter by template"
                    class="workspace-input sm:w-44"
                >
                    <option value="">All templates</option>
                    <option
                        v-for="t in eventTemplates"
                        :key="t.id"
                        :value="t.id"
                    >
                        {{ t.name }}
                    </option>
                </select>
                <select
                    v-model="status"
                    aria-label="Filter by status"
                    class="workspace-input sm:w-40"
                >
                    <option value="">All statuses</option>
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                    <option value="cancelled">Cancelled</option>
                </select>
                <button
                    v-if="search || source || template || status"
                    class="workspace-secondary"
                    aria-label="Clear filters"
                    @click="
                        search = '';
                        source = '';
                        template = '';
                        status = '';
                    "
                >
                    Clear filters
                </button>
            </div>
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
            >
                <div class="flex items-center gap-2">
                    <button
                        class="workspace-secondary"
                        :aria-label="
                            view === 'week' ? 'Previous week' : 'Previous month'
                        "
                        @click="move(-1)"
                    >
                        ‹</button
                    ><button
                        class="workspace-secondary"
                        @click="anchor = new Date()"
                    >
                        Today</button
                    ><button
                        class="workspace-secondary"
                        :aria-label="
                            view === 'week' ? 'Next week' : 'Next month'
                        "
                        @click="move(1)"
                    >
                        ›
                    </button>
                    <h2 class="ml-2 font-semibold">{{ label }}</h2>
                    <input
                        aria-label="Jump to date"
                        type="date"
                        class="workspace-input w-36"
                        :value="key(anchor)"
                        @change="
                            anchor = new Date($event.target.value + 'T12:00:00')
                        "
                    />
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="v in ['month', 'week', 'agenda', 'table']"
                        :key="v"
                        :aria-pressed="view === v"
                        :class="
                            view === v
                                ? 'workspace-primary'
                                : 'workspace-secondary'
                        "
                        @click="view = v"
                    >
                        {{ v[0].toUpperCase() + v.slice(1) }}</button
                    ><button
                        class="workspace-secondary"
                        @click="
                            view = 'table';
                            setUndated(true);
                        "
                    >
                        Undated ({{ undatedCount }})
                    </button>
                </div>
            </div>
            <div
                class="flex flex-wrap items-center gap-3 px-4 py-2 text-xs text-slate-500"
            >
                <label
                    >Display timezone
                    <select
                        v-model="displayZone"
                        class="ml-1 max-w-48 rounded border-slate-200 text-xs"
                    >
                        <option v-for="zone in zones" :key="zone" :value="zone">
                            {{ zone }}
                        </option>
                    </select></label
                ><span>All-day events keep their original dates.</span>
            </div>
            <p v-if="loading && view !== 'table'" role="status" class="p-4">
                Loading calendar…
            </p>
            <p v-if="error" role="alert" class="p-4 text-red-700">
                {{ error }}
                <button class="underline" @click="load">Retry</button>
            </p>
            <template v-if="view === 'month' || view === 'week'">
                <div class="overflow-x-auto">
                    <div class="min-w-[700px]">
                        <div
                            class="grid grid-cols-7 bg-slate-50 text-center text-xs font-semibold"
                        >
                            <div
                                v-for="d in [
                                    'Mon',
                                    'Tue',
                                    'Wed',
                                    'Thu',
                                    'Fri',
                                    'Sat',
                                    'Sun',
                                ]"
                                :key="d"
                                class="p-3"
                            >
                                {{ d }}
                            </div>
                        </div>
                        <div class="grid grid-cols-7">
                            <section
                                v-for="d in days"
                                :key="key(d)"
                                class="border-b border-r p-2 sm:p-3"
                                :style="{
                                    minHeight:
                                        view === 'week'
                                            ? 'max(420px, calc(100dvh - 350px))'
                                            : '148px',
                                }"
                                :class="
                                    d.getMonth() !== anchor.getMonth()
                                        ? 'bg-slate-50 text-slate-400'
                                        : ''
                                "
                            >
                                <button
                                    :aria-label="`Create event on ${key(d)}`"
                                    class="mb-2 rounded-full px-2 py-1 text-sm hover:bg-emerald-100"
                                    :class="
                                        key(d) === key(new Date())
                                            ? 'bg-emerald-700 text-white'
                                            : ''
                                    "
                                    @click="open(null, key(d))"
                                >
                                    {{ d.getDate() }}
                                </button>
                                <button
                                    v-for="e in onDay(d).slice(0, 3)"
                                    :key="e.id"
                                    class="mb-1 block w-full rounded border-l-2 px-2 py-1 text-left text-xs hover:brightness-95"
                                    :class="[
                                        e.colour
                                            ? 'text-slate-900'
                                            : 'border-emerald-600 bg-emerald-50 text-emerald-950',
                                        e.status === 'cancelled'
                                            ? 'line-through opacity-60'
                                            : '',
                                    ]"
                                    :style="chipStyle(e)"
                                    @click="showDetails(e)"
                                >
                                    <span class="font-medium"
                                        >{{ time(e) }} {{ e.title }}</span
                                    ><span class="block text-[10px]"
                                        >{{ sourceName(e.source) }} · {{ e.status
                                        }}{{
                                            e.recurring ? " · Repeats" : ""
                                        }}</span
                                    ></button
                                ><button
                                    v-if="onDay(d).length > 3"
                                    class="text-xs font-medium text-emerald-800 underline"
                                    @click="
                                        anchor = new Date(d);
                                        view = 'agenda';
                                    "
                                >
                                    +{{ onDay(d).length - 3 }} more · open
                                    agenda
                                </button>
                            </section>
                        </div>
                    </div>
                </div>
            </template>
            <div v-if="view === 'agenda'" class="divide-y">
                <p
                    v-if="!agendaDays.length && !loading"
                    class="p-10 text-center text-slate-500"
                >
                    No scheduled events this month match your filters.
                </p>
                <section v-for="g in agendaDays" :key="key(g.date)" class="p-5">
                    <h3 class="mb-3 font-semibold">
                        {{
                            g.date.toLocaleDateString(undefined, {
                                weekday: "long",
                                day: "numeric",
                                month: "short",
                            })
                        }}
                    </h3>
                    <button
                        v-for="e in g.items"
                        :key="e.id"
                        class="mb-2 flex w-full flex-wrap items-center gap-3 rounded-lg border p-3 text-left hover:bg-slate-50"
                        :class="e.colour ? 'border-l-4' : ''"
                        :style="e.colour ? { borderLeftColor: e.colour } : {}"
                        @click="showDetails(e)"
                    >
                        <span class="text-sm text-emerald-800">{{
                            time(e)
                        }}</span
                        ><span class="flex-1 font-medium">{{ e.title }}</span
                        ><span class="text-xs text-slate-500"
                            >{{ sourceName(e.source) }} · {{ e.status
                            }}{{ e.recurring ? " · Repeats" : "" }}</span
                        >
                    </button>
                </section>
            </div>
            <div v-if="view === 'table'">
                <button
                    v-if="filters.undated"
                    class="m-4 workspace-secondary"
                    @click="setUndated(false)"
                >
                    Show dated and undated events
                </button>
                <BulkActions :ids="bulkIds" @clear="clearSelection" @complete="bulkFinished" />
                <p v-if="bulkLimitReached" role="status" class="px-4 py-2 text-sm text-slate-600">You can update or delete up to {{ bulkLimit }} events at a time.</p>
                <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="w-12 py-4 pl-4">
                                <input
                                    type="checkbox"
                                    aria-label="Select events on this page"
                                    :checked="pageSelected"
                                    :indeterminate.prop="visibleSelected > 0 && !pageSelected"
                                    :disabled="!events.data.length || (bulkLimitReached && !pageSelected && visibleSelected === 0)"
                                    @change="togglePage($event.target)"
                                />
                            </th>
                            <th class="p-4">Event</th>
                            <th class="p-4">Schedule</th>
                            <th class="p-4">Source / status</th>
                            <th class="p-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="e in events.data"
                            :key="e.id"
                            class="border-t"
                        >
                            <td class="py-4 pl-4">
                                <input
                                    type="checkbox"
                                    :aria-label="`Select ${e.title || e.event_data?.title || e.event_data?.name || 'event #' + e.id}`"
                                    :checked="bulkSelected.has(e.id)"
                                    :disabled="bulkLimitReached && !bulkSelected.has(e.id)"
                                    @change="toggleSelection(e.id, $event.target.checked)"
                                />
                            </td>
                            <td class="p-4 font-medium">
                                {{
                                    e.title ||
                                    e.event_data?.title ||
                                    e.event_data?.name ||
                                    `Event #${e.id}`
                                }}
                                <p class="text-xs font-normal text-slate-500">
                                    {{ e.location }}
                                </p>
                            </td>
                            <td class="p-4">
                                {{
                                    e.starts_at
                                        ? new Date(e.starts_at).toLocaleString()
                                        : "Undated"
                                }}<span
                                    v-if="e.recurrence"
                                    class="block text-xs"
                                    >Repeats {{ e.recurrence.frequency }}</span
                                >
                            </td>
                            <td class="p-4">{{ sourceName(e.source) }} · {{ e.status }}</td>
                            <td class="p-4">
                                <button
                                    :aria-label="`Edit event ${e.id}`"
                                    class="mr-3 text-emerald-800 underline"
                                    @click="open(e)"
                                >
                                    Edit</button
                                ><a
                                    v-if="e.source_url"
                                    :href="e.source_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mr-3 underline"
                                    >Open source</a
                                ><button
                                    :aria-label="`Delete event ${e.id}`"
                                    class="text-red-700 underline"
                                    @click="remove(e)"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
                <p v-if="!events.data.length" class="p-10 text-center">
                    No events match your search
                </p>
                <nav aria-label="Event pages" class="flex flex-wrap gap-2 p-4">
                    <button
                        v-for="(link, i) in events.links"
                        :key="i"
                        :disabled="!link.url || link.active"
                        class="workspace-secondary"
                        @click="
                            router.visit(link.url, {
                                preserveState: true,
                                preserveScroll: true,
                            })
                        "
                    >
                        <span v-html="link.label" />
                    </button>
                </nav>
            </div>
        </section>
        <Modal :show="showForm" max-width="editor" @close="showForm = false"
            ><Handler
                v-if="showForm"
                :event="selected"
                :initial-date="initialDate"
                :templates="
                    eventTemplates.filter((t) => t.source === 'eventnest')
                "
                :fields="fieldTemplates"
                @submit="finished"
                @cancel="showForm = false"
        /></Modal>
        <Modal :show="!!details" max-width="2xl" @close="details = null"
            ><div v-if="details" class="space-y-5 bg-white p-6">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="flex items-center gap-2 text-xl font-semibold [overflow-wrap:anywhere]"><span v-if="details.colour" class="size-3 shrink-0 rounded-full" :style="{ backgroundColor: details.colour }" aria-hidden="true"></span>{{ details.title }}</h2>
                        <p class="mt-1 text-sm text-slate-700">{{ when(details) }}</p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ sourceName(details.source) }} ·
                            <span class="capitalize">{{ details.status }}</span
                            ><template v-if="details.recurring"> · Repeats</template
                            ><template v-if="!details.all_day && details.starts_at && details.timezone !== displayZone">
                                · {{ details.timezone }}</template
                            >
                        </p>
                    </div>
                    <button
                        class="shrink-0 text-sm text-slate-500 hover:text-slate-800"
                        aria-label="Close event details"
                        @click="details = null"
                    >
                        Close
                    </button>
                </div>
                <img
                    v-if="details.image_url"
                    :src="details.image_url"
                    alt=""
                    class="max-h-64 w-full rounded-lg bg-slate-50 object-contain"
                />
                <p v-if="details.location" class="flex items-start gap-2 text-sm">
                    <MapPin class="mt-0.5 size-4 shrink-0 text-slate-400" />{{ details.location }}
                </p>
                <div v-if="descriptionParagraphs.length" class="space-y-2 text-sm text-slate-600">
                    <p
                        v-for="(paragraph, i) in visibleParagraphs"
                        :key="i"
                        class="whitespace-pre-line [overflow-wrap:anywhere]"
                        :class="!showFullDescription && descriptionIsLong ? 'line-clamp-3' : ''"
                    >
                        <template v-for="(part, j) in linkParts(paragraph)" :key="j"
                            ><a
                                v-if="part.href"
                                :href="part.href"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="underline underline-offset-2"
                                >{{ part.text }}</a
                            ><template v-else>{{ part.text }}</template></template
                        >
                    </p>
                    <button
                        v-if="descriptionIsLong"
                        class="text-xs font-medium text-slate-700 underline underline-offset-2"
                        @click="showFullDescription = !showFullDescription"
                    >
                        {{ showFullDescription ? "Show less" : "Show more" }}
                    </button>
                </div>
                <details v-if="extraFields.length" class="text-sm">
                    <summary class="cursor-pointer text-slate-600">
                        {{ extraFields.length }} more field{{ extraFields.length === 1 ? "" : "s" }}
                    </summary>
                    <dl class="mt-3 grid gap-3">
                        <div v-for="[k, value] in extraFields" :key="k">
                            <dt class="font-medium">{{ fieldLabel(k) }}</dt>
                            <dd class="whitespace-pre-wrap text-slate-600 [overflow-wrap:anywhere]">{{ value }}</dd>
                        </div>
                    </dl>
                </details>
                <div class="flex flex-wrap items-center gap-2 border-t pt-4">
                    <button class="workspace-primary" @click="editSeries(false)">
                        <Pencil class="size-4" />{{ details.recurring ? "Edit series" : "Edit" }}</button
                    ><button class="workspace-secondary" @click="editSeries(true)">
                        <Copy class="size-4" />Duplicate</button
                    ><a
                        v-if="details.source_url"
                        class="workspace-secondary"
                        :href="details.source_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        ><ExternalLink class="size-4" />{{ sourceLinkLabel(details) }}</a
                    ><button
                        class="ml-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                        @click="remove(details)"
                    >
                        <Trash2 class="size-4" />Delete
                    </button>
                </div>
                <fieldset
                    v-if="details.recurring"
                    class="space-y-3 border-t pt-4"
                >
                    <legend class="pt-4 font-semibold">
                        Change this occurrence only
                    </legend>
                    <p class="text-xs text-slate-500">
                        Enter local times in {{ details.timezone }}. Original
                        date: {{ details.occurrence_date }}.
                    </p>
                    <label class="workspace-label"
                        >New start<input
                            v-model="occurrenceForm.starts_at"
                            type="datetime-local"
                            class="workspace-input" /></label
                    ><label class="workspace-label"
                        >New end<input
                            v-model="occurrenceForm.ends_at"
                            type="datetime-local"
                            class="workspace-input"
                    /></label>
                    <p
                        v-for="(message, k) in occurrenceForm.errors"
                        :key="k"
                        role="alert"
                        class="text-sm text-red-700"
                    >
                        {{ message }}
                    </p>
                    <button
                        class="workspace-primary"
                        :disabled="occurrenceForm.processing"
                        @click="saveOccurrence(false)"
                    >
                        Reschedule occurrence</button
                    ><button
                        class="workspace-secondary ml-2"
                        :disabled="occurrenceForm.processing"
                        @click="saveOccurrence(true)"
                    >
                        Skip occurrence
                    </button>
                </fieldset>
            </div></Modal
        >
        <ConfirmationModal
            :show="!!pendingDelete"
            max-width="lg"
            :closeable="!action.processing"
            @close="pendingDelete = null"
        >
            <template #title
                >Delete {{ pendingDelete?.recurring ? "this series" : "this event" }}?</template
            >
            <template #content>
                <p>
                    “{{ pendingDelete?.title }}”
                    {{ pendingDelete?.recurring ? "and every occurrence in the series" : "" }}
                    will be removed from EventJunction.<template v-if="pendingDelete?.imported">
                        It stays hidden after future syncs and is not deleted at its source.</template
                    >
                </p>
            </template>
            <template #footer>
                <button type="button" class="workspace-secondary mr-2" :disabled="action.processing" @click="pendingDelete = null">
                    Cancel
                </button>
                <button
                    type="button"
                    class="workspace-primary !bg-red-700 hover:!bg-red-800"
                    :disabled="action.processing"
                    @click="confirmRemove"
                >
                    Delete
                </button>
            </template>
        </ConfirmationModal>
    </AppLayout>
</template>
