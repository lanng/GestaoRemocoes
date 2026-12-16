<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRLFromCents } from '@/lib/format';
import type { PillTone } from '@/types/fiscal';

interface BatchDetail {
    id: number;
    status: string;
    status_label: string;
    tone: PillTone;
    execution_label: string;
    creator_name: string;
    approver_name: string;
    approved_at: string | null;
    created_at: string | null;
    cargo_fipe_cents: number;
    freight_total_cents: number;
    party_ready: boolean;
    party_summary: string;
    ciots: Array<{ id: number; full_number: string; status: string; status_label: string; error_message: string | null }>;
    mdfes: Array<{ id: number; mdfe_number: string | null; status: string; status_label: string; fiscal_status_code: string | null; access_key: string | null }>;
    documents: Array<{
        id: number;
        cte_number: string | null;
        status: string;
        status_label: string;
        plate: string;
        register_id: number | null;
        origin_city: string;
        destination_city: string;
        insurance: string;
        access_key: string | null;
        protocol: string | null;
        error_message: string | null;
    }>;
    can: { approve: boolean; delete: boolean };
}

const props = defineProps<{
    batch: BatchDetail;
    companies: Array<{ id: number; name: string; cnpj: string; city: string | null; state: string | null }>;
    cities: Array<{ id: number; ibge_code: string; name: string; state: string }>;
}>();

usePoll(5000);

const busy = ref(false);
const showApproveModal = ref(false);
const showDeleteModal = ref(false);
const partyModal = ref<{ docId: number; role: 'sender' | 'destination' } | null>(null);
const selectedCompanyId = ref<number>(props.companies[0]?.id ?? 0);
const selectedCityId = ref<number | null>(props.cities[0]?.id ?? null);

function submitApprove(): void {
    busy.value = true;
    router.post(`/app/emissoes/lotes-cte/${props.batch.id}/aprovar`, {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            showApproveModal.value = false;
        },
    });
}

function submitDelete(): void {
    busy.value = true;
    router.delete(`/app/emissoes/lotes-cte/${props.batch.id}`, {
        onFinish: () => {
            busy.value = false;
            showDeleteModal.value = false;
        },
    });
}

