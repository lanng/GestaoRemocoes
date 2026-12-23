<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Check, ChevronRight, Clock, Inbox, Search, Trash2 } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { useDebouncedSearch } from '@/lib/useDebouncedSearch';
import type { Paginated, PillTone } from '@/types/fiscal';

interface InboxRow {
    id: number;
    status: string;
    status_label: string;
    status_tone: PillTone;
    message_type: string;
    message_type_label: string;
    vehicle_id: string | null;
    vehicle_plate: string | null;
    sender: string | null;
    subject: string | null;
    received_at: string | null;
    occurrence: string | null;
    register_id: number | null;
    requires_attention: boolean;
    can_dismiss_checklist: boolean;
}

const props = defineProps<{
    items: Paginated<InboxRow>;
    filters: { status: string; message_type: string; alert: string; search: string };
    kpis: { total: number; pending: number; alert: number; processed: number };
}>();

const search = ref(props.filters.search);
const messageType = ref(props.filters.message_type);
const alertFilter = ref(props.filters.alert);
const dismissTarget = ref<InboxRow | null>(null);
const busy = ref(false);

function submitDismiss(): void {
    if (!dismissTarget.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/financeiro/integracoes/${dismissTarget.value.id}/descartar-checklist`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                dismissTarget.value = null;
            },
        },
    );
}

const statusChips: Array<{ key: string; label: string; count?: number }> = [
    { key: '', label: 'Todos', count: props.kpis.total },
    { key: 'pending', label: 'Pendentes', count: props.kpis.pending },
    { key: 'alert', label: 'Alertas', count: props.kpis.alert },
    { key: 'processed', label: 'Processados', count: props.kpis.processed },
    { key: 'no_changes', label: 'Sem alterações' },
    { key: 'duplicate', label: 'Duplicados' },
];

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    cancelSearch();
    router.get(
        '/app/financeiro/integracoes',
        {
            status: overrides.status ?? props.filters.status,
            message_type: overrides.message_type ?? messageType.value,
            alert: overrides.alert ?? alertFilter.value,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const { cancel: cancelSearch } = useDebouncedSearch(search, () => applyFilters());
</script>

<template>
    <Head title="Integrações por E-mail · Financeiro" />

    <AppShell active-module="integration-inbox" :breadcrumbs="[{ label: 'Financeiro' }, { label: 'Integrações por E-mail' }]">
        <div class="mb-5">
            <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.7px]">
                Integrações por E-mail
            </h1>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total recebidos" :value="props.kpis.total" footnote="Histórico da caixa" :icon="Inbox" />
            <KpiCard label="Pendentes" :value="props.kpis.pending" footnote="Aguardando revisão ou importação" :icon="Clock" :tone="props.kpis.pending > 0 ? 'warn' : 'neutral'" />
            <KpiCard label="Em alerta" :value="props.kpis.alert" footnote="Requerem atenção operacional" :icon="AlertTriangle" :tone="props.kpis.alert > 0 ? 'bad' : 'neutral'" />
            <KpiCard label="Processados" :value="props.kpis.processed" footnote="Conciliados automaticamente ou manualmente" :icon="Check" tone="good" />
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-[var(--line)] px-4 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="chip in statusChips"
                        :key="chip.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-1 text-[11px]"
                        :class="
                            props.filters.status === chip.key
                                ? 'border-[#cfd8ff] bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--text)]'
                        "
                        @click="applyFilters({ status: chip.key })"
                    >
                        <span>{{ chip.label }}</span>
                        <span v-if="chip.count !== undefined" class="mono text-[10px] opacity-80">{{ chip.count }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="messageType" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Tipo (todos)</option>
                        <option value="checklist">Checklist digital</option>
                        <option value="removal_request">Pedido de remoção</option>
                        <option value="cte_error">Erro no CT-e</option>
                    </select>
                    <select v-model="alertFilter" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Alertas (todos)</option>
                        <option value="with">Com alerta</option>
                        <option value="without">Sem alerta</option>
                    </select>
                    <div class="flex min-w-[210px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                        <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Placa, ID, remetente..."
                            class="w-full border-0 bg-transparent text-[11px] outline-none"
                            @keyup.enter="applyFilters()"
                        />
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação / Tipo</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Veículo / E-mail</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ocorrência</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Recebido</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.items.data"
                            :key="row.id"
                            class="cursor-pointer border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]/60"
                            @click="router.visit(`/app/financeiro/integracoes/${row.id}`)"
                        >
                            <td class="px-3.5 py-3">
                                <div class="flex flex-col items-start gap-1">
                                    <StatusPill :tone="row.status_tone" :label="row.status_label" />
                                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-semibold uppercase">{{ row.message_type_label }}</span>
                                </div>
                            </td>
                            <td class="px-3.5 py-3">
                                <strong class="mono block text-[12px] text-[var(--text)]">
                                    {{ row.vehicle_plate || row.vehicle_id || `Item #${row.id}` }}
                                    <span v-if="row.vehicle_plate && row.vehicle_id" class="font-normal text-[var(--muted)]">· ID {{ row.vehicle_id }}</span>
                                </strong>
                                <small class="block max-w-[340px] truncate text-[10px] text-[var(--muted)]">
                                    {{ row.subject || row.sender || '—' }}
                                </small>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <span
                                    v-if="row.occurrence"
                                    class="inline-block rounded-[4px] bg-[var(--warn-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--warn-text)]"
                                >
                                    {{ row.occurrence }}
                                </span>
                                <span v-else class="text-[var(--muted)]">—</span>
                            </td>
                            <td class="mono px-3.5 py-3 text-[11px] text-[var(--muted)]">{{ row.received_at || '—' }}</td>
                            <td class="px-3.5 py-3" @click.stop>
                                <div class="flex items-center justify-end gap-1.5">
                                    <button
                                        v-if="row.can_dismiss_checklist"
                                        type="button"
                                        class="va-btn va-btn-danger va-btn-sm"
                                        title="Descartar pendência"
                                        @click="dismissTarget = row"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                        <span>Descartar</span>
                                    </button>
                                    <Link :href="`/app/financeiro/integracoes/${row.id}`" class="va-btn va-btn-sm no-underline">
                                        {{ row.requires_attention ? 'Revisar' : 'Abrir' }}
                                    </Link>
                                    <Link :href="`/app/financeiro/integracoes/${row.id}`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.items.data.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum item de integração encontrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.items" item-label="integrações" />
        </div>

        <ConfirmModal
            :open="dismissTarget !== null"
            eyebrow="Baixa de entrega"
            :title="`Descartar pendência #${dismissTarget?.id ?? ''}?`"
            subtitle="A pendência será encerrada sem alterar nenhum registro e este e-mail não voltará a ser importado nas próximas sincronizações."
            confirm-label="Descartar pendência"
            confirm-variant="danger"
            :loading="busy"
            @close="dismissTarget = null"
            @confirm="submitDismiss"
        />
    </AppShell>
</template>
