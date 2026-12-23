<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Check, ExternalLink, FileText, RefreshCw, Trash2, X } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import SearchSelect, { type SearchSelectOption } from '@/Components/SearchSelect.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { PillTone } from '@/types/fiscal';

interface InboxDetail {
    id: number;
    status: string;
    status_label: string;
    status_tone: PillTone;
    message_type: string;
    message_type_label: string;
    source: string | null;
    external_id: string | null;
    sender: string | null;
    subject: string | null;
    received_at: string | null;
    extracted_vehicle_id: string | null;
    extracted_vehicle_plate: string | null;
    register_id: number | null;
    register_plate: string | null;
    register_status: string | null;
    register_status_label: string | null;
    failure_reason_label: string | null;
    previous_register_status_label: string | null;
    delivery_alert: string | null;
    delivery_alert_label: string | null;
    removal_alerts_label: string | null;
    cte_error: { cte_number: string | null; error_message: string | null; can_review_analysis: boolean } | null;
    proposed_changes: Array<{ field: string; current: string | null; proposed: string | null }>;
    candidate_pdf_url: string | null;
    authorized_cte_number_at_delivery: string | null;
    resolver_name: string | null;
    resolved_at: string | null;
    acknowledger_name: string | null;
    acknowledged_at: string | null;
    matching_registers: Array<{ value: number; label: string; sublabel?: string }>;
    removal_prefill: Record<string, string | number | null> | null;
    can: {
        conciliate_checklist: boolean;
        dismiss_checklist: boolean;
        review_cte_error: boolean;
        complete_removal: boolean;
        accept_removal: boolean;
        retry_removal: boolean;
        reject_removal: boolean;
        acknowledge_removal: boolean;
    };
}

const props = defineProps<{
    item: InboxDetail;
}>();

const busy = ref(false);
const showChecklistModal = ref(false);
const showDismissChecklistModal = ref(false);
const showCteErrorModal = ref(false);
const showCompleteModal = ref(false);
const showAcceptModal = ref(false);
const showRetryModal = ref(false);
const showRejectModal = ref(false);
const showAckModal = ref(false);

const checklistDecision = ref(props.item.register_status === 'analysis' ? 'keep' : 'deliver');
const checklistRegisterId = ref<number | string | null>(props.item.register_id ?? props.item.matching_registers[0]?.value ?? null);

function mapRemoteRegisters(data: unknown): SearchSelectOption[] {
    const payload = data as { items?: Array<{ value: number; label: string; sublabel?: string }> };
    return (payload?.items ?? []).map((opt) => ({
        value: opt.value,
        label: opt.label,
        sublabel: opt.sublabel,
    }));
}
const cteDecision = ref(props.item.cte_error?.can_review_analysis ? 'acknowledge' : 'manual_review');
const rejectReason = ref('');

const pre = props.item.removal_prefill ?? {};
const completeForm = ref({
    vehicle_id: String(pre.vehicle_id ?? ''),
    vehicle_plate: String(pre.vehicle_plate ?? ''),
    vehicle_model: String(pre.vehicle_model ?? ''),
    value: String(pre.value ?? ''),
    origin_city: String(pre.origin_city ?? ''),
    destination_city: String(pre.destination_city ?? ''),
    deadline_withdraw: String(pre.deadline_withdraw ?? ''),
    deadline_delivery: String(pre.deadline_delivery ?? ''),
    insurance: String(pre.insurance ?? ''),
    fipe_value: String(pre.fipe_value ?? ''),
    payment_code: String(pre.payment_code ?? ''),
    notes: String(pre.notes ?? ''),
});

function runPost(url: string, data: Record<string, unknown>, onClose: () => void): void {
    busy.value = true;
    router.post(url, data as Record<string, string | number>, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            onClose();
        },
    });
}
</script>

