<script setup lang="ts">
import { computed } from 'vue';
import { formatPtbrNumber, parsePtbrNumber } from '@/lib/format';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        mode?: 'currency' | 'decimal';
        decimals?: number;
        prefix?: string;
        suffix?: string;
        placeholder?: string;
        required?: boolean;
        disabled?: boolean;
        inputClass?: string;
    }>(),
    {
        mode: 'decimal',
        decimals: 2,
        prefix: '',
        suffix: '',
        placeholder: '',
        required: false,
        disabled: false,
        inputClass: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const effectivePrefix = computed(() => props.prefix || (props.mode === 'currency' ? 'R$' : ''));

function formatCentsDigits(digits: string): string {
    const clean = digits.replace(/\D/g, '').replace(/^0+/, '');
    if (clean === '') {
        return '';
    }
    const factor = 10 ** props.decimals;
    const numeric = Number(clean) / factor;
    return formatPtbrNumber(numeric, props.decimals);
}

function onInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const raw = input.value;

    if (props.mode === 'currency') {
        const formatted = formatCentsDigits(raw);
        input.value = formatted;
        emit('update:modelValue', formatted);
        return;
    }

    // Decimal mode: allow digits, comma, dot while typing
    const cleaned = raw.replace(/[^0-9.,]/g, '');
    if (cleaned !== raw) {
        input.value = cleaned;
    }
    emit('update:modelValue', cleaned);
}

function onPaste(event: ClipboardEvent): void {
    if (props.mode !== 'currency') {
        return;
    }
    const text = event.clipboardData?.getData('text') ?? '';
    if (!text.trim()) {
        return;
    }
    event.preventDefault();
    const parsed = parsePtbrNumber(text);
    const formatted = parsed > 0 ? formatPtbrNumber(parsed, props.decimals) : formatCentsDigits(text);
    emit('update:modelValue', formatted);
}

function onBlur(): void {
    if (!props.modelValue || !props.modelValue.trim()) {
        return;
    }
    const parsed = parsePtbrNumber(props.modelValue);
    if (Number.isFinite(parsed) && parsed >= 0) {
        emit('update:modelValue', formatPtbrNumber(parsed, props.decimals));
    }
}
</script>

<template>
    <div class="relative flex w-full min-w-0 items-center">
        <span
            v-if="effectivePrefix"
            class="pointer-events-none absolute left-2.5 select-none text-[11px] font-semibold text-[var(--muted)]"
        >
            {{ effectivePrefix }}
        </span>
        <input
            :value="props.modelValue"
            type="text"
            inputmode="decimal"
            :placeholder="props.placeholder || (props.mode === 'currency' ? '0,00' : '0,00')"
            :required="props.required"
            :disabled="props.disabled"
            class="va-input mono w-full"
            :class="[
                effectivePrefix ? '!pl-8' : '',
                props.suffix ? '!pr-9' : '',
                props.inputClass,
            ]"
            @input="onInput"
            @paste="onPaste"
            @blur="onBlur"
        />
        <span
            v-if="props.suffix"
            class="pointer-events-none absolute right-2.5 select-none text-[10px] font-semibold text-[var(--muted)]"
        >
            {{ props.suffix }}
        </span>
    </div>
</template>
