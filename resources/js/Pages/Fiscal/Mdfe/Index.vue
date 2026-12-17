<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Check, ChevronRight, Download, Plus, Search, Truck } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { Paginated, PillTone } from '@/types/fiscal';

interface MdfeRow {
    id: number;
    mdfe_number: string;
    line_label: string;
    status_label: string;
    fiscal_status_label: string;
    tone: PillTone;
    cStat: string | null;
    driver_name: string;
    vehicle_plate: string;
    batch_id: number | null;
    authorized_at: string | null;
    created_at: string | null;
    has_xml: boolean;
    has_pdf: boolean;
    can_close: boolean;
    can_resume_ciot: boolean;
}

const props = defineProps<{
    documents: Paginated<MdfeRow>;
    filters: { chip: string; status: string; fiscal_status: string; fiscal_status_code: string; search: string };
    kpis: { total: number; open: number; closed: number; attention: number };
    status_options: Array<{ value: string; label: string }>;
    default_period: { start: string; end: string };
}>();

const search = ref(props.filters.search);
const sefazCode = ref(props.filters.fiscal_status_code);
const showZipModal = ref(false);
const startDate = ref(props.default_period.start);
const endDate = ref(props.default_period.end);
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const closeTarget = ref<MdfeRow | null>(null);
const resumeCiotTarget = ref<MdfeRow | null>(null);
const busy = ref(false);

function submitClose(): void {
    if (!closeTarget.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/mdfe/${closeTarget.value.id}/encerrar`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                closeTarget.value = null;
            },
        },
    );
}

function submitResumeCiot(): void {
    if (!resumeCiotTarget.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/mdfe/${resumeCiotTarget.value.id}/retomar-ciot`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                resumeCiotTarget.value = null;
            },
        },
    );
}

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    router.get(
        '/app/emissoes/mdfe',
        {
            chip: overrides.chip ?? props.filters.chip,
            fiscal_status_code: overrides.fiscal_status_code ?? sefazCode.value,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const chips: Array<{ key: string; label: string; count?: number }> = [
    { key: 'all', label: 'Todos', count: props.kpis.total },
    { key: 'authorized', label: 'Autorizados (100)', count: props.kpis.open },
    { key: 'closed', label: 'Encerrados (132)', count: props.kpis.closed },
    { key: 'attention', label: 'Pendências', count: props.kpis.attention },
];
</script>

<template>
    <Head title="MDF-e · Emissões" />

    <AppShell active-module="mdfe" :breadcrumbs="[{ label: 'Emissões' }, { label: 'MDF-e' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Manifestos de transporte (MDF-e)
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Documentos, motorista, percurso, encerramento integrado SEFAZ + ANTT e gestão de eventos fiscais.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="va-btn" @click="showZipModal = true">
                    <Download class="h-3.5 w-3.5" />
                    <span>Baixar XMLs por período</span>
                </button>
                <Link href="/app/emissoes/mdfe/novo" class="va-btn va-btn-primary no-underline">
                    <Plus class="h-3.5 w-3.5" />
                    <span>Preparar MDF-e</span>
                </Link>
            </div>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total de manifestos" :value="props.kpis.total" footnote="Todas as modalidades" :icon="Truck" />
            <KpiCard label="Autorizados (SEFAZ 100)" :value="props.kpis.open" footnote="Em trânsito / abertos" :icon="Check" tone="good" />
            <KpiCard label="Encerrados (SEFAZ 132)" :value="props.kpis.closed" footnote="Viagens finalizadas" :icon="Check" tone="neutral" />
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
                    <select v-model="sefazCode" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Situação SEFAZ (todas)</option>
                        <option value="100">100 · Autorizado / aberto</option>
                        <option value="132">132 · Encerrado</option>
                        <option value="101">101 · Cancelado</option>
                    </select>
                    <div class="flex min-w-[210px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                        <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar número ou chave..."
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
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">MDF-e / criação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Operação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Motorista / placa</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação fiscal</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="doc in props.documents.data" :key="doc.id" class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]">
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/emissoes/mdfe/${doc.id}`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Truck class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="mono block text-[12px] text-[var(--text)]">{{ doc.mdfe_number }}</strong>
                                        <small class="block text-[10px] text-[var(--muted)]">
                                            {{ doc.authorized_at || doc.created_at || '—' }}
                                            <template v-if="doc.batch_id"> · Lote #{{ doc.batch_id }}</template>
                                        </small>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3"><span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-bold uppercase">{{ doc.line_label }}</span></td>
                            <td class="px-3.5 py-3 text-[11px]">{{ doc.driver_name }}<small class="block text-[10px] text-[var(--muted)]">Placa {{ doc.vehicle_plate }}</small></td>
                            <td class="px-3.5 py-3"><StatusPill :tone="doc.tone" :label="doc.fiscal_status_label" /></td>
                            <td class="px-3.5 py-3">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    <button
                                        v-if="doc.can_close"
                                        type="button"
                                        class="va-btn va-btn-warn va-btn-sm"
                                        @click="closeTarget = doc"
                                    >
                                        Encerrar
                                    </button>
                                    <button
                                        v-if="doc.can_resume_ciot"
                                        type="button"
                                        class="va-btn va-btn-warn va-btn-sm"
                                        @click="resumeCiotTarget = doc"
                                    >
                                        Retomar CIOT
                                    </button>
                                    <a v-if="doc.has_xml" :href="`/app/emissoes/mdfe/${doc.id}/xml`" class="va-btn va-btn-sm no-underline">XML</a>
                                    <a v-if="doc.has_pdf" :href="`/app/emissoes/mdfe/${doc.id}/damdfe`" class="va-btn va-btn-sm no-underline">DAMDFE</a>
                                    <Link :href="`/app/emissoes/mdfe/${doc.id}`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]" title="Abrir detalhes">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.documents.data.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">Nenhum MDF-e encontrado.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.documents" item-label="manifestos" />
        </div>

        <ConfirmModal
            :open="showZipModal"
            eyebrow="Exportação em lote"
            title="Baixar XMLs de MDF-e por período"
            subtitle="Gera um ZIP com todos os XMLs de MDF-e emitidos no intervalo."
            @close="showZipModal = false"
        >
            <form id="mdfeZipForm" method="POST" action="/app/emissoes/mdfe/xmls-periodo" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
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
                <button type="submit" form="mdfeZipForm" class="va-btn va-btn-primary">Baixar ZIP</button>
            </template>
        </ConfirmModal>

        <ConfirmModal
            :open="closeTarget !== null"
            eyebrow="Encerramento integrado SEFAZ + ANTT"
            :title="`Encerrar operação do MDF-e ${closeTarget?.mdfe_number ?? ''}`"
            subtitle="1) Envia evento 110112 à SEFAZ no município de destino final.\n2) Após confirmação 132, encerra o CIOT vinculado na ANTT."
            confirm-label="Confirmar encerramento"
            confirm-variant="warn"
            :loading="busy"
            @close="closeTarget = null"
            @confirm="submitClose"
        />

        <ConfirmModal
            :open="resumeCiotTarget !== null"
            eyebrow="Retomada ANTT"
            :title="`Retomar encerramento do CIOT (MDF-e ${resumeCiotTarget?.mdfe_number ?? ''})`"
            subtitle="O MDF-e já está encerrado (132) na SEFAZ. Esta ação tenta apenas encerrar o CIOT vinculado na ANTT."
            confirm-label="Encerrar CIOT"
            confirm-variant="warn"
            :loading="busy"
            @close="resumeCiotTarget = null"
            @confirm="submitResumeCiot"
        />
    </AppShell>
</template>
