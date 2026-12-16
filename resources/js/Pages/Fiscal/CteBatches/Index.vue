<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Check, ChevronRight, Clock, Layers, Search } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { Paginated, PillTone } from '@/types/fiscal';

interface BatchRow {
    id: number;
    status: string;
    status_label: string;
    tone: PillTone;
    execution_mode: string;
    execution_label: string;
    creator_name: string;
    documents_count: number;
    approved_at: string | null;
    created_at: string | null;
    latest_ciot: { id: number; status_label: string } | null;
    latest_mdfe: { id: number; mdfe_number: string | null; status_label: string } | null;
    can_delete: boolean;
}

const props = defineProps<{
    batches: Paginated<BatchRow>;
    filters: { chip: string; search: string };
    kpis: { total: number; draft: number; completed: number; errors: number };
}>();

const search = ref(props.filters.search);

function applyFilters(chip = props.filters.chip): void {
    router.get(
        '/app/emissoes/lotes-cte',
        { chip, search: search.value },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const chips: Array<{ key: string; label: string; count?: number }> = [
    { key: 'all', label: 'Todos', count: props.kpis.total },
    { key: 'draft', label: 'Rascunho', count: props.kpis.draft },
    { key: 'completed', label: 'Concluídos', count: props.kpis.completed },
    { key: 'completed_with_errors', label: 'Com erros', count: props.kpis.errors },
];
</script>

<template>
    <Head title="Lotes de CT-e · Emissões" />

    <AppShell active-module="cte-batches" :breadcrumbs="[{ label: 'Emissões' }, { label: 'Lotes de CT-e' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">Lotes de CT-e</h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Fluxo de remoção de veículos: conferência de partes (alias fiscal), aprovação do lote, CIOT e MDF-e da viagem.
                </p>
            </div>
            <a href="/admin/registers" class="va-btn no-underline">Criar lote em Remoções (Admin)</a>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total de lotes" :value="props.kpis.total" footnote="Remoção de veículos" :icon="Layers" />
            <KpiCard label="Aguardando conferência" :value="props.kpis.draft" footnote="Rascunho" :icon="Clock" tone="neutral" />
            <KpiCard label="Concluídos" :value="props.kpis.completed" footnote="Autorizados" :icon="Check" tone="good" />
            <KpiCard label="Concluídos com erros" :value="props.kpis.errors" footnote="Requer revisão" :icon="AlertTriangle" :tone="props.kpis.errors > 0 ? 'bad' : 'neutral'" />
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--line)] px-4.5 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="item in chips"
                        :key="item.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-1 text-[11px]"
                        :class="
                            props.filters.chip === item.key
                                ? 'border-[#cfd8ff] bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--text)]'
                        "
                        @click="applyFilters(item.key)"
                    >
                        <span>{{ item.label }}</span>
                        <span v-if="item.count !== undefined" class="mono text-[10px] opacity-80">{{ item.count }}</span>
                    </button>
                </div>

                <div class="flex min-w-[220px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                    <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Buscar lote ou criador..."
                        class="w-full border-0 bg-transparent text-[11px] outline-none"
                        @keyup.enter="applyFilters()"
                    />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Lote / criação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Modo</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Criado por</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Itens</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Abrir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in props.batches.data" :key="b.id" class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]">
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/emissoes/lotes-cte/${b.id}`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Layers class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="mono block text-[12px] text-[var(--text)]">Lote #{{ b.id }}</strong>
                                        <small class="block text-[10px] text-[var(--muted)]">{{ b.created_at || '—' }}</small>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3"><span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-bold uppercase">{{ b.execution_label }}</span></td>
                            <td class="px-3.5 py-3 text-[11px]">{{ b.creator_name }}<small class="block text-[10px] text-[var(--muted)]">{{ b.approved_at ? `Aprovado ${b.approved_at}` : 'Não aprovado' }}</small></td>
                            <td class="mono px-3.5 py-3 text-[11px] font-semibold">{{ b.documents_count }} CT-e(s)</td>
                            <td class="px-3.5 py-3"><StatusPill :tone="b.tone" :label="b.status_label" /></td>
                            <td class="px-3.5 py-3 text-right">
                                <Link :href="`/app/emissoes/lotes-cte/${b.id}`" class="inline-grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                    <ChevronRight class="h-3.5 w-3.5" />
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="props.batches.data.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">Nenhum lote encontrado.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.batches" item-label="lotes" />
        </div>
    </AppShell>
</template>
