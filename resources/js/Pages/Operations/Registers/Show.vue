<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    ExternalLink,
    FileText,
    Pencil,
    RefreshCw,
    Trash2,
} from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL } from '@/lib/format';
import type { PillTone } from '@/types/fiscal';

interface RegisterDetail {
    id: number;
    company: string;
    company_label: string;
    vehicle_model: string;
    vehicle_plate: string;
    vehicle_id: string | number | null;
    origin_city: string;
    destination_city: string;
    deadline_withdraw: string | null;
    deadline_delivery: string | null;
    collected_date: string | null;
    delivery_confirmed_at: string | null;
    payment_deferred_at: string | null;
    driver: string | null;
    driver_plate: string | null;
    status: string;
    status_label: string;
    status_tone: PillTone;
    tow_yard: string | null;
    condition: string | null;
    payment_code: string | null;
    insurance: string | null;
    fipe_value: number | null;
    value: number | null;
    notes: string | null;
    pdf_url: string | null;
    consignor_letter_url: string | null;
    latest_cte: { id: number; cte_number: string; series: string | null; issued_at: string | null } | null;
    cte_documents: Array<{
        id: number;
        cte_number: string | null;
        series: string | null;
        status_label: string;
        batch_id: number | null;
        authorized_at: string | null;
    }>;
    integration_alert: { id: number; status: string; summary: string } | null;
    created_at: string | null;
}

const props = defineProps<{
    register: RegisterDetail;
    status_options: Array<{ value: string; label: string }>;
}>();

const showStatusModal = ref(false);
const showDeleteModal = ref(false);
const showAckModal = ref(false);
const busy = ref(false);

const statusForm = ref({
    status: props.register.status,
    collected_date: new Date().toISOString().slice(0, 10),
    driver: props.register.driver || '',
    driver_plate: props.register.driver_plate || '',
});

function submitStatus(): void {
    busy.value = true;
    router.post(`/app/operacional/registros/${props.register.id}/situacao`, statusForm.value, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            showStatusModal.value = false;
        },
    });
}

function submitAck(): void {
    busy.value = true;
    router.post(`/app/operacional/registros/${props.register.id}/ciencia-integracao`, {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            showAckModal.value = false;
        },
    });
}

