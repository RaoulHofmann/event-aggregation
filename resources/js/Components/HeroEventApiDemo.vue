<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { ArrowRight, Clock3, MapPin } from "lucide-vue-next";

const events = {
    created: {
        id: 42,
        category: "WORKSHOP",
        origin: "Created here",
        weekday: "SAT",
        day: "21",
        month: "NOV",
        title: "Community garden workshop",
        time: "10 AM–12 PM",
        location: "Fremantle Community Garden",
        starts_at: "2026-11-21T02:00:00Z",
        source: { provider: "eventnest", external_id: null },
        colour: "saffron",
        image: "/images/examples/community-garden.webp",
        imageAlt: "Gardening gloves on a raised vegetable bed",
    },
    imported: {
        id: 43,
        category: "COMMUNITY MARKET",
        origin: "Imported · Humanitix",
        weekday: "SUN",
        day: "22",
        month: "NOV",
        title: "Local makers market",
        time: "9 AM–1 PM",
        location: "Perth Town Hall",
        starts_at: "2026-11-22T01:00:00Z",
        source: { provider: "humanitix", external_id: "example-market" },
        colour: "periwinkle",
        image: "/images/examples/local-makers.webp",
        imageAlt: "Handmade mugs and bowls at a market stall",
    },
};
const selected = ref("created");
const event = computed(() => events[selected.value]);
const response = computed(() =>
    JSON.stringify(
        {
            id: event.value.id,
            title: event.value.title,
            starts_at: event.value.starts_at,
            timezone: "Australia/Perth",
            location: event.value.location,
            source: event.value.source,
        },
        null,
        2,
    ),
);

// The arrow is drawn between the card and the API panel after measuring
// them, because the panel's height (and so its top edge) changes with its
// width and the fonts available. Until then it uses the CSS fallback.
const stage = ref(null);
const card = ref(null);
const panel = ref(null);
// undefined: not measured yet (CSS fallback); null: no room, so no arrow.
const arrow = ref(undefined);
let observer;

const drawArrow = () => {
    if (!stage.value || !card.value || !panel.value) return;
    const box = stage.value.getBoundingClientRect();
    const c = card.value.getBoundingClientRect();
    const p = panel.value.getBoundingClientRect();
    if (getComputedStyle(panel.value).position !== "absolute") {
        arrow.value = null;
        return;
    }
    const cardRight = c.right - box.left;
    // Aim at the part of the panel's top edge that is clear of the card.
    const end = {
        x: Math.min(Math.max(p.left - box.left + p.width * 0.42, cardRight + 70), p.right - box.left - 30),
        y: p.top - box.top - 8,
    };
    const start = {
        x: cardRight + 6,
        y: Math.max(c.top - box.top + 32, Math.min(c.top - box.top + c.height * 0.42, end.y - 80)),
    };
    if (end.y - start.y < 50 || end.x - start.x < 40) {
        arrow.value = null;
        return;
    }
    const dx = end.x - start.x;
    const dy = end.y - start.y;
    arrow.value = {
        width: box.width,
        height: box.height,
        path: `M${start.x} ${start.y} C ${start.x + dx * 0.85} ${start.y - 12}, ${end.x + 14} ${start.y + dy * 0.3}, ${end.x} ${end.y}`,
        head: `M${end.x - 11} ${end.y - 14} L${end.x} ${end.y} L${end.x + 11} ${end.y - 14}`,
        // Beside the curve, on the side away from the card.
        labelX: Math.min(end.x + 24, box.width - 96),
        labelY: start.y + dy * 0.35,
    };
};

onMounted(() => {
    observer = new ResizeObserver(drawArrow);
    [stage, card, panel].forEach((el) => el.value && observer.observe(el.value));
    drawArrow();
});
onBeforeUnmount(() => observer?.disconnect());
watch(selected, () => nextTick(drawArrow));
</script>

<template>
    <section class="hero-demo" aria-label="Example event and its API record">
        <div class="demo-masthead">
            <span>EVENTJUNCTION / ONE EVENT, TWO WAYS</span><span class="example-label">Example data</span>
        </div>
        <div ref="stage" class="demo-stage">
            <article ref="card" class="demo-event" :class="event.colour">
                <header>
                    <span>{{ event.category }}</span><span class="origin">{{ event.origin }}</span>
                </header>
                <div class="event-main">
                    <div class="date-block">
                        <span>{{ event.weekday }}</span><strong>{{ event.day }}</strong><span>{{ event.month }}</span>
                    </div>
                    <p class="event-title">{{ event.title }}</p>
                </div>
                <img :src="event.image" :alt="event.imageAlt" width="1120" height="630" />
                <p class="event-venue">
                    <span><Clock3 aria-hidden="true" />{{ event.time }}</span>
                    <span><MapPin aria-hidden="true" />{{ event.location }}</span>
                </p>
            </article>
            <div ref="panel" class="demo-api">
                <div class="api-head"><span>GET /api/v1/events/{{ event.id }}</span><span class="ok">200 OK</span></div>
                <pre tabindex="0" aria-label="Example API response for this event"><code>{{ response }}</code></pre>
            </div>
            <template v-if="arrow">
                <svg class="data-arrow measured" aria-hidden="true" :width="arrow.width" :height="arrow.height" :viewBox="`0 0 ${arrow.width} ${arrow.height}`" fill="none">
                    <path :d="arrow.path" />
                    <path :d="arrow.head" />
                </svg>
                <p class="data-label measured" aria-hidden="true" :style="{ left: `${arrow.labelX}px`, top: `${arrow.labelY}px` }">same event,<br />as data</p>
            </template>
            <template v-else-if="arrow === undefined">
                <p class="data-label" aria-hidden="true">same event,<br />as data</p>
                <svg class="data-arrow" aria-hidden="true" viewBox="0 0 140 190" fill="none">
                    <path d="M10 18 C 80 8, 118 60, 96 176" />
                    <path d="M84 162 L96 178 L108 164" />
                </svg>
            </template>
        </div>
        <div class="demo-controls">
            <div class="demo-switch" role="group" aria-label="Example event">
                <button type="button" :aria-pressed="selected === 'created'" @click="selected = 'created'">Created event</button>
                <button type="button" :aria-pressed="selected === 'imported'" @click="selected = 'imported'">Imported from Humanitix</button>
            </div>
            <a href="#api-first">See the full API example <ArrowRight aria-hidden="true" /></a>
        </div>
        <p class="demo-disclosure">The listing your visitors see and the record your developers fetch. Illustrative data; no live API requests.</p>
    </section>
