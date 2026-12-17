<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { ChevronDown, Search, X } from 'lucide-vue-next';

export interface SearchSelectOption {
    value: string | number;
    label: string;
    sublabel?: string;
    keywords?: string;
    meta?: Record<string, unknown>;
}

const props = withDefaults(
    defineProps<{
        modelValue: string | number | null;
        options?: SearchSelectOption[];
        placeholder?: string;
        searchPlaceholder?: string;
        emptyText?: string;
        disabled?: boolean;
        clearable?: boolean;
        remoteUrl?: string;
        remoteMapper?: (data: unknown) => SearchSelectOption[];
        initialLabel?: string;
        initialSublabel?: string;
    }>(),
    {
        options: () => [],
        placeholder: 'Selecione...',
        searchPlaceholder: 'Digite para pesquisar...',
        emptyText: 'Nenhum resultado encontrado.',
        disabled: false,
        clearable: false,
        remoteUrl: undefined,
        remoteMapper: undefined,
        initialLabel: '',
        initialSublabel: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string | number | null];
    select: [option: SearchSelectOption | null];
}>();

const rootRef = ref<HTMLElement | null>(null);
const inputRef = ref<HTMLInputElement | null>(null);
const open = ref(false);
const query = ref('');
const remoteOptions = ref<SearchSelectOption[]>([]);
const remoteLoading = ref(false);
const lastSelectedOption = ref<SearchSelectOption | null>(null);

const allOptions = computed<SearchSelectOption[]>(() =>
    props.remoteUrl ? remoteOptions.value : props.options,
);

const filteredOptions = computed<SearchSelectOption[]>(() => {
    const q = query.value.trim().toLowerCase();
    let list: SearchSelectOption[];

    if (props.remoteUrl) {
        list = [...remoteOptions.value];
    } else if (!q) {
        list = props.options.slice(0, 80);
    } else {
        list = props.options
            .filter((opt) => {
                const haystack = `${opt.label} ${opt.sublabel ?? ''} ${opt.keywords ?? ''}`.toLowerCase();
                return haystack.includes(q);
            })
            .slice(0, 80);
    }

    if (!q && selectedOption.value && !list.some((o) => String(o.value) === String(selectedOption.value?.value))) {
        list = [selectedOption.value, ...list];
    }

    return list;
});

const selectedOption = computed<SearchSelectOption | null>(() => {
    if (props.modelValue === null || props.modelValue === '') {
        return null;
    }
    const found = allOptions.value.find((o) => String(o.value) === String(props.modelValue));
    if (found) {
        return found;
    }
    if (lastSelectedOption.value && String(lastSelectedOption.value.value) === String(props.modelValue)) {
        return lastSelectedOption.value;
    }
    if (props.initialLabel) {
        return {
            value: props.modelValue,
            label: props.initialLabel,
            sublabel: props.initialSublabel || undefined,
        };
    }
    return null;
});

let remoteTimer: number | undefined;

async function fetchRemote(q: string): Promise<void> {
    if (!props.remoteUrl) {
        return;
    }
    remoteLoading.value = true;
    try {
        const { data } = await axios.get(props.remoteUrl, { params: { q } });
        remoteOptions.value = props.remoteMapper ? props.remoteMapper(data) : [];
    } catch {
        remoteOptions.value = [];
    } finally {
        remoteLoading.value = false;
    }
}

watch(query, (val) => {
    if (!props.remoteUrl || !open.value) {
        return;
    }
    window.clearTimeout(remoteTimer);
    remoteTimer = window.setTimeout(() => {
        void fetchRemote(val.trim());
    }, 220);
});

function toggleOpen(): void {
    if (props.disabled) {
        return;
    }
    open.value = !open.value;
    if (open.value) {
        query.value = '';
        if (props.remoteUrl) {
            void fetchRemote('');
        }
        window.setTimeout(() => inputRef.value?.focus(), 20);
    }
}

function choose(opt: SearchSelectOption): void {
    lastSelectedOption.value = opt;
    emit('update:modelValue', opt.value);
    emit('select', opt);
    open.value = false;
}

function clearSelection(): void {
    lastSelectedOption.value = null;
    emit('update:modelValue', null);
    emit('select', null);
}

function onClickOutside(event: MouseEvent): void {
    if (rootRef.value && !rootRef.value.contains(event.target as Node)) {
        open.value = false;
    }
}

onMounted(() => {
    document.addEventListener('mousedown', onClickOutside);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onClickOutside);
});
</script>

<template>
    <div ref="rootRef" class="relative w-full">
        <button
            type="button"
            :disabled="props.disabled"
            class="va-input flex items-center justify-between gap-2 text-left"
            :class="props.disabled ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'"
            @click="toggleOpen"
        >
            <div class="min-w-0 flex-1">
                <template v-if="selectedOption">
                    <span class="block truncate text-[12px] text-[var(--text)]">{{ selectedOption.label }}</span>
                    <small v-if="selectedOption.sublabel" class="block truncate text-[10px] text-[var(--muted)]">
                        {{ selectedOption.sublabel }}
                    </small>
                </template>
                <span v-else class="text-[12px] text-[var(--muted)]">{{ props.placeholder }}</span>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <span
                    v-if="props.clearable && selectedOption && !props.disabled"
                    role="button"
                    class="rounded p-0.5 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]"
                    @click.stop="clearSelection"
                >
                    <X class="h-3.5 w-3.5" />
                </span>
                <ChevronDown class="h-3.5 w-3.5 text-[var(--muted)]" />
            </div>
        </button>

        <div
            v-if="open"
            class="absolute right-0 left-0 z-[70] mt-1 overflow-hidden rounded-[8px] border border-[var(--line)] bg-[var(--surface)] shadow-[0_10px_30px_#0b182522]"
        >
            <div class="flex items-center gap-1.5 border-b border-[var(--line)] bg-[var(--bg)] px-2.5 py-2">
                <Search class="h-3.5 w-3.5 shrink-0 text-[var(--muted)]" />
                <input
                    ref="inputRef"
                    v-model="query"
                    type="text"
                    :placeholder="props.searchPlaceholder"
                    class="w-full border-0 bg-transparent text-[11px] outline-none"
                    @keydown.escape.prevent="open = false"
                />
            </div>

            <div class="max-h-[240px] overflow-y-auto py-1">
                <div v-if="remoteLoading" class="px-3 py-2.5 text-[11px] text-[var(--muted)]">
                    Pesquisando...
                </div>
                <template v-else-if="filteredOptions.length > 0">
                    <button
                        v-for="opt in filteredOptions"
                        :key="String(opt.value)"
                        type="button"
                        class="flex w-full flex-col px-3 py-2 text-left text-[11px] transition-colors hover:bg-[var(--soft)]"
                        :class="String(opt.value) === String(props.modelValue) ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]' : 'text-[var(--text)]'"
                        @click="choose(opt)"
                    >
                        <span class="truncate">{{ opt.label }}</span>
                        <small v-if="opt.sublabel" class="truncate text-[10px] text-[var(--muted)]">{{ opt.sublabel }}</small>
                    </button>
                </template>
                <div v-else class="px-3 py-2.5 text-[11px] text-[var(--muted)]">
                    {{ props.emptyText }}
                </div>
            </div>
        </div>
    </div>
</template>
