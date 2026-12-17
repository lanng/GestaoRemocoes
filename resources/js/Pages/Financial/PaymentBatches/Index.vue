<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Banknote, Check, ChevronRight, Clock, RefreshCw } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL } from '@/lib/format';
import type { Paginated, PillTone } from '@/types/fiscal';

interface PaymentBatchRow {
    id: number;
    window_start: string | null;
    window_end: string | null;
    status: string;
    status_label: string;
    status_tone: PillTone;
    total_amount: number;
    items_count: number;
    generated_at: string | null;
    can_confirm: boolean;
}

const props = defineProps<{
    batches: Paginated<PaymentBatchRow>;
    filters: { status: string };
    kpis: { total: number; pending: number; paid: number; pending_amount: number };
}>();

const confirmTarget = ref<PaymentBatchRow | null>(null);
const busy = ref(false);

function applyStatus(status: string): void {
    router.get(
        '/app/financeiro/pagamentos',
        status ? { status } : {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function generatePending(): void {
    busy.value = true;
    router.post('/app/financeiro/pagamentos/gerar-pendentes', {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
        },
    });
}

function submitConfirm(): void {
    if (!confirmTarget.value) {
        return;
    }
    busy.value = true;
    router.post(`/app/financeiro/pagamentos/${confirmTarget.value.id}/confirmar`, {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            confirmTarget.value = null;
        },
    });
}
</script>

<template>
    <Head title="Lotes de Pagamento · Financeiro" />

    <AppShell active-module="payment-batches" :breadcrumbs="[{ label: 'Financeiro' }, { label: 'Lotes de Pagamento' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Lotes de Pagamento
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Fechamento quinzenal de remoções entregues, conferência de itens e confirmação de recebimento.
                </p>
            </div>
            <button type="button" class="va-btn va-btn-primary" :disabled="busy" @click="generatePending">
                <RefreshCw class="h-3.5 w-3.5" :class="busy ? 'animate-spin' : ''" />
                <span>Gerar lotes pendentes</span>
            </button>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total de lotes" :value="props.kpis.total" footnote="Histórico financeiro" :icon="Banknote" />
            <KpiCard label="Pendentes" :value="props.kpis.pending" footnote="Aguardando confirmação" :icon="Clock" :tone="props.kpis.pending > 0 ? 'warn' : 'neutral'" />
            <KpiCard label="Pagos" :value="props.kpis.paid" footnote="Confirmados e baixados" :icon="Check" tone="good" />
            <KpiCard label="Valor pendente" :value="formatBRL(props.kpis.pending_amount)" footnote="Soma dos lotes em aberto" :icon="Banknote" />
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center gap-1.5 border-b border-[var(--line)] px-4.5 py-3">
                <button
                    v-for="item in [
                        { key: '', label: 'Todos', count: props.kpis.total },
                        { key: 'pending', label: 'Pendentes', count: props.kpis.pending },
                        { key: 'confirmed', label: 'Confirmados', count: props.kpis.paid },
                    ]"
                    :key="item.key"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-1 text-[11px]"
                    :class="
                        props.filters.status === item.key
                            ? 'border-[#cfd8ff] bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--text)]'
                    "
                    @click="applyStatus(item.key)"
                >
                    <span>{{ item.label }}</span>
                    <span class="mono text-[10px] opacity-80">{{ item.count }}</span>
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Período / Lote</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Itens</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Total</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Gerado em</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="batch in props.batches.data" :key="batch.id" class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]/60">
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/financeiro/pagamentos/${batch.id}`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Banknote class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="block text-[12px] text-[var(--text)]">Lote #{{ batch.id }}</strong>
                                        <small class="mono block text-[10px] text-[var(--muted)]">{{ batch.window_start }} a {{ batch.window_end }}</small>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3"><StatusPill :tone="batch.status_tone" :label="batch.status_label" /></td>
                            <td class="mono px-3.5 py-3 text-right text-[11px]">{{ batch.items_count }}</td>
                            <td class="mono px-3.5 py-3 text-right text-[12px] font-semibold text-[var(--text)]">{{ formatBRL(batch.total_amount) }}</td>
                            <td class="px-3.5 py-3 text-[11px] text-[var(--muted)]">{{ batch.generated_at || '—' }}</td>
                            <td class="px-3.5 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button
                                        v-if="batch.can_confirm"
                                        type="button"
                                        class="va-btn va-btn-good va-btn-sm"
                                        @click="confirmTarget = batch"
                                    >
                                        Confirmar pagamento
                                    </button>
                                    <Link :href="`/app/financeiro/pagamentos/${batch.id}`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.batches.data.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum lote de pagamento encontrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.batches" item-label="lotes de pagamento" />
        </div>

        <ConfirmModal
            :open="confirmTarget !== null"
            eyebrow="Confirmação financeira"
            :title="`Confirmar pagamento do Lote #${confirmTarget?.id ?? ''}?`"
            subtitle="Todos os registros vinculados a este lote serão marcados como Pagos."
            confirm-label="Confirmar pagamento"
            confirm-variant="good"
            :loading="busy"
            @close="confirmTarget = null"
            @confirm="submitConfirm"
        />
    </AppShell>
</template>
