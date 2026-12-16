<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types/fiscal';

const props = defineProps<{
    meta: Paginated<unknown>;
    itemLabel?: string;
}>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] px-4.5 py-2.5 text-[10px] text-[var(--muted)]">
        <div>
            <template v-if="props.meta.total > 0">
                Exibindo <b class="mono text-[var(--text)]">{{ props.meta.from }}–{{ props.meta.to }}</b> de
                <b class="mono text-[var(--text)]">{{ props.meta.total }}</b> {{ props.itemLabel || 'documentos' }}
            </template>
            <template v-else>
                0 {{ props.itemLabel || 'documentos' }}
            </template>
        </div>

        <div class="flex items-center gap-1.5">
            <Link
                v-if="props.meta.prev_page_url"
                :href="props.meta.prev_page_url"
                preserve-scroll
                preserve-state
                class="va-btn va-btn-sm"
            >
                Anterior
            </Link>
            <span class="inline-grid h-[22px] min-w-[22px] place-items-center rounded-[5px] bg-[var(--soft)] px-1.5 font-bold text-[var(--accent)]">
                {{ props.meta.current_page }}
            </span>
            <span>de {{ props.meta.last_page }}</span>
            <Link
                v-if="props.meta.next_page_url"
                :href="props.meta.next_page_url"
                preserve-scroll
                preserve-state
                class="va-btn va-btn-sm"
            >
                Próxima
            </Link>
        </div>
    </div>
</template>