<template>
    <Head :title="`Integração #${props.item.id}`" />

    <AppShell
        active-module="integration-inbox"
        :breadcrumbs="[
            { label: 'Financeiro' },
            { label: 'Integrações por E-mail', href: '/app/financeiro/integracoes' },
            { label: `#${props.item.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                    <StatusPill :tone="props.item.status_tone" :label="props.item.status_label" />
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold uppercase">{{ props.item.message_type_label }}</span>
                </div>
                <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.8px]">
                    {{ props.item.extracted_vehicle_plate || props.item.extracted_vehicle_id || `Integração #${props.item.id}` }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.item.subject || 'Sem assunto' }} · Recebido em {{ props.item.received_at || '—' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button v-if="props.item.can.conciliate_checklist" type="button" class="va-btn va-btn-good" @click="showChecklistModal = true">
                    <Check class="h-3.5 w-3.5" />
                    <span>Conciliar</span>
                </button>
                <button v-if="props.item.can.dismiss_checklist" type="button" class="va-btn va-btn-danger" @click="showDismissChecklistModal = true">
                    <Trash2 class="h-3.5 w-3.5" />
                    <span>Descartar pendência</span>
                </button>
                <button v-if="props.item.can.review_cte_error" type="button" class="va-btn va-btn-warn" @click="showCteErrorModal = true">
                    Revisar erro no CT-e
                </button>
                <button v-if="props.item.can.complete_removal" type="button" class="va-btn va-btn-primary" @click="showCompleteModal = true">
                    Importar / Completar dados
                </button>
                <button v-if="props.item.can.accept_removal" type="button" class="va-btn va-btn-good" @click="showAcceptModal = true">
                    Aceitar importação
                </button>
                <button v-if="props.item.can.retry_removal" type="button" class="va-btn va-btn-warn" @click="showRetryModal = true">
                    <RefreshCw class="h-3.5 w-3.5" />
                    <span>Tentar novamente</span>
                </button>
                <button v-if="props.item.can.acknowledge_removal" type="button" class="va-btn va-btn-good" @click="showAckModal = true">
                    Reconhecer
                </button>
                <button v-if="props.item.can.reject_removal" type="button" class="va-btn va-btn-danger" @click="showRejectModal = true">
                    <X class="h-3.5 w-3.5" />
                    <span>Rejeitar</span>
                </button>
                <Link href="/app/financeiro/integracoes" class="va-btn no-underline">
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Voltar</span>
                </Link>
            </div>
        </div>

        <div v-if="props.item.delivery_alert_label || props.item.removal_alerts_label || props.item.failure_reason_label" class="va-note va-note-warn mb-4">
            <strong class="block">Ocorrência / Alerta</strong>
            {{ props.item.delivery_alert_label || props.item.removal_alerts_label || props.item.failure_reason_label }}
        </div>

        <div class="va-card mb-4 p-5">
            <div class="va-eyebrow mb-3">Metadados do e-mail e extração</div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div><span class="block text-[10px] text-[var(--muted)]">Remetente</span><b class="text-[12px]">{{ props.item.sender || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Origem</span><b class="text-[12px]">{{ props.item.source || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">ID veículo extraído</span><b class="mono text-[12px]">{{ props.item.extracted_vehicle_id || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Placa extraída</span><b class="mono text-[12px]">{{ props.item.extracted_vehicle_plate || '—' }}</b></div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Registro associado</span>
                    <Link v-if="props.item.register_id" :href="`/app/operacional/registros/${props.item.register_id}`" class="mono text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">
                        #{{ props.item.register_id }} · {{ props.item.register_plate }} ({{ props.item.register_status_label }})
                    </Link>
                    <b v-else class="text-[12px]">Não associado</b>
                </div>
                <div><span class="block text-[10px] text-[var(--muted)]">CT-e autorizado na baixa</span><b class="mono text-[12px]">{{ props.item.authorized_cte_number_at_delivery || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Conciliado por</span><b class="text-[12px]">{{ props.item.resolver_name ? `${props.item.resolver_name} (${props.item.resolved_at})` : '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Reconhecido por</span><b class="text-[12px]">{{ props.item.acknowledger_name ? `${props.item.acknowledger_name} (${props.item.acknowledged_at})` : '—' }}</b></div>
            </div>

            <div v-if="props.item.cte_error" class="mt-4 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-3 text-[12px]">
                <div class="va-eyebrow mb-1">Detalhes do erro no CT-e</div>
                <div><b>CT-e:</b> <span class="mono">{{ props.item.cte_error.cte_number || 'Não identificado' }}</span></div>
                <div class="mt-1"><b>Mensagem:</b> {{ props.item.cte_error.error_message || 'Não identificada' }}</div>
            </div>

            <div v-if="props.item.candidate_pdf_url" class="mt-4">
                <a :href="props.item.candidate_pdf_url" target="_blank" rel="noopener noreferrer" class="va-btn va-btn-sm no-underline">
                    <FileText class="h-3.5 w-3.5" />
                    <span>Abrir PDF candidato</span>
                    <ExternalLink class="h-3 w-3 opacity-60" />
                </a>
            </div>
        </div>

        <div v-if="props.item.proposed_changes.length > 0" class="va-card overflow-hidden">
            <div class="border-b border-[var(--line)] px-4.5 py-3">
                <h2 class="m-0 text-[14px] font-semibold">Alterações propostas</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Campo</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Valor atual</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Valor proposto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(change, idx) in props.item.proposed_changes" :key="idx" class="border-b border-[var(--line)] last:border-b-0">
                            <td class="px-3.5 py-2.5 font-semibold">{{ change.field }}</td>
                            <td class="px-3.5 py-2.5 text-[var(--muted)]">{{ change.current || 'Não informado' }}</td>
                            <td class="px-3.5 py-2.5 font-semibold text-[var(--accent)]">{{ change.proposed || 'Não informado' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Conciliate Checklist Modal -->
        <ConfirmModal
            :open="showChecklistModal"
            eyebrow="Checklist digital"
            title="Conciliar baixa de entrega"
            confirm-label="Confirmar"
            confirm-variant="good"
            :loading="busy"
            @close="showChecklistModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/conciliar-checklist`, { decision: checklistDecision, register_id: checklistRegisterId }, () => (showChecklistModal = false))"
        >
            <div v-if="props.item.status === 'pending' && props.item.delivery_alert && props.item.register_id" class="flex flex-col gap-2 text-[12px]">
                <label class="flex cursor-pointer items-center gap-2 rounded-[8px] border border-[var(--line)] p-2.5">
                    <input v-model="checklistDecision" type="radio" value="deliver" class="accent-[var(--accent)]" />
                    <span>Prosseguir com a baixa (status Entregue)</span>
                </label>
                <label class="flex cursor-pointer items-center gap-2 rounded-[8px] border border-[var(--line)] p-2.5">
                    <input v-model="checklistDecision" type="radio" value="keep" class="accent-[var(--accent)]" />
                    <span>Manter status atual (baixa manual pelo escritório)</span>
                </label>
            </div>
            <div v-else-if="props.item.status === 'pending' && !props.item.delivery_alert" class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold">Registro compatível <span class="text-[var(--accent)]">*</span></label>
                <SearchSelect
                    v-model="checklistRegisterId"
                    :options="props.item.matching_registers"
                    :remote-url="`/app/financeiro/integracoes/${props.item.id}/registros`"
                    :remote-mapper="mapRemoteRegisters"
                    placeholder="Selecione ou pesquise por placa, código ou modelo..."
                    search-placeholder="Digite a placa, código do veículo ou modelo..."
                    empty-text="Nenhum registro Copart encontrado."
                />
                <small v-if="!props.item.extracted_vehicle_id && !props.item.extracted_vehicle_plate" class="text-[10px] text-[var(--muted)]">
                    O e-mail não trouxe placa/ID no corpo — pesquise e selecione manualmente o registro Copart correspondente.
                </small>
            </div>
            <p v-else class="m-0 text-[12px] text-[var(--muted)]">
                Confirme para registrar sua ciência desta baixa.
            </p>
        </ConfirmModal>

        <!-- Dismiss Checklist Modal -->
        <ConfirmModal
            :open="showDismissChecklistModal"
            eyebrow="Checklist digital"
            :title="`Descartar pendência #${props.item.id}?`"
            subtitle="A pendência será encerrada sem alterar nenhum registro (útil para e-mails duplicados ou de veículos já pagos/removidos). O e-mail não voltará a ser importado."
            confirm-label="Descartar pendência"
            confirm-variant="danger"
            :loading="busy"
            @close="showDismissChecklistModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/descartar-checklist`, {}, () => (showDismissChecklistModal = false))"
        />

        <!-- Review CT-e Error Modal -->
        <ConfirmModal
            :open="showCteErrorModal"
            eyebrow="Aviso de erro · CT-e"
            title="Revisar erro no CT-e"
            confirm-label="Registrar revisão"
            confirm-variant="warn"
            :loading="busy"
            @close="showCteErrorModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/revisar-cte`, { decision: cteDecision }, () => (showCteErrorModal = false))"
        >
            <div class="flex flex-col gap-2 text-[12px]">
                <template v-if="props.item.cte_error?.can_review_analysis">
                    <label class="flex cursor-pointer items-center gap-2 rounded-[8px] border border-[var(--line)] p-2.5">
                        <input v-model="cteDecision" type="radio" value="acknowledge" class="accent-[var(--accent)]" />
                        <span>Confirmar erro e manter em Análise</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-[8px] border border-[var(--line)] p-2.5">
                        <input v-model="cteDecision" type="radio" value="false_positive" class="accent-[var(--accent)]" />
                        <span>Descartar aviso como falso positivo</span>
                    </label>
                </template>
                <label v-else class="flex cursor-pointer items-center gap-2 rounded-[8px] border border-[var(--line)] p-2.5">
                    <input v-model="cteDecision" type="radio" value="manual_review" class="accent-[var(--accent)]" />
                    <span>Conferido manualmente — encerrar pendência</span>
                </label>
            </div>
        </ConfirmModal>

        <!-- Complete Removal Request Modal -->
        <ConfirmModal
            :open="showCompleteModal"
            eyebrow="Importação de remoção"
            title="Importar / Completar dados do registro"
            confirm-label="Importar registro"
            max-width="lg"
            :loading="busy"
            @close="showCompleteModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/importar-remocao`, completeForm, () => (showCompleteModal = false))"
        >
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">ID do veículo *</label><input v-model="completeForm.vehicle_id" type="text" class="va-input mono" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Placa *</label><input v-model="completeForm.vehicle_plate" type="text" maxlength="7" class="va-input mono uppercase" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Veículo *</label><input v-model="completeForm.vehicle_model" type="text" maxlength="30" class="va-input" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Frete (R$) *</label><input v-model="completeForm.value" type="number" step="0.01" class="va-input mono" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Cidade de origem *</label><input v-model="completeForm.origin_city" type="text" class="va-input" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Cidade de destino *</label><input v-model="completeForm.destination_city" type="text" class="va-input" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Limite retirada *</label><input v-model="completeForm.deadline_withdraw" type="date" class="va-input" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Limite entrega *</label><input v-model="completeForm.deadline_delivery" type="date" class="va-input" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">Seguradora</label><input v-model="completeForm.insurance" type="text" class="va-input" /></div>
                <div class="flex flex-col gap-1"><label class="text-[11px] font-semibold">FIPE (R$)</label><input v-model="completeForm.fipe_value" type="number" step="0.01" class="va-input mono" /></div>
                <div class="flex flex-col gap-1 sm:col-span-2"><label class="text-[11px] font-semibold">Observações</label><textarea v-model="completeForm.notes" rows="2" class="va-input" /></div>
            </div>
        </ConfirmModal>

        <ConfirmModal
            :open="showAcceptModal"
            eyebrow="Importação de remoção"
            title="Aceitar e aplicar alterações propostas?"
            confirm-label="Aceitar importação"
            confirm-variant="good"
            :loading="busy"
            @close="showAcceptModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/aceitar-remocao`, {}, () => (showAcceptModal = false))"
        />

        <ConfirmModal
            :open="showRetryModal"
            eyebrow="Reprocessamento"
            title="Reenfileirar importação?"
            confirm-label="Tentar novamente"
            confirm-variant="warn"
            :loading="busy"
            @close="showRetryModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/tentar-novamente`, {}, () => (showRetryModal = false))"
        />

        <ConfirmModal
            :open="showAckModal"
            eyebrow="Reconhecimento"
            title="Reconhecer alerta / pendência?"
            confirm-label="Confirmar ciência"
            confirm-variant="good"
            :loading="busy"
            @close="showAckModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/reconhecer`, {}, () => (showAckModal = false))"
        />

        <ConfirmModal
            :open="showRejectModal"
            eyebrow="Rejeição de importação"
            title="Rejeitar importação de remoção"
            confirm-label="Rejeitar"
            confirm-variant="danger"
            :loading="busy"
            @close="showRejectModal = false"
            @confirm="runPost(`/app/financeiro/integracoes/${props.item.id}/rejeitar-remocao`, { reason: rejectReason }, () => { showRejectModal = false; rejectReason = ''; })"
        >
            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold">Justificativa *</label>
                <textarea v-model="rejectReason" rows="3" maxlength="1000" class="va-input" placeholder="Informe o motivo da rejeição..." />
            </div>
        </ConfirmModal>
    </AppShell>
</template>
