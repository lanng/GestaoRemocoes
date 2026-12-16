<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRLFromCents, formatPtbrNumber } from '@/lib/format';
import type { PillTone } from '@/types/fiscal';

interface CiotDetail {
    id: number;
    ciot_number: string | null;
    full_number: string | null;
    status: string;
    status_label: string;
    tone: PillTone;
    synthetic: boolean;
    line_label: string;
    operation_label: string;
    protocol: string | null;
    id_operacao_transporte: string | null;
    carrier_notice: string | null;
    payer_name: string | null;
    payer_cnpj: string | null;
    delivery_payer_name: string | null;
    delivery_payer_cnpj: string | null;
    additional_payers: string[];
    origin: { cidade?: string; uf?: string; cep?: string; ibge?: string } | null;
    destination: { cidade?: string; uf?: string; cep?: string; ibge?: string } | null;
    distance_km: number;
    freight_value_cents: number;
    cargo_weight_kg: number | null;
    vehicles: Array<{ placa?: string; tipo?: string; eixos?: number }>;
    travel_start_at: string | null;
    travel_end_at: string | null;
    issued_at: string | null;
    closed_at: string | null;
    canceled_at: string | null;
    created_at: string | null;
    cancel_reason: string | null;
    error_code: string | null;
    error_message: string | null;
    response: Record<string, unknown> | null;
    batch_id: number | null;
    mdfes: Array<{ id: number; mdfe_number: string | null; status: string }>;
    can: {
        edit: boolean;
        emit: boolean;
        close: boolean;
        cancel: boolean;
        delete: boolean;
    };
}

const props = defineProps<{ ciot: CiotDetail }>();

const showEmitModal = ref(false);
const showCloseModal = ref(false);
const showCancelModal = ref(false);
const showDeleteModal = ref(false);
const showRawJson = ref(false);
const cancelReason = ref('');
const busy = ref(false);

function runPost(url: string, data: Record<string, string | number | boolean | null>, onClose: () => void): void {
    busy.value = true;
    router.post(url, data, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            onClose();
        },
    });
}