</template>

<style scoped>
.hero-demo {
    min-width: 0;
    color: #29251f;
    font-family: Arial, Helvetica, sans-serif;
}
.demo-masthead {
    display: flex;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 18px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.07em;
}
.example-label {
    font-weight: 400;
    letter-spacing: 0;
}
.demo-stage {
    position: relative;
    height: 540px;
}
.demo-event {
    position: absolute;
    top: 0;
    left: 0;
    width: min(400px, 63%);
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 22px;
    border: 1.5px solid #4a4236;
    box-shadow: 0 12px 24px #3c32271f;
    rotate: -1.5deg;
    transition: background-color 0.3s;
}
.saffron {
    background: #f2cb59;
}
.periwinkle {
    background: #bdc8e8;
}
.demo-event header {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding-bottom: 10px;
    border-bottom: 1px solid #6e583f38;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.06em;
}
.origin {
    letter-spacing: 0;
    font-weight: 600;
}
.event-main {
    display: flex;
    align-items: flex-start;
    gap: 16px;
}
.date-block {
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 58px;
    padding: 8px 4px;
    border: 1px solid #8c75483d;
    border-radius: 4px;
    background: #fff8e170;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.15;
}
.date-block strong {
    font-size: 36px;
    font-weight: 800;
    letter-spacing: -1.5px;
}
.event-title {
    margin: 0;
    font-size: 27px;
    font-weight: 800;
    letter-spacing: -0.8px;
    line-height: 1.08;
}
.demo-event img {
    width: 100%;
    height: 110px;
    object-fit: cover;
    border-radius: 3px;
}
.event-venue {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin: 0;
    font-size: 14px;
}
.event-venue span {
    display: flex;
    align-items: center;
    gap: 8px;
}
.hero-demo svg:not(.data-arrow) {
    width: 15px;
    height: 15px;
    flex-shrink: 0;
}
.data-label {
    position: absolute;
    left: min(calc(min(400px, 63%) + 118px), calc(100% - 96px));
    top: 146px;
    margin: 0;
    color: #8f3a27;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.25;
    rotate: -4deg;
}
.data-arrow {
    position: absolute;
    left: min(400px, 63%);
    top: 92px;
    width: 140px;
    height: 190px;
    stroke: #8f3a27;
    stroke-width: 2.5;
    stroke-linecap: round;
    stroke-linejoin: round;
}
.data-arrow.measured {
    left: 0;
    top: 0;
    width: auto;
    height: auto;
    overflow: visible;
    pointer-events: none;
}
.demo-api {
    position: absolute;
    right: 0;
    bottom: 0;
    width: min(380px, 60%);
    background: #282520;
    color: #f7eddd;
    border: 1.5px solid #29251f;
    box-shadow: 0 16px 32px #3c322733;
    rotate: 1.5deg;
}
.api-head {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 18px;
    border-bottom: 1px solid #4a443a;
    color: #cdbda1;
    font-size: 12px;
    letter-spacing: 0.06em;
}
.ok {
    color: #c4d3b8;
}
.demo-api pre {
    margin: 0;
    padding: 16px 18px;
    font: 13px/1.7 Menlo, Consolas, "Courier New", monospace;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.demo-controls {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-top: 18px;
}
.demo-switch {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.demo-switch button {
    padding: 8px 14px;
    border: 1px solid #c9b99f;
    border-radius: 6px;
    background: #fffdf9;
    font-size: 14px;
}
.demo-switch button[aria-pressed="true"] {
    border-color: #302b25;
    background: #302b25;
    color: #fff8ec;
    font-weight: 700;
}
.demo-controls a {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    font-weight: 700;
    text-decoration: underline !important;
    text-underline-offset: 4px;
}
.demo-disclosure {
    margin: 12px 0 0;
    color: #6f6252;
    font-size: 13px;
    line-height: 1.7;
}
.hero-demo button:focus-visible,
.hero-demo pre:focus-visible {
    outline: 2px solid #8f5c3f;
    outline-offset: 4px;
}
@media (max-width: 620px) {
    .demo-stage {
        height: auto;
        display: flex;
        flex-direction: column;
    }
    .demo-event,
    .demo-api {
        position: relative;
        width: auto;
    }
    .demo-event {
        margin-right: 24px;
    }
    .demo-api {
        margin: 8px 0 0 24px;
    }
    .data-arrow {
        display: none;
    }
    .data-label {
        position: static;
        align-self: flex-end;
        margin: 14px 8px 0 0;
    }
    .data-label::after {
        content: " ↘";
    }
    .event-title {
        font-size: 23px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .demo-event {
        transition: none;
    }
}
</style>
