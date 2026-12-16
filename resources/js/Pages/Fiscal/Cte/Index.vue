<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Check, ChevronRight, Clock, Download, FileText, Plus, Search } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL } from '@/lib/format';
import type { Paginated, PillTone } from '@/types/fiscal';

interface CteRow {
    id: number;
    cte_number: string;
    status: string;
    status_label: string;
    tone: PillTone;
    cStat: string | null;
    line: string;
    line_label: string;
    emitter_label: string;
    plate: string;
    origin: string;
    destination: string;
    value: number | null;
    authorized_at: string | null;
    created_at: string | null;
    has_xml: boolean;
    has_pdf: boolean;
}

const props = defineProps<{
    documents: Paginated<CteRow>;
    filters: { chip: string; status: string; emitter: string; search: string };
    kpis: { total: number; authorized: number; processing: number; attention: number; draft: number };
    status_options: Array<{ value: string; label: string }>;
    default_period: { start: string; end: string };
}>();

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const emitter = ref(props.filters.emitter);
const showZipModal = ref(false);
const startDate = ref(props.default_period.start);
const endDate = ref(props.default_period.end);
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    router.get(
        '/app/emissoes/cte',
        {
            chip: overrides.chip ?? props.filters.chip,
            status: overrides.status ?? status.value,
            emitter: overrides.emitter ?? emitter.value,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const chips: Array<{ key: string; label: string; count?: number }> = [
    { key: 'all', label: 'Todos', count: props.kpis.total },
    { key: 'authorized', label: 'Autorizados', count: props.kpis.authorized },
    { key: 'processing', label: 'Em processamento', count: props.kpis.processing },
    { key: 'attention', label: 'Pendências', count: props.kpis.attention },
    { key: 'draft', label: 'Rascunhos', count: props.kpis.draft },
];
</script>

<template>
    <Head title="CT-e · Emissões" />

    <AppShell active-module="cte" :breadcrumbs="[{ label: 'Emissões' }, { label: 'CT-e' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Conhecimentos de transporte (CT-e)
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Emita CT-e avulso (carga geral), CT-e de álcool (NF-e XML) ou acompanhe os CT-es de lotes de remoção.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="va-btn" @click="showZipModal = true">
                    <Download class="h-3.5 w-3.5" />
                    <span>Baixar XMLs por período</span>
                </button>
                <Link href="/app/emissoes/cte/novo-avulso" class="va-btn no-underline">
                    <Plus class="h-3.5 w-3.5" />
                    <span>Novo CT-e avulso</span>
                </Link>
                <Link href="/app/emissoes/cte/novo-alcool" class="va-btn va-btn-primary no-underline">
                    <Plus class="h-3.5 w-3.5" />
                    <span>Novo CT-e de álcool</span>
                </Link>
            </div>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total de CT-es" :value="props.kpis.total" footnote="Todas as modalidades" :icon="FileText" />
            <KpiCard label="Autorizados" :value="props.kpis.authorized" footnote="Prontos para MDF-e" :icon="Check" tone="good" />
            <KpiCard label="Em processamento" :value="props.kpis.processing" footnote="Na fila / autorizando" :icon="Clock" tone="processing" />
            <KpiCard label="Precisam de atenção" :value="props.kpis.attention" footnote="Rejeitados ou reconciliação" :icon="AlertTriangle" :tone="props.kpis.attention > 0 ? 'bad' : 'neutral'" />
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
                        @click="applyFilters({ chip: item.key })"
                    >
                        <span>{{ item.label }}</span>
                        <span v-if="item.count !== undefined" class="mono text-[10px] opacity-80">{{ item.count }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="emitter" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Todos os emissores</option>
                        <option value="direct">Sistema</option>
                        <option value="lab">Emissor antigo (lab)</option>
                        <option value="agent">Emissor antigo (agent)</option>
                    </select>
                    <select v-model="status" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Todas as situações</option>
                        <option v-for="opt in props.status_options" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                    <div class="flex min-w-[210px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                        <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar número, chave ou placa..."
                            class="w-full border-0 bg-transparent text-[11px] outline-none"
                            @keyup.enter="applyFilters()"
                        />
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CT-e / criação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Modalidade / placa</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Percurso</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Valor CT-e</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="doc in props.documents.data"
                            :key="doc.id"
                            class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]"
                        >
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/emissoes/cte/${doc.id}`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <FileText class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="mono block text-[12px] text-[var(--text)]">{{ doc.cte_number }}</strong>
                                        <small class="block text-[10px] text-[var(--muted)]">{{ doc.authorized_at || doc.created_at || '—' }}</small>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-bold text-[var(--neutral-text)] uppercase">
                                    {{ doc.line_label }}
                                </span>
                                <small class="mt-1 block text-[10px] text-[var(--muted)]">Placa: {{ doc.plate }} · {{ doc.emitter_label }}</small>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                {{ doc.origin }} → {{ doc.destination }}
                            </td>
                            <td class="px-3.5 py-3">
                                <StatusPill :tone="doc.tone" :label="doc.status_label" />
                                <small v-if="doc.cStat" class="mono mt-0.5 block text-[10px] text-[var(--muted)]">cStat {{ doc.cStat }}</small>
                            </td>
                            <td class="mono px-3.5 py-3 text-[11px] font-semibold">{{ formatBRL(doc.value) }}</td>
                            <td class="px-3.5 py-3">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    <a v-if="doc.has_xml" :href="`/app/emissoes/cte/${doc.id}/xml`" class="va-btn va-btn-sm no-underline">XML</a>
                                    <a v-if="doc.has_pdf" :href="`/app/emissoes/cte/${doc.id}/dacte`" class="va-btn va-btn-sm no-underline">DACTE</a>
                                    <Link
                                        :href="`/app/emissoes/cte/${doc.id}`"
                                        class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]"
                                    >
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.documents.data.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum CT-e encontrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.documents" item-label="CT-es" />
        </div>

        <ConfirmModal
            :open="showZipModal"
            eyebrow="Exportação em lote"
            title="Baixar XMLs de CT-e por período"
            subtitle="Gera um ZIP com todos os XMLs emitidos no intervalo (independente dos filtros da tabela)."
            @close="showZipModal = false"
        >
            <form id="cteZipForm" method="POST" action="/app/emissoes/cte/xmls-periodo" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <input type="hidden" name="_token" :value="csrfToken" />
                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Data inicial *</label>
                    <input v-model="startDate" name="start_date" type="date" required class="va-input" />
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Data final *</label>
                    <input v-model="endDate" name="end_date" type="date" required class="va-input" />
                </div>
            </form>
            <template #footer>
                <button type="button" class="va-btn" @click="showZipModal = false">Cancelar</button>
                <button type="submit" form="cteZipForm" class="va-btn va-btn-primary">Baixar ZIP</button>
            </template>
        </ConfirmModal>
    </AppShell>
</template>
