<!--
    Columns over time, one series or two stacked (e.g. booked by staff / by Pulse).

    <ColumnChart :labels="['Mon 1', 'Tue 2']" :series="[{ name: 'By staff', values: [8, 9] }, { name: 'By Pulse', values: [3, 5] }]"
                 title="Appointments per day" :format="(v) => v.toLocaleString('en-US')" />

    Marks follow the dataviz rules: columns at most 24px wide with 4px rounded tops, a 2px gap between
    stacked parts, hairline grid, a legend from two series up, a tooltip on hover and keyboard focus,
    and a table view so no value depends on hovering. Colours come from --series-1 / --series-2.
-->
<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    labels: { type: Array, required: true },
    series: { type: Array, required: true },
    title: { type: String, required: true },
    height: { type: Number, default: 200 },
    format: { type: Function, default: (value) => Number(value).toLocaleString('en-US') },
});

const COLORS = ['var(--series-1)', 'var(--series-2)'];
const PAD = { top: 10, right: 4, bottom: 24, left: 40 };
const GAP = 2;

const root = ref(null);
const width = ref(600);
const active = ref(null);
const showTable = ref(false);
let observer;

onMounted(() => {
    observer = new ResizeObserver(([entry]) => (width.value = Math.max(240, entry.contentRect.width)));
    observer.observe(root.value);
});
onBeforeUnmount(() => observer?.disconnect());

const totals = computed(() => props.labels.map((_, i) => props.series.reduce((sum, s) => sum + (s.values[i] ?? 0), 0)));

/** A round axis maximum (1, 2, 2.5 or 5 × 10ⁿ) and four ticks. */
const ticks = computed(() => {
    const max = Math.max(...totals.value, 1);
    const magnitude = 10 ** Math.floor(Math.log10(max / 4));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((s) => s * 4 >= max);
    return [0, 1, 2, 3, 4].map((i) => i * step);
});
const top = computed(() => ticks.value.at(-1));

const plotWidth = computed(() => width.value - PAD.left - PAD.right);
const plotHeight = computed(() => props.height - PAD.top - PAD.bottom);
const band = computed(() => plotWidth.value / props.labels.length);
const barWidth = computed(() => Math.min(24, band.value * 0.62));
const y = (value) => PAD.top + plotHeight.value - (value / top.value) * plotHeight.value;
const labelEvery = computed(() => Math.ceil(44 / band.value));

/** Rectangle with rounded top corners (the data end); square at the baseline. */
function columnPath(x, yTop, w, h, rounded) {
    if (h <= 0) return '';
    const r = rounded ? Math.min(4, h, w / 2) : 0;
    return `M${x},${yTop + h}V${yTop + r}${r ? `Q${x},${yTop} ${x + r},${yTop}` : ''}H${x + w - r}${r ? `Q${x + w},${yTop} ${x + w},${yTop + r}` : ''}V${yTop + h}Z`;
}

const columns = computed(() =>
    props.labels.map((label, i) => {
        const x = PAD.left + i * band.value + (band.value - barWidth.value) / 2;
        let base = 0;
        const visible = props.series.map((s, si) => ({ si, value: s.values[i] ?? 0 })).filter((p) => p.value > 0);
        const parts = visible.map((part, index) => {
            const yTop = y(base + part.value);
            const yBottom = y(base) - (index > 0 ? GAP : 0);
            base += part.value;
            return { d: columnPath(x, yTop, barWidth.value, yBottom - yTop, index === visible.length - 1), color: COLORS[part.si] };
        });
        return { label, x, parts, center: x + barWidth.value / 2, topY: y(totals.value[i]) };
    }),
);

const tooltip = computed(() => {
    if (active.value === null) return null;
    const column = columns.value[active.value];
    return {
        left: column.center,
        top: column.topY,
        title: column.label,
        rows: props.series.map((s, si) => ({ name: s.name, value: props.format(s.values[active.value] ?? 0), color: COLORS[si] })),
        total: props.series.length > 1 ? props.format(totals.value[active.value]) : null,
    };
});
</script>

<template>
    <div ref="root" class="chart">
        <button type="button" class="btn btn-sm btn-ghost chart-table-toggle" @click="showTable = !showTable">
            <i class="ti" :class="showTable ? 'ti-chart-bar' : 'ti-table'" aria-hidden="true"></i>{{ showTable ? 'Chart' : 'Table' }}
        </button>

        <template v-if="!showTable">
            <ul v-if="series.length > 1" class="chart-legend">
                <li v-for="(s, si) in series" :key="s.name"><i :style="{ background: COLORS[si] }"></i>{{ s.name }}</li>
            </ul>

            <svg :viewBox="`0 0 ${width} ${height}`" :height="height" role="img" :aria-label="title">
                <g class="grid">
                    <line v-for="tick in ticks.slice(1)" :key="tick" :x1="PAD.left" :x2="width - PAD.right" :y1="y(tick)" :y2="y(tick)" />
                </g>
                <text v-for="tick in ticks" :key="`t${tick}`" :x="PAD.left - 8" :y="y(tick) + 4" text-anchor="end">{{ format(tick) }}</text>
                <line class="baseline" :x1="PAD.left" :x2="width - PAD.right" :y1="y(0)" :y2="y(0)" />

                <g v-for="(column, i) in columns" :key="column.label">
                    <rect
                        class="hit"
                        :x="PAD.left + i * band"
                        :y="PAD.top"
                        :width="band"
                        :height="plotHeight"
                        tabindex="0"
                        :aria-label="`${column.label}: ${series.map((s) => `${s.name} ${format(s.values[i] ?? 0)}`).join(', ')}`"
                        @mouseenter="active = i"
                        @mouseleave="active = null"
                        @focus="active = i"
                        @blur="active = null"
                    />
                    <g class="bar">
                        <path v-for="(part, pi) in column.parts" :key="pi" :d="part.d" :fill="part.color" />
                    </g>
                    <text v-if="i % labelEvery === 0 || i === columns.length - 1" :x="column.center" :y="height - 6" text-anchor="middle">
                        {{ column.label }}
                    </text>
                </g>
            </svg>

            <div v-if="tooltip" class="chart-tooltip" :style="{ left: `${tooltip.left}px`, top: `${tooltip.top + (series.length > 1 ? 24 : 0)}px` }">
                <div class="tt-title">{{ tooltip.title }}</div>
                <div v-for="row in tooltip.rows" :key="row.name" class="tt-row">
                    <span class="tt-key" :style="{ background: row.color }"></span>{{ row.name }}<b>{{ row.value }}</b>
                </div>
                <div v-if="tooltip.total" class="tt-row text-muted">Total<b>{{ tooltip.total }}</b></div>
            </div>
        </template>

        <table v-else class="chart-table w-100">
            <thead>
                <tr>
                    <th></th>
                    <th v-for="s in series" :key="s.name" class="text-end">{{ s.name }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(label, i) in labels" :key="label">
                    <td>{{ label }}</td>
                    <td v-for="s in series" :key="s.name" class="text-end">{{ format(s.values[i] ?? 0) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
