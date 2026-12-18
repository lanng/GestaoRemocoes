<script setup lang="ts">
export interface SummaryRow {
    label: string;
    value: string;
    mono?: boolean;
    tone?: 'default' | 'good' | 'warn' | 'bad';
}

const props = defineProps<{
    title?: string;
    routeLabel?: string;
    routeValue?: string;
    rows: SummaryRow[];
    totalLabel: string;
    totalValue: string;
    helpText?: string;
}>();

const toneColor = {
    default: 'text-[var(--text)]',
    good: 'text-[var(--good-text)]',
    warn: 'text-[var(--warn-text)]',
    bad: 'text-[var(--bad-text)]',
};
</script>

<template>
    <aside class="va-card sticky top-5 p-4.5">
        <h3 class="m-0 mb-3 text-[13px] font-semibold text-[var(--text)]">
            {{ props.title || 'Resumo da operação' }}
        </h3>

        <div
            v-if="props.routeValue"
            class="mb-3 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2.5"
        >
            <div class="va-eyebrow">{{ props.routeLabel || 'PERCURSO' }}</div>
            <strong class="mt-0.5 block text-[12px] text-[var(--text)]">{{ props.routeValue }}</strong>
        </div>

        <div>
            <div
                v-for="(row, index) in props.rows"
                :key="index"
                class="flex items-center justify-between gap-2 border-b border-[var(--line)] py-1.5 text-[11px]"
            >
                <span class="text-[var(--muted)]">{{ row.label }}</span>
                <b
                    class="text-right"
                    :class="[row.mono ? 'mono' : '', toneColor[row.tone || 'default']]"
                >
                    {{ row.value }}
                </b>
            </div>
        </div>

        <div class="mt-3 flex items-baseline justify-between pt-2.5">
            <span class="text-[11px] font-semibold text-[var(--muted)]">{{ props.totalLabel }}</span>
            <strong class="mono text-[20px] font-bold tracking-[-0.6px] text-[var(--accent)]">
                {{ props.totalValue }}
            </strong>
        </div>

        <div
            v-if="props.helpText"
            class="mt-3 rounded-[6px] bg-[var(--bg)] px-2.5 py-2 text-[10px] text-[var(--muted)]"
        >
            {{ props.helpText }}
        </div>
    </aside>
</template>
