<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { AlertTriangle, Check, ChevronRight, Plus, Search, Shield, Ticket } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRLFromCents } from '@/lib/format';
import type { Paginated, PillTone } from '@/types/fiscal';

interface CiotRow {
    id: number;
    ciot_number: string;
    full_number: string | null;
    status: string;
    status_label: string;
    tone: PillTone;
    synthetic: boolean;
    line_label: string;
    operation_label: string;
    payer_name: string;
    origin_summary: string;
    destination_summary: string;
    freight_value_cents: number;
    issued_at: string | null;
    created_at: string | null;
    can: {
        emit: boolean;
        close: boolean;
        cancel: boolean;
        delete: boolean;
    };
}

const props = defineProps<{
    ciots: Paginated<CiotRow>;
    filters: {
        chip: string;
        status: string;
        line: string;
        search: string;
    };
    kpis: {
        open: number;
        oldest_open: { number: string; date: string | null } | null;
        closed: number;
        failed: number;
        draft: number;
        certificate: { value: string; footnote: string; tone: PillTone };
    };
    status_options: Array<{ value: string; label: string }>;
    line_options: Array<{ value: string; label: string }>;
}>();

usePoll(15000);

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const line = ref(props.filters.line);

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    router.get(
        '/app/emissoes/ciot',
        {
            chip: overrides.chip ?? props.filters.chip,
            status: overrides.status ?? status.value,
            line: overrides.line ?? line.value,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const cancelTarget = ref<CiotRow | null>(null);
const cancelReason = ref('');
const closeTarget = ref<CiotRow | null>(null);
const emitTarget = ref<CiotRow | null>(null);
const busy = ref(false);

function submitCancel(): void {
    if (!cancelTarget.value || !cancelReason.value.trim()) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/ciot/${cancelTarget.value.id}/cancelar`,
        { motivo: cancelReason.value.trim() },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                cancelTarget.value = null;
                cancelReason.value = '';
            },
        },
    );
}

function submitClose(): void {
    if (!closeTarget.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/ciot/${closeTarget.value.id}/encerrar`,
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

function submitEmit(): void {
    if (!emitTarget.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/ciot/${emitTarget.value.id}/emitir`,
        { async: true },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                emitTarget.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="CIOT · Emissões" />

    <AppShell
        active-module="ciot"
        :breadcrumbs="[{ label: 'Emissões' }, { label: 'CIOT' }]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Operações de transporte (CIOT)
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Controle declarações ANTT, acompanhe viagens abertas e realize encerramento ou cancelamento.
                </p>
            </div>
            <Link href="/app/emissoes/ciot/novo" class="va-btn va-btn-primary no-underline">
                <Plus class="h-3.5 w-3.5" />
                <span>Novo CIOT</span>
            </Link>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard
                label="CIOTs abertos"
                :value="String(props.kpis.open).padStart(2, '0')"
                :footnote="
                    props.kpis.oldest_open
                        ? `Mais antigo: ${props.kpis.oldest_open.number} (${props.kpis.oldest_open.date || '—'})`
                        : 'Nenhum CIOT aguardando encerramento'
                "
                :icon="Ticket"
                :tone="props.kpis.open > 0 ? 'warn' : 'good'"
            />
            <KpiCard
                label="Encerrados"
                :value="String(props.kpis.closed).padStart(2, '0')"
                footnote="Finalizados na ANTT"
                :icon="Check"
                tone="good"
            />
            <KpiCard
                label="Falharam"
                :value="String(props.kpis.failed).padStart(2, '0')"
                footnote="Editáveis e reemitíveis"
                :icon="AlertTriangle"
                :tone="props.kpis.failed > 0 ? 'bad' : 'neutral'"
            />
            <KpiCard
                label="Certificado A1 ANTT"
                :value="props.kpis.certificate.value"
                :footnote="props.kpis.certificate.footnote"
                :icon="Shield"
                :tone="props.kpis.certificate.tone"
            />
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--line)] px-4.5 py-3.5">
                <h2 class="m-0 text-[15px] font-semibold tracking-[-0.25px]">Operações CIOT</h2>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[var(--good-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--good-text)]">
                    <span class="h-1.5 w-1.5 rounded-full bg-current" />
                    Atualização automática 15s
                </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--line)] px-4.5 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="item in ([
                            { key: 'all', label: 'Todos' },
                            { key: 'open', label: 'Somente abertos', count: props.kpis.open },
                            { key: 'closed', label: 'Encerrados', count: props.kpis.closed },
                            { key: 'failed', label: 'Falharam', count: props.kpis.failed },
                            { key: 'draft', label: 'Rascunhos', count: props.kpis.draft },
                        ] as Array<{ key: string; label: string; count?: number }>)"
                        :key="item.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-1 text-[11px] transition-colors"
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
                    <select v-model="line" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Todas as linhas</option>
                        <option v-for="opt in props.line_options" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                    <select v-model="status" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Todas as situações</option>
                        <option v-for="opt in props.status_options" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                    <div class="flex min-w-[220px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                        <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar CIOT ou contratante..."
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
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CIOT / criação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Linha / operação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Contratante / percurso</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Frete</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.ciots.data"
                            :key="row.id"
                            class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]"
                        >
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/emissoes/ciot/${row.id}`" class="flex items-center gap-2.5 text-left no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Ticket class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="mono block text-[12px] text-[var(--text)]">{{ row.ciot_number }}</strong>
                                        <small class="block text-[10px] text-[var(--muted)]">{{ row.created_at || '—' }}</small>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-bold text-[var(--neutral-text)] uppercase">
                                    {{ row.line_label }}
                                </span>
                                <small class="mt-1 block text-[10px] text-[var(--muted)]">{{ row.operation_label }}</small>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <div class="font-medium text-[var(--text)]">{{ row.payer_name }}</div>
                                <small class="block text-[10px] text-[var(--muted)]">
                                    {{ row.origin_summary }} → {{ row.destination_summary }}
                                </small>
                            </td>
                            <td class="px-3.5 py-3">
                                <StatusPill :tone="row.tone" :label="row.status_label" />
                            </td>
                            <td class="mono px-3.5 py-3 text-[11px] font-semibold text-[var(--text)]">
                                {{ formatBRLFromCents(row.freight_value_cents) }}
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    <button
                                        v-if="row.can.emit"
                                        type="button"
                                        class="va-btn va-btn-primary va-btn-sm"
                                        @click="emitTarget = row"
                                    >
                                        Emitir
                                    </button>
                                    <button
                                        v-if="row.can.close"
                                        type="button"
                                        class="va-btn va-btn-good va-btn-sm"
                                        @click="closeTarget = row"
                                    >
                                        Encerrar
                                    </button>
                                    <button
                                        v-if="row.can.cancel"
                                        type="button"
                                        class="va-btn va-btn-danger va-btn-sm"
                                        @click="cancelTarget = row"
                                    >
                                        Cancelar
                                    </button>
                                    <Link
                                        :href="`/app/emissoes/ciot/${row.id}`"
                                        class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]"
                                        title="Abrir detalhes"
                                    >
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.ciots.data.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum CIOT encontrado com os filtros atuais.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.ciots" item-label="operações CIOT" />
        </div>

        <ConfirmModal
            :open="emitTarget !== null"
            eyebrow="Declaração ANTT"
            :title="`Enfileirar emissão do CIOT #${emitTarget?.id ?? ''}`"
            subtitle="O CIOT será enviado à ANTT em segundo plano (EmitCiotJob)."
            confirm-label="Enfileirar emissão"
            :loading="busy"
            @close="emitTarget = null"
            @confirm="submitEmit"
        />

        <ConfirmModal
            :open="closeTarget !== null"
            eyebrow="Encerramento ANTT"
            :title="`Encerrar CIOT ${closeTarget?.ciot_number ?? ''}`"
            subtitle="Confirma o encerramento desta operação na ANTT? Em Lotação, o peso da carga será enviado automaticamente."
            confirm-label="Confirmar encerramento"
            confirm-variant="good"
            :loading="busy"
            @close="closeTarget = null"
            @confirm="submitClose"
        />

        <ConfirmModal
            :open="cancelTarget !== null"
            eyebrow="Cancelamento ANTT"
            :title="`Cancelar CIOT ${cancelTarget?.ciot_number ?? ''}`"
            subtitle="Informe o motivo do cancelamento (obrigatório, até 500 caracteres)."
            confirm-label="Confirmar cancelamento"
            confirm-variant="danger"
            :loading="busy"
            @close="cancelTarget = null"
            @confirm="submitCancel"
        >
            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold">Motivo do cancelamento <span class="text-[var(--accent)]">*</span></label>
                <textarea v-model="cancelReason" rows="3" maxlength="500" class="va-input" placeholder="Descreva o motivo..." />
            </div>
        </ConfirmModal>
    </AppShell>
</template>
