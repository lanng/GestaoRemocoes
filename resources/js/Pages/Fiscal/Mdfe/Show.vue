<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL, formatPtbrNumber } from '@/lib/format';
import type { PillTone } from '@/types/fiscal';

interface MdfeDetail {
    id: number;
    mdfe_number: string | null;
    series: string | null;
    status: string;
    status_label: string;
    fiscal_status: string | null;
    fiscal_status_label: string;
    tone: PillTone;
    access_key: string | null;
    protocol: string | null;
    fiscal_status_code: string | null;
    fiscal_status_message: string | null;
    error_code: string | null;
    error_message: string | null;
    authorized_at: string | null;
    created_at: string | null;
    batch_id: number | null;
    line_label: string;
    origin_name: string;
    destination_name: string;
    driver_name: string;
    vehicle_plate: string;
    cargo_value: number | null;
    cargo_weight_kg: number | null;
    freight_value: number | null;
    ciot: { id: number; full_number: string; status_label: string; error_code: string | null; error_message: string | null } | null;
    ctes: Array<{ id: number; cte_number: string | null; series: string | null; status_label: string; fiscal_status_code: string | null; access_key: string | null }>;
    events: Array<{ id: number; event_type: string; attempt: number; status: string; protocol: string | null; error_code: string | null; error_message: string | null; has_xml: boolean; created_at: string | null }>;
    can: {
        close: boolean;
        resume_ciot: boolean;
        cancel: boolean;
        retry: boolean;
        reconcile: boolean;
        delete_draft: boolean;
        download_xml: boolean;
        download_pdf: boolean;
    };
}

const props = defineProps<{ document: MdfeDetail }>();

usePoll(5000);

const busy = ref(false);
const showCloseModal = ref(false);
const showResumeCiotModal = ref(false);
const showCancelModal = ref(false);
const showRetryModal = ref(false);
const showReconcileModal = ref(false);
const showDeleteModal = ref(false);
const cancelJustification = ref('');
const reconcileKey = ref(props.document.access_key || '');
const reconcileProtocol = ref('');

function runPost(url: string, data: Record<string, string | number | boolean | null>, onDone: () => void): void {
    busy.value = true;
    router.post(url, data, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            onDone();
        },
    });
}

