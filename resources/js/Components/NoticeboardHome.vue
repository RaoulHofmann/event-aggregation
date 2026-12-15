<script setup>
import EventJunctionMark from "@/Components/EventJunctionMark.vue";
import PublicSiteHeader from "@/Components/PublicSiteHeader.vue";
import { ref, computed } from "vue";
import { usePage } from "@inertiajs/vue3";
import { ArrowRight } from "lucide-vue-next";
import HeroEventApiDemo from "@/Components/HeroEventApiDemo.vue";
import ApiExample from "@/Components/ApiExample.vue";
import WorkspaceAccessDemo from "@/Components/WorkspaceAccessDemo.vue";
import ProviderSetupGuide from "@/Components/ProviderSetupGuide.vue";
import { integrationGuides } from "@/Lib/integrationGuides";

const page = usePage();
const signedIn = computed(() => !!page.props.auth?.user);
const startHref = computed(() => signedIn.value ? route("dashboard") : route("register"));
const startLabel = computed(() => signedIn.value ? "Open your dashboard" : "Start your workspace");
const exampleType = ref("workshop");
const exampleOrigin = ref("native");
const widgetTheme = ref("paper");
const widgetThemes = { paper: "Warm paper", sage: "Soft sage", lilac: "Lilac", ink: "Midnight" };
const exampleFields = computed(() =>
    exampleType.value === "workshop"
        ? [
              ["Audience", "All experience levels"],
              ["Equipment", "Gloves provided"],
              ["Session format", "Hands-on workshop"],
          ]
        : [
              ["Entry", "Free entry"],
              ["Accessibility", "Step-free access"],
              ["Organiser", "Local community group"],
          ],
);
</script>
<template>
    <div class="noticeboard-home">
        <PublicSiteHeader />
        <main>
            <div class="hero-band">
                <section class="hero">
                    <div class="hero-copy">
                        <p id="early-access" class="early-access"><strong>Early access</strong> · Free while in development</p>
                        <h1>All your<br />events.<br /><em>One place.</em></h1>
                        <p class="intro">
                            Event calendar software for teams. Bring your calendars, ticketing platforms and events you create into one workspace. Publish them on your website or read them through one API.
                        </p>
                        <div class="hero-actions">
                            <a :href="startHref" class="dark-button">{{ startLabel }} <ArrowRight aria-hidden="true" /></a>
                            <a class="outline-button" href="#api-first">See API examples</a>
                        </div>
                    </div>
                    <HeroEventApiDemo />
                </section>
            </div>
            <div class="integrations-band">
                <section id="integrations" class="integrations-section" aria-labelledby="integrations-heading">
                    <header class="section-heading split">
                        <h2 id="integrations-heading">Available integrations</h2>
                        <a class="text-link" :href="signedIn ? '/integrations' : route('register')">
                            {{ signedIn ? "Open integrations" : "Start free to connect" }} <ArrowRight aria-hidden="true" />
                        </a>
                    </header>
                    <ul class="integration-directory">
                        <li v-for="(info, provider) in integrationGuides" :key="provider">
                            <h3>{{ info.label }}</h3>
                            <p>{{ info.text }}</p>
                            <ProviderSetupGuide :provider="provider" />
                        </li>
                    </ul>
                </section>
            </div>
            <div class="template-band">
                <section id="templates" class="template-story">
                    <header class="section-heading">
                        <h2>Event templates</h2>
                        <p>Use the same template for events you create or import.</p>
                    </header>
                    <div class="template-workbench">
                        <div class="workbench-top">
                            <div class="workbench-wordmark">
                                <EventJunctionMark class="workbench-mark" />
                                <span
                                    >Event templates
                                    <span class="workbench-slash">/</span>
                                    <strong>{{ exampleType === "workshop" ? "Workshop" : "Community event" }}</strong></span
                                >
                            </div>
                            <div class="segmented" role="group" aria-label="Example event template">
                                <button type="button" :aria-pressed="exampleType === 'workshop'" @click="exampleType = 'workshop'">Workshop</button
                                ><button type="button" :aria-pressed="exampleType === 'community'" @click="exampleType = 'community'">Community event</button>
                            </div>
                        </div>
                        <div class="workbench-body">
                            <aside class="event-sample" :class="exampleType">
                                <div class="sample-caption">
                                    <span>THE EVENT</span><span class="sample-status">Published</span>
                                </div>
                                <Transition name="sample-change"
                                    ><div :key="exampleType" class="sample-paper">
                                        <div class="sample-date">
                                            <strong>{{ exampleType === "workshop" ? "21" : "22" }}</strong><span>NOV<br />2026</span>
                                        </div>
                                        <p class="sample-title">
                                            {{ exampleType === "workshop" ? "Community garden workshop" : "Neighbourhood open day" }}
                                        </p>
                                        <p class="sample-place">
                                            {{ exampleType === "workshop" ? "Fremantle Community Garden" : "Community hall, Maylands" }}
                                        </p>
                                        <div class="sample-time">
                                            {{ exampleType === "workshop" ? "Saturday · 10 am–12 pm" : "Sunday · 10 am–3 pm" }}
                                        </div>
                                    </div></Transition
                                >
                                <div class="segmented small" role="group" aria-label="Example event origin">
                                    <button type="button" :aria-pressed="exampleOrigin === 'native'" @click="exampleOrigin = 'native'">Created here</button
                                    ><button type="button" :aria-pressed="exampleOrigin === 'imported'" @click="exampleOrigin = 'imported'">Imported listing</button>
                                </div>
                                <p class="sample-origin">Source: {{ exampleOrigin === "native" ? "EventJunction" : "Humanitix" }}</p>
                            </aside>
                            <div class="field-canvas">
                                <div class="field-canvas-heading">
                                    <p>CUSTOM FIELDS</p>
                                    <p class="field-canvas-title">
                                        {{ exampleType === "workshop" ? "The workshop details" : "The community details" }}
                                    </p>
                                </div>
                                <dl class="workbench-fields">
                                    <div v-for="([label, value], index) in exampleFields" :key="index" :class="{ 'wide-field': index === 2 }">
                                        <dt>{{ label }}<span>{{ index === 2 ? "Long text" : "Text" }}</span></dt>
                                        <dd>{{ value }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
            <WorkspaceAccessDemo />
            <div class="api-band">
                <section id="api-first" class="api-first">
                    <div class="api-copy">
                        <h2><em>One API</em><br />for all your events.</h2>
                        <p>Fetch native and imported events in one request. Use the occurrences endpoint for a date range.</p>
                        <a class="dark-button" href="/docs/api">Read the API docs <ArrowRight aria-hidden="true" /></a>
                    </div>
                    <ApiExample />
                </section>
            </div>
            <div class="widget-band">
                <section id="website-widget" class="widget-showcase" aria-labelledby="website-widget-heading">
                    <div class="widget-copy">
                        <h2 id="website-widget-heading">Upcoming events on your website</h2>
                        <p>Match the widget to your site, then let visitors open event details without leaving the page. It updates when you publish or edit events.</p>
                        <a href="/guides/embed-event-calendar" class="text-link">How to embed an event calendar <ArrowRight aria-hidden="true" /></a>
                        <div class="segmented" role="group" aria-label="Example widget colour theme">
                            <button v-for="(label, theme) in widgetThemes" :key="theme" type="button" :aria-pressed="widgetTheme === theme" @click="widgetTheme = theme">{{ label }}</button>
                        </div>
                    </div>
                    <iframe :src="route('widgets.upcoming.example', { theme: widgetTheme }, false)" title="Example upcoming events widget" loading="lazy"></iframe>
                </section>
            </div>
            <section id="start" class="closing" aria-labelledby="closing-heading">
                <h2 id="closing-heading">Start your workspace.</h2>
                <p>Free while in development. Pricing will be announced before it changes.</p>
                <div class="hero-actions">
                    <a :href="startHref" class="dark-button">{{ startLabel }} <ArrowRight aria-hidden="true" /></a>
                    <a class="outline-button" href="/pricing">See pricing</a>
                </div>
            </section>
        </main>
        <div class="footer-band">
            <footer class="home-footer">
                <div class="footer-brand">
                    <a href="/" class="wordmark"><EventJunctionMark class="size-8 shrink-0" />EventJunction</a>
                    <p>All your events. One place.</p>
                </div>
                <nav aria-label="Product">
                    <p>Product</p>
                    <a href="/pricing">Pricing</a>
                    <a href="/docs/api">API documentation</a>
                    <a href="/guides/embed-event-calendar">Embed guide</a>
                    <a href="/blog">Blog</a>
                </nav>
                <nav aria-label="Account">
                    <p>Account</p>
                    <template v-if="signedIn"><a :href="route('dashboard')">Dashboard</a></template>
                    <template v-else><a :href="route('login')">Sign in</a><a :href="route('register')">Start free</a></template>
                </nav>
                <nav aria-label="Legal">
                    <p>Legal</p>
                    <a href="/privacy-policy">Privacy</a>
                    <a href="/terms-of-service">Terms</a>
                </nav>
            </footer>
        </div>
    </div>
</template>
<style scoped>
.noticeboard-home {
    background: #fff0dc;
    color: #29251f;
    font:
        18px/1.7 Arial,
        Helvetica,
        sans-serif;
    --page-width: 1280px;
    --page-gutter: 32px;
}
.noticeboard-home a {
    color: inherit;
    text-decoration: none;
}
.noticeboard-home svg {
    display: inline-block;
    width: 1.1em;
    height: 1.1em;
    vertical-align: -0.15em;
}
.noticeboard-home a:focus-visible,
.noticeboard-home button:focus-visible {
    outline: 2px solid #9b5f3f;
    outline-offset: 4px;
}
.hero,
.template-story,
.integrations-section,
.widget-showcase,
.api-first,
.closing,
.home-footer {
    box-sizing: border-box;
    width: min(var(--page-width), calc(100% - var(--page-gutter) * 2));
    margin-inline: auto;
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

/* Section colours alternate cream, sage and lavender. */
.hero-band {
    background: #fff0dc;
}
.integrations-band,
.api-band {
    background: #e7ecdf;
    border-block: 1px solid #c9d2c0;
}
.template-band,
.widget-band {
    background: #e8e6f0;
    border-bottom: 1px solid #cfc8dc;
}
.footer-band {
    background: #302b25;
    color: #f7e9d5;
}

/* Hero */
.hero {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr);
    gap: 64px;
    align-items: center;
    padding: 56px 0 72px;
}
.hero-copy {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 26px;
}
.early-access {
    margin: 0;
    border: 1px solid #d8b98f;
    background: #fff8ec;
    padding: 5px 12px;
    font-size: 14px;
    line-height: 1.6;
}
.hero h1 {
    font-size: clamp(56px, 5.95vw, 84px);
    font-weight: 900;
    line-height: 0.95;
    letter-spacing: -0.06em;
    text-transform: uppercase;
    margin: 0;
}
.hero em,
.api-copy em {
    font-style: normal;
    color: #b34b33;
}
.intro {
    font-size: 21px;
    line-height: 1.75;
    max-width: 500px;
    margin: 0;
}
.hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}
.dark-button,
.outline-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    min-height: 52px;
    box-sizing: border-box;
    padding: 0 22px;
    font-size: 17px;
    font-weight: 700;
    line-height: 1.3;
}
.dark-button {
    background: #302b25;
    color: #fff8ec !important;
}
.dark-button:hover {
    background: #1d1a16;
}
.outline-button {
    border: 1.5px solid #302b25;
    color: #302b25;
}
.outline-button:hover {
    background: #fff8ec;
}
.text-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 16px;
    font-weight: 700;
    text-decoration: underline !important;
    text-underline-offset: 4px;
}