function submitResolveParty(): void {
    if (!partyModal.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/lotes-cte/${props.batch.id}/documentos/${partyModal.value.docId}/conciliar-parte`,
        {
            role: partyModal.value.role,
            company_id: selectedCompanyId.value,
            city_id: partyModal.value.role === 'destination' ? selectedCityId.value : null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                partyModal.value = null;
            },
        },
    );
}
</script>

<template>
    <Head :title="`Lote de CT-e #${props.batch.id}`" />

    <AppShell
        active-module="cte-batches"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'Lotes de CT-e', href: '/app/emissoes/lotes-cte' },
            { label: `Lote #${props.batch.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                    <StatusPill :tone="props.batch.tone" :label="props.batch.status_label" />
                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-2 py-0.5 text-[9px] font-bold uppercase">{{ props.batch.execution_label }}</span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-[var(--good-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--good-text)]">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" />
                        Polling 5s
                    </span>
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">Lote de CT-e #{{ props.batch.id }}</h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Criado por {{ props.batch.creator_name }} em {{ props.batch.created_at || '—' }}
                    <template v-if="props.batch.approved_at"> · Aprovado por {{ props.batch.approver_name }} em {{ props.batch.approved_at }}</template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="props.batch.status === 'draft'"
                    type="button"
                    class="va-btn va-btn-good"
                    :disabled="!props.batch.can.approve"
                    @click="showApproveModal = true"
                >
                    Aprovar lote
                </button>
                <Link v-if="props.batch.status !== 'draft'" :href="`/app/emissoes/mdfe/novo?batch=${props.batch.id}`" class="va-btn va-btn-primary no-underline">
                    Preparar MDF-e
                </Link>
                <button v-if="props.batch.can.delete" type="button" class="va-btn va-btn-danger" @click="showDeleteModal = true">
                    Excluir lote
                </button>
            </div>
        </div>

        <div
            v-if="props.batch.status === 'draft'"
            class="va-note mb-4"
            :class="props.batch.party_ready ? 'va-note-good' : 'va-note-warn'"
        >
            <strong class="block">Conferência para emissão</strong>
            {{ props.batch.party_summary || (props.batch.party_ready ? 'Todas as partes conciliadas.' : 'Concilie remetente e destinatário dos registros pendentes.') }}
        </div>

        <div class="mb-4 grid grid-cols-1 gap-3.5 md:grid-cols-3">
            <div class="va-card p-4.5">
                <div class="va-eyebrow mb-2">Resumo financeiro</div>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="block text-[10px] text-[var(--muted)]">Carga (FIPE)</span><b class="mono text-[13px]">{{ formatBRLFromCents(props.batch.cargo_fipe_cents) }}</b></div>
                    <div><span class="block text-[10px] text-[var(--muted)]">Frete total</span><b class="mono text-[13px]">{{ formatBRLFromCents(props.batch.freight_total_cents) }}</b></div>
                </div>
            </div>

            <div class="va-card p-4.5">
                <div class="va-eyebrow mb-2">CIOT da viagem</div>
                <div v-if="props.batch.ciots.length > 0" class="flex flex-col gap-1.5">
                    <div v-for="c in props.batch.ciots" :key="c.id" class="flex items-center justify-between gap-2">
                        <Link :href="`/app/emissoes/ciot/${c.id}`" class="mono text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">
                            {{ c.full_number }}
                        </Link>
                        <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[10px] font-semibold">{{ c.status_label }}</span>
                    </div>
                </div>
                <small v-else class="text-[11px] text-[var(--muted)]">Nenhum CIOT vinculado.</small>
            </div>

            <div class="va-card p-4.5">
                <div class="va-eyebrow mb-2">MDF-e da viagem</div>
                <div v-if="props.batch.mdfes.length > 0" class="flex flex-col gap-1.5">
                    <div v-for="m in props.batch.mdfes" :key="m.id" class="flex items-center justify-between gap-2">
                        <Link :href="`/app/emissoes/mdfe/${m.id}`" class="mono text-[12px] font-semibold text-[var(--accent)] no-underline hover:underline">
                            MDF-e {{ m.mdfe_number || `#${m.id}` }}
                        </Link>
                        <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[10px] font-semibold">{{ m.status_label }}</span>
                    </div>
                </div>
                <small v-else class="text-[11px] text-[var(--muted)]">Nenhum MDF-e vinculado.</small>
            </div>
        </div>

        <div class="va-card overflow-hidden">
            <div class="border-b border-[var(--line)] px-4.5 py-3.5">
                <h2 class="m-0 text-[15px] font-semibold">Documentos do lote ({{ props.batch.documents.length }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CT-e / Placa</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Origem → Destino</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Seguradora / Detalhe</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="doc in props.batch.documents" :key="doc.id" class="border-b border-[var(--line)] last:border-b-0">
                            <td class="px-3.5 py-3">
                                <b class="mono block text-[12px]">{{ doc.cte_number || `Doc #${doc.id}` }}</b>
                                <small class="text-[10px] text-[var(--muted)]">Placa {{ doc.plate }} · Remoção #{{ doc.register_id || '—' }}</small>
                            </td>
                            <td class="px-3.5 py-3 text-[11px] font-semibold">{{ doc.status_label }}</td>
                            <td class="px-3.5 py-3 text-[11px]">{{ doc.origin_city }} → {{ doc.destination_city }}</td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <div>{{ doc.insurance }}</div>
                                <small v-if="doc.error_message" class="text-[10px] text-[var(--bad-text)]">{{ doc.error_message }}</small>
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <template v-if="props.batch.status === 'draft'">
                                        <button type="button" class="va-btn va-btn-sm" @click="partyModal = { docId: doc.id, role: 'sender' }">
                                            Conciliar remetente
                                        </button>
                                        <button type="button" class="va-btn va-btn-sm" @click="partyModal = { docId: doc.id, role: 'destination' }">
                                            Conciliar destino
                                        </button>
                                    </template>
                                    <Link :href="`/app/emissoes/cte/${doc.id}`" class="va-btn va-btn-sm no-underline">Abrir CT-e</Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <ConfirmModal
            :open="showApproveModal"
            eyebrow="Aprovação de lote"
            :title="`Aprovar Lote #${props.batch.id}`"
            subtitle="Os CT-es conferidos serão enfileirados para emissão."
            confirm-label="Aprovar lote"
            confirm-variant="good"
            :loading="busy"
            @close="showApproveModal = false"
            @confirm="submitApprove"
        />

        <ConfirmModal
            :open="showDeleteModal"
            eyebrow="Exclusão de lote"
            :title="`Excluir Lote #${props.batch.id}`"
            subtitle="Remove os rascunhos seguros e exclui o lote."
            confirm-label="Excluir lote"
            confirm-variant="danger"
            :loading="busy"
            @close="showDeleteModal = false"
            @confirm="submitDelete"
        />

        <ConfirmModal
            :open="partyModal !== null"
            eyebrow="CompanyFiscalAlias"
            :title="`Conciliar ${partyModal?.role === 'sender' ? 'remetente' : 'destinatário'}`"
            subtitle="O vínculo será salvo em CompanyFiscalAlias para automatizar lotes futuros."
            confirm-label="Salvar alias"
            :loading="busy"
            @close="partyModal = null"
            @confirm="submitResolveParty"
        >
            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Empresa cadastrada *</label>
                    <select v-model.number="selectedCompanyId" class="va-input">
                        <option v-for="c in props.companies" :key="c.id" :value="c.id">
                            {{ c.name }} · {{ c.cnpj }} · {{ c.city }}/{{ c.state }}
                        </option>
                    </select>
                </div>
                <div v-if="partyModal?.role === 'destination'" class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Município efetivo do destino *</label>
                    <select v-model.number="selectedCityId" class="va-input">
                        <option v-for="city in props.cities" :key="city.id" :value="city.id">
                            {{ city.name }} / {{ city.state }} (IBGE {{ city.ibge_code }})
                        </option>
                    </select>
                </div>
            </div>
        </ConfirmModal>
    </AppShell>
</template>
