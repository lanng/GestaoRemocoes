<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import axios from 'axios';
import { ArrowLeftRight, Camera, Copy, ExternalLink, Eye, MinusCircle, Plus } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import SearchSelect, { type SearchSelectOption } from '@/Components/SearchSelect.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL, formatBRLFromCents } from '@/lib/format';
import { copyRegistersAsImage, type RegisterImageRow } from '@/lib/registersImage';
import { useDebouncedSearch } from '@/lib/useDebouncedSearch';
import type { PillTone } from '@/types/fiscal';

interface RegisterDetail {
    id: number;
    vehicle_id: string | null;
    vehicle_plate: string | null;
    vehicle_model: string | null;
    insurance: string | null;
    origin_city: string | null;
    destination_city: string | null;
    destination_display: string;
    deadline_withdraw: string;
    deadline_delivery: string;
    tow_yard: string | null;
    condition: string | null;
    payment_code: string | null;
    fipe_value: number | null;
    value: number | null;
    status: string;
    colors: {
        vehicle_plate_color: string | null;
        vehicle_model_color: string | null;
        origin_city_color: string | null;
        destination_city_color: string | null;
        deadline_withdraw_color: string | null;
        deadline_delivery_color: string | null;
    };
}

interface BatchDocument {
    id: number;
    cte_number: string | null;
    status: string;
    status_label: string;
    review_label: string;
    review_tone: PillTone;
    review_errors: string[];
    plate: string;
    register_id: number | null;
    origin_city: string;
    destination_city: string;
    insurance: string;
    confirmed_sender: {
        company_id: number | null;
        name: string | null;
        cnpj: string | null;
        error: string | null;
    };
    confirmed_destination: {
        company_id: number | null;
        name: string | null;
        cnpj: string | null;
        city_id: number | null;
        city_ibge: string | null;
        city_name: string | null;
        city_uf: string | null;
        error: string | null;
    };
    register_detail: RegisterDetail | null;
    access_key: string | null;
    protocol: string | null;
    error_message: string | null;
    can_remove: boolean;
}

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
    documents: BatchDocument[];
    can: { approve: boolean; add_registers: boolean; delete: boolean };
}

interface CompanyRow {
    id: number;
    name: string;
    cnpj: string;
    city: string | null;
    state: string | null;
    ibge_code: string | null;
}

const props = defineProps<{
    batch: BatchDetail;
    companies: CompanyRow[];
}>();

usePoll(5000);

const busy = ref(false);
const copyFeedback = ref<string | null>(null);

function showCopyFeedback(msg: string): void {
    copyFeedback.value = msg;
    window.setTimeout(() => {
        copyFeedback.value = null;
    }, 3500);
}

async function copyBatchAsImage(): Promise<void> {
    const rows: RegisterImageRow[] = props.batch.documents
        .map((doc) => doc.register_detail)
        .filter((reg): reg is RegisterDetail => reg !== null)
        .map((reg) => ({
            vehicle_plate: reg.vehicle_plate || '—',
            vehicle_model: reg.vehicle_model || '—',
            origin_city: reg.origin_city || '—',
            destination_display: reg.destination_display || reg.destination_city || '—',
            deadline_withdraw: reg.deadline_withdraw || '—',
            deadline_delivery: reg.deadline_delivery || '—',
            status_label: reg.status || '—',
            tow_yard: reg.tow_yard,
            condition: reg.condition,
            value: reg.value,
            colors: reg.colors,
        }));

    if (rows.length === 0) {
        return;
    }

    const msg = await copyRegistersAsImage(rows, `lote-${props.batch.id}-registros`);
    if (msg) {
        showCopyFeedback(msg);
    }
}

async function copyBatchPlates(): Promise<void> {
    const plates = props.batch.documents
        .map((doc) => (doc.register_detail?.vehicle_plate || doc.plate || '').trim())
        .filter((p) => p !== '' && p !== '—');

    if (plates.length === 0) {
        return;
    }

    const text = Array.from(new Set(plates)).join(';');

    try {
        await navigator.clipboard.writeText(text);
        showCopyFeedback(`${plates.length} placa(s) copiada(s): ${text}`);
    } catch {
        window.prompt('Copie as placas do lote:', text);
    }
}
const showApproveModal = ref(false);
const showDeleteModal = ref(false);
const showAddRegistersModal = ref(false);
const addRegistersSearch = ref('');
const eligibleRegisters = ref<Array<{ id: number; label: string; sublabel: string }>>([]);
const selectedRegisterIds = ref<number[]>([]);
const loadingEligible = ref(false);

