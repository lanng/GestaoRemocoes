<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { Calculator, CheckCircle2, Plus, Search, Trash2 } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import AnttFreightCalculator from '@/Components/AnttFreightCalculator.vue';
import SearchSelect, { type SearchSelectOption } from '@/Components/SearchSelect.vue';
import StepperNav from '@/Components/StepperNav.vue';
import StickySummary from '@/Components/StickySummary.vue';
import { formatBRL, formatPtbrNumber, parsePtbrNumber } from '@/lib/format';
import type { AnttCalculationResult, CompanyOption, FleetVehicleOption, MdfeDriverOption } from '@/types/fiscal';

interface EditingMdfe {
    id: number;
    mdfe_number: string | null;
    series: string | null;
    error_code: string | null;
    error_message: string | null;
    form: {
        line: string | null;
        cte_document_ids: number[];
        ciot_mode: 'existing' | 'new';
        ciot_id: number | null;
        driver_id: number | null;
        endorsements: Array<{ number: string }>;
        route_ufs: string[];
        general_cargo?: { type?: string; ncm?: string; weight_kg?: string };
        homologation_fixture?: boolean;
        fixture_insurer_name?: string | null;
        fixture_insurer_cnpj?: string | null;
        fixture_policy_number?: string | null;
    };
}

const props = defineProps<{
    batch_id: number | null;
    editing?: EditingMdfe | null;
    line_options: Array<{ value: string; label: string }>;
    eligible_ctes_by_line: Record<string, Array<{ id: number; label: string }>>;
    eligible_ciots_by_line: Record<string, Array<{ id: number; label: string }>>;
    drivers: MdfeDriverOption[];
    companies: CompanyOption[];
    vehicles: FleetVehicleOption[];
    cargo_types: Array<{ value: string; label: string }>;
    default_endorsement: string;
    is_homologation: boolean;
    defaults: {
        today: string;
        tomorrow: string;
        ind_alto_desempenho: boolean;
        ind_retorno_vazio: boolean;
        composicao_veicular: boolean;
    };
}>();

const isEditing = computed(() => Boolean(props.editing));
const isBatchMode = computed(() => props.batch_id !== null && !isEditing.value);
const step = ref(1);
const brUfs = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

const initialLine = props.editing?.form.line || 'vehicle_removal';
const initialEligibleCtes = props.eligible_ctes_by_line[initialLine] ?? [];
const initialRemovalDrivers = props.drivers.filter((d) => d.line === (initialLine === 'tank_alcohol' ? 'tank_alcohol' : 'vehicle_removal'));
const defaultRemovalDriver = initialRemovalDrivers.find((d) => d.is_default) ?? initialRemovalDrivers[0] ?? props.drivers[0] ?? null;

const prefillLoading = ref(false);
const prefillRanking = ref('');
const prefillWarnings = ref<string[]>([]);
const cepLoading = ref<'origin' | 'destination' | null>(null);
const distanceLoading = ref(false);
const anttResult = ref<AnttCalculationResult | null>(null);

const form = useForm({
    batch_id: props.batch_id,
    save_and_retry: false,
    line: initialLine,
    cte_document_ids: props.editing
        ? [...props.editing.form.cte_document_ids]
        : props.batch_id
          ? initialEligibleCtes.map((c) => c.id)
          : ([] as number[]),
    ciot_mode: (props.editing?.form.ciot_mode ?? 'existing') as 'existing' | 'new',
    ciot_id: props.editing ? props.editing.form.ciot_id : ((props.eligible_ciots_by_line[initialLine] ?? [])[0]?.id ?? null),
    new_ciot: {
        line: initialLine,
        operation_type: initialLine === 'tank_alcohol' ? 'lotation' : 'lotation',
        payer_id: props.companies[0]?.id ?? null,
        delivery_payer_id: props.companies[0]?.id ?? null,
        additional_payers: [] as string[],
        origin: { cep: '', cidade: '', uf: '', ibge: '' },
        destination: { cep: '', cidade: '', uf: '', ibge: '' },
        distance_km: '',
        freight_value: '',
        cargo_weight_kg: '',
        vehicle_ids: [] as number[],
        travel_start_at: props.defaults.today,
        travel_end_at: props.defaults.tomorrow,
        indicators: {
            ind_alto_desempenho: props.defaults.ind_alto_desempenho,
            ind_retorno_vazio: props.defaults.ind_retorno_vazio,
            composicao_veicular: props.defaults.composicao_veicular,
        },
    },
    general_cargo: {
        type: props.editing?.form.general_cargo?.type || '05',
        ncm: props.editing?.form.general_cargo?.ncm || '',
        weight_kg: props.editing?.form.general_cargo?.weight_kg || '',
    },
    driver_id: props.editing ? props.editing.form.driver_id : (defaultRemovalDriver?.id ?? null),
    route_ufs: props.editing ? [...props.editing.form.route_ufs] : ([] as string[]),
    endorsements:
        props.editing && props.editing.form.endorsements.length > 0
            ? props.editing.form.endorsements.map((e) => ({ number: e.number }))
            : [{ number: props.default_endorsement || '' }],
    homologation_fixture: Boolean(props.editing?.form.homologation_fixture),
    fixture_insurer_name: props.editing?.form.fixture_insurer_name || '',
    fixture_insurer_cnpj: props.editing?.form.fixture_insurer_cnpj || '',
    fixture_policy_number: props.editing?.form.fixture_policy_number || '',
});

const eligibleCtes = computed(() => props.eligible_ctes_by_line[form.line] ?? []);
const eligibleCiots = computed(() => props.eligible_ciots_by_line[form.line] ?? []);
const isSingleCte = computed(() => form.line !== 'vehicle_removal');

const operationalProfile = computed(() => (form.line === 'tank_alcohol' ? 'tank_alcohol' : 'vehicle_removal'));

const lineDrivers = computed(() => props.drivers.filter((d) => d.line === operationalProfile.value));

