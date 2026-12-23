<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { ArrowLeft, Check, Eye, MinusCircle, Plus } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL } from '@/lib/format';
import { useDebouncedSearch } from '@/lib/useDebouncedSearch';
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

interface EligibleRegister {
    id: number;
    vehicle_plate: string;
    vehicle_id: string | null;
    cte_number: string | null;
    amount: number;
    delivery_confirmed_at: string | null;
    label: string;
    sublabel: string;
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
    can_add_items: boolean;
    items: BatchItem[];
}

const props = defineProps<{
    batch: BatchDetail;
}>();

const showConfirmModal = ref(false);
const showAddItemsModal = ref(false);
const addItemsSearch = ref('');
const eligibleRegisters = ref<EligibleRegister[]>([]);
const selectedRegisterIds = ref<number[]>([]);
const loadingEligible = ref(false);
const removeTarget = ref<BatchItem | null>(null);
const busy = ref(false);

async function openAddItemsModal(): Promise<void> {
    showAddItemsModal.value = true;
    selectedRegisterIds.value = [];
    addItemsSearch.value = '';
    await fetchEligibleRegisters();
}

async function fetchEligibleRegisters(): Promise<void> {
    cancelEligibleSearch();
    loadingEligible.value = true;
    try {
        const { data } = await axios.get(`/app/financeiro/pagamentos/${props.batch.id}/registros-elegiveis`, {
            params: { q: addItemsSearch.value },
        });
        eligibleRegisters.value = data.items ?? [];
    } catch {
        eligibleRegisters.value = [];
    } finally {
        loadingEligible.value = false;
    }
}

const { cancel: cancelEligibleSearch } = useDebouncedSearch(addItemsSearch, () => {
    if (showAddItemsModal.value) {
        void fetchEligibleRegisters();
    }
});

function toggleEligibleRegister(id: number): void {
    const idx = selectedRegisterIds.value.indexOf(id);
    if (idx >= 0) {
        selectedRegisterIds.value.splice(idx, 1);
    } else {
        selectedRegisterIds.value.push(id);
    }
}

function submitAddItems(): void {
    if (selectedRegisterIds.value.length === 0) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/financeiro/pagamentos/${props.batch.id}/itens`,
        { register_ids: selectedRegisterIds.value },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                showAddItemsModal.value = false;
            },
        },
    );
}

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
                <button v-if="props.batch.can_add_items" type="button" class="va-btn" @click="openAddItemsModal">
                    <Plus class="h-3.5 w-3.5" />
                    <span>Adicionar placas</span>
                </button>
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

        <ConfirmModal
            :open="showAddItemsModal"
            eyebrow="Inclusão manual"
            :title="`Adicionar placas ao Lote #${props.batch.id}`"
            subtitle="Apenas registros da Copart já entregues, com CT-e autorizado emitido e fora de outros lotes podem ser selecionados."
            :confirm-label="`Adicionar (${selectedRegisterIds.length})`"
            confirm-variant="primary"
            :loading="busy"
            max-width="md"
            @close="showAddItemsModal = false"
            @confirm="submitAddItems"
        >
            <div class="flex flex-col gap-2.5">
                <div class="flex gap-1.5">
                    <input
                        v-model="addItemsSearch"
                        type="text"
                        placeholder="Buscar por placa, número do CT-e, ID ou código do veículo..."
                        class="va-input text-[11px]"
                        @keyup.enter="fetchEligibleRegisters"
                    />
                    <button type="button" class="va-btn va-btn-sm shrink-0" :disabled="loadingEligible" @click="fetchEligibleRegisters">
                        Buscar
                    </button>
                </div>
                <div class="max-h-[260px] overflow-y-auto rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-1.5">
                    <label
                        v-for="reg in eligibleRegisters"
                        :key="reg.id"
                        class="flex cursor-pointer items-start justify-between gap-3 rounded-[6px] px-2 py-1.5 text-[11px] hover:bg-[var(--surface)]"
                    >
                        <div class="flex min-w-0 items-start gap-2">
                            <input
                                type="checkbox"
                                :checked="selectedRegisterIds.includes(reg.id)"
                                class="mt-0.5 accent-[var(--accent)]"
                                @change="toggleEligibleRegister(reg.id)"
                            />
                            <div class="min-w-0">
                                <b class="mono block text-[11px]">{{ reg.label }}</b>
                                <small class="block truncate text-[10px] text-[var(--muted)]">{{ reg.sublabel }}</small>
                            </div>
                        </div>
                        <div class="shrink-0 text-right">
                            <b class="mono block text-[11px] text-[var(--accent)]">{{ formatBRL(reg.amount) }}</b>
                            <small class="mono block text-[10px] text-[var(--muted)]">{{ reg.delivery_confirmed_at || '—' }}</small>
                        </div>
                    </label>
                    <div v-if="loadingEligible" class="py-4 text-center text-[11px] text-[var(--muted)]">
                        Buscando placas elegíveis...
                    </div>
                    <div v-else-if="eligibleRegisters.length === 0" class="py-4 text-center text-[11px] text-[var(--muted)]">
                        Nenhuma placa elegível encontrada.
                    </div>
                </div>
            </div>
        </ConfirmModal>
    </AppShell>
</template>
