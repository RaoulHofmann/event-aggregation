<script setup>
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { Link } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";

const props = defineProps({
    spec: Object,
    baseUrl: String,
    workspaceName: String,
});

const METHODS = ["get", "post", "put", "patch", "delete"];
const methodStyles = {
    GET: "bg-emerald-50 text-emerald-800 ring-emerald-200",
    POST: "bg-sky-50 text-sky-800 ring-sky-200",
    PUT: "bg-amber-50 text-amber-900 ring-amber-200",
    PATCH: "bg-amber-50 text-amber-900 ring-amber-200",
    DELETE: "bg-red-50 text-red-800 ring-red-200",
};

function resolve(value) {
    let current = value;
    for (let depth = 0; current?.$ref && depth < 10; depth++) {
        current = current.$ref
            .replace(/^#\//, "")
            .split("/")
            .reduce((node, key) => node?.[key], props.spec);
    }
    return current;
}

function sampleValue(schema, depth = 0) {
    const s = resolve(schema);
    if (!s || depth > 4) return undefined;
    if (s.example !== undefined) return s.example;
    if (s.default !== undefined) return s.default;
    if (s.enum?.length) return s.enum[0];
    if (s.type === "object" || s.properties) {
        const out = {};
        for (const [key, child] of Object.entries(s.properties ?? {})) {
            const field = resolve(child);
            const required = s.required?.includes(key);
            if (!required && field?.nullable && field.example === undefined) continue;
            const value = sampleValue(field, depth + 1);
            if (value !== undefined) out[key] = value;
        }
        return out;
    }
    if (s.type === "array") {
        const item = sampleValue(s.items, depth + 1);
        return item === undefined ? [] : [item];
    }
    if (s.format === "date-time") return "2027-01-15T09:00:00+08:00";
    if (s.format === "date") return "2027-01-15";
    if (s.type === "integer" || s.type === "number") return s.minimum ?? 1;
    if (s.type === "boolean") return false;
    if (s.type === "string") return s.nullable ? undefined : "";
    return undefined;
}

const operations = computed(() => {
    const list = [];
    for (const [path, item] of Object.entries(props.spec?.paths ?? {})) {
        for (const method of METHODS) {
            const op = item[method];
            if (!op) continue;
            const parameters = [...(item.parameters ?? []), ...(op.parameters ?? [])].map(resolve).filter(Boolean);
            const bodySchema = resolve(op.requestBody)?.content?.["application/json"]?.schema;
            list.push({
                id: `${method}-${path}`,
                method: method.toUpperCase(),
                path,
                tag: op.tags?.[0] ?? "Other",
                summary: op.summary ?? path,
                description: op.description ?? "",
                parameters,
                bodySchema,
                responses: Object.entries(op.responses ?? {}).map(([code, response]) => ({
                    code,
                    description: resolve(response)?.description ?? "",
                })),
            });
        }
    }
    return list;
});

const tagOrder = computed(() => (props.spec?.tags ?? []).map((tag) => tag.name));
const filter = ref("");
const groups = computed(() => {
    const term = filter.value.trim().toLowerCase();
    const matches = operations.value.filter((op) =>
        !term || `${op.method} ${op.path} ${op.summary}`.toLowerCase().includes(term));
    const byTag = new Map();
    for (const op of matches) {
        if (!byTag.has(op.tag)) byTag.set(op.tag, []);
        byTag.get(op.tag).push(op);
    }
    const rank = (tag) => {
        const index = tagOrder.value.indexOf(tag);
        return index === -1 ? 99 : index;
    };
    return [...byTag.entries()]
        .sort(([a], [b]) => rank(a) - rank(b))
        .map(([tag, ops]) => ({
            tag,
            ops: ops.sort((a, b) => (a.method === "GET" ? 0 : 1) - (b.method === "GET" ? 0 : 1) || a.path.localeCompare(b.path)),
        }));
});

const selectedId = ref(null);
const selected = computed(() =>
    operations.value.find((op) => op.id === selectedId.value) ?? operations.value[0] ?? null);

const auth = ref("session");
const apiKey = ref("");
const values = ref({});
const body = ref("");
const bodyError = ref("");
const response = ref(null);
const sending = ref(false);
const copied = ref(false);

function resetInputs(op) {
    const next = {};
    for (const parameter of op?.parameters ?? []) {
        const schema = resolve(parameter.schema);
        next[parameter.name] = parameter.required && schema?.example !== undefined ? String(schema.example) : "";
    }
    values.value = next;
    body.value = op?.bodySchema ? JSON.stringify(sampleValue(op.bodySchema) ?? {}, null, 2) : "";
    bodyError.value = "";
    if (op && op.method !== "GET") auth.value = "key";
    response.value = null;
    copied.value = false;
}

watch(selected, resetInputs, { immediate: true });

function select(op) {
    selectedId.value = op.id;
    history.replaceState(history.state, "", `#${encodeURIComponent(op.id)}`);
    if (window.matchMedia("(max-width: 1023px)").matches) {
        nextTick(() => document.getElementById("operation-heading")?.scrollIntoView({ block: "start" }));
    }
}

onMounted(() => {
    const id = decodeURIComponent(window.location.hash.slice(1));
    if (operations.value.some((op) => op.id === id)) selectedId.value = id;
});

const isWrite = computed(() => selected.value && selected.value.method !== "GET");
const usesKey = computed(() => auth.value === "key" || isWrite.value);

const missing = computed(() => (selected.value?.parameters ?? [])
    .filter((p) => p.required && !String(values.value[p.name] ?? "").trim())
    .map((p) => p.name));

const requestPath = computed(() => {
    const op = selected.value;
    if (!op) return "";
    let path = op.path;
    const query = new URLSearchParams();
    for (const parameter of op.parameters) {
        const value = String(values.value[parameter.name] ?? "").trim();
        if (parameter.in === "path") {
            path = path.replace(`{${parameter.name}}`, value ? encodeURIComponent(value) : `{${parameter.name}}`);
        } else if (parameter.in === "query" && value) {
            query.append(parameter.name, value);
        }
    }
    const search = query.toString();
    return search ? `${path}?${search}` : path;
});

const curl = computed(() => {
    const op = selected.value;
    if (!op) return "";
    const lines = [
        `curl${op.method === "GET" ? "" : ` -X ${op.method}`} "${props.baseUrl}${requestPath.value}"`,
        `  -H "Authorization: Bearer $EVENTJUNCTION_TOKEN"`,
        `  -H "Accept: application/json"`,
    ];
    if (op.bodySchema) {
        lines.push(`  -H "Content-Type: application/json"`);
        lines.push(`  -d '${body.value.replace(/'/g, "'\\''")}'`);
    }
    return lines.join(" \\\n");
});

const blockedReason = computed(() => {
    if (missing.value.length) return `Fill in ${missing.value.join(", ")}.`;
    if (usesKey.value && !apiKey.value.trim()) {
        return isWrite.value
            ? "Write requests need an API key with the matching permission."
            : "Paste an API key, or switch to your signed-in session.";
    }
    return "";
});

async function send() {
    const op = selected.value;
    if (!op || blockedReason.value) return;
    let payload;
    if (op.bodySchema) {
        try {
            payload = JSON.stringify(JSON.parse(body.value || "{}"));
            bodyError.value = "";
        } catch (error) {
            bodyError.value = `The request body is not valid JSON: ${error.message}`;
            return;
        }
    }
    const headers = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
    if (payload) headers["Content-Type"] = "application/json";
    if (usesKey.value) headers.Authorization = `Bearer ${apiKey.value.trim()}`;

    sending.value = true;
    const started = performance.now();
    try {
        const res = await fetch(requestPath.value, {
            method: op.method,
            headers,
            body: payload,
            credentials: usesKey.value ? "omit" : "same-origin",
            redirect: "manual",
        });
        const text = await res.text();
        let pretty = text;
        try {
            pretty = JSON.stringify(JSON.parse(text), null, 2);
        } catch {
            // Not JSON; show the raw text.
        }
        response.value = {
            status: res.status || 0,
            ok: res.ok,
            label: res.type === "opaqueredirect" ? "Redirected: sign in again" : res.statusText,
            ms: Math.round(performance.now() - started),
            remaining: res.headers.get("X-RateLimit-Remaining"),
            body: pretty.length > 40000 ? `${pretty.slice(0, 40000)}\n… response truncated` : pretty,
        };
    } catch (error) {
        response.value = { status: 0, ok: false, label: "Network error", ms: 0, body: error.message };
    } finally {
        sending.value = false;
    }
}

async function copyCurl() {
    try {
        await navigator.clipboard.writeText(curl.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

function inputType(parameter) {
    const schema = resolve(parameter.schema);
    return schema?.type === "integer" || schema?.type === "number" ? "number" : "text";
}
</script>

<template>
    <AppLayout title="API docs">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold">API docs</h1>
                <p class="mt-2 max-w-2xl text-sm text-slate-600">
                    Browse every endpoint and send real requests.
                    Read requests can run as you in
                    <strong class="font-semibold text-slate-800">{{ workspaceName ?? "your current workspace" }}</strong>.
                    Write requests need an API key.
                </p>
            </div>
            <div class="flex flex-wrap gap-2 text-sm">
                <Link :href="route('api-tokens.index')" class="workspace-secondary">Manage API keys</Link>
                <a href="/docs/api" class="workspace-secondary">Guide</a>
                <a href="/docs" class="workspace-secondary" target="_blank" rel="noopener">OpenAPI JSON</a>
            </div>
        </div>

        <p v-if="!spec" class="workspace-panel p-6 text-sm text-slate-600">The API reference is not available right now.</p>

        <div v-else class="grid items-start gap-6 lg:grid-cols-[minmax(240px,300px)_minmax(0,1fr)]">
            <nav class="workspace-panel p-3 lg:sticky lg:top-5" aria-label="API endpoints">
                <label for="endpoint-filter" class="sr-only">Filter endpoints</label>
                <input id="endpoint-filter" v-model="filter" type="search" class="workspace-input mb-3 w-full" placeholder="Filter endpoints" />
                <div v-for="group in groups" :key="group.tag" class="mb-3 last:mb-0">
                    <h2 class="px-2 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ group.tag }}</h2>
                    <ul class="space-y-0.5">
                        <li v-for="op in group.ops" :key="op.id">
                            <button
                                type="button"
                                class="flex w-full items-start gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-slate-50"
                                :class="selected?.id === op.id ? 'bg-emerald-50 text-emerald-950' : 'text-slate-700'"
                                :aria-current="selected?.id === op.id ? 'true' : undefined"
                                @click="select(op)"
                            >
                                <span class="mt-0.5 w-12 shrink-0 rounded px-1 text-center font-mono text-[10px] font-semibold ring-1" :class="methodStyles[op.method]">{{ op.method }}</span>
                                <span class="min-w-0">
                                    <span class="block">{{ op.summary }}</span>
                                    <span class="block truncate font-mono text-[11px] text-slate-500">{{ op.path }}</span>
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>
                <p v-if="!groups.length" class="px-2 py-3 text-sm text-slate-500">No endpoints match.</p>
            </nav>

            <div v-if="selected" class="min-w-0 space-y-6">
                <section class="workspace-panel p-5 sm:p-6" aria-labelledby="operation-heading">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded px-2 py-0.5 font-mono text-xs font-semibold ring-1" :class="methodStyles[selected.method]">{{ selected.method }}</span>
                        <code class="break-all font-mono text-sm text-slate-800">{{ selected.path }}</code>
                    </div>
                    <h2 id="operation-heading" class="mt-3 text-xl font-semibold">{{ selected.summary }}</h2>
                    <p v-if="selected.description" class="mt-1 text-sm text-slate-600">{{ selected.description }}</p>

                    <fieldset class="mt-5">
                        <legend class="workspace-label">Authentication</legend>
                        <div class="mt-1 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                            <label class="flex items-center gap-2" :class="isWrite ? 'text-slate-400' : ''">
                                <input v-model="auth" type="radio" value="session" :disabled="isWrite" />
                                Signed-in session (read only)
                            </label>
                            <label class="flex items-center gap-2">
                                <input v-model="auth" type="radio" value="key" />
                                API key
                            </label>
                        </div>
                        <div v-if="usesKey" class="mt-3">
                            <label for="api-key" class="sr-only">API key</label>
                            <input id="api-key" v-model="apiKey" type="password" autocomplete="off" spellcheck="false" class="workspace-input w-full font-mono" placeholder="Paste an API key" aria-describedby="api-key-help" />
                            <p id="api-key-help" class="mt-1 text-xs text-slate-600">Used only for requests from this page and forgotten when you leave it. A key's own workspace and permissions apply.</p>
                        </div>
                    </fieldset>

                    <div v-if="selected.parameters.length" class="mt-5">
                        <h3 class="workspace-label">Parameters</h3>
                        <div class="mt-2 divide-y rounded-lg border border-slate-200">
                            <div v-for="parameter in selected.parameters" :key="parameter.in + parameter.name" class="grid gap-2 p-3 sm:grid-cols-[minmax(0,220px)_minmax(0,1fr)] sm:items-start">
                                <div>
                                    <label :for="`param-${parameter.name}`" class="font-mono text-sm font-semibold text-slate-800">{{ parameter.name }}</label>
                                    <span v-if="parameter.required" class="ml-1 text-xs font-semibold text-red-700">required</span>
                                    <p class="text-xs text-slate-500">{{ parameter.in }}<template v-if="resolve(parameter.schema)?.type"> · {{ resolve(parameter.schema).type }}</template><template v-if="resolve(parameter.schema)?.default !== undefined"> · default {{ resolve(parameter.schema).default }}</template></p>
                                </div>
                                <div>
                                    <select v-if="resolve(parameter.schema)?.enum" :id="`param-${parameter.name}`" v-model="values[parameter.name]" class="workspace-input w-full">
                                        <option value="">{{ resolve(parameter.schema).default !== undefined ? `Default (${resolve(parameter.schema).default})` : "Any" }}</option>
                                        <option v-for="option in resolve(parameter.schema).enum" :key="option" :value="String(option)">{{ option }}</option>
                                    </select>
                                    <input v-else :id="`param-${parameter.name}`" v-model="values[parameter.name]" :type="inputType(parameter)" class="workspace-input w-full" :placeholder="resolve(parameter.schema)?.example !== undefined ? String(resolve(parameter.schema).example) : ''" />
                                    <p v-if="parameter.description" class="mt-1 text-xs text-slate-600">{{ parameter.description }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="selected.bodySchema" class="mt-5">
                        <label for="request-body" class="workspace-label">Request body (JSON)</label>
                        <textarea id="request-body" v-model="body" rows="10" spellcheck="false" class="workspace-input mt-1 w-full font-mono text-xs"></textarea>
                        <p v-if="bodyError" class="mt-1 text-sm text-red-700" role="alert">{{ bodyError }}</p>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-3">
                        <button type="button" class="workspace-primary" :disabled="sending || !!blockedReason" @click="send">{{ sending ? "Sending…" : "Send request" }}</button>
                        <p v-if="blockedReason" class="text-sm text-slate-600">{{ blockedReason }}</p>
                    </div>
                </section>

                <section v-if="response" class="workspace-panel overflow-hidden" aria-labelledby="response-heading" aria-live="polite">
                    <div class="flex flex-wrap items-center gap-3 border-b px-5 py-3">
                        <h2 id="response-heading" class="font-semibold">Response</h2>
                        <span class="rounded px-2 py-0.5 font-mono text-xs font-semibold ring-1" :class="response.ok ? 'bg-emerald-50 text-emerald-800 ring-emerald-200' : 'bg-red-50 text-red-800 ring-red-200'">{{ response.status || "—" }} {{ response.label }}</span>
                        <span class="text-xs text-slate-500">{{ response.ms }} ms</span>
                        <span v-if="response.remaining !== null && response.remaining !== undefined" class="text-xs text-slate-500">{{ response.remaining }} requests left this minute</span>
                    </div>
                    <pre class="max-h-[32rem] overflow-auto bg-slate-950 p-5 font-mono text-xs leading-relaxed text-slate-100">{{ response.body || "(empty body)" }}</pre>
                </section>

                <section class="workspace-panel overflow-hidden" aria-labelledby="curl-heading">
                    <div class="flex items-center justify-between gap-3 border-b px-5 py-3">
                        <h2 id="curl-heading" class="font-semibold">cURL</h2>
                        <button type="button" class="text-sm font-medium text-emerald-800 underline" aria-live="polite" @click="copyCurl">{{ copied ? "Copied" : "Copy" }}</button>
                    </div>
                    <pre class="overflow-auto bg-slate-950 p-5 font-mono text-xs leading-relaxed text-slate-100">{{ curl }}</pre>
                </section>

                <section class="workspace-panel p-5 sm:p-6" aria-labelledby="codes-heading">
                    <h2 id="codes-heading" class="font-semibold">Response codes</h2>
                    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-[auto_1fr]">
                        <template v-for="item in selected.responses" :key="item.code">
                            <dt class="font-mono font-semibold text-slate-800">{{ item.code }}</dt>
                            <dd class="text-slate-600">{{ item.description }}</dd>
                        </template>
                    </dl>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
