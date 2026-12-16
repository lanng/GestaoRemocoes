<script setup lang="ts">
import type { Component } from 'vue';
import type { PillTone } from '@/types/fiscal';

const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        footnote?: string;
        icon?: Component;
        tone?: PillTone | 'accent';
    }>(),
    {
        tone: 'accent',
    },
);

const markTone: Record<string, string> = {
    accent: 'bg-[var(--soft)] text-[var(--accent)]',
    good: 'bg-[var(--good-bg)] text-[var(--good-text)]',
    warn: 'bg-[var(--warn-bg)] text-[var(--warn-text)]',
    bad: 'bg-[var(--bad-bg)] text-[var(--bad-text)]',
    processing: 'bg-[var(--proc-bg)] text-[var(--proc-text)]',
    neutral: 'bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
};
</script>

<template>
    <div class="va-card flex flex-col gap-2 px-4 py-3.5">
        <div class="flex items-center justify-between gap-2">
            <span class="text-[10px] font-semibold text-[var(--muted)]">{{ props.label }}</span>
            <div
                v-if="props.icon"
                class="grid h-7 w-7 place-items-center rounded-[7px]"
                :class="markTone[props.tone]"
            >
                <component :is="props.icon" class="h-[15px] w-[15px]" :stroke-width="1.8" />
            </div>
        </div>
        <strong class="mono text-[24px] leading-tight font-semibold tracking-[-0.9px] text-[var(--text)]">
            {{ props.value }}
        </strong>
        <span v-if="props.footnote" class="text-[10px] text-[var(--muted)]">
            {{ props.footnote }}
        </span>
    </div>
</template>
