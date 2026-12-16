<script setup lang="ts">
import type { PillTone } from '@/types/fiscal';

const props = withDefaults(
    defineProps<{
        tone?: PillTone;
        label: string;
    }>(),
    {
        tone: 'neutral',
    },
);

const toneClasses: Record<PillTone, string> = {
    good: 'text-[var(--good-text)] bg-[var(--good-bg)]',
    bad: 'text-[var(--bad-text)] bg-[var(--bad-bg)]',
    processing: 'text-[var(--proc-text)] bg-[var(--proc-bg)]',
    warn: 'text-[var(--warn-text)] bg-[var(--warn-bg)]',
    neutral: 'text-[var(--neutral-text)] bg-[var(--neutral-bg)]',
};
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-[5px] px-2 py-[3px] text-[10px] font-semibold whitespace-nowrap"
        :class="toneClasses[props.tone]"
    >
        <span class="h-[5px] w-[5px] rounded-full bg-current" />
        {{ props.label }}
    </span>
</template>