function submitDelete(): void {
    busy.value = true;
    router.delete(`/app/operacional/registros/${props.register.id}`, {
        onFinish: () => {
            busy.value = false;
            showDeleteModal.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Registro ${props.register.vehicle_plate}`" />

    <AppShell
        active-module="registers"
        :breadcrumbs="[
            { label: 'Operacional' },
            { label: 'Registros', href: '/app/operacional/registros' },
            { label: props.register.vehicle_plate },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                    <StatusPill :tone="props.register.status_tone" :label="props.register.status_label" />
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold uppercase">
                        {{ props.register.company_label }}
                    </span>
                    <span v-if="props.register.condition" class="rounded-[4px] bg-[var(--soft)] px-2 py-0.5 text-[9px] font-bold text-[var(--accent)] uppercase">
                        {{ props.register.condition }}
                    </span>
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    <span class="mono">{{ props.register.vehicle_plate }}</span>
                    <span class="font-normal text-[var(--muted)]"> · {{ props.register.vehicle_model }}</span>
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.register.origin_city }} → {{ props.register.destination_city }}
                    <template v-if="props.register.insurance"> · {{ props.register.insurance }}</template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="va-btn va-btn-primary" @click="showStatusModal = true">
                    <RefreshCw class="h-3.5 w-3.5" />
                    <span>Atualizar situação</span>
                </button>
                <a
                    v-if="props.register.pdf_url"
                    :href="props.register.pdf_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="va-btn no-underline"
                >
                    <FileText class="h-3.5 w-3.5" />
                    <span>Carta de Remoção</span>
                    <ExternalLink class="h-3 w-3 opacity-60" />
                </a>
                <a
                    v-if="props.register.consignor_letter_url"
                    :href="props.register.consignor_letter_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="va-btn no-underline"
                >
                    <FileText class="h-3.5 w-3.5" />
                    <span>Carta do Comitente</span>
                    <ExternalLink class="h-3 w-3 opacity-60" />
                </a>
                <Link :href="`/app/operacional/registros/${props.register.id}/editar`" class="va-btn no-underline">
                    <Pencil class="h-3.5 w-3.5" />
                    <span>Editar</span>
                </Link>
                <button type="button" class="va-btn va-btn-danger" @click="showDeleteModal = true">
                    <Trash2 class="h-3.5 w-3.5" />
                    <span>Excluir</span>
                </button>
                <Link href="/app/operacional/registros" class="va-btn no-underline">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Voltar</span>
                </Link>
            </div>
        </div>

        <div v-if="props.register.integration_alert" class="va-note va-note-warn mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-start gap-2">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                <div>
                    <strong class="block">Pendência de integração de e-mail</strong>
                    {{ props.register.integration_alert.summary }}
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button
                    v-if="props.register.integration_alert.status === 'alert'"
                    type="button"
                    class="va-btn va-btn-warn va-btn-sm"
                    @click="showAckModal = true"
                >
                    Tomar ciência
                </button>
                <Link
                    :href="`/app/financeiro/integracoes/${props.register.integration_alert.id}`"
                    class="va-btn va-btn-sm no-underline"
                >
                    Abrir revisão
                </Link>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3.5 lg:grid-cols-3">
            <div class="va-card p-5 lg:col-span-2">
                <div class="va-eyebrow mb-3">Detalhes da remoção</div>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                    <div><span class="block text-[10px] text-[var(--muted)]">Código do veículo</span><b class="mono text-[12px]">{{ props.register.vehicle_id || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Limite recolha</span><b class="mono text-[12px]">{{ props.register.deadline_withdraw || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Limite entrega</span><b class="mono text-[12px]">{{ props.register.deadline_delivery || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Data recolha efetiva</span><b class="mono text-[12px]">{{ props.register.collected_date || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Entrega confirmada</span><b class="mono text-[12px]">{{ props.register.delivery_confirmed_at || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Local / Pátio</span><b class="text-[12px]">{{ props.register.tow_yard || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Motorista</span><b class="text-[12px]">{{ props.register.driver || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Placa guincho</span><b class="mono text-[12px]">{{ props.register.driver_plate || '—' }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Criado em</span><b class="text-[12px]">{{ props.register.created_at || '—' }}</b></div>
                </div>

                <div class="mt-4 border-t border-[var(--line)] pt-4">
                    <div class="va-eyebrow mb-2">Observações</div>
                    <p class="m-0 whitespace-pre-line text-[12px] text-[var(--text)]">
                        {{ props.register.notes || 'Nenhuma observação registrada.' }}
                    </p>
                </div>
            </div>

            <div class="flex flex-col gap-3.5">
                <div class="va-card p-5">
                    <div class="va-eyebrow mb-3">Financeiro</div>
                    <div class="grid grid-cols-1 gap-3">
                        <div>
                            <span class="block text-[10px] text-[var(--muted)]">Valor do frete</span>
                            <b class="mono text-[18px] text-[var(--accent)]">{{ props.register.value !== null ? formatBRL(props.register.value) : '—' }}</b>
                        </div>
                        <div>
                            <span class="block text-[10px] text-[var(--muted)]">Valor FIPE</span>
                            <b class="mono text-[13px]">{{ props.register.fipe_value !== null ? formatBRL(props.register.fipe_value) : '—' }}</b>
                        </div>
                        <div>
                            <span class="block text-[10px] text-[var(--muted)]">Seguradora</span>
                            <b class="text-[12px]">{{ props.register.insurance || '—' }}</b>
                        </div>
                        <div>
                            <span class="block text-[10px] text-[var(--muted)]">Código de pagamento</span>
                            <b class="mono text-[12px]">{{ props.register.payment_code || '—' }}</b>
                        </div>
                        <div v-if="props.register.payment_deferred_at">
                            <span class="block text-[10px] text-[var(--muted)]">Pagamento adiado em</span>
                            <b class="mono text-[12px]">{{ props.register.payment_deferred_at }}</b>
                        </div>
                    </div>
                </div>

                <div class="va-card p-5">
                    <div class="va-eyebrow mb-3">CT-es vinculados ({{ props.register.cte_documents.length }})</div>
                    <div v-if="props.register.cte_documents.length > 0" class="flex flex-col gap-2.5">
                        <div
                            v-for="doc in props.register.cte_documents"
                            :key="doc.id"
                            class="flex items-center justify-between gap-2 border-b border-[var(--line)] pb-2 last:border-b-0 last:pb-0"
                        >
                            <div>
                                <Link :href="`/app/emissoes/cte/${doc.id}`" class="mono text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">
                                    CT-e {{ doc.cte_number || `#${doc.id}` }}
                                </Link>
                                <div class="text-[10px] text-[var(--muted)]">
                                    {{ doc.authorized_at || 'Aguardando autorização' }}
                                    <template v-if="doc.batch_id">
                                        ·
                                        <Link :href="`/app/emissoes/lotes-cte/${doc.batch_id}`" class="text-[var(--accent)] no-underline hover:underline">
                                            Lote #{{ doc.batch_id }}
                                        </Link>
                                    </template>
                                </div>
                            </div>
                            <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[10px] font-semibold">
                                {{ doc.status_label }}
                            </span>
                        </div>
                    </div>
                    <small v-else class="text-[11px] text-[var(--muted)]">Nenhum CT-e emitido para este registro ainda.</small>
                </div>
            </div>
        </div>

        <ConfirmModal
            :open="showStatusModal"
            eyebrow="Atualização operacional"
            :title="`Atualizar situação · ${props.register.vehicle_plate}`"
            confirm-label="Salvar situação"
            :loading="busy"
            @close="showStatusModal = false"
            @confirm="submitStatus"
        >
            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Nova situação <span class="text-[var(--accent)]">*</span></label>
                    <select v-model="statusForm.status" class="va-input">
                        <option v-for="opt in props.status_options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </select>
                </div>

                <template v-if="statusForm.status === 'collected'">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Data da coleta <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="statusForm.collected_date" type="date" required class="va-input" />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Motorista</label>
                            <input v-model="statusForm.driver" type="text" maxlength="30" class="va-input" />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Placa guincho</label>
                            <input v-model="statusForm.driver_plate" type="text" maxlength="7" class="va-input mono uppercase" />
                        </div>
                    </div>
                </template>
            </div>
        </ConfirmModal>

        <ConfirmModal
            :open="showAckModal"
            eyebrow="Revisão de integração"
            title="Tomar ciência das alterações"
            subtitle="Confirma ter ciência das alterações sinalizadas nesta importação? O aviso deixará de ser exibido."
            confirm-label="Confirmar ciência"
            confirm-variant="warn"
            :loading="busy"
            @close="showAckModal = false"
            @confirm="submitAck"
        />

        <ConfirmModal
            :open="showDeleteModal"
            eyebrow="Exclusão de registro"
            :title="`Excluir registro ${props.register.vehicle_plate}?`"
            subtitle="Os PDFs associados no S3 também serão removidos. Esta ação não pode ser desfeita."
            confirm-label="Confirmar exclusão"
            confirm-variant="danger"
            :loading="busy"
            @close="showDeleteModal = false"
            @confirm="submitDelete"
        />
    </AppShell>
</template>
