<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Check, Eye, MinusCircle } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL } from '@/lib/format';
import type { PillTone } from '@/types/fiscal';

interface BatchItem {
    id: number;
    register_id: number | null;
    vehicle_plate: string;
    amount: number;
    cte_number: string | null;
    delivery_confirmed_at: string | null;
    can_remove: boolean;
}

interface BatchDetail {
    id: number;
    window_start: string | null;
    window_end: string | null;
    status: string;
    status_label: string;
    status_tone: PillTone;
    total_amount: number;
    generated_at: string | null;
    confirmed_at: string | null;
    confirmed_by: string | null;
    outlook_sync_error: string | null;
    can_confirm: boolean;
    items: BatchItem[];
}

const props = defineProps<{
    batch: BatchDetail;
}>();

const showConfirmModal = ref(false);
const removeTarget = ref<BatchItem | null>(null);
const busy = ref(false);

function submitConfirm(): void {
    busy.value = true;
    router.post(`/app/financeiro/pagamentos/${props.batch.id}/confirmar`, {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            showConfirmModal.value = false;
        },
    });
}

function submitRemove(): void {
    if (!removeTarget.value) {
        return;
    }
    busy.value = true;
    router.delete(`/app/financeiro/pagamentos/${props.batch.id}/itens/${removeTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            removeTarget.value = null;
        },
    });
}
</script>

<template>
    <Head :title="`Lote de Pagamento #${props.batch.id}`" />

    <AppShell
        active-module="payment-batches"
        :breadcrumbs="[
            { label: 'Financeiro' },
            { label: 'Lotes de Pagamento', href: '/app/financeiro/pagamentos' },
            { label: `Lote #${props.batch.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex items-center gap-2">
                    <StatusPill :tone="props.batch.status_tone" :label="props.batch.status_label" />
                    <span class="mono text-[11px] text-[var(--muted)]">{{ props.batch.window_start }} a {{ props.batch.window_end }}</span>
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Lote de Pagamento #{{ props.batch.id }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Gerado em {{ props.batch.generated_at || '—' }}
                    <template v-if="props.batch.confirmed_at">
                        · Confirmado em {{ props.batch.confirmed_at }} por {{ props.batch.confirmed_by || '—' }}
                    </template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button v-if="props.batch.can_confirm" type="button" class="va-btn va-btn-good" @click="showConfirmModal = true">
                    <Check class="h-3.5 w-3.5" />
                    <span>Confirmar pagamento</span>
                </button>
                <Link href="/app/financeiro/pagamentos" class="va-btn no-underline">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Voltar</span>
                </Link>
            </div>
        </div>

        <div v-if="props.batch.outlook_sync_error" class="va-note va-note-warn mb-4">
            <strong class="block">Aviso do Outlook</strong>
            {{ props.batch.outlook_sync_error }}
        </div>

        <div class="va-card mb-4 grid grid-cols-2 gap-4 p-5 sm:grid-cols-4">
            <div><span class="block text-[10px] text-[var(--muted)]">Período</span><b class="mono text-[12px]">{{ props.batch.window_start }} – {{ props.batch.window_end }}</b></div>
            <div><span class="block text-[10px] text-[var(--muted)]">Quantidade de itens</span><b class="mono text-[14px]">{{ props.batch.items.length }}</b></div>
            <div><span class="block text-[10px] text-[var(--muted)]">Valor total</span><b class="mono text-[16px] text-[var(--accent)]">{{ formatBRL(props.batch.total_amount) }}</b></div>
            <div><span class="block text-[10px] text-[var(--muted)]">Situação</span><b class="text-[12px]">{{ props.batch.status_label }}</b></div>
        </div>

        <div class="va-card overflow-hidden">
            <div class="border-b border-[var(--line)] px-4.5 py-3">
                <h2 class="m-0 text-[14px] font-semibold">Itens do lote ({{ props.batch.items.length }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Placa</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CT-e</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Entrega confirmada</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Valor</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in props.batch.items" :key="item.id" class="border-b border-[var(--line)] last:border-b-0">
                            <td class="mono px-3.5 py-3 font-bold">{{ item.vehicle_plate }}</td>
                            <td class="mono px-3.5 py-3 text-[11px]">{{ item.cte_number || 'CT-e ausente' }}</td>
                            <td class="mono px-3.5 py-3 text-[11px] text-[var(--muted)]">{{ item.delivery_confirmed_at || '—' }}</td>
                            <td class="mono px-3.5 py-3 text-right font-semibold">{{ formatBRL(item.amount) }}</td>
                            <td class="px-3.5 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <Link
                                        v-if="item.register_id"
                                        :href="`/app/operacional/registros/${item.register_id}`"
                                        class="va-btn va-btn-sm no-underline"
                                    >
                                        <Eye class="h-3 w-3" />
                                        <span>Ver registro</span>
                                    </Link>
                                    <button
                                        v-if="item.can_remove"
                                        type="button"
                                        class="va-btn va-btn-warn va-btn-sm"
                                        @click="removeTarget = item"
                                    >
                                        <MinusCircle class="h-3 w-3" />
                                        <span>Retirar</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.batch.items.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-[12px] text-[var(--muted)]">Nenhum item neste lote.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <ConfirmModal
            :open="showConfirmModal"
            eyebrow="Confirmação financeira"
            :title="`Confirmar pagamento do Lote #${props.batch.id}?`"
            subtitle="Todos os registros vinculados a este lote serão marcados como Pagos."
            confirm-label="Confirmar pagamento"
            confirm-variant="good"
            :loading="busy"
            @close="showConfirmModal = false"
            @confirm="submitConfirm"
        />

        <ConfirmModal
            :open="removeTarget !== null"
            eyebrow="Retirar item do lote"
            :title="`Retirar ${removeTarget?.vehicle_plate ?? ''} do lote?`"
            subtitle="O registro continuará entregue e será incluído na próxima geração de pagamentos."
            confirm-label="Retirar do lote"
            confirm-variant="warn"
            :loading="busy"
            @close="removeTarget = null"
            @confirm="submitRemove"
        />
    </AppShell>
</template>
