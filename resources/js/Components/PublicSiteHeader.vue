<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { usePage } from "@inertiajs/vue3";
import { Menu, X } from "lucide-vue-next";
import EventJunctionMark from "@/Components/EventJunctionMark.vue";

const page = usePage();
const header = ref(null);
const menuOpen = ref(false);
const signedIn = computed(() => Boolean(page.props.auth?.user));
const currentPath = computed(() => page.url.split(/[?#]/, 1)[0]);
const links = [
    { label: "Features", href: "/#templates" },
    { label: "Integrations", href: "/#integrations" },
    { label: "API docs", href: "/docs/api" },
    { label: "Pricing", href: "/pricing" },
    { label: "Blog", href: "/blog" },
];

watch(() => page.url, () => {
    menuOpen.value = false;
});

let resizeObserver;
onMounted(() => {
    const updateHeight = () => {
        // The header only sticks on wider screens; on phones it scrolls away,
        // so anchored sections need no offset for it.
        const sticky = getComputedStyle(header.value).position === "sticky";
        document.documentElement.style.setProperty("--public-header-height", `${sticky ? header.value.offsetHeight : 0}px`);
    };
    updateHeight();
    resizeObserver = new ResizeObserver(updateHeight);
    resizeObserver.observe(header.value);
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    document.documentElement.style.removeProperty("--public-header-height");
});
</script>

<template>
    <header ref="header" class="public-header">
        <div class="header-inner">
            <a href="/" class="wordmark" aria-label="EventJunction home" :aria-current="currentPath === '/' ? 'page' : undefined">
                <EventJunctionMark class="size-8 shrink-0" />EventJunction
            </a>
            <button
                type="button"
                class="menu-button"
                :aria-expanded="menuOpen"
                aria-controls="public-site-nav"
                :aria-label="menuOpen ? 'Close menu' : 'Open menu'"
                @click="menuOpen = !menuOpen"
            >
                <X v-if="menuOpen" aria-hidden="true" /><Menu v-else aria-hidden="true" />
            </button>
            <nav id="public-site-nav" aria-label="Main navigation" :class="{ open: menuOpen }">
                <a v-for="link in links" :key="link.href" :href="link.href" :aria-current="currentPath === link.href ? 'page' : undefined" @click="menuOpen = false">{{ link.label }}</a>
                <a :href="signedIn ? '/dashboard' : '/login'">{{ signedIn ? "Dashboard" : "Sign in" }}</a>
                <a v-if="!signedIn" href="/register" class="start-button">Start free</a>
            </nav>
        </div>
    </header>
</template>

<style scoped>
.public-header {
    position: sticky;
    top: 0;
    z-index: 30;
    background: #fff0dc;
    color: #29251f;
    font: 16px/1.7 Arial, Helvetica, sans-serif;
}
.header-inner {
    width: min(1280px, calc(100% - 64px));
    margin-inline: auto;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 15px 24px;
    padding-block: 22px;
    border-bottom: 1px solid #cdbb9f;
}
.wordmark {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 30px;
    font-weight: 900;
    letter-spacing: -1.6px;
    white-space: nowrap;
}
nav { display: flex; flex-wrap: wrap; align-items: center; gap: 8px clamp(16px, 2vw, 26px); font-weight: 600; }
a { color: inherit; text-decoration: none; }
nav a:not(.start-button):hover, nav a[aria-current="page"] { text-decoration: underline; text-underline-offset: 4px; }
.start-button {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    padding: 0 18px;
    background: #302b25;
    color: #fff8ec;
    font-size: 15px;
    font-weight: 700;
}
.start-button:hover { background: #1d1a16; }
.menu-button {
    display: none;
    width: 44px;
    height: 44px;
    align-items: center;
    justify-content: center;
    border: 1px solid #c9b99f;
    border-radius: 8px;
    background: #fff8ec;
    color: inherit;
}
.menu-button svg { width: 20px; height: 20px; }
a:focus-visible, button:focus-visible { outline: 2px solid #9b5f3f; outline-offset: 4px; }
@media (max-width: 760px) {
    .public-header { position: static; }
    .header-inner { width: calc(100% - 48px); padding-block: 14px; }
    .wordmark { font-size: 28px; }
    .menu-button { display: inline-flex; }
    nav {
        display: none;
        flex-basis: 100%;
        flex-direction: column;
        align-items: stretch;
        gap: 0;
        font-size: 17px;
    }
    nav.open { display: flex; }
    nav a { padding: 12px 0; border-top: 1px solid #e3cfae; }
    nav .start-button { justify-content: center; margin-top: 8px; padding: 0 18px; }
}
</style>

<style>
html:has(.public-header) {
    --public-header-height: 89px;
    scroll-padding-top: calc(var(--public-header-height) + 12px);
}
@media (max-width: 1000px) {
    html:has(.public-header) { --public-header-height: 145px; }
}
@media (max-width: 760px) {
    html:has(.public-header) { --public-header-height: 0px; }
}
</style>