/* Shared section headings */
.section-heading {
    margin-bottom: 30px;
}
.section-heading.split {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-end;
    gap: 12px 24px;
}
.section-heading > p {
    font-size: 17px;
    line-height: 1.85;
    color: #555064;
    margin: 10px 0 0;
}
.noticeboard-home h2 {
    font-size: clamp(34px, 3.5vw, 48px);
    font-weight: 850;
    line-height: 1.08;
    letter-spacing: -1.6px;
    margin: 0;
}

/* Segmented buttons share one selected style across the page. */
.segmented {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.segmented button {
    border: 1px solid #c9b99f;
    background: #fffdf9;
    border-radius: 6px;
    padding: 8px 14px;
    font-size: 14px;
    line-height: 1.4;
}
.segmented button:hover {
    border-color: #302b25;
}
.segmented button[aria-pressed="true"] {
    background: #302b25;
    border-color: #302b25;
    color: #fff8ec;
    font-weight: 700;
}
.segmented.small button {
    font-size: 13px;
    padding: 6px 10px;
}

/* Integrations */
.integrations-section {
    padding: 64px 0;
}
.integration-directory {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin: 0;
    padding: 0;
    list-style: none;
}
.integration-directory > li {
    display: flex;
    flex-direction: column;
    gap: 8px;
    border: 1px solid #c9d2c0;
    border-radius: 12px;
    background: #fbfcf7;
    min-width: 0;
    padding: 20px;
}
.integration-directory h3 {
    font-size: 19px;
    font-weight: 750;
    line-height: 1.3;
    margin: 0;
}
.integration-directory > li > p {
    flex: 1;
    font-size: 15px;
    line-height: 1.6;
    color: #465645;
    margin: 0 0 4px;
}

/* Templates */
.template-story {
    padding: 64px 0;
}
.template-workbench {
    border: 1px solid #b9b2c6;
    border-radius: 12px;
    background: #fffdf9;
    overflow: hidden;
    box-shadow: 0 24px 48px #3d324c0d;
}
.workbench-top {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 14px 20px;
    border-bottom: 1px solid #e6e0e9;
    padding: 16px 26px;
    background: #f8f6fb;
    font-size: 14px;
}
.workbench-wordmark {
    display: flex;
    align-items: center;
    gap: 13px;
}
.workbench-mark {
    width: 30px;
    height: 30px;
    flex-shrink: 0;
}
.workbench-slash {
    color: #8d84a0;
    margin: 0 8px;
}
.workbench-body {
    display: grid;
    grid-template-columns: minmax(280px, 1fr) minmax(0, 1.8fr);
}
.event-sample {
    display: grid;
    grid-template-rows: auto minmax(220px, 1fr) auto auto;
    padding: 30px;
    border-right: 1px solid #e6e0e9;
    background: #f7edce;
    transition: background 0.5s ease;
}
.event-sample.community {
    background: #e8ecdc;
}
.sample-caption {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
}
.sample-status {
    font-size: 12px;
    letter-spacing: 0;
    color: #4a5c3b;
    border: 1px solid #a7b58c;
    background: #f6f9ed;
    padding: 2px 8px;
    border-radius: 3px;
}
.sample-paper {
    grid-area: 2 / 1;
    min-height: 220px;
}
.sample-date {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 24px 0 20px;
}
.sample-date strong {
    font-size: 54px;
    font-weight: 800;
    letter-spacing: -3px;
    line-height: 1;
}
.sample-date span {
    font-size: 12px;
    font-weight: 700;
    line-height: 1.5;
    letter-spacing: 0.05em;
}
.sample-title {
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -0.9px;
    line-height: 1.12;
    margin: 0 0 14px;
    max-width: 280px;
}
.sample-place {
    font-size: 15px;
    line-height: 1.7;
    margin: 0;
}
.sample-time {
    font-size: 14px;
    border-top: 1px solid #d8cbb0;
    padding-top: 12px;
    margin-top: 18px;
}
.event-sample .segmented {
    margin-top: 24px;
    gap: 6px;
}
.sample-origin {
    font-size: 13px;
    line-height: 1.6;
    margin: 10px 0 0;
    color: #6b5a36;
}
.field-canvas {
    padding: 32px;
    min-width: 0;
    background: #fffdf9;
}
.field-canvas-heading {
    margin-bottom: 24px;
}
.field-canvas-heading p {
    font-size: 12px;
    letter-spacing: 0.08em;
    color: #6c6077;
    margin: 0 0 6px;
}
.field-canvas-heading .field-canvas-title {
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -0.6px;
    line-height: 1.2;
    color: #29251f;
    margin: 0;
}
.workbench-fields {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
    align-content: start;
    min-height: 225px;
    margin: 0;
}
.workbench-fields .wide-field {
    grid-column: 1 / -1;
}
.workbench-fields dt {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}
.workbench-fields dt > span {
    font-size: 12px;
    font-weight: 400;
    color: #6f6379;
}
.workbench-fields dd {
    padding: 12px 15px;
    border: 1px solid #e2dbe8;
    border-radius: 5px;
    font-size: 15px;
    line-height: 1.7;
    background: white;
    min-height: 49px;
    margin: 0;
}
.wide-field dd {
    min-height: 82px;
}
.sample-change-enter-active,
.sample-change-leave-active {
    transition: opacity 0.45s ease;
}
.sample-change-enter-from,
.sample-change-leave-to {
    opacity: 0;
}

/* API */
.api-first {
    display: grid;
    grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    gap: 64px;
    align-items: start;
    padding: 64px 0;
}
.api-copy {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 22px;
}
.api-copy > p {
    font-size: 18px;
    line-height: 1.85;
    margin: 0;
}

/* Widget */
.widget-showcase {
    display: grid;
    grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
    align-items: center;
    gap: clamp(24px, 6vw, 64px);
    padding-block: 64px;
}
.widget-copy {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 16px;
}
.widget-copy > p {
    max-width: 440px;
    margin: 0;
    font-size: 17px;
    color: #4b4057;
}
.widget-copy .segmented {
    margin-top: 6px;
}
.widget-showcase iframe {
    width: 100%;
    height: 420px;
    border: 1px solid #bfb4cd;
    border-radius: 12px;
    background: #fffaf1;
    box-shadow: 0 12px 28px #40344915;
}

/* Closing call to action */
.closing {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 18px;
    padding: 80px 0;
    text-align: center;
}
.noticeboard-home .closing h2 {
    font-size: clamp(38px, 4.2vw, 56px);
    text-transform: uppercase;
    letter-spacing: -0.045em;
    line-height: 1;
}
.closing p {
    font-size: 18px;
    color: #4d463c;
    margin: 0;
}
.closing .hero-actions {
    justify-content: center;
    margin-top: 6px;
}

/* Footer */
.home-footer {
    display: grid;
    grid-template-columns: minmax(0, 1.4fr) repeat(3, minmax(0, 1fr));
    gap: 32px;
    padding: 44px 0;
    font-size: 15px;
}
.footer-brand p {
    margin: 8px 0 0;
    color: #e2d0b6;
}
.home-footer nav {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.home-footer nav p {
    margin: 0 0 2px;
    font-weight: 700;
}
.home-footer nav a {
    color: #e2d0b6;
}
.home-footer nav a:hover {
    color: #fff8ec;
    text-decoration: underline;
}

@media (max-width: 1050px) {
    .hero,
    .api-first {
        grid-template-columns: 1fr;
        gap: 40px;
    }
    .hero-copy {
        max-width: 700px;
    }
    .integration-directory {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .workbench-body {
        grid-template-columns: minmax(240px, 1fr) minmax(0, 1.6fr);
    }
    .event-sample,
    .field-canvas {
        padding: 25px;
    }
    .workbench-fields {
        grid-template-columns: 1fr;
        min-height: 310px;
        gap: 20px;
    }
    .workbench-fields .wide-field {
        grid-column: auto;
    }
    .home-footer {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .footer-brand {
        grid-column: 1 / -1;
    }
}
@media (max-width: 700px) {
    .noticeboard-home {
        --page-gutter: 24px;
    }
    .hero {
        padding: 32px 0 48px;
    }
    .hero-copy {
        gap: 20px;
    }
    .hero h1 {
        font-size: clamp(44px, 14vw, 62px);
        letter-spacing: -0.047em;
    }
    .intro {
        font-size: 19px;
    }
    .hero-actions {
        flex-direction: column;
        align-self: stretch;
    }
    .hero-actions a {
        width: 100%;
    }
    .integrations-section,
    .template-story,
    .api-first,
    .widget-showcase {
        padding: 44px 0;
    }
    .noticeboard-home h2 {
        font-size: 34px;
        letter-spacing: -1.2px;
    }
    .integration-directory {
        grid-template-columns: minmax(0, 1fr);
    }
    .workbench-top {
        padding: 16px 18px;
    }
    .workbench-body {
        grid-template-columns: 1fr;
    }
    .event-sample {
        border-right: 0;
        border-bottom: 1px solid #e6e0e9;
    }
    .event-sample,
    .field-canvas {
        padding: 22px;
    }
    .widget-showcase {
        grid-template-columns: minmax(0, 1fr);
    }
    .widget-showcase iframe {
        height: 405px;
    }
    .closing {
        padding: 56px 0;
    }
    .home-footer {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 36px 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .event-sample,
    .sample-change-enter-active,
    .sample-change-leave-active {
        transition: none;
    }
}
</style>