async function openAddRegistersModal(): Promise<void> {
    showAddRegistersModal.value = true;
    selectedRegisterIds.value = [];
    addRegistersSearch.value = '';
    await fetchEligibleRegisters();
}

async function fetchEligibleRegisters(): Promise<void> {
    cancelEligibleSearch();
    loadingEligible.value = true;
    try {
        const { data } = await axios.get(`/app/emissoes/lotes-cte/${props.batch.id}/registros-elegiveis`, {
            params: { q: addRegistersSearch.value },
        });
        eligibleRegisters.value = data.items ?? [];
    } catch {
        eligibleRegisters.value = [];
    } finally {
        loadingEligible.value = false;
    }
}

const { cancel: cancelEligibleSearch } = useDebouncedSearch(addRegistersSearch, () => {
    if (showAddRegistersModal.value) {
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

function submitAddRegisters(): void {
    if (selectedRegisterIds.value.length === 0) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/lotes-cte/${props.batch.id}/registros`,
        { register_ids: selectedRegisterIds.value },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                showAddRegistersModal.value = false;
            },
        },
    );
}
const registerModalDoc = ref<BatchDocument | null>(null);
const removeTargetDoc = ref<BatchDocument | null>(null);

const partyModal = ref<{
    doc: BatchDocument;
    role: 'sender' | 'destination';
} | null>(null);

const selectedCompanyId = ref<string | number | null>(null);
const selectedCityId = ref<string | number | null>(null);
const selectedCityLabel = ref('');
const selectedCitySublabel = ref('');

const companyOptions = computed<SearchSelectOption[]>(() =>
    props.companies.map((c) => ({
        value: c.id,
        label: c.name,
        sublabel: `CNPJ ${c.cnpj}${c.city ? ` · ${c.city}/${c.state || ''}` : ''}`,
        keywords: `${c.cnpj} ${c.city ?? ''} ${c.state ?? ''}`,
    })),
);

function mapRemoteCities(data: unknown): SearchSelectOption[] {
    const raw = (data as { cities?: Array<{ id: number; name: string; uf: string; ibge_code: string }> })?.cities ?? [];
    return raw.map((city) => ({
        value: city.id,
        label: `${city.name} / ${city.uf}`,
        sublabel: `IBGE ${city.ibge_code}`,
    }));
}

function openPartyModal(doc: BatchDocument, role: 'sender' | 'destination'): void {
    partyModal.value = { doc, role };
    if (role === 'sender') {
        selectedCompanyId.value = doc.confirmed_sender.company_id ?? null;
        selectedCityId.value = null;
        selectedCityLabel.value = '';
        selectedCitySublabel.value = '';
    } else {
        selectedCompanyId.value = doc.confirmed_destination.company_id ?? null;
        selectedCityId.value = doc.confirmed_destination.city_id ?? null;
        selectedCityLabel.value = doc.confirmed_destination.city_name
            ? `${doc.confirmed_destination.city_name} / ${doc.confirmed_destination.city_uf || ''}`
            : '';
        selectedCitySublabel.value = doc.confirmed_destination.city_ibge
            ? `IBGE ${doc.confirmed_destination.city_ibge}`
            : '';
    }
}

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

function submitRemoveDocument(): void {
    if (!removeTargetDoc.value) {
        return;
    }
    busy.value = true;
    router.delete(`/app/emissoes/lotes-cte/${props.batch.id}/documentos/${removeTargetDoc.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            removeTargetDoc.value = null;
        },
    });
}

async function onDestinationCompanyChange(companyId: string | number | null): Promise<void> {
    selectedCompanyId.value = companyId;
    if (partyModal.value?.role !== 'destination' || !companyId || selectedCityId.value) {
        return;
    }
    const company = props.companies.find((c) => c.id === Number(companyId));
    if (!company?.ibge_code) {
        return;
    }
    try {
        const { data } = await axios.get<{ cities?: Array<{ id: number; name: string; uf: string; ibge_code: string }> }>(
            '/app/api/cities/search',
            { params: { q: company.ibge_code } },
        );
        const match = data.cities?.find((c) => c.ibge_code === company.ibge_code);
        if (match) {
            selectedCityId.value = match.id;
            selectedCityLabel.value = `${match.name} / ${match.uf}`;
            selectedCitySublabel.value = `IBGE ${match.ibge_code}`;
        }
    } catch {
        // Silent fallback
    }
}

function submitResolveParty(): void {
    if (!partyModal.value || !selectedCompanyId.value) {
        return;
    }
    if (partyModal.value.role === 'destination' && !selectedCityId.value) {
        return;
    }
    busy.value = true;
    router.post(
        `/app/emissoes/lotes-cte/${props.batch.id}/documentos/${partyModal.value.doc.id}/conciliar-parte`,
        {
            role: partyModal.value.role,
            company_id: Number(selectedCompanyId.value),
            city_id: partyModal.value.role === 'destination' && selectedCityId.value ? Number(selectedCityId.value) : null,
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
                </div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">Lote de CT-e #{{ props.batch.id }}</h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Criado por {{ props.batch.creator_name }} em {{ props.batch.created_at || '—' }}
                    <template v-if="props.batch.approved_at"> · Aprovado por {{ props.batch.approver_name }} em {{ props.batch.approved_at }}</template>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="props.batch.can.add_registers"
                    type="button"
                    class="va-btn"
                    @click="openAddRegistersModal"
                >
                    <Plus class="h-3.5 w-3.5" />
                    <span>Incluir registros</span>
                </button>
                <button
                    v-if="props.batch.status === 'draft'"
                    type="button"
                    class="va-btn va-btn-good"
                    :disabled="!props.batch.can.approve"
                    @click="showApproveModal = true"
                >
                    Aprovar lote
                </button>
                <Link
                    v-if="props.batch.status !== 'draft' && !props.batch.ciots.some((c) => c.status !== 'canceled')"
                    :href="`/app/emissoes/ciot/novo?batch=${props.batch.id}`"
                    class="va-btn va-btn-good no-underline"
                >
                    Gerar CIOT
                </Link>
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

        <div v-if="copyFeedback" class="va-note va-note-good mb-3.5">
            {{ copyFeedback }}
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--line)] px-4.5 py-3">
                <h2 class="m-0 text-[15px] font-semibold">Documentos do lote ({{ props.batch.documents.length }})</h2>
                <div v-if="props.batch.documents.length > 0" class="flex flex-wrap items-center gap-1.5">
                    <button type="button" class="va-btn va-btn-sm" title="Copiar planilha dos registros como imagem PNG" @click="copyBatchAsImage">
                        <Camera class="h-3.5 w-3.5" />
                        <span>Copiar imagem</span>
                    </button>
                    <button type="button" class="va-btn va-btn-sm" title="Copiar placas separadas por ponto e vírgula para buscar em Registros" @click="copyBatchPlates">
                        <Copy class="h-3.5 w-3.5" />
                        <span>Copiar placas (;)</span>
                    </button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr v-if="props.batch.status === 'draft'">
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Placa</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Conferência</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Origem</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Seguradora no registro</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Remetente confirmado</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Destino no registro</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Destinatário / tomador confirmado</th>
                            <th class="px-3 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Pendências</th>
                            <th class="px-3 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                        <tr v-else>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CT-e / Placa</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Origem → Destino</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Chave / Detalhe</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-if="props.batch.status === 'draft'">
                            <tr v-for="doc in props.batch.documents" :key="doc.id" class="border-b border-[var(--line)] align-top last:border-b-0 hover:bg-[var(--soft)]">
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <b class="mono block text-[12px]">{{ doc.plate }}</b>
                                    <small class="text-[10px] text-[var(--muted)]">Remoção #{{ doc.register_id || '—' }}</small>
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <StatusPill :tone="doc.review_tone" :label="doc.review_label" />
                                </td>
                                <td class="px-3 py-3 text-[11px] font-medium">{{ doc.origin_city }}</td>
                                <td class="max-w-[180px] px-3 py-3 text-[11px] text-[var(--text)]">{{ doc.insurance }}</td>
                                <td class="max-w-[200px] px-3 py-3 text-[11px]">
                                    <template v-if="doc.confirmed_sender.name">
                                        <b class="block text-[var(--text)]">{{ doc.confirmed_sender.name }}</b>
                                        <small class="mono block text-[10px] text-[var(--muted)]">CNPJ {{ doc.confirmed_sender.cnpj || '—' }}</small>
                                    </template>
                                    <span v-else class="text-[11px] font-medium text-[var(--bad-text)]">Não reconhecido</span>
                                </td>
                                <td class="px-3 py-3 text-[11px]">{{ doc.destination_city }}</td>
                                <td class="max-w-[210px] px-3 py-3 text-[11px]">
                                    <template v-if="doc.confirmed_destination.name">
                                        <b class="block text-[var(--text)]">{{ doc.confirmed_destination.name }}</b>
                                        <small class="mono block text-[10px] text-[var(--muted)]">
                                            CNPJ {{ doc.confirmed_destination.cnpj || '—' }}
                                            <template v-if="doc.confirmed_destination.city_name">
                                                · {{ doc.confirmed_destination.city_name }}/{{ doc.confirmed_destination.city_uf }}
                                            </template>
                                        </small>
                                    </template>
                                    <span v-else class="text-[11px] font-medium text-[var(--bad-text)]">Não reconhecido</span>
                                </td>
                                <td class="max-w-[180px] px-3 py-3 text-[10px]">
                                    <template v-if="doc.review_errors.length > 0">
                                        <div v-for="(err, idx) in doc.review_errors" :key="idx" class="text-[var(--bad-text)]">{{ err }}</div>
                                    </template>
                                    <span v-else class="text-[var(--muted)]">—</span>
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <button type="button" class="va-btn va-btn-sm" @click="openPartyModal(doc, 'sender')">
                                            <ArrowLeftRight class="h-3 w-3 text-[var(--warn-text)]" />
                                            <span>Conciliar remetente</span>
                                        </button>
                                        <button type="button" class="va-btn va-btn-sm" @click="openPartyModal(doc, 'destination')">
                                            <ArrowLeftRight class="h-3 w-3 text-[var(--warn-text)]" />
                                            <span>Conciliar destino</span>
                                        </button>
                                        <button
                                            v-if="doc.register_detail"
                                            type="button"
                                            class="va-btn va-btn-sm"
                                            title="Ver dados do registro de remoção"
                                            @click="registerModalDoc = doc"
                                        >
                                            <Eye class="h-3 w-3 text-[var(--accent)]" />
                                            <span>Ver registro</span>
                                        </button>
                                        <button
                                            v-if="doc.can_remove"
                                            type="button"
                                            class="va-btn va-btn-danger va-btn-sm"
                                            title="Retirar este registro do lote"
                                            @click="removeTargetDoc = doc"
                                        >
                                            <MinusCircle class="h-3 w-3" />
                                            <span>Retirar do lote</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>

                        <template v-else>
                            <tr v-for="doc in props.batch.documents" :key="doc.id" class="border-b border-[var(--line)] last:border-b-0">
                                <td class="px-3.5 py-3">
                                    <b class="mono block text-[12px]">{{ doc.cte_number || `Doc #${doc.id}` }}</b>
                                    <small class="text-[10px] text-[var(--muted)]">Placa {{ doc.plate }} · Remoção #{{ doc.register_id || '—' }}</small>
                                </td>
                                <td class="px-3.5 py-3"><StatusPill :tone="doc.review_tone" :label="doc.status_label" /></td>
                                <td class="px-3.5 py-3 text-[11px]">{{ doc.origin_city }} → {{ doc.destination_city }}</td>
                                <td class="px-3.5 py-3 text-[11px]">
                                    <div v-if="doc.access_key" class="mono text-[10px] text-[var(--muted)]">{{ doc.access_key }}</div>
                                    <small v-if="doc.error_message" class="text-[10px] text-[var(--bad-text)]">{{ doc.error_message }}</small>
                                </td>
                                <td class="px-3.5 py-3">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <button v-if="doc.register_detail" type="button" class="va-btn va-btn-sm" @click="registerModalDoc = doc">
                                            <Eye class="h-3 w-3" />
                                            <span>Ver registro</span>
                                        </button>
                                        <Link :href="`/app/emissoes/cte/${doc.id}`" class="va-btn va-btn-sm no-underline">Abrir CT-e</Link>
                                    </div>
                                </td>
                            </tr>
                        </template>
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
            :open="removeTargetDoc !== null"
            eyebrow="Retirar registro do lote"
            :title="`Retirar placa ${removeTargetDoc?.plate ?? ''} do Lote #${props.batch.id}`"
            subtitle="Remove este rascunho de CT-e do lote sem excluir a remoção original."
            confirm-label="Retirar do lote"
            confirm-variant="danger"
            :loading="busy"
            @close="removeTargetDoc = null"
            @confirm="submitRemoveDocument"
        />

        <ConfirmModal
            :open="registerModalDoc !== null"
            eyebrow="Detalhes da remoção"
            :title="`Registro #${registerModalDoc?.register_detail?.id ?? ''} · Placa ${registerModalDoc?.plate ?? ''}`"
            max-width="md"
            @close="registerModalDoc = null"
        >
            <div v-if="registerModalDoc?.register_detail" class="grid grid-cols-2 gap-3.5 text-[12px]">
                <div><span class="block text-[10px] text-[var(--muted)]">ID Veículo</span><b class="mono">{{ registerModalDoc.register_detail.vehicle_id || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Placa</span><b class="mono">{{ registerModalDoc.register_detail.vehicle_plate || '—' }}</b></div>
                <div class="col-span-2"><span class="block text-[10px] text-[var(--muted)]">Modelo</span><b>{{ registerModalDoc.register_detail.vehicle_model || '—' }}</b></div>
                <div class="col-span-2"><span class="block text-[10px] text-[var(--muted)]">Seguradora</span><b>{{ registerModalDoc.register_detail.insurance || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Origem</span><b>{{ registerModalDoc.register_detail.origin_city || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Destino</span><b>{{ registerModalDoc.register_detail.destination_city || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Valor FIPE</span><b class="mono">{{ formatBRL(registerModalDoc.register_detail.fipe_value) }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Valor frete</span><b class="mono">{{ formatBRL(registerModalDoc.register_detail.value) }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Código pagamento</span><b class="mono">{{ registerModalDoc.register_detail.payment_code || '—' }}</b></div>
                <div><span class="block text-[10px] text-[var(--muted)]">Situação</span><b>{{ registerModalDoc.register_detail.status }}</b></div>
            </div>
            <template #footer>
                <Link
                    v-if="registerModalDoc?.register_detail"
                    :href="`/app/operacional/registros/${registerModalDoc.register_detail.id}`"
                    class="va-btn no-underline"
                >
                    <ExternalLink class="h-3.5 w-3.5" />
                    <span>Abrir registro</span>
                </Link>
                <button type="button" class="va-btn va-btn-primary" @click="registerModalDoc = null">Fechar</button>
            </template>
        </ConfirmModal>

        <ConfirmModal
            :open="partyModal !== null"
            eyebrow="CompanyFiscalAlias"
            :title="`Conciliar ${partyModal?.role === 'sender' ? 'remetente' : 'destinatário / pátio'}`"
            :subtitle="
                partyModal?.role === 'sender'
                    ? `Seguradora no registro: ${partyModal.doc.insurance}`
                    : `Destino no registro: ${partyModal?.doc.destination_city ?? ''}`
            "
            confirm-label="Salvar alias"
            :loading="busy"
            @close="partyModal = null"
            @confirm="submitResolveParty"
        >
            <div class="flex flex-col gap-3.5">
                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">
                        {{ partyModal?.role === 'sender' ? 'Empresa remetente *' : 'Empresa destinatária (pátio) *' }}
                    </label>
                    <SearchSelect
                        :model-value="selectedCompanyId"
                        :options="companyOptions"
                        placeholder="Pesquisar empresa por nome, CNPJ ou cidade..."
                        search-placeholder="Digite nome, CNPJ ou cidade..."
                        @update:model-value="onDestinationCompanyChange($event)"
                    />
                </div>
                <div v-if="partyModal?.role === 'destination'" class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Município efetivo do destino *</label>
                    <SearchSelect
                        v-model="selectedCityId"
                        remote-url="/app/api/cities/search"
                        :remote-mapper="mapRemoteCities"
                        :initial-label="selectedCityLabel"
                        :initial-sublabel="selectedCitySublabel"
                        placeholder="Pesquisar município por nome ou IBGE..."
                        search-placeholder="Digite o nome da cidade ou IBGE..."
                    />
                </div>
            </div>
        </ConfirmModal>

        <ConfirmModal
            :open="showAddRegistersModal"
            title="Incluir registros no lote"
            subtitle="Os novos CT-es serão adicionados em rascunho para revisão antes da transmissão."
            :confirm-label="`Incluir (${selectedRegisterIds.length})`"
            :loading="busy"
            @close="showAddRegistersModal = false"
            @confirm="submitAddRegisters"
        >
            <div class="flex flex-col gap-2.5">
                <div class="flex gap-1.5">
                    <input
                        v-model="addRegistersSearch"
                        type="text"
                        placeholder="Buscar por placa, ID ou código do veículo..."
                        class="va-input text-[11px]"
                        @keyup.enter="fetchEligibleRegisters"
                    />
                    <button type="button" class="va-btn va-btn-sm shrink-0" :disabled="loadingEligible" @click="fetchEligibleRegisters">
                        Buscar
                    </button>
                </div>
                <div class="max-h-[240px] overflow-y-auto rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-1.5">
                    <label
                        v-for="reg in eligibleRegisters"
                        :key="reg.id"
                        class="flex cursor-pointer items-start gap-2 rounded-[6px] px-2 py-1.5 text-[11px] hover:bg-[var(--surface)]"
                    >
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
                    </label>
                    <div v-if="!loadingEligible && eligibleRegisters.length === 0" class="py-4 text-center text-[11px] text-[var(--muted)]">
                        Nenhum registro elegível encontrado.
                    </div>
                </div>
            </div>
        </ConfirmModal>
    </AppShell>
</template>