function runDelete(): void {
    busy.value = true;
    router.delete(`/app/emissoes/ciot/${props.ciot.id}`, {
        onFinish: () => {
            busy.value = false;
            showDeleteModal.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`CIOT ${props.ciot.ciot_number || '#' + props.ciot.id}`" />

    <AppShell
        active-module="ciot"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'CIOT', href: '/app/emissoes/ciot' },
            { label: props.ciot.ciot_number || `#${props.ciot.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                    <StatusPill :tone="props.ciot.tone" :label="props.ciot.status_label" />
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold text-[var(--neutral-text)] uppercase">
                        {{ props.ciot.line_label }}
                    </span>
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold text-[var(--neutral-text)] uppercase">
                        {{ props.ciot.operation_label }}
                    </span>
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    CIOT {{ props.ciot.ciot_number || `#${props.ciot.id}` }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.ciot.origin?.cidade || '—' }}/{{ props.ciot.origin?.uf || '—' }} →
                    {{ props.ciot.destination?.cidade || '—' }}/{{ props.ciot.destination?.uf || '—' }}
                    · Criado em {{ props.ciot.created_at || '—' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Link v-if="props.ciot.can.edit" :href="`/app/emissoes/ciot/${props.ciot.id}/editar`" class="va-btn no-underline">
                    Editar
                </Link>
                <button v-if="props.ciot.can.emit" type="button" class="va-btn va-btn-primary" @click="showEmitModal = true">
                    {{ props.ciot.status === 'failed' ? 'Reemitir' : 'Emitir' }}
                </button>
                <button v-if="props.ciot.can.close" type="button" class="va-btn va-btn-good" @click="showCloseModal = true">
                    Encerrar CIOT
                </button>
                <button v-if="props.ciot.can.cancel" type="button" class="va-btn va-btn-danger" @click="showCancelModal = true">
                    Cancelar CIOT
                </button>
                <button v-if="props.ciot.can.delete" type="button" class="va-btn va-btn-danger" @click="showDeleteModal = true">
                    Excluir
                </button>
            </div>
        </div>

        <div v-if="props.ciot.carrier_notice" class="va-note va-note-warn mb-3.5">
            <strong class="block">Aviso ao transportador (ANTT)</strong>
            {{ props.ciot.carrier_notice }}
        </div>

        <div v-if="props.ciot.error_message" class="va-note va-note-bad mb-3.5">
            <strong class="block">Falha ANTT ({{ props.ciot.error_code || 'Erro' }})</strong>
            {{ props.ciot.error_message }}
        </div>

        <div class="va-card mb-3.5 p-5">
            <div class="va-eyebrow mb-3">Emissão e vínculos</div>
            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">CIOT</span>
                    <b class="mono text-[12px]">{{ props.ciot.ciot_number || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">CIOT + verificador (16d)</span>
                    <b class="mono text-[12px]">{{ props.ciot.full_number || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Protocolo</span>
                    <b class="mono text-[12px]">{{ props.ciot.protocol || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">ID da operação</span>
                    <b class="mono text-[12px]">{{ props.ciot.id_operacao_transporte || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Emitido em</span>
                    <b class="text-[12px]">{{ props.ciot.issued_at || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Encerrado / Cancelado em</span>
                    <b class="text-[12px]">{{ props.ciot.closed_at || props.ciot.canceled_at || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Lote vinculado</span>
                    <Link v-if="props.ciot.batch_id" :href="`/app/emissoes/lotes-cte/${props.ciot.batch_id}`" class="va-btn va-btn-sm mt-0.5 no-underline">
                        Lote #{{ props.ciot.batch_id }}
                    </Link>
                    <b v-else class="text-[12px]">—</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">MDF-es vinculados</span>
                    <div v-if="props.ciot.mdfes.length > 0" class="mt-0.5 flex flex-wrap gap-1">
                        <Link
                            v-for="m in props.ciot.mdfes"
                            :key="m.id"
                            :href="`/app/emissoes/mdfe/${m.id}`"
                            class="va-btn va-btn-sm no-underline"
                        >
                            MDF-e {{ m.mdfe_number || `#${m.id}` }}
                        </Link>
                    </div>
                    <b v-else class="text-[12px]">—</b>
                </div>
            </div>
        </div>

        <div class="va-card mb-3.5 p-5">
            <div class="va-eyebrow mb-3">Contratantes, rota e carga</div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Contratante (pagante)</span>
                    <b class="text-[12px]">{{ props.ciot.payer_name || '—' }} — {{ props.ciot.payer_cnpj || '—' }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Destinatário</span>
                    <b class="text-[12px]">{{ props.ciot.delivery_payer_name || '—' }} — {{ props.ciot.delivery_payer_cnpj || '—' }}</b>
                </div>
                <div v-if="props.ciot.additional_payers.length > 0" class="md:col-span-2">
                    <span class="block text-[10px] text-[var(--muted)]">Contratantes adicionais</span>
                    <b class="mono text-[12px]">{{ props.ciot.additional_payers.join(', ') }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Origem</span>
                    <b class="text-[12px]">
                        {{ props.ciot.origin?.cidade || '—' }}/{{ props.ciot.origin?.uf || '—' }} · IBGE {{ props.ciot.origin?.ibge || '—' }}
                    </b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Destino</span>
                    <b class="text-[12px]">
                        {{ props.ciot.destination?.cidade || '—' }}/{{ props.ciot.destination?.uf || '—' }} · IBGE {{ props.ciot.destination?.ibge || '—' }}
                    </b>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-4 border-t border-[var(--line)] pt-4 md:grid-cols-4">
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Distância</span>
                    <b class="mono text-[12px]">{{ formatPtbrNumber(props.ciot.distance_km, 2) }} km</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Valor do frete</span>
                    <b class="mono text-[12px]">{{ formatBRLFromCents(props.ciot.freight_value_cents) }}</b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Peso da carga</span>
                    <b class="mono text-[12px]">
                        {{ props.ciot.cargo_weight_kg !== null ? `${formatPtbrNumber(props.ciot.cargo_weight_kg, 2)} kg` : '—' }}
                    </b>
                </div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">Período da viagem</span>
                    <b class="mono text-[12px]">{{ props.ciot.travel_start_at || '—' }} → {{ props.ciot.travel_end_at || '—' }}</b>
                </div>
                <div class="col-span-2 md:col-span-4">
                    <span class="block text-[10px] text-[var(--muted)]">Veículos</span>
                    <b class="text-[12px]">
                        {{
                            props.ciot.vehicles
                                .map((v) => `${v.placa || '—'} (${v.tipo || '—'}, ${v.eixos ?? 0} eixo(s))`)
                                .join(', ') || '—'
                        }}
                    </b>
                </div>
            </div>
        </div>

        <div v-if="props.ciot.cancel_reason || props.ciot.response" class="va-card p-5">
            <div class="flex items-center justify-between gap-2">
                <div class="va-eyebrow">Interações com a ANTT</div>
                <button v-if="props.ciot.response" type="button" class="va-btn va-btn-sm" @click="showRawJson = !showRawJson">
                    {{ showRawJson ? 'Ocultar JSON' : 'Mostrar resposta JSON' }}
                </button>
            </div>
            <div v-if="props.ciot.cancel_reason" class="mt-2.5 text-[12px]">
                <span class="text-[var(--muted)]">Motivo do cancelamento: </span>
                <b>{{ props.ciot.cancel_reason }}</b>
            </div>
            <pre
                v-if="showRawJson && props.ciot.response"
                class="mt-3 overflow-x-auto rounded-[8px] bg-[#141c2b] p-3 font-mono text-[11px] text-[#dbe6ff]"
            >{{ JSON.stringify(props.ciot.response, null, 2) }}</pre>
        </div>

        <ConfirmModal
            :open="showEmitModal"
            eyebrow="Declaração ANTT"
            :title="`${props.ciot.status === 'failed' ? 'Reemitir' : 'Emitir'} CIOT #${props.ciot.id}`"
            subtitle="Executa a declaração síncrona na ANTT (em caso de falha temporária, entra na fila automática)."
            confirm-label="Confirmar emissão"
            :loading="busy"
            @close="showEmitModal = false"
            @confirm="runPost(`/app/emissoes/ciot/${props.ciot.id}/emitir`, {}, () => (showEmitModal = false))"
        />

        <ConfirmModal
            :open="showCloseModal"
            eyebrow="Encerramento ANTT"
            :title="`Encerrar CIOT ${props.ciot.ciot_number || ''}`"
            subtitle="Confirma o encerramento na ANTT? Libera automaticamente a reserva de MDF-e."
            confirm-label="Confirmar encerramento"
            confirm-variant="good"
            :loading="busy"
            @close="showCloseModal = false"
            @confirm="runPost(`/app/emissoes/ciot/${props.ciot.id}/encerrar`, {}, () => (showCloseModal = false))"
        />

        <ConfirmModal
            :open="showCancelModal"
            eyebrow="Cancelamento ANTT"
            :title="`Cancelar CIOT ${props.ciot.ciot_number || ''}`"
            subtitle="Informe o motivo do cancelamento (obrigatório, até 500 caracteres)."
            confirm-label="Confirmar cancelamento"
            confirm-variant="danger"
            :loading="busy"
            @close="showCancelModal = false"
            @confirm="runPost(`/app/emissoes/ciot/${props.ciot.id}/cancelar`, { motivo: cancelReason }, () => { showCancelModal = false; cancelReason = ''; })"
        >
            <textarea v-model="cancelReason" rows="3" maxlength="500" class="va-input" placeholder="Descreva o motivo..." />
        </ConfirmModal>

        <ConfirmModal
            :open="showDeleteModal"
            eyebrow="Exclusão"
            :title="`Excluir CIOT #${props.ciot.id}`"
            subtitle="Esta ação remove o registro do banco de dados permanentemente."
            confirm-label="Excluir"
            confirm-variant="danger"
            :loading="busy"
            @close="showDeleteModal = false"
            @confirm="runDelete"
        />
    </AppShell>
</template>