function runDelete(): void {
    busy.value = true;
    router.delete(`/app/emissoes/mdfe/${props.document.id}`, {
        onFinish: () => {
            busy.value = false;
            showDeleteModal.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`MDF-e ${props.document.mdfe_number || '#' + props.document.id}`" />

    <AppShell
        active-module="mdfe"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'MDF-e', href: '/app/emissoes/mdfe' },
            { label: props.document.mdfe_number || `#${props.document.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                    <StatusPill :tone="props.document.tone" :label="props.document.fiscal_status_label" />
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold uppercase">{{ props.document.line_label }}</span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-[var(--good-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--good-text)]">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" />
                        Polling 5s
                    </span>
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    MDF-e {{ props.document.mdfe_number || `#${props.document.id}` }}
                    <span v-if="props.document.series" class="font-normal text-[var(--muted)]">· Série {{ props.document.series }}</span>
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.document.origin_name }} → {{ props.document.destination_name }} · Motorista: {{ props.document.driver_name }} · Placa: {{ props.document.vehicle_plate }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button v-if="props.document.can.close" type="button" class="va-btn va-btn-warn" @click="showCloseModal = true">
                    Encerrar operação
                </button>
                <button v-if="props.document.can.resume_ciot" type="button" class="va-btn va-btn-warn" @click="showResumeCiotModal = true">
                    Retomar encerramento CIOT
                </button>
                <button v-if="props.document.can.cancel" type="button" class="va-btn va-btn-danger" @click="showCancelModal = true">
                    Cancelar MDF-e
                </button>
                <button v-if="props.document.can.retry" type="button" class="va-btn va-btn-primary" @click="showRetryModal = true">
                    Reenviar MDF-e
                </button>
                <button v-if="props.document.can.reconcile" type="button" class="va-btn va-btn-good" @click="showReconcileModal = true">
                    Conciliar MDF-e
                </button>
                <button v-if="props.document.can.delete_draft" type="button" class="va-btn va-btn-danger" @click="showDeleteModal = true">
                    Excluir rascunho
                </button>
                <a v-if="props.document.can.download_xml" :href="`/app/emissoes/mdfe/${props.document.id}/xml`" class="va-btn no-underline">
                    <Download class="h-3.5 w-3.5" />
                    <span>XML</span>
                </a>
                <a v-if="props.document.can.download_pdf" :href="`/app/emissoes/mdfe/${props.document.id}/damdfe`" class="va-btn no-underline">
                    <Download class="h-3.5 w-3.5" />
                    <span>DAMDFE</span>
                </a>
                <Link v-if="props.document.batch_id" :href="`/app/emissoes/lotes-cte/${props.document.batch_id}`" class="va-btn no-underline">
                    Ver lote #{{ props.document.batch_id }}
                </Link>
            </div>
        </div>

        <div v-if="props.document.error_message" class="va-note va-note-bad mb-3.5">
            <strong class="block">Erro SEFAZ ({{ props.document.error_code || '—' }})</strong>
            {{ props.document.error_message }}
        </div>

        <div v-if="props.document.ciot?.error_message" class="va-note va-note-warn mb-3.5">
            <strong class="block">Retorno ANTT do CIOT vinculado ({{ props.document.ciot.error_code || '—' }})</strong>
            {{ props.document.ciot.error_message }}
        </div>

        <div class="va-card mb-3.5 p-5">
            <div class="va-eyebrow mb-3">Identificação fiscal e operação</div>
            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                <div><span class="block text-[10px] text-[var(--muted)]">Processamento</span><b class="text-[12px]">{{ props.document.status_label }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">cStat SEFAZ</span><b class="mono text-[12px]">{{ props.document.fiscal_status_code || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Protocolo</span><b class="mono text-[12px]">{{ props.document.protocol || '—' }}</b></div>
                <div>
                    <span class="block text-[10px] text-[var(--muted)]">CIOT vinculado</span>
                    <Link v-if="props.document.ciot" :href="`/app/emissoes/ciot/${props.document.ciot.id}`" class="mono text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">
                        {{ props.document.ciot.full_number }} ({{ props.document.ciot.status_label }})
                    </Link>
                    <b v-else class="text-[12px]">—</b>
                </div>
                <div><span class="block text-[10px] text-[var(--muted)]">Valor da carga</span><b class="mono text-[12px]">{{ formatBRL(props.document.cargo_value) }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Peso da carga</span><b class="mono text-[12px]">{{ props.document.cargo_weight_kg !== null ? `${formatPtbrNumber(props.document.cargo_weight_kg, 2)} kg` : '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Frete</span><b class="mono text-[12px]">{{ formatBRL(props.document.freight_value) }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Autorizado em</span><b class="text-[12px]">{{ props.document.authorized_at || '—' }}</b></div>
                <div class="col-span-2 md:col-span-4"><span class="block text-[10px] text-[var(--muted)]">Chave de acesso (44 dígitos)</span><code class="mono text-[12px]">{{ props.document.access_key || '—' }}</code></div>
                <div class="col-span-2 md:col-span-4"><span class="block text-[10px] text-[var(--muted)]">Retorno SEFAZ</span><b class="text-[12px]">{{ props.document.fiscal_status_message || 'Aguardando resposta da SEFAZ' }}</b></div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">CT-es vinculados ({{ props.document.ctes.length }})</div>
                <div v-if="props.document.ctes.length > 0" class="flex flex-col gap-2.5">
                    <div v-for="c in props.document.ctes" :key="c.id" class="flex items-center justify-between gap-2 border-b border-[var(--line)] pb-2 last:border-b-0">
                        <div>
                            <Link :href="`/app/emissoes/cte/${c.id}`" class="mono text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">
                                CT-e {{ c.cte_number || `#${c.id}` }} / Série {{ c.series || '—' }}
                            </Link>
                            <div class="mono text-[10px] text-[var(--muted)]">{{ c.access_key || '—' }}</div>
                        </div>
                        <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[10px] font-semibold">{{ c.status_label }}</span>
                    </div>
                </div>
                <small v-else class="text-[11px] text-[var(--muted)]">Nenhum CT-e vinculado.</small>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Eventos fiscais (MdfeEvent · {{ props.document.events.length }})</div>
                <div v-if="props.document.events.length > 0" class="flex flex-col gap-2.5">
                    <div v-for="e in props.document.events" :key="e.id" class="border-b border-[var(--line)] pb-2 last:border-b-0">
                        <div class="flex items-center justify-between gap-2">
                            <b class="text-[12px]">{{ e.event_type }} · tentativa #{{ e.attempt }}</b>
                            <div class="flex items-center gap-1.5">
                                <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[10px] font-semibold">{{ e.status }}</span>
                                <a v-if="e.has_xml" :href="`/app/emissoes/mdfe/${props.document.id}/eventos/${e.id}/xml`" class="va-btn va-btn-sm no-underline">XML</a>
                            </div>
                        </div>
                        <div class="text-[10px] text-[var(--muted)]">Protocolo: {{ e.protocol || '—' }} · {{ e.created_at || '—' }}</div>
                        <div v-if="e.error_message" class="mt-0.5 text-[11px]">{{ e.error_code }} — {{ e.error_message }}</div>
                    </div>
                </div>
                <small v-else class="text-[11px] text-[var(--muted)]">Nenhum evento registrado.</small>
            </div>
        </div>

        <ConfirmModal
            :open="showCloseModal"
            eyebrow="Encerramento integrado SEFAZ + ANTT"
            title="Encerrar operação de transporte"
            subtitle="1) Envia evento 110112 à SEFAZ no município de destino final.\n2) Após confirmação 132, encerra o CIOT vinculado na ANTT."
            confirm-label="Confirmar encerramento"
            confirm-variant="warn"
            :loading="busy"
            @close="showCloseModal = false"
            @confirm="runPost(`/app/emissoes/mdfe/${props.document.id}/encerrar`, {}, () => (showCloseModal = false))"
        />

        <ConfirmModal
            :open="showResumeCiotModal"
            eyebrow="Retomada ANTT"
            title="Retomar encerramento do CIOT"
            subtitle="O MDF-e já está encerrado (132) na SEFAZ. Esta ação tenta apenas encerrar o CIOT vinculado na ANTT."
            confirm-label="Encerrar CIOT"
            confirm-variant="warn"
            :loading="busy"
            @close="showResumeCiotModal = false"
            @confirm="runPost(`/app/emissoes/mdfe/${props.document.id}/retomar-ciot`, {}, () => (showResumeCiotModal = false))"
        />

        <ConfirmModal
            :open="showCancelModal"
            eyebrow="Evento 110111 · SEFAZ"
            title="Cancelar MDF-e na SEFAZ"
            subtitle="Informe a justificativa obrigatória (15 a 255 caracteres). Não altera CT-es nem CIOT vinculados."
            confirm-label="Confirmar cancelamento"
            confirm-variant="danger"
            :loading="busy"
            @close="showCancelModal = false"
            @confirm="runPost(`/app/emissoes/mdfe/${props.document.id}/cancelar`, { justification: cancelJustification }, () => { showCancelModal = false; cancelJustification = ''; })"
        >
            <textarea v-model="cancelJustification" rows="3" maxlength="255" class="va-input" placeholder="Justificativa do cancelamento (mínimo 15 caracteres)..." />
        </ConfirmModal>

        <ConfirmModal
            :open="showRetryModal"
            eyebrow="Reenvio SEFAZ"
            title="Reenviar MDF-e mantendo número e série"
            subtitle="Reenfileira o MDF-e preservando número e série originais. Nenhum novo CIOT será emitido."
            confirm-label="Reenviar MDF-e"
            :loading="busy"
            @close="showRetryModal = false"
            @confirm="runPost(`/app/emissoes/mdfe/${props.document.id}/reenviar`, {}, () => (showRetryModal = false))"
        />

        <ConfirmModal
            :open="showReconcileModal"
            eyebrow="Conciliação manual"
            title="Conciliar MDF-e como Autorizado (100)"
            subtitle="Informe a chave de acesso de 44 dígitos (número e série serão derivados automaticamente)."
            confirm-label="Conciliar"
            confirm-variant="good"
            :loading="busy"
            @close="showReconcileModal = false"
            @confirm="runPost(`/app/emissoes/mdfe/${props.document.id}/conciliar`, { access_key: reconcileKey, protocol: reconcileProtocol || null }, () => (showReconcileModal = false))"
        >
            <div class="flex flex-col gap-3">
                <input v-model="reconcileKey" type="text" maxlength="44" placeholder="Chave de acesso (44 dígitos) *" class="va-input mono" />
                <input v-model="reconcileProtocol" type="text" maxlength="60" placeholder="Protocolo de autorização (opcional)" class="va-input mono" />
            </div>
        </ConfirmModal>

        <ConfirmModal
            :open="showDeleteModal"
            eyebrow="Exclusão de rascunho"
            title="Excluir rascunho de MDF-e"
            subtitle="Desvincula os CT-es sem excluí-los e remove este rascunho."
            confirm-label="Excluir"
            confirm-variant="danger"
            :loading="busy"
            @close="showDeleteModal = false"
            @confirm="runDelete"
        />
    </AppShell>
</template>