const availableVehicles = computed(() =>
    props.vehicles.filter((v) => !v.line || v.line === operationalProfile.value),
);

const companyOptions = computed<SearchSelectOption[]>(() =>
    props.companies.map((c) => ({
        value: c.id,
        label: c.name,
        sublabel: `CNPJ ${c.cnpj}${c.city ? ` · ${c.city}/${c.state || ''}` : ''}`,
        keywords: `${c.cnpj} ${c.city ?? ''} ${c.state ?? ''}`,
    })),
);

const selectedPayer = computed(() => props.companies.find((c) => c.id === form.new_ciot.payer_id) ?? null);
const additionalPayerCandidates = computed(() => props.companies.filter((c) => c.id !== form.new_ciot.payer_id && c.cnpj));

const selectedVehiclesAxles = computed(() => {
    const sum = props.vehicles
        .filter((v) => form.new_ciot.vehicle_ids.includes(v.id))
        .reduce((acc, v) => acc + v.axles, 0);
    return [2, 3, 4, 5, 6, 7, 9].includes(sum) ? sum : 6;
});

const floorDeficit = computed(() => {
    if (!anttResult.value) {
        return 0;
    }
    const freight = parsePtbrNumber(form.new_ciot.freight_value);
    if (freight <= 0 || freight >= anttResult.value.minimum_freight) {
        return 0;
    }
    return Number((anttResult.value.minimum_freight - freight).toFixed(2));
});

const selectedDriverName = computed(
    () => props.drivers.find((d) => d.id === form.driver_id)?.name ?? '—',
);

const selectedCiotLabel = computed(
    () => eligibleCiots.value.find((c) => c.id === form.ciot_id)?.label ?? 'Não selecionado',
);

function mapRemoteCities(data: unknown): SearchSelectOption[] {
    const raw = (data as { cities?: Array<{ ibge_code: string; name: string; uf: string }> })?.cities ?? [];
    return raw.map((city) => ({
        value: city.ibge_code,
        label: `${city.name} / ${city.uf}`,
        sublabel: `IBGE ${city.ibge_code}`,
        meta: { name: city.name, uf: city.uf, ibge: city.ibge_code },
    }));
}

async function fetchPrefillNewCiot(): Promise<void> {
    if (form.ciot_mode !== 'new' || form.cte_document_ids.length === 0) {
        return;
    }
    prefillLoading.value = true;
    try {
        const { data } = await axios.post<{
            ranking: string;
            warnings: string[];
            form: {
                operation_type: string;
                payer_id: number | null;
                delivery_payer_id: number | null;
                additional_payers: string[];
                origin: { cep: string; cidade: string; uf: string; ibge: string };
                destination: { cep: string; cidade: string; uf: string; ibge: string };
                distance_km: string;
                freight_value: string;
                cargo_weight_kg: string;
            };
        }>('/app/emissoes/mdfe/prefill-ciot', {
            cte_document_ids: form.cte_document_ids,
        });

        prefillRanking.value = data.ranking || '';
        prefillWarnings.value = data.warnings || [];
        form.new_ciot.line = form.line;
        form.new_ciot.operation_type = form.line === 'tank_alcohol' ? 'lotation' : data.form.operation_type;
        if (data.form.payer_id) {
            form.new_ciot.payer_id = data.form.payer_id;
        }
        if (data.form.delivery_payer_id) {
            form.new_ciot.delivery_payer_id = data.form.delivery_payer_id;
        }
        form.new_ciot.additional_payers = data.form.additional_payers || [];
        form.new_ciot.origin = { ...data.form.origin };
        form.new_ciot.destination = { ...data.form.destination };
        form.new_ciot.distance_km = data.form.distance_km || '';
        form.new_ciot.freight_value = data.form.freight_value || '';
        form.new_ciot.cargo_weight_kg = data.form.cargo_weight_kg || '';
    } catch {
        // Keep manual entry available if prefill fails
    } finally {
        prefillLoading.value = false;
    }
}

watch(
    () => form.line,
    (newLine) => {
        if (isBatchMode.value) {
            return;
        }
        form.cte_document_ids = [];
        form.ciot_id = eligibleCiots.value[0]?.id ?? null;
        form.driver_id = lineDrivers.value.find((d) => d.is_default)?.id ?? lineDrivers.value[0]?.id ?? null;
        form.new_ciot.line = newLine;
        if (newLine === 'tank_alcohol') {
            form.new_ciot.operation_type = 'lotation';
            form.new_ciot.additional_payers = [];
        }
        prefillRanking.value = '';
        prefillWarnings.value = [];
    },
);

watch(
    () => form.ciot_mode,
    (mode) => {
        if (mode === 'new') {
            void fetchPrefillNewCiot();
        }
    },
);

watch(
    () => form.new_ciot.payer_id,
    () => {
        if (selectedPayer.value) {
            form.new_ciot.additional_payers = form.new_ciot.additional_payers.filter(
                (cnpj) => cnpj !== selectedPayer.value?.cnpj,
            );
        }
    },
);

watch(
    () => form.new_ciot.delivery_payer_id,
    (id) => {
        const company = props.companies.find((c) => c.id === id);
        if (!company) {
            return;
        }
        if (company.city) {
            form.new_ciot.destination.cidade = company.city;
        }
        if (company.state) {
            form.new_ciot.destination.uf = company.state;
        }
        if (company.cep) {
            form.new_ciot.destination.cep = company.cep;
        }
        if (company.ibge_code) {
            form.new_ciot.destination.ibge = company.ibge_code;
        }
    },
);

function toggleCte(id: number): void {
    if (isSingleCte.value) {
        form.cte_document_ids = [id];
    } else {
        const idx = form.cte_document_ids.indexOf(id);
        if (idx >= 0) {
            form.cte_document_ids.splice(idx, 1);
        } else {
            form.cte_document_ids.push(id);
        }
    }
    if (form.ciot_mode === 'new') {
        void fetchPrefillNewCiot();
    }
}

