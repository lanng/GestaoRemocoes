<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { Download, RefreshCw } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { PillTone } from '@/types/fiscal';

interface CteDetail {
    id: number;
    cte_number: string | null;
    series: string | null;
    line: string;
    line_label: string;
    emitter: string | null;
    status: string;
    status_label: string;
    tone: PillTone;
    access_key: string | null;
    protocol: string | null;
    fiscal_status_code: string | null;
    fiscal_status_message: string | null;
    error_code: string | null;
    error_message: string | null;
    replacement_reason: string | null;
    authorized_at: string | null;
    created_at: string | null;
    batch_id: number | null;
    snapshot: Record<string, unknown>;
    nfes: Array<{
        id: number;
        number: string | null;
        series: string | null;
        source_filename: string | null;
        access_key: string | null;
    }>;
    mdfes: Array<{
        id: number;
        mdfe_number: string | null;
        status_label: string;
        fiscal_status_code: string | null;
        access_key: string | null;
    }>;
    events: Array<{
        id: number;
        event_type: string;
        attempt: number;
        status: string;
        protocol: string | null;
        error_code: string | null;
        error_message: string | null;
        created_at: string | null;
    }>;
    can: {
        queue: boolean;
        edit_draft: boolean;
        delete_draft: boolean;
        consult_sefaz: boolean;
        edit_rejected: boolean;
        retry_rejected: boolean;
        supersede: boolean;
        cancel: boolean;
        download_xml: boolean;
        download_pdf: boolean;
    };
}

const props = defineProps<{ document: CteDetail }>();

usePoll(5000);

