<script setup lang="ts">
import { X } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        subtitle?: string;
        eyebrow?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        confirmVariant?: 'primary' | 'good' | 'warn' | 'danger';
        loading?: boolean;
        maxWidth?: 'sm' | 'md' | 'lg';
    }>(),
    {
        confirmLabel: 'Confirmar',
        cancelLabel: 'Cancelar',
        confirmVariant: 'primary',
        loading: false,
        maxWidth: 'sm',
    },
);

const emit = defineEmits<{
    close: [];
    confirm: [];
}>();

const widthClass = {
    sm: 'max-w-[500px]',
    md: 'max-w-[670px]',
    lg: 'max-w-[820px]',
};

const btnVariantClass = {
    primary: 'va-btn-primary',
    good: 'va-btn-good',
    warn: 'va-btn-warn',
    danger: 'va-btn-danger',
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="props.open"
            class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-[#0b182575] p-5 backdrop-blur-[3px]"
            @click.self="emit('close')"
        >
            <div class="va-card my-auto w-full overflow-visible" :class="widthClass[props.maxWidth]">
                <div class="flex items-center justify-between border-b border-[var(--line)] px-4.5 py-3.5 text-[11px] text-[var(--muted)]">
                    <span>{{ props.eyebrow || 'Confirmação' }}</span>
                    <button
                        type="button"
                        class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]"
                        @click="emit('close')"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>

                <div class="px-5 py-4.5">
                    <h2 class="m-0 text-[16px] font-semibold tracking-[-0.25px] text-[var(--text)]">
                        {{ props.title }}
                    </h2>
                    <p v-if="props.subtitle" class="mt-1.5 mb-0 whitespace-pre-line text-[12px] text-[var(--muted)]">
                        {{ props.subtitle }}
                    </p>
                    <div v-if="$slots.default" class="mt-4">
                        <slot />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[var(--line)] px-5 py-3.5">
                    <slot name="footer">
                        <button type="button" class="va-btn" :disabled="props.loading" @click="emit('close')">
                            {{ props.cancelLabel }}
                        </button>
                        <button
                            type="button"
                            class="va-btn"
                            :class="btnVariantClass[props.confirmVariant]"
                            :disabled="props.loading"
                            @click="emit('confirm')"
                        >
                            {{ props.loading ? 'Processando...' : props.confirmLabel }}
                        </button>
                    </slot>
                </div>
            </div>
        </div>
    </Teleport>
</template>
