<!--
    Index table with infinite scroll. The controller sends the rows with Inertia::scroll(),
    and more rows are appended as the user scrolls (only that prop is reloaded).

    <IndexTable data="patients" :rows="patients.data" :total="total" noun="patient"
                :columns="['Patient', 'Phone', { label: 'Balance', numeric: true }]" :filtered="hasFilters" @clear="filters.clear"
                empty-message="No patients yet.">
        <template #row="{ row }"> <td>{{ row.full_name }}</td> ... </template>
    </IndexTable>

    columns → labels, or { label, numeric: true } for a right-aligned number column (its cells use class="num").
    row-key → the field that identifies a row, "ulid" by default (a row is never shown twice).
    clickable → rows look clickable and emit @row-click(row).
    On a phone each row is a card: every cell is labelled with its column's name (data-label, set here).
-->
<script setup>
import ActionButton from '@/components/ActionButton.vue';
import { InfiniteScroll } from '@inertiajs/vue3';
import { nextTick, onMounted, ref, watch } from 'vue';

const props = defineProps({
    data: { type: String, required: true },
    rows: { type: Array, required: true },
    total: { type: Number, required: true },
    noun: { type: String, required: true },
    columns: { type: Array, required: true },
    filtered: Boolean,
    emptyMessage: { type: String, required: true },
    emptyIcon: { type: String, default: 'ti ti-database-off' },
    rowKey: { type: String, default: 'ulid' },
    clickable: Boolean,
});

defineEmits(['clear', 'row-click']);

const bodyId = `${props.data}Rows`;

/** Each cell's column name, for the phone's card rows (the cells come from the page's slot). */
const body = ref(null);
const labelCells = () =>
    body.value?.querySelectorAll('tr:not(.index-empty-row)').forEach((tr) =>
        [...tr.children].forEach((td, i) => {
            const column = props.columns[i];
            td.dataset.label = column?.label ?? column ?? '';
        }),
    );
onMounted(labelCells);
watch(
    () => [props.rows.length, props.columns],
    () => nextTick(labelCells),
);
</script>

<template>
    <InfiniteScroll :data="data" :items-element="`#${bodyId}`" :buffer="400" preserve-url>
        <div class="index-table-wrap">
            <table class="index-table">
                <thead>
                    <tr>
                        <th v-for="column in columns" :key="column.label ?? column" :class="{ num: column.numeric }">{{ column.label ?? column }}</th>
                    </tr>
                </thead>
                <tbody :id="bodyId" ref="body">
                    <tr
                        v-for="row in rows"
                        :key="row[rowKey]"
                        :data-row-id="row[rowKey]"
                        :class="{ 'is-clickable': clickable }"
                        @click="clickable && $emit('row-click', row)"
                    >
                        <slot name="row" :row="row" />
                    </tr>

                    <tr v-if="!rows.length" class="index-empty-row">
                        <td :colspan="columns.length">
                            <div v-if="filtered" class="index-empty">
                                <span class="index-empty-icon"><i class="ti ti-search-off" aria-hidden="true"></i></span>
                                <p>No results match your filters.</p>
                                <ActionButton action="clear" label="Clear filters" @click="$emit('clear')" />
                            </div>
                            <div v-else class="index-empty">
                                <span class="index-empty-icon"><i :class="emptyIcon" aria-hidden="true"></i></span>
                                <p>{{ emptyMessage }}</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <template #loading>
            <div class="index-more" aria-busy="true">
                <div class="index-loading" aria-hidden="true">
                    <span class="index-loading-label"><span class="index-spinner"></span> Loading more…</span>
                    <div v-for="i in 3" :key="i" class="index-skeleton"><i></i><b></b><b></b><b></b></div>
                </div>
            </div>
        </template>
    </InfiniteScroll>

    <!-- only while more are still to load: with all of them on screen, the count is the page's title's to say -->
    <div v-if="total > rows.length" class="index-footer">
        <span>
            Showing <b>{{ rows.length.toLocaleString('en-US') }}</b> of <b>{{ total.toLocaleString('en-US') }}</b>
            {{ total === 1 ? noun : `${noun}s` }}
        </span>
    </div>
</template>
