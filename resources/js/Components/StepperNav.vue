<script setup lang="ts">
export interface StepItem {
    id: number;
    label: string;
}

const props = defineProps<{
    steps: StepItem[];
    current: number;
}>();

const emit = defineEmits<{
    select: [step: number];
}>();
</script>

<template>
    <nav aria-label="Etapas da emissão" class="mb-4.5 flex flex-wrap items-center gap-2">
        <button
            v-for="step in props.steps"
            :key="step.id"
            type="button"
            class="inline-flex items-center gap-2 rounded-[8px] border px-3 py-1.5 text-[11px] transition-colors"
            :class="[
                props.current === step.id
                    ? 'border-[#cfd8ff] bg-[var(--surface)] font-semibold text-[var(--accent)]'
                    : props.current > step.id
                      ? 'border-[var(--line)] bg-[var(--surface)] font-medium text-[var(--text)]'
                      : 'border-[var(--line)] bg-[var(--surface)] font-medium text-[var(--muted)]',
            ]"
            @click="emit('select', step.id)"
        >
            <span
                class="grid h-5 w-5 place-items-center rounded-full text-[10px] font-bold"
                :class="[
                    props.current === step.id
                        ? 'bg-[var(--accent)] text-white'
                        : props.current > step.id
                          ? 'bg-[var(--soft)] text-[var(--accent)]'
                          : 'bg-[var(--neutral-bg)] text-[var(--muted)]',
                ]"
            >
                {{ step.id }}
            </span>
            <span>{{ step.label }}</span>
        </button>
    </nav>
</template>