const busy = ref(false);
const showQueueModal = ref(false);
const showDeleteModal = ref(false);
const showConsultModal = ref(false);
const showRetryModal = ref(false);
const showSupersedeModal = ref(false);
const showCancelModal = ref(false);
const supersedeReason = ref('');
const cancelJustification = ref('');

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
    router.delete(`/app/emissoes/cte/${props.document.id}`, {
        onFinish: () => {
            busy.value = false;
            showDeleteModal.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`CT-e ${props.document.cte_number || '#' + props.document.id}`" />

    <AppShell
        active-module="cte"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'CT-e', href: '/app/emissoes/cte' },
            { label: props.document.cte_number || `#${props.document.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                    <StatusPill :tone="props.document.tone" :label="props.document.status_label" />
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold text-[var(--neutral-text)] uppercase">
                        {{ props.document.line_label }}
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-[var(--good-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--good-text)]">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" />
                        Polling 5s
                    </span>
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    CT-e {{ props.document.cte_number || `#${props.document.id}` }}
                    <span v-if="props.document.series" class="font-normal text-[var(--muted)]">· Série {{ props.document.series }}</span>
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Criado em {{ props.document.created_at || '—' }}
                    <template v-if="props.document.authorized_at"> · Autorizado em {{ props.document.authorized_at }}</template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button v-if="props.document.can.queue" type="button" class="va-btn va-btn-primary" @click="showQueueModal = true">
                    Enfileirar emissão
                </button>
                <button v-if="props.document.can.consult_sefaz" type="button" class="va-btn va-btn-warn" @click="showConsultModal = true">
                    Consultar na SEFAZ
                </button>
                <button v-if="props.document.can.retry_rejected" type="button" class="va-btn va-btn-primary" @click="showRetryModal = true">
                    Reenviar CT-e
                </button>
                <button v-if="props.document.can.supersede" type="button" class="va-btn" @click="showSupersedeModal = true">
                    Marcar como substituído
                </button>
                <button v-if="props.document.can.cancel" type="button" class="va-btn va-btn-danger" @click="showCancelModal = true">
                    Cancelar CT-e
                </button>
                <button v-if="props.document.can.delete_draft" type="button" class="va-btn va-btn-danger" @click="showDeleteModal = true">
                    Excluir rascunho
                </button>
                <a v-if="props.document.can.download_xml" :href="`/app/emissoes/cte/${props.document.id}/xml`" class="va-btn no-underline">
                    <Download class="h-3.5 w-3.5" />
                    <span>XML</span>
                </a>
                <a v-if="props.document.can.download_pdf" :href="`/app/emissoes/cte/${props.document.id}/dacte`" class="va-btn no-underline">
                    <Download class="h-3.5 w-3.5" />
                    <span>DACTE</span>
                </a>
                <a v-if="props.document.can.download_xml" :href="`/app/emissoes/cte/${props.document.id}/dacte?regenerate=1`" class="va-btn no-underline">
                    <RefreshCw class="h-3.5 w-3.5" />
                    <span>Regenerar DACTE</span>
                </a>
                <Link v-if="props.document.batch_id" :href="`/app/emissoes/lotes-cte/${props.document.batch_id}`" class="va-btn no-underline">
                    Ver lote #{{ props.document.batch_id }}
                </Link>
            </div>
        </div>

        <div v-if="props.document.error_message" class="va-note va-note-bad mb-3.5">
            <strong class="block">Erro / Retorno SEFAZ ({{ props.document.error_code || props.document.fiscal_status_code || '—' }})</strong>
            {{ props.document.error_message }}
        </div>

        <div class="va-card mb-3.5 p-5">
            <div class="va-eyebrow mb-3">Situação fiscal</div>
            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                <div><span class="block text-[10px] text-[var(--muted)]">Número</span><b class="mono text-[12px]">{{ props.document.cte_number || 'Aguardando' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Série</span><b class="mono text-[12px]">{{ props.document.series || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">cStat SEFAZ</span><b class="mono text-[12px]">{{ props.document.fiscal_status_code || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Protocolo</span><b class="mono text-[12px]">{{ props.document.protocol || '—' }}</b></div>
                <div class="col-span-2 md:col-span-4">
                    <span class="block text-[10px] text-[var(--muted)]">Chave de acesso (44 dígitos)</span>
                    <code class="mono text-[12px]">{{ props.document.access_key || '—' }}</code>
                </div>
                <div class="col-span-2 md:col-span-4">
                    <span class="block text-[10px] text-[var(--muted)]">Mensagem SEFAZ</span>
                    <b class="text-[12px]">{{ props.document.fiscal_status_message || 'Aguardando resposta da SEFAZ' }}</b>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">NF-es vinculadas ({{ props.document.nfes.length }})</div>
                <div v-if="props.document.nfes.length > 0" class="flex flex-col gap-2.5">
                    <div v-for="n in props.document.nfes" :key="n.id" class="border-b border-[var(--line)] pb-2 last:border-b-0">
                        <b class="mono text-[12px]">NF-e {{ n.number || '—' }} / Série {{ n.series || '—' }}</b>
                        <small class="ml-1.5 text-[10px] text-[var(--muted)]">{{ n.source_filename || '' }}</small>
                        <div class="mono mt-0.5 text-[10px] text-[var(--muted)]">{{ n.access_key }}</div>
                    </div>
                </div>
                <small v-else class="text-[11px] text-[var(--muted)]">Nenhuma NF-e vinculada.</small>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Eventos fiscais (CteEvent · {{ props.document.events.length }})</div>
                <div v-if="props.document.events.length > 0" class="flex flex-col gap-2.5">
                    <div v-for="e in props.document.events" :key="e.id" class="border-b border-[var(--line)] pb-2 last:border-b-0">
                        <div class="flex items-center justify-between gap-2">
                            <b class="text-[12px]">{{ e.event_type }} · tentativa #{{ e.attempt }}</b>
                            <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[10px] font-semibold">{{ e.status }}</span>
                        </div>
                        <div class="text-[10px] text-[var(--muted)]">Protocolo: {{ e.protocol || '—' }} · {{ e.created_at || '—' }}</div>
                        <div v-if="e.error_message" class="mt-0.5 text-[11px]">{{ e.error_code }} — {{ e.error_message }}</div>
                    </div>
                </div>
                <small v-else class="text-[11px] text-[var(--muted)]">Nenhum evento registrado.</small>
            </div>
        </div>

        <ConfirmModal
            :open="showQueueModal"
            eyebrow="Emissão direta SEFAZ"
            title="Enfileirar emissão do CT-e"
            subtitle="Valida o snapshot e despacha EmitCteDirectJob."
            confirm-label="Enfileirar"
            :loading="busy"
            @close="showQueueModal = false"
            @confirm="runPost(`/app/emissoes/cte/${props.document.id}/enfileirar`, {}, () => (showQueueModal = false))"
        />

        <ConfirmModal
            :open="showConsultModal"
            eyebrow="Reconciliação SEFAZ"
            title="Consultar chave na SEFAZ (CTeConsultaV4)"
            subtitle="cStat 100 recupera XML/DACTE; cStat 217 marca Rejeitado e libera edição."
            confirm-label="Consultar SEFAZ"
            confirm-variant="warn"
            :loading="busy"
            @close="showConsultModal = false"
            @confirm="runPost(`/app/emissoes/cte/${props.document.id}/consultar-sefaz`, {}, () => (showConsultModal = false))"
        />

        <ConfirmModal
            :open="showRetryModal"
            eyebrow="Reenvio de rejeição confirmada"
            title="Reenviar CT-e mantendo número e série"
            subtitle="Reenfileira o documento preservando o número e a série originais."
            confirm-label="Reenviar"
            :loading="busy"
            @close="showRetryModal = false"
            @confirm="runPost(`/app/emissoes/cte/${props.document.id}/reenviar`, {}, () => (showRetryModal = false))"
        />

        <ConfirmModal
            :open="showSupersedeModal"
            eyebrow="Substituição"
            title="Marcar CT-e como substituído"
            subtitle="Informe o motivo (5 a 255 caracteres)."
            confirm-label="Confirmar"
            :loading="busy"
            @close="showSupersedeModal = false"
            @confirm="runPost(`/app/emissoes/cte/${props.document.id}/substituir`, { reason: supersedeReason }, () => { showSupersedeModal = false; supersedeReason = ''; })"
        >
            <textarea v-model="supersedeReason" rows="3" maxlength="255" class="va-input" placeholder="Descreva o motivo..." />
        </ConfirmModal>

        <ConfirmModal
            :open="showCancelModal"
            eyebrow="Evento 110111 · SEFAZ"
            title="Cancelar CT-e na SEFAZ"
            subtitle="Informe a justificativa obrigatória (15 a 255 caracteres)."
            confirm-label="Confirmar cancelamento"
            confirm-variant="danger"
            :loading="busy"
            @close="showCancelModal = false"
            @confirm="runPost(`/app/emissoes/cte/${props.document.id}/cancelar`, { justification: cancelJustification }, () => { showCancelModal = false; cancelJustification = ''; })"
        >
            <textarea v-model="cancelJustification" rows="3" maxlength="255" class="va-input" placeholder="Justificativa do cancelamento (mínimo 15 caracteres)..." />
        </ConfirmModal>

        <ConfirmModal
            :open="showDeleteModal"
            eyebrow="Exclusão de rascunho"
            title="Excluir rascunho de CT-e"
            subtitle="Remove o rascunho preservando XMLs de NF-e arquivados."
            confirm-label="Excluir"
            confirm-variant="danger"
            :loading="busy"
            @close="showDeleteModal = false"
            @confirm="runDelete"
        />
    </AppShell>
</template>