function toggleNewCiotAdditionalPayer(cnpj: string): void {
    const idx = form.new_ciot.additional_payers.indexOf(cnpj);
    if (idx >= 0) {
        form.new_ciot.additional_payers.splice(idx, 1);
    } else {
        form.new_ciot.additional_payers.push(cnpj);
    }
}

function toggleNewCiotVehicle(id: number): void {
    const idx = form.new_ciot.vehicle_ids.indexOf(id);
    if (idx >= 0) {
        form.new_ciot.vehicle_ids.splice(idx, 1);
    } else {
        form.new_ciot.vehicle_ids.push(id);
    }
    const chosen = props.vehicles.filter((v) => form.new_ciot.vehicle_ids.includes(v.id));
    form.new_ciot.indicators.composicao_veicular = chosen.length > 1 || chosen.some((v) => v.type === 'reboque');
}

function onNewCiotCityChosen(side: 'origin' | 'destination', opt: SearchSelectOption | null): void {
    if (!opt?.meta) {
        return;
    }
    form.new_ciot[side].cidade = String(opt.meta.name ?? '');
    form.new_ciot[side].uf = String(opt.meta.uf ?? '');
    form.new_ciot[side].ibge = String(opt.meta.ibge ?? '');
    if (form.new_ciot.origin.ibge.length === 7 && form.new_ciot.destination.ibge.length === 7) {
        void calculateNewCiotDistance();
    }
}

async function lookupNewCiotCep(side: 'origin' | 'destination'): Promise<void> {
    const cep = form.new_ciot[side].cep.replace(/\D/g, '');
    if (cep.length !== 8) {
        return;
    }
    cepLoading.value = side;
    try {
        const { data } = await axios.get<{ cidade: string; uf: string; ibge: string | null }>(`/app/api/cep/${cep}`);
        form.new_ciot[side].cidade = data.cidade || form.new_ciot[side].cidade;
        form.new_ciot[side].uf = data.uf || form.new_ciot[side].uf;
        if (data.ibge) {
            form.new_ciot[side].ibge = data.ibge;
        }
    } finally {
        cepLoading.value = null;
    }
}

async function calculateNewCiotDistance(): Promise<void> {
    if (form.new_ciot.origin.ibge.length !== 7 || form.new_ciot.destination.ibge.length !== 7) {
        return;
    }
    distanceLoading.value = true;
    try {
        const { data } = await axios.post<{ distance_km: number }>('/app/api/cities/distance', {
            origin_ibge: form.new_ciot.origin.ibge,
            destination_ibge: form.new_ciot.destination.ibge,
        });
        form.new_ciot.distance_km = formatPtbrNumber(data.distance_km, 2);
    } finally {
        distanceLoading.value = false;
    }
}

function toggleUf(uf: string): void {
    const idx = form.route_ufs.indexOf(uf);
    if (idx >= 0) {
        form.route_ufs.splice(idx, 1);
    } else {
        form.route_ufs.push(uf);
    }
}

function submit(saveAndRetry = false): void {
    if (props.editing) {
        form.save_and_retry = saveAndRetry;
        form.put(`/app/emissoes/mdfe/${props.editing.id}`);
    } else {
        form.post('/app/emissoes/mdfe');
    }
}
</script>

<template>
    <Head
        :title="
            props.editing
                ? `Editar MDF-e ${props.editing.mdfe_number || '#' + props.editing.id}`
                : isBatchMode
                  ? `Emitir MDF-e · Lote #${props.batch_id}`
                  : 'Preparar MDF-e'
        "
    />

    <AppShell
        active-module="mdfe"
        :breadcrumbs="
            props.editing
                ? [
                      { label: 'Emissões' },
                      { label: 'MDF-e', href: '/app/emissoes/mdfe' },
                      { label: `MDF-e ${props.editing.mdfe_number || '#' + props.editing.id}`, href: `/app/emissoes/mdfe/${props.editing.id}` },
                      { label: 'Editar rejeitado' },
                  ]
                : isBatchMode
                  ? [
                        { label: 'Emissões' },
                        { label: 'Lotes de CT-e', href: '/app/emissoes/lotes-cte' },
                        { label: `Lote #${props.batch_id}`, href: `/app/emissoes/lotes-cte/${props.batch_id}` },
                        { label: 'Emitir MDF-e' },
                    ]
                  : [
                        { label: 'Emissões' },
                        { label: 'MDF-e', href: '/app/emissoes/mdfe' },
                        { label: 'Preparar MDF-e' },
                    ]
        "
    >
        <div class="mb-5 flex flex-wrap items-center justify-between gap-4">
            <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.7px]">
                {{
                    props.editing
                        ? `Editar MDF-e ${props.editing.mdfe_number || '#' + props.editing.id} (Série ${props.editing.series || '—'})`
                        : isBatchMode
                          ? `Emitir MDF-e · Lote #${props.batch_id}`
                          : 'Preparar MDF-e'
                }}
            </h1>
            <Link
                :href="
                    props.editing
                        ? `/app/emissoes/mdfe/${props.editing.id}`
                        : isBatchMode
                          ? `/app/emissoes/lotes-cte/${props.batch_id}`
                          : '/app/emissoes/mdfe'
                "
                class="va-btn no-underline"
            >
                {{ props.editing ? 'Voltar para o MDF-e' : isBatchMode ? 'Voltar para o lote' : 'Cancelar' }}
            </Link>
        </div>

        <div v-if="props.editing" class="va-note va-note-bad mb-4">
            <strong class="block">Rejeição SEFAZ ({{ props.editing.error_code || '—' }}) · mesmo número preservado</strong>
            {{ props.editing.error_message || 'Corrija os campos abaixo e salve ou reenvie mantendo o mesmo número e série.' }}
        </div>

        <!-- ==================== FLUXO SIMPLIFICADO (DENTRO DO LOTE) ==================== -->
        <div v-if="isBatchMode" class="grid grid-cols-1 items-start gap-4.5 lg:grid-cols-[minmax(0,1fr)_295px]">
            <form class="va-card p-6" @submit.prevent="submit()">
                <div class="va-eyebrow">MDF-E DO LOTE #{{ props.batch_id }} · EMISSÃO RÁPIDA</div>
                <h2 class="mt-1 mb-1 text-[16px] font-semibold">CIOT, motorista e averbação</h2>
                <p class="mt-0 mb-4 text-[12px] text-[var(--muted)]">
                    Todos os CT-es autorizados deste lote entram automaticamente e o percurso é intraestadual (SP).
                </p>

                <div class="va-note va-note-good mb-4 flex items-center gap-2">
                    <CheckCircle2 class="h-4 w-4 shrink-0" />
                    <span>
                        <b class="mono">{{ form.cte_document_ids.length }} CT-e(s) autorizado(s)</b> do Lote #{{ props.batch_id }} incluído(s) automaticamente neste MDF-e.
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-4">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">CIOT emitido da viagem <span class="text-[var(--accent)]">*</span></label>
                        <select v-model.number="form.ciot_id" class="va-input">
                            <option :value="null">Selecione um CIOT emitido...</option>
                            <option v-for="ciot in eligibleCiots" :key="ciot.id" :value="ciot.id">
                                {{ ciot.label }}
                            </option>
                        </select>
                        <small v-if="eligibleCiots.length === 0" class="text-[10px] text-[var(--warn-text)]">
                            Nenhum CIOT emitido encontrado para este lote.
                            <Link :href="`/app/emissoes/ciot/novo?batch=${props.batch_id}`" class="font-semibold underline">Gerar CIOT agora</Link>.
                        </small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Motorista do MDF-e <span class="text-[var(--accent)]">*</span></label>
                        <select v-model.number="form.driver_id" class="va-input">
                            <option v-for="d in lineDrivers" :key="d.id" :value="d.id">
                                {{ d.name }} ({{ d.cpf_masked }}){{ d.is_default ? ' · Padrão' : '' }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <label class="text-[11px] font-semibold">Averbações desta operação <span class="text-[var(--accent)]">*</span></label>
                            <button type="button" class="va-btn va-btn-sm" @click="form.endorsements.push({ number: '' })">
                                <Plus class="h-3.5 w-3.5" />
                                <span>Adicionar averbação</span>
                            </button>
                        </div>
                        <div class="flex flex-col gap-2">
                            <div
                                v-for="(end, idx) in form.endorsements"
                                :key="idx"
                                class="grid grid-cols-[1fr_32px] gap-2"
                            >
                                <input v-model="end.number" type="text" maxlength="40" placeholder="Número da averbação" class="va-input mono" />
                                <button
                                    type="button"
                                    class="grid h-9 w-8 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--bad-text)]"
                                    :disabled="form.endorsements.length <= 1"
                                    @click="form.endorsements.splice(idx, 1)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <template v-if="props.is_homologation">
                        <div>
                            <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2.5 text-[11px] font-medium">
                                <span>Usar dados sintéticos de seguro para homologação (tp_amb = 2)</span>
                                <input v-model="form.homologation_fixture" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                            </label>
                        </div>
                        <div v-if="form.homologation_fixture" class="grid grid-cols-1 gap-3 md:grid-cols-2">
                            <input v-model="form.fixture_insurer_name" type="text" maxlength="30" placeholder="Nome seguradora de teste *" class="va-input" />
                            <input v-model="form.fixture_insurer_cnpj" type="text" maxlength="14" placeholder="CNPJ seguradora (14d) *" class="va-input mono" />
                            <input v-model="form.fixture_policy_number" type="text" maxlength="20" placeholder="Apólice de teste *" class="va-input mono md:col-span-2" />
                        </div>
                    </template>
                </div>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] pt-4">
                    <Link :href="`/app/emissoes/lotes-cte/${props.batch_id}`" class="va-btn no-underline">Voltar</Link>
                    <button
                        type="submit"
                        class="va-btn va-btn-primary"
                        :disabled="form.processing || !form.ciot_id || form.cte_document_ids.length === 0"
                    >
                        Preparar e enfileirar MDF-e
                    </button>
                </div>
            </form>

            <StickySummary
                :rows="[
                    { label: 'Lote', value: `#${props.batch_id}`, mono: true },
                    { label: 'CT-es incluídos', value: `${form.cte_document_ids.length} (todos)`, mono: true },
                    { label: 'CIOT', value: selectedCiotLabel.split('·')[0].trim(), mono: true },
                    { label: 'Motorista', value: selectedDriverName },
                    { label: 'Percurso', value: 'Intraestadual (SP)' },
                    { label: 'Averbações', value: String(form.endorsements.length), mono: true },
                ]"
                total-label="Emissão direta"
                total-value="SEFAZ 58"
                help-text="Veículo, origem, destino, peso e valores são derivados automaticamente do CIOT e CT-es do lote."
            />
        </div>

        <!-- ==================== WIZARD COMPLETO (MDF-E AVULSO / INDEPENDENTE) ==================== -->
        <template v-else>
            <StepperNav
                :current="step"
                :steps="[
                    { id: 1, label: 'CT-es e CIOT' },
                    { id: 2, label: 'Motorista, percurso e seguro' },
                    { id: 3, label: 'Revisão e envio' },
                ]"
                @select="step = $event"
            />

            <div class="grid grid-cols-1 items-start gap-4.5 lg:grid-cols-[minmax(0,1fr)_295px]">
                <form class="va-card p-6" @submit.prevent="submit()">
                    <template v-if="step === 1">
                        <div class="va-eyebrow">MDF-E · ETAPA 1 DE 3</div>
                        <h2 class="mt-1 mb-1 text-[16px] font-semibold">CT-es autorizados e CIOT da operação</h2>
                        <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                            Você pode usar um CIOT já emitido ou criar e emitir o CIOT junto com este MDF-e (o CIOT é emitido primeiro na ANTT e vinculado automaticamente).
                        </p>

                        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                            <div class="flex flex-col gap-1">
                                <label class="text-[11px] font-semibold">Modalidade <span class="text-[var(--accent)]">*</span></label>
                                <select v-model="form.line" class="va-input">
                                    <option v-for="opt in props.line_options" :key="opt.value" :value="opt.value">
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-1">
                                <label class="text-[11px] font-semibold">CIOT da operação <span class="text-[var(--accent)]">*</span></label>
                                <select v-model="form.ciot_mode" class="va-input">
                                    <option value="existing">Usar um CIOT emitido e aberto</option>
                                    <option value="new">Criar e emitir um novo CIOT agora</option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-1 md:col-span-2">
                                <label class="text-[11px] font-semibold">
                                    CT-es do MDF-e ({{ isSingleCte ? 'exatamente 1' : '1 ou mais na ordem' }}) <span class="text-[var(--accent)]">*</span>
                                </label>
                                <div class="grid grid-cols-1 gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5">
                                    <label
                                        v-for="ct in eligibleCtes"
                                        :key="ct.id"
                                        class="flex cursor-pointer items-start gap-2 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] p-2.5 text-[11px]"
                                    >
                                        <input
                                            :type="isSingleCte ? 'radio' : 'checkbox'"
                                            :checked="form.cte_document_ids.includes(ct.id)"
                                            class="mt-0.5 accent-[var(--accent)]"
                                            @change="toggleCte(ct.id)"
                                        />
                                        <span>{{ ct.label }}</span>
                                    </label>
                                    <span v-if="eligibleCtes.length === 0" class="p-2 text-[11px] text-[var(--muted)]">
                                        Nenhum CT-e autorizado elegível encontrado para esta modalidade.
                                    </span>
                                </div>
                            </div>

                            <div v-if="form.ciot_mode === 'existing'" class="flex flex-col gap-1 md:col-span-2">
                                <label class="text-[11px] font-semibold">CIOT emitido e aberto <span class="text-[var(--accent)]">*</span></label>
                                <select v-model.number="form.ciot_id" class="va-input">
                                    <option :value="null">Selecione um CIOT emitido...</option>
                                    <option v-for="ciot in eligibleCiots" :key="ciot.id" :value="ciot.id">
                                        {{ ciot.label }}
                                    </option>
                                </select>
                            </div>

                            <!-- ==================== SUBFORMULÁRIO EMBUTIDO DE NOVO CIOT ==================== -->
                            <div v-else class="rounded-[10px] border border-[#cfd8ff] bg-[#fafbff] p-4.5 md:col-span-2">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div class="va-eyebrow">Novo CIOT integrado (emitido antes do MDF-e)</div>
                                        <small class="text-[10px] text-[var(--muted)]">
                                            {{ prefillLoading ? 'Pré-preenchendo a partir dos CT-es selecionados...' : 'Pré-preenchido automaticamente com base nos CT-es selecionados.' }}
                                        </small>
                                    </div>
                                    <button
                                        v-if="form.cte_document_ids.length > 0"
                                        type="button"
                                        class="va-btn va-btn-sm"
                                        :disabled="prefillLoading"
                                        @click="fetchPrefillNewCiot"
                                    >
                                        Recarregar dos CT-es
                                    </button>
                                </div>

                                <div v-if="prefillRanking || prefillWarnings.length > 0" class="va-note va-note-info mb-3.5">
                                    <div v-if="prefillRanking" class="whitespace-pre-line">{{ prefillRanking }}</div>
                                    <div v-for="(w, idx) in prefillWarnings" :key="idx" class="mt-1 text-[var(--warn-text)]">⚠ {{ w }}</div>
                                </div>

                                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                                    <div class="flex flex-col gap-1">
                                        <label class="text-[11px] font-semibold">Tipo de operação <span class="text-[var(--accent)]">*</span></label>
                                        <select v-model="form.new_ciot.operation_type" class="va-input" :disabled="form.line === 'tank_alcohol'">
                                            <option value="lotation">Lotação (um pátio)</option>
                                            <option value="fractioned">Fracionada (mais de um pátio)</option>
                                        </select>
                                    </div>

                                    <div class="flex flex-col gap-1">
                                        <label class="text-[11px] font-semibold">Período da viagem <span class="text-[var(--accent)]">*</span></label>
                                        <div class="grid grid-cols-2 gap-1.5">
                                            <input v-model="form.new_ciot.travel_start_at" type="date" class="va-input" />
                                            <input v-model="form.new_ciot.travel_end_at" type="date" class="va-input" />
                                        </div>
                                    </div>

                                    <div class="flex flex-col gap-1">
                                        <label class="text-[11px] font-semibold">Contratante (pagante) <span class="text-[var(--accent)]">*</span></label>
                                        <SearchSelect
                                            :model-value="form.new_ciot.payer_id"
                                            :options="companyOptions"
                                            placeholder="Pesquisar contratante..."
                                            search-placeholder="Nome, CNPJ ou cidade..."
                                            @update:model-value="$event !== null && (form.new_ciot.payer_id = Number($event))"
                                        />
                                    </div>

                                    <div class="flex flex-col gap-1">
                                        <label class="text-[11px] font-semibold">Destinatário (entrega) <span class="text-[var(--accent)]">*</span></label>
                                        <SearchSelect
                                            :model-value="form.new_ciot.delivery_payer_id"
                                            :options="companyOptions"
                                            placeholder="Pesquisar destinatário..."
                                            search-placeholder="Nome, CNPJ ou cidade..."
                                            @update:model-value="$event !== null && (form.new_ciot.delivery_payer_id = Number($event))"
                                        />
                                    </div>

                                    <div v-if="form.new_ciot.operation_type === 'fractioned'" class="flex flex-col gap-1 md:col-span-2">
                                        <label class="text-[11px] font-semibold">Contratantes adicionais (Fracionada · B119) <span class="text-[var(--accent)]">*</span></label>
                                        <div class="grid grid-cols-1 gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--surface)] p-2.5 sm:grid-cols-2">
                                            <label
                                                v-for="c in additionalPayerCandidates"
                                                :key="c.id"
                                                class="flex cursor-pointer items-start gap-2 rounded-[6px] border border-[var(--line)] bg-[var(--bg)] p-2 text-[11px]"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :checked="form.new_ciot.additional_payers.includes(c.cnpj)"
                                                    class="mt-0.5 accent-[var(--accent)]"
                                                    @change="toggleNewCiotAdditionalPayer(c.cnpj)"
                                                />
                                                <div>
                                                    <b class="block">{{ c.name }}</b>
                                                    <small class="text-[10px] text-[var(--muted)]">{{ c.cnpj }}</small>
                                                </div>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Origem -->
                                    <div class="rounded-[8px] border border-[var(--line)] bg-[var(--surface)] p-3">
                                        <div class="va-eyebrow mb-2">Origem</div>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div class="col-span-2 flex flex-col gap-1">
                                                <label class="text-[11px] font-semibold">CEP <span class="text-[var(--accent)]">*</span></label>
                                                <div class="flex gap-1.5">
                                                    <input v-model="form.new_ciot.origin.cep" type="text" maxlength="9" placeholder="00000-000" class="va-input mono" />
                                                    <button type="button" class="va-btn va-btn-sm" :disabled="cepLoading === 'origin'" @click="lookupNewCiotCep('origin')">
                                                        <Search class="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col-span-2 flex flex-col gap-1">
                                                <label class="text-[11px] font-semibold">Autocompletar cidade</label>
                                                <SearchSelect
                                                    :model-value="form.new_ciot.origin.ibge || null"
                                                    remote-url="/app/api/cities/search"
                                                    :remote-mapper="mapRemoteCities"
                                                    :initial-label="form.new_ciot.origin.cidade ? `${form.new_ciot.origin.cidade} / ${form.new_ciot.origin.uf}` : ''"
                                                    :initial-sublabel="form.new_ciot.origin.ibge ? `IBGE ${form.new_ciot.origin.ibge}` : ''"
                                                    placeholder="Pesquisar cidade ou IBGE..."
                                                    @select="onNewCiotCityChosen('origin', $event)"
                                                />
                                            </div>
                                            <input v-model="form.new_ciot.origin.cidade" type="text" placeholder="Cidade *" class="va-input col-span-2" />
                                            <input v-model="form.new_ciot.origin.uf" type="text" maxlength="2" placeholder="UF *" class="va-input uppercase" />
                                            <input v-model="form.new_ciot.origin.ibge" type="text" maxlength="7" placeholder="IBGE (7d) *" class="va-input mono" />
                                        </div>
                                    </div>

                                    <!-- Destino -->
                                    <div class="rounded-[8px] border border-[var(--line)] bg-[var(--surface)] p-3">
                                        <div class="va-eyebrow mb-2">Destino</div>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div class="col-span-2 flex flex-col gap-1">
                                                <label class="text-[11px] font-semibold">CEP</label>
                                                <div class="flex gap-1.5">
                                                    <input v-model="form.new_ciot.destination.cep" type="text" maxlength="9" placeholder="00000-000" class="va-input mono" />
                                                    <button type="button" class="va-btn va-btn-sm" :disabled="cepLoading === 'destination'" @click="lookupNewCiotCep('destination')">
                                                        <Search class="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col-span-2 flex flex-col gap-1">
                                                <label class="text-[11px] font-semibold">Autocompletar cidade</label>
                                                <SearchSelect
                                                    :model-value="form.new_ciot.destination.ibge || null"
                                                    remote-url="/app/api/cities/search"
                                                    :remote-mapper="mapRemoteCities"
                                                    :initial-label="form.new_ciot.destination.cidade ? `${form.new_ciot.destination.cidade} / ${form.new_ciot.destination.uf}` : ''"
                                                    :initial-sublabel="form.new_ciot.destination.ibge ? `IBGE ${form.new_ciot.destination.ibge}` : ''"
                                                    placeholder="Pesquisar cidade ou IBGE..."
                                                    @select="onNewCiotCityChosen('destination', $event)"
                                                />
                                            </div>
                                            <input v-model="form.new_ciot.destination.cidade" type="text" placeholder="Cidade *" class="va-input col-span-2" />
                                            <input v-model="form.new_ciot.destination.uf" type="text" maxlength="2" placeholder="UF *" class="va-input uppercase" />
                                            <input v-model="form.new_ciot.destination.ibge" type="text" maxlength="7" placeholder="IBGE (7d) *" class="va-input mono" />
                                        </div>
                                    </div>

                                    <div class="flex flex-col gap-1">
                                        <label class="text-[11px] font-semibold">Distância (km) <span class="text-[var(--accent)]">*</span></label>
                                        <div class="flex gap-1.5">
                                            <input v-model="form.new_ciot.distance_km" type="text" inputmode="decimal" placeholder="Ex: 326,00" class="va-input mono" />
                                            <button type="button" class="va-btn va-btn-sm" :disabled="distanceLoading" @click="calculateNewCiotDistance">
                                                <Calculator class="h-3.5 w-3.5" />
                                                <span>Calcular</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="flex flex-col gap-1">
                                        <label class="text-[11px] font-semibold">Peso da carga (kg)</label>
                                        <input v-model="form.new_ciot.cargo_weight_kg" type="text" inputmode="decimal" placeholder="Ex: 4.000,00" class="va-input mono" />
                                    </div>

                                    <div class="flex flex-col gap-1 md:col-span-2">
                                        <label class="text-[11px] font-semibold">Veículos da frota (1 automotor + reboques) <span class="text-[var(--accent)]">*</span></label>
                                        <div class="grid grid-cols-1 gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--surface)] p-2.5 sm:grid-cols-2">
                                            <label
                                                v-for="v in availableVehicles"
                                                :key="v.id"
                                                class="flex cursor-pointer items-start gap-2 rounded-[6px] border border-[var(--line)] bg-[var(--bg)] p-2 text-[11px]"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :checked="form.new_ciot.vehicle_ids.includes(v.id)"
                                                    class="mt-0.5 accent-[var(--accent)]"
                                                    @change="toggleNewCiotVehicle(v.id)"
                                                />
                                                <div>
                                                    <b class="mono">{{ v.plate }}</b> — {{ v.type }}
                                                    <small class="block text-[10px] text-[var(--muted)]">{{ v.axles }} eixo(s) · {{ v.uf || '—' }}</small>
                                                </div>
                                            </label>
                                        </div>
                                    </div>

                                    <div v-if="form.new_ciot.operation_type === 'lotation'" class="md:col-span-2">
                                        <label class="mb-1.5 block text-[11px] font-semibold">Indicadores operacionais (apenas Lotação)</label>
                                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                            <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2 text-[11px]">
                                                <span>Alto desempenho</span>
                                                <input v-model="form.new_ciot.indicators.ind_alto_desempenho" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                            </label>
                                            <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2 text-[11px]">
                                                <span>Retorno vazio</span>
                                                <input v-model="form.new_ciot.indicators.ind_retorno_vazio" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                            </label>
                                            <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2 text-[11px]">
                                                <span>Composição veicular</span>
                                                <input v-model="form.new_ciot.indicators.composicao_veicular" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                            </label>
                                        </div>
                                    </div>

                                    <div class="md:col-span-2">
                                        <AnttFreightCalculator
                                            :initial-distance-km="form.new_ciot.distance_km"
                                            :initial-cargo-type="form.line === 'tank_alcohol' ? '08' : '05'"
                                            :initial-composicao="form.new_ciot.indicators.composicao_veicular"
                                            :initial-alto-desempenho="form.new_ciot.indicators.ind_alto_desempenho"
                                            :initial-retorno-vazio="form.new_ciot.indicators.ind_retorno_vazio"
                                            :initial-axles="selectedVehiclesAxles"
                                            :initial-vehicle-ids="form.new_ciot.vehicle_ids"
                                            :vehicles="props.vehicles"
                                            :cargo-types="props.cargo_types"
                                            :synced-from-parent="true"
                                            :fractioned-hint="form.new_ciot.operation_type === 'fractioned'"
                                            @calculated="anttResult = $event"
                                            @apply="form.new_ciot.freight_value = $event.formatted"
                                        />
                                    </div>

                                    <div class="flex flex-col gap-1 md:col-span-2">
                                        <label class="text-[11px] font-semibold">Valor do frete do CIOT (R$) <span class="text-[var(--accent)]">*</span></label>
                                        <input v-model="form.new_ciot.freight_value" type="text" inputmode="decimal" placeholder="Ex: 3.536,69" class="va-input mono" />
                                        <div v-if="floorDeficit > 0 && anttResult" class="va-note va-note-warn mt-1.5">
                                            <strong class="block">
                                                Valor abaixo do piso mínimo ANTT ({{ formatBRL(anttResult.minimum_freight) }} — diferença de {{ formatBRL(floorDeficit) }})
                                            </strong>
                                            A ANTT pode rejeitar o CIOT de lotação com erro <b>B80</b>.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template v-if="step === 2">
                        <div class="va-eyebrow">MDF-E · ETAPA 2 DE 3</div>
                        <h2 class="mt-1 mb-1 text-[16px] font-semibold">Dados do MDF-e, motorista, percurso e seguro</h2>
                        <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                            Veículo, origem e destino são derivados automaticamente do CIOT selecionado ou recém-criado.
                        </p>

                        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                            <template v-if="form.line === 'general_cargo'">
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">Tipo da carga predominante <span class="text-[var(--accent)]">*</span></label>
                                    <select v-model="form.general_cargo.type" class="va-input">
                                        <option v-for="ct in props.cargo_types" :key="ct.value" :value="ct.value">{{ ct.label }}</option>
                                    </select>
                                </div>
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">NCM predominante (2 ou 8 dígitos, opcional)</label>
                                    <input v-model="form.general_cargo.ncm" type="text" class="va-input mono" />
                                </div>
                                <div v-if="form.ciot_mode === 'new'" class="flex flex-col gap-1 md:col-span-2">
                                    <label class="text-[11px] font-semibold">Peso real manual para o novo CIOT (kg, opcional)</label>
                                    <input v-model="form.general_cargo.weight_kg" type="text" inputmode="decimal" class="va-input mono" />
                                    <small class="text-[10px] text-[var(--muted)]">Fallback caso o CT-e não traga peso; se ambos existirem, devem coincidir exatamente.</small>
                                </div>
                            </template>

                            <div class="flex flex-col gap-1 md:col-span-2">
                                <label class="text-[11px] font-semibold">Motorista do MDF-e <span class="text-[var(--accent)]">*</span></label>
                                <select v-model.number="form.driver_id" class="va-input">
                                    <option v-for="d in lineDrivers" :key="d.id" :value="d.id">
                                        {{ d.name }} ({{ d.cpf_masked }}){{ d.is_default ? ' · Padrão' : '' }}
                                    </option>
                                </select>
                            </div>

                            <div class="flex flex-col gap-1 md:col-span-2">
                                <label class="text-[11px] font-semibold">UFs de percurso (obrigatório em viagens interestaduais)</label>
                                <div class="flex flex-wrap gap-1.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5">
                                    <button
                                        v-for="uf in brUfs"
                                        :key="uf"
                                        type="button"
                                        class="rounded-[5px] border px-2 py-0.5 text-[10px] font-semibold"
                                        :class="
                                            form.route_ufs.includes(uf)
                                                ? 'border-[#cfd8ff] bg-[var(--soft)] text-[var(--accent)]'
                                                : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)]'
                                        "
                                        @click="toggleUf(uf)"
                                    >
                                        {{ uf }}
                                    </button>
                                </div>
                            </div>

                            <div class="md:col-span-2">
                                <div class="mb-1.5 flex items-center justify-between">
                                    <label class="text-[11px] font-semibold">Averbações desta operação <span class="text-[var(--accent)]">*</span></label>
                                    <button type="button" class="va-btn va-btn-sm" @click="form.endorsements.push({ number: '' })">
                                        <Plus class="h-3.5 w-3.5" />
                                        <span>Adicionar averbação</span>
                                    </button>
                                </div>
                                <div class="flex flex-col gap-2">
                                    <div
                                        v-for="(end, idx) in form.endorsements"
                                        :key="idx"
                                        class="grid grid-cols-[1fr_32px] gap-2"
                                    >
                                        <input v-model="end.number" type="text" maxlength="40" placeholder="Número da averbação" class="va-input mono" />
                                        <button
                                            type="button"
                                            class="grid h-9 w-8 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--bad-text)]"
                                            :disabled="form.endorsements.length <= 1"
                                            @click="form.endorsements.splice(idx, 1)"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <template v-if="props.is_homologation">
                                <div class="md:col-span-2">
                                    <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2.5 text-[11px] font-medium">
                                        <span>Usar dados sintéticos de seguro para homologação (tp_amb = 2)</span>
                                        <input v-model="form.homologation_fixture" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                    </label>
                                </div>
                                <template v-if="form.homologation_fixture">
                                    <input v-model="form.fixture_insurer_name" type="text" maxlength="30" placeholder="Nome seguradora de teste *" class="va-input" />
                                    <input v-model="form.fixture_insurer_cnpj" type="text" maxlength="14" placeholder="CNPJ seguradora (14d) *" class="va-input mono" />
                                    <input v-model="form.fixture_policy_number" type="text" maxlength="20" placeholder="Apólice de teste *" class="va-input mono md:col-span-2" />
                                </template>
                            </template>
                        </div>
                    </template>

                    <template v-if="step === 3">
                        <div class="va-eyebrow">MDF-E · ETAPA 3 DE 3</div>
                        <h2 class="mt-1 mb-1 text-[16px] font-semibold">Revisão antes do enfileiramento</h2>
                        <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                            {{ form.ciot_mode === 'new' ? 'O sistema emitirá o novo CIOT na ANTT primeiro e, logo após, vinculará e enfileirará este MDF-e.' : 'Confira os dados antes de preparar e enviar para autorização na SEFAZ.' }}
                        </p>
                        <div class="grid grid-cols-1 gap-x-6 gap-y-2 md:grid-cols-2">
                            <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">Modalidade</span><b>{{ form.line }}</b></div>
                            <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">CT-es selecionados</span><b class="mono">{{ form.cte_document_ids.length }}</b></div>
                            <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">CIOT</span><b>{{ form.ciot_mode === 'new' ? 'Novo CIOT (emissão integrada)' : selectedCiotLabel.split('·')[0].trim() }}</b></div>
                            <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">Motorista</span><b>{{ selectedDriverName }}</b></div>
                            <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">UFs de percurso</span><b>{{ form.route_ufs.join(', ') || 'Intraestadual' }}</b></div>
                            <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">Averbações</span><b>{{ form.endorsements.length }}</b></div>
                        </div>
                    </template>

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] pt-4">
                        <button type="button" class="va-btn" @click="step > 1 ? (step -= 1) : $inertia.visit(props.editing ? `/app/emissoes/mdfe/${props.editing.id}` : '/app/emissoes/mdfe')">
                            {{ step === 1 ? 'Voltar' : 'Anterior' }}
                        </button>
                        <button v-if="step < 3" type="button" class="va-btn va-btn-primary" @click="step += 1">Continuar</button>
                        <div v-else class="flex flex-wrap items-center gap-2">
                            <template v-if="props.editing">
                                <button type="button" class="va-btn" :disabled="form.processing" @click="submit(false)">
                                    Salvar alterações
                                </button>
                                <button type="button" class="va-btn va-btn-primary" :disabled="form.processing" @click="submit(true)">
                                    Salvar e reenviar (mesmo número)
                                </button>
                            </template>
                            <button v-else type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                                {{ form.ciot_mode === 'new' ? 'Emitir CIOT e preparar MDF-e' : 'Preparar e enfileirar MDF-e' }}
                            </button>
                        </div>
                    </div>
                </form>

                <StickySummary
                    :route-value="
                        form.ciot_mode === 'new' && form.new_ciot.origin.cidade
                            ? `${form.new_ciot.origin.cidade}, ${form.new_ciot.origin.uf} → ${form.new_ciot.destination.cidade || 'Destino'}, ${form.new_ciot.destination.uf || 'UF'}`
                            : undefined
                    "
                    :rows="[
                        { label: 'Modalidade', value: props.line_options.find((l) => l.value === form.line)?.label || form.line },
                        { label: 'CT-es', value: `${form.cte_document_ids.length} selecionado(s)`, mono: true },
                        { label: 'CIOT', value: form.ciot_mode === 'new' ? 'Emitir junto' : 'Existente' },
                        { label: 'UFs percurso', value: form.route_ufs.join(', ') || 'Intraestadual' },
                        { label: 'Averbações', value: String(form.endorsements.length), mono: true },
                    ]"
                    :total-label="form.ciot_mode === 'new' ? 'Frete CIOT' : 'Emissão direta'"
                    :total-value="form.ciot_mode === 'new' && form.new_ciot.freight_value ? `R$ ${form.new_ciot.freight_value}` : 'SEFAZ 58'"
                    help-text="Ao criar um novo CIOT aqui, ele é emitido primeiro na ANTT e automaticamente vinculado ao MDF-e."
                />
            </div>
        </template>
    </AppShell>
</template>
