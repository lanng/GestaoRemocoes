<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { Calculator, Search } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import AnttFreightCalculator from '@/Components/AnttFreightCalculator.vue';
import SearchSelect, { type SearchSelectOption } from '@/Components/SearchSelect.vue';
import StepperNav from '@/Components/StepperNav.vue';
import StickySummary from '@/Components/StickySummary.vue';
import { formatBRL, formatPtbrNumber, parsePtbrNumber } from '@/lib/format';
import type { AnttCalculationResult, CompanyOption, FleetVehicleOption } from '@/types/fiscal';

interface CiotFormInitial {
    id: number;
    line: string;
    operation_type: string;
    payer_id: number | null;
    delivery_payer_id: number | null;
    additional_payers: string[];
    origin: { cep: string; cidade: string; uf: string; ibge: string };
    destination: { cep: string; cidade: string; uf: string; ibge: string };
    distance_km: string;
    freight_value: string;
    cargo_weight_kg: string;
    vehicle_ids: number[];
    travel_start_at: string;
    travel_end_at: string;
    indicators: {
        ind_alto_desempenho: boolean;
        ind_retorno_vazio: boolean;
        composicao_veicular: boolean;
    };
}

interface CiotBatchPrefill {
    batch_id: number;
    ranking?: string;
    warnings?: string[];
    origins?: Array<{ ibge_code: string; name: string; uf: string }>;
    line?: string;
    operation_type?: string;
    payer_id?: number | null;
    delivery_payer_id?: number | null;
    additional_payers?: string[];
    origin?: { cep: string; cidade: string; uf: string; ibge: string };
    destination?: { cep: string; cidade: string; uf: string; ibge: string };
    distance_km?: string;
    freight_value?: string;
    cargo_weight_kg?: string;
    travel_start_at?: string;
    travel_end_at?: string;
}

const props = defineProps<{
    ciot: CiotFormInitial | null;
    prefill?: CiotBatchPrefill | null;
    companies: CompanyOption[];
    vehicles: FleetVehicleOption[];
    cargo_types: Array<{ value: string; label: string }>;
    line_options: Array<{ value: string; label: string }>;
    defaults: {
        ind_alto_desempenho: boolean;
        ind_retorno_vazio: boolean;
        composicao_veicular: boolean;
        today: string;
        tomorrow: string;
    };
}>();

const isEdit = computed(() => props.ciot !== null);
const step = ref(1);
const cepLoading = ref<'origin' | 'destination' | null>(null);
const distanceLoading = ref(false);
const helperMessage = ref<string | null>(null);
const anttResult = ref<AnttCalculationResult | null>(null);

const form = useForm({
    cte_emission_batch_id: props.prefill?.batch_id ?? null,
    line: props.ciot?.line ?? props.prefill?.line ?? 'vehicle_removal',
    operation_type: props.ciot?.operation_type ?? props.prefill?.operation_type ?? 'lotation',
    payer_id: props.ciot?.payer_id ?? props.prefill?.payer_id ?? (props.companies[0]?.id ?? null),
    delivery_payer_id: props.ciot?.delivery_payer_id ?? props.prefill?.delivery_payer_id ?? (props.companies[0]?.id ?? null),
    additional_payers: props.ciot?.additional_payers ?? props.prefill?.additional_payers ?? ([] as string[]),
    origin: {
        cep: props.ciot?.origin.cep ?? props.prefill?.origin?.cep ?? '',
        cidade: props.ciot?.origin.cidade ?? props.prefill?.origin?.cidade ?? '',
        uf: props.ciot?.origin.uf ?? props.prefill?.origin?.uf ?? '',
        ibge: props.ciot?.origin.ibge ?? props.prefill?.origin?.ibge ?? '',
    },
    destination: {
        cep: props.ciot?.destination.cep ?? props.prefill?.destination?.cep ?? '',
        cidade: props.ciot?.destination.cidade ?? props.prefill?.destination?.cidade ?? '',
        uf: props.ciot?.destination.uf ?? props.prefill?.destination?.uf ?? '',
        ibge: props.ciot?.destination.ibge ?? props.prefill?.destination?.ibge ?? '',
    },
    distance_km: props.ciot?.distance_km ?? props.prefill?.distance_km ?? '',
    freight_value: props.ciot?.freight_value ?? props.prefill?.freight_value ?? '',
    cargo_weight_kg: props.ciot?.cargo_weight_kg ?? props.prefill?.cargo_weight_kg ?? '',
    vehicle_ids: props.ciot?.vehicle_ids ?? ([] as number[]),
    travel_start_at: props.ciot?.travel_start_at ?? props.prefill?.travel_start_at ?? props.defaults.today,
    travel_end_at: props.ciot?.travel_end_at ?? props.prefill?.travel_end_at ?? props.defaults.tomorrow,
    indicators: {
        ind_alto_desempenho: props.ciot?.indicators.ind_alto_desempenho ?? props.defaults.ind_alto_desempenho,
        ind_retorno_vazio: props.ciot?.indicators.ind_retorno_vazio ?? props.defaults.ind_retorno_vazio,
        composicao_veicular: props.ciot?.indicators.composicao_veicular ?? props.defaults.composicao_veicular,
    },
    emit_now: false,
});

const companyOptions = computed<SearchSelectOption[]>(() =>
    props.companies.map((c) => ({
        value: c.id,
        label: c.name,
        sublabel: `CNPJ ${c.cnpj}${c.city ? ` · ${c.city}/${c.state || ''}` : ''}`,
        keywords: `${c.cnpj} ${c.city ?? ''} ${c.state ?? ''}`,
    })),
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

const batchOriginOptions = computed<SearchSelectOption[]>(() =>
    (props.prefill?.origins ?? []).map((city) => ({
        value: city.ibge_code,
        label: `${city.name} / ${city.uf}`,
        sublabel: `IBGE ${city.ibge_code}`,
        meta: { name: city.name, uf: city.uf, ibge: city.ibge_code },
    })),
);

function onCityAutocomplete(side: 'origin' | 'destination', opt: SearchSelectOption | null): void {
    if (!opt?.meta) {
        return;
    }
    form[side].cidade = String(opt.meta.name ?? '');
    form[side].uf = String(opt.meta.uf ?? '');
    form[side].ibge = String(opt.meta.ibge ?? '');
    if (form.origin.ibge.length === 7 && form.destination.ibge.length === 7) {
        void calculateDistance();
    }
}

const operationalProfile = computed(() => (form.line === 'tank_alcohol' ? 'tank_alcohol' : 'vehicle_removal'));

const availableVehicles = computed(() =>
    props.vehicles.filter((v) => !v.line || v.line === operationalProfile.value),
);

const selectedPayer = computed(() => props.companies.find((c) => c.id === form.payer_id) ?? null);

const additionalPayerCandidates = computed(() =>
    props.companies.filter((c) => c.id !== form.payer_id && c.cnpj),
);

const selectedVehiclesAxles = computed(() => {
    const sum = props.vehicles
        .filter((v) => form.vehicle_ids.includes(v.id))
        .reduce((acc, v) => acc + v.axles, 0);
    return [2, 3, 4, 5, 6, 7, 9].includes(sum) ? sum : 6;
});

watch(
    () => form.line,
    (newLine) => {
        if (newLine === 'tank_alcohol') {
            form.operation_type = 'lotation';
            form.additional_payers = [];
        }
    },
);

watch(
    () => form.payer_id,
    () => {
        if (selectedPayer.value) {
            form.additional_payers = form.additional_payers.filter((cnpj) => cnpj !== selectedPayer.value?.cnpj);
        }
    },
);

watch(
    () => form.delivery_payer_id,
    (id) => {
        const company = props.companies.find((c) => c.id === id);
        if (!company) {
            return;
        }
        if (company.city) {
            form.destination.cidade = company.city;
        }
        if (company.state) {
            form.destination.uf = company.state;
        }
        if (company.cep) {
            form.destination.cep = company.cep;
        }
        if (company.ibge_code) {
            form.destination.ibge = company.ibge_code;
        }
    },
);

function toggleAdditionalPayer(cnpj: string): void {
    const idx = form.additional_payers.indexOf(cnpj);
    if (idx >= 0) {
        form.additional_payers.splice(idx, 1);
    } else {
        form.additional_payers.push(cnpj);
    }
}

function toggleVehicle(id: number): void {
    const idx = form.vehicle_ids.indexOf(id);
    if (idx >= 0) {
        form.vehicle_ids.splice(idx, 1);
    } else {
        form.vehicle_ids.push(id);
    }
    const chosen = props.vehicles.filter((v) => form.vehicle_ids.includes(v.id));
    form.indicators.composicao_veicular = chosen.length > 1 || chosen.some((v) => v.type === 'reboque');
}

async function lookupCep(side: 'origin' | 'destination'): Promise<void> {
    const cep = form[side].cep.replace(/\D/g, '');
    if (cep.length !== 8) {
        return;
    }
    cepLoading.value = side;
    helperMessage.value = null;
    try {
        const { data } = await axios.get<{ cidade: string; uf: string; ibge: string | null }>(`/app/api/cep/${cep}`);
        form[side].cidade = data.cidade || form[side].cidade;
        form[side].uf = data.uf || form[side].uf;
        if (data.ibge) {
            form[side].ibge = data.ibge;
        }
    } catch {
        helperMessage.value = 'Não foi possível consultar o CEP automaticamente. Preencha cidade/UF/IBGE manualmente.';
    } finally {
        cepLoading.value = null;
    }
}

async function calculateDistance(): Promise<void> {
    if (form.origin.ibge.length !== 7 || form.destination.ibge.length !== 7) {
        helperMessage.value = 'Informe os códigos IBGE (7 dígitos) de origem e destino para calcular a distância.';
        return;
    }
    distanceLoading.value = true;
    helperMessage.value = null;
    try {
        const { data } = await axios.post<{ distance_km: number }>('/app/api/cities/distance', {
            origin_ibge: form.origin.ibge,
            destination_ibge: form.destination.ibge,
        });
        form.distance_km = formatPtbrNumber(data.distance_km, 2);
    } catch (error: unknown) {
        if (axios.isAxiosError(error) && error.response?.data?.message) {
            helperMessage.value = String(error.response.data.message);
        }
    } finally {
        distanceLoading.value = false;
    }
}

const floorDeficit = computed(() => {
    if (!anttResult.value) {
        return 0;
    }
    const freight = parsePtbrNumber(form.freight_value);
    if (freight <= 0 || freight >= anttResult.value.minimum_freight) {
        return 0;
    }
    return Number((anttResult.value.minimum_freight - freight).toFixed(2));
});

const summaryRows = computed(() => {
    const rows = [
        { label: 'Operação', value: form.operation_type === 'lotation' ? 'Lotação' : 'Fracionada' },
        { label: 'Distância', value: form.distance_km ? `${form.distance_km} km` : '—', mono: true },
        { label: 'Peso', value: form.cargo_weight_kg ? `${form.cargo_weight_kg} kg` : '—', mono: true },
        { label: 'Veículos', value: `${form.vehicle_ids.length} selecionado(s)`, mono: true },
    ];
    if (anttResult.value) {
        rows.push({
            label: 'Piso ANTT',
            value: `${formatBRL(anttResult.value.minimum_freight)} (${floorDeficit.value > 0 ? 'B80' : 'OK'})`,
            mono: true,
        });
    }
    return rows;
});

function submit(emitNow: boolean): void {
    form.emit_now = emitNow;
    if (isEdit.value && props.ciot) {
        form.put(`/app/emissoes/ciot/${props.ciot.id}`);
    } else {
        form.post('/app/emissoes/ciot');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Editar CIOT #${props.ciot?.id}` : 'Novo CIOT'" />

    <AppShell
        active-module="ciot"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'CIOT', href: '/app/emissoes/ciot' },
            { label: isEdit ? `Editar #${props.ciot?.id}` : 'Novo CIOT' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    {{ isEdit ? `Editar CIOT #${props.ciot?.id}` : 'Novo CIOT' }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Preencha operação, rota com IBGE, frota e valide o piso mínimo ANTT antes de declarar.
                </p>
            </div>
            <Link href="/app/emissoes/ciot" class="va-btn no-underline">Cancelar</Link>
        </div>

        <div v-if="props.prefill" class="va-note va-note-info mb-4">
            <strong class="block">Pré-preenchido a partir do Lote #{{ props.prefill.batch_id }}</strong>
            <div v-if="props.prefill.ranking" class="mt-1 whitespace-pre-line">{{ props.prefill.ranking }}</div>
            <div v-for="(w, idx) in props.prefill.warnings || []" :key="idx" class="mt-1 text-[var(--warn-text)]">⚠ {{ w }}</div>
        </div>

        <StepperNav
            :current="step"
            :steps="[
                { id: 1, label: 'Operação e contratantes' },
                { id: 2, label: 'Rota, frota e piso ANTT' },
                { id: 3, label: 'Revisão e emissão' },
            ]"
            @select="step = $event"
        />

        <div class="grid grid-cols-1 items-start gap-4.5 lg:grid-cols-[minmax(0,1fr)_295px]">
            <form class="va-card p-6" @submit.prevent="submit(true)">
                <div v-if="helperMessage" class="va-note va-note-warn mb-4">
                    {{ helperMessage }}
                </div>

                <template v-if="step === 1">
                    <div class="va-eyebrow">CIOT · ETAPA 1 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Operação e contratantes</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Tanque de álcool opera sempre em Lotação; Fracionada exige contratantes adicionais sem repetir o pagante (regra B119).
                    </p>

                    <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Linha <span class="text-[var(--accent)]">*</span></label>
                            <select v-model="form.line" class="va-input">
                                <option v-for="opt in props.line_options" :key="opt.value" :value="opt.value">
                                    {{ opt.label }}
                                </option>
                            </select>
                            <small v-if="form.errors.line" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.line }}</small>
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Tipo de operação <span class="text-[var(--accent)]">*</span></label>
                            <select v-model="form.operation_type" class="va-input" :disabled="form.line === 'tank_alcohol'">
                                <option value="lotation">Lotação (um pátio)</option>
                                <option value="fractioned">Fracionada (mais de um pátio)</option>
                            </select>
                            <small v-if="form.line === 'tank_alcohol'" class="text-[10px] text-[var(--muted)]">
                                A linha do tanque opera sempre em lotação.
                            </small>
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Contratante (pátio pagante) <span class="text-[var(--accent)]">*</span></label>
                            <SearchSelect
                                :model-value="form.payer_id"
                                :options="companyOptions"
                                placeholder="Pesquisar contratante..."
                                search-placeholder="Digite nome, CNPJ ou cidade..."
                                @update:model-value="$event !== null && (form.payer_id = Number($event))"
                            />
                            <small v-if="form.errors.payer_id" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.payer_id }}</small>
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Destinatário (pátio final da entrega) <span class="text-[var(--accent)]">*</span></label>
                            <SearchSelect
                                :model-value="form.delivery_payer_id"
                                :options="companyOptions"
                                placeholder="Pesquisar destinatário..."
                                search-placeholder="Digite nome, CNPJ ou cidade..."
                                @update:model-value="$event !== null && (form.delivery_payer_id = Number($event))"
                            />
                            <small class="text-[10px] text-[var(--muted)]">Preenche automaticamente cidade, UF, CEP e IBGE do destino.</small>
                        </div>

                        <div v-if="form.operation_type === 'fractioned'" class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-[11px] font-semibold">
                                Contratantes adicionais (demais pátios da viagem · regra B119) <span class="text-[var(--accent)]">*</span>
                            </label>
                            <div class="grid grid-cols-1 gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 sm:grid-cols-2">
                                <label
                                    v-for="c in additionalPayerCandidates"
                                    :key="c.id"
                                    class="flex cursor-pointer items-start gap-2 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] p-2 text-[11px]"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="form.additional_payers.includes(c.cnpj)"
                                        class="mt-0.5 accent-[var(--accent)]"
                                        @change="toggleAdditionalPayer(c.cnpj)"
                                    />
                                    <div>
                                        <b class="block">{{ c.name }}</b>
                                        <small class="text-[10px] text-[var(--muted)]">{{ c.cnpj }} · {{ c.city }}/{{ c.state }}</small>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>
                </template>

                <template v-if="step === 2">
                    <div class="va-eyebrow">CIOT · ETAPA 2 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Rota, carga, frota e piso mínimo ANTT</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Exige IBGE de 7 dígitos, distância &gt; 0, exatamente 1 veículo automotor e datas até 90 dias.
                    </p>

                    <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                        <div class="rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-3.5">
                            <div class="va-eyebrow mb-2.5">Origem</div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div class="col-span-2 flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">CEP <span class="text-[var(--accent)]">*</span></label>
                                    <div class="flex gap-1.5">
                                        <input v-model="form.origin.cep" type="text" maxlength="9" required placeholder="00000-000" class="va-input mono" />
                                        <button type="button" class="va-btn va-btn-sm" :disabled="cepLoading === 'origin'" @click="lookupCep('origin')">
                                            <Search class="h-3.5 w-3.5" />
                                            <span>CEP</span>
                                        </button>
                                    </div>
                                    <small v-if="form.errors['origin.cep']" class="text-[10px] text-[var(--bad-text)]">{{ form.errors['origin.cep'] }}</small>
                                    <small v-else class="text-[10px] text-[var(--muted)]">Obrigatório para geração automática do MDF-e.</small>
                                </div>
                                <div class="col-span-2 flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">
                                        {{ batchOriginOptions.length > 0 ? 'Cidade de origem (registros do lote)' : 'Autocompletar cidade' }}
                                    </label>
                                    <SearchSelect
                                        v-if="batchOriginOptions.length > 0"
                                        :model-value="form.origin.ibge || null"
                                        :options="batchOriginOptions"
                                        placeholder="Selecione entre as origens do lote..."
                                        search-placeholder="Filtrar origens do lote..."
                                        @select="onCityAutocomplete('origin', $event)"
                                    />
                                    <SearchSelect
                                        v-else
                                        :model-value="form.origin.ibge || null"
                                        remote-url="/app/api/cities/search"
                                        :remote-mapper="mapRemoteCities"
                                        :initial-label="form.origin.cidade ? `${form.origin.cidade} / ${form.origin.uf}` : ''"
                                        :initial-sublabel="form.origin.ibge ? `IBGE ${form.origin.ibge}` : ''"
                                        placeholder="Pesquisar cidade ou IBGE..."
                                        search-placeholder="Digite o nome da cidade ou IBGE..."
                                        @select="onCityAutocomplete('origin', $event)"
                                    />
                                </div>
                                <div class="col-span-2 flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">Cidade <span class="text-[var(--accent)]">*</span></label>
                                    <input v-model="form.origin.cidade" type="text" class="va-input" />
                                </div>
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">UF <span class="text-[var(--accent)]">*</span></label>
                                    <input v-model="form.origin.uf" type="text" maxlength="2" class="va-input uppercase" />
                                </div>
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">IBGE (7d) <span class="text-[var(--accent)]">*</span></label>
                                    <input v-model="form.origin.ibge" type="text" maxlength="7" class="va-input mono" />
                                </div>
                            </div>
                        </div>

                        <div class="rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-3.5">
                            <div class="va-eyebrow mb-2.5">Destino</div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div class="col-span-2 flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">CEP (opcional)</label>
                                    <div class="flex gap-1.5">
                                        <input v-model="form.destination.cep" type="text" maxlength="9" placeholder="00000-000" class="va-input mono" />
                                        <button type="button" class="va-btn va-btn-sm" :disabled="cepLoading === 'destination'" @click="lookupCep('destination')">
                                            <Search class="h-3.5 w-3.5" />
                                            <span>CEP</span>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-span-2 flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">Autocompletar cidade</label>
                                    <SearchSelect
                                        :model-value="form.destination.ibge || null"
                                        remote-url="/app/api/cities/search"
                                        :remote-mapper="mapRemoteCities"
                                        :initial-label="form.destination.cidade ? `${form.destination.cidade} / ${form.destination.uf}` : ''"
                                        :initial-sublabel="form.destination.ibge ? `IBGE ${form.destination.ibge}` : ''"
                                        placeholder="Pesquisar cidade ou IBGE..."
                                        search-placeholder="Digite o nome da cidade ou IBGE..."
                                        @select="onCityAutocomplete('destination', $event)"
                                    />
                                </div>
                                <div class="col-span-2 flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">Cidade <span class="text-[var(--accent)]">*</span></label>
                                    <input v-model="form.destination.cidade" type="text" class="va-input" />
                                </div>
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">UF <span class="text-[var(--accent)]">*</span></label>
                                    <input v-model="form.destination.uf" type="text" maxlength="2" class="va-input uppercase" />
                                </div>
                                <div class="flex flex-col gap-1">
                                    <label class="text-[11px] font-semibold">IBGE (7d) <span class="text-[var(--accent)]">*</span></label>
                                    <input v-model="form.destination.ibge" type="text" maxlength="7" class="va-input mono" />
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Distância (km) <span class="text-[var(--accent)]">*</span></label>
                            <div class="flex gap-1.5">
                                <input v-model="form.distance_km" type="text" inputmode="decimal" placeholder="Ex: 574,20" class="va-input mono" />
                                <button type="button" class="va-btn va-btn-sm" :disabled="distanceLoading" @click="calculateDistance">
                                    <Calculator class="h-3.5 w-3.5" />
                                    <span>Calcular</span>
                                </button>
                            </div>
                            <small v-if="form.errors.distance_km" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.distance_km }}</small>
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Peso da carga (kg)</label>
                            <input v-model="form.cargo_weight_kg" type="text" inputmode="decimal" placeholder="Ex: 4.000,00" class="va-input mono" />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Início da viagem <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.travel_start_at" type="date" class="va-input" />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Fim da viagem <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.travel_end_at" type="date" class="va-input" />
                        </div>

                        <div class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-[11px] font-semibold">
                                Veículos da frota (1 automotor + reboques opcionais) <span class="text-[var(--accent)]">*</span>
                            </label>
                            <div class="grid grid-cols-1 gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 sm:grid-cols-2">
                                <label
                                    v-for="v in availableVehicles"
                                    :key="v.id"
                                    class="flex cursor-pointer items-start gap-2 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] p-2 text-[11px]"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="form.vehicle_ids.includes(v.id)"
                                        class="mt-0.5 accent-[var(--accent)]"
                                        @change="toggleVehicle(v.id)"
                                    />
                                    <div>
                                        <b class="mono">{{ v.plate }}</b> — {{ v.type }}
                                        <small class="block text-[10px] text-[var(--muted)]">{{ v.axles }} eixo(s) · {{ v.uf || '—' }}</small>
                                    </div>
                                </label>
                            </div>
                            <small v-if="form.errors.vehicle_ids" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.vehicle_ids }}</small>
                        </div>

                        <div v-if="form.operation_type === 'lotation'" class="md:col-span-2">
                            <label class="mb-1.5 block text-[11px] font-semibold">Indicadores operacionais (apenas Lotação)</label>
                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2 text-[11px] font-medium">
                                    <span>Alto desempenho</span>
                                    <input v-model="form.indicators.ind_alto_desempenho" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2 text-[11px] font-medium">
                                    <span>Retorno vazio</span>
                                    <input v-model="form.indicators.ind_retorno_vazio" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2 text-[11px] font-medium">
                                    <span>Composição veicular</span>
                                    <input v-model="form.indicators.composicao_veicular" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                                </label>
                            </div>
                        </div>

                        <div class="md:col-span-2">
                            <AnttFreightCalculator
                                :initial-distance-km="form.distance_km"
                                :initial-cargo-type="form.line === 'tank_alcohol' ? '08' : '05'"
                                :initial-composicao="form.indicators.composicao_veicular"
                                :initial-alto-desempenho="form.indicators.ind_alto_desempenho"
                                :initial-retorno-vazio="form.indicators.ind_retorno_vazio"
                                :initial-axles="selectedVehiclesAxles"
                                :initial-vehicle-ids="form.vehicle_ids"
                                :vehicles="props.vehicles"
                                :cargo-types="props.cargo_types"
                                :synced-from-parent="true"
                                :fractioned-hint="form.operation_type === 'fractioned'"
                                @calculated="anttResult = $event"
                                @apply="form.freight_value = $event.formatted"
                            />
                        </div>

                        <div class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-[11px] font-semibold">Valor do frete total da viagem (R$) <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.freight_value" type="text" inputmode="decimal" placeholder="Ex: 4.310,00" class="va-input mono" />
                            <small v-if="form.errors.freight_value" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.freight_value }}</small>
                            <div v-if="floorDeficit > 0 && anttResult" class="va-note va-note-warn mt-2">
                                <strong class="block">
                                    Valor abaixo do piso mínimo ANTT ({{ formatBRL(anttResult.minimum_freight) }} — diferença de {{ formatBRL(floorDeficit) }})
                                </strong>
                                A ANTT pode rejeitar o CIOT de lotação com erro <b>B80</b>. Aviso não-bloqueante.
                            </div>
                        </div>
                    </div>
                </template>

                <template v-if="step === 3">
                    <div class="va-eyebrow">CIOT · ETAPA 3 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Revisão antes da declaração ANTT</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Confira os dados. Você pode salvar como rascunho ou criar e emitir imediatamente na ANTT.
                    </p>

                    <div class="grid grid-cols-1 gap-x-6 gap-y-2 md:grid-cols-2">
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Linha</span>
                            <b>{{ props.line_options.find((l) => l.value === form.line)?.label }}</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Operação</span>
                            <b>{{ form.operation_type === 'lotation' ? 'Lotação' : 'Fracionada' }}</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Origem</span>
                            <b class="mono">{{ form.origin.cidade }}/{{ form.origin.uf }} ({{ form.origin.ibge }})</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Destino</span>
                            <b class="mono">{{ form.destination.cidade }}/{{ form.destination.uf }} ({{ form.destination.ibge }})</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Distância</span>
                            <b class="mono">{{ form.distance_km }} km</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Frete</span>
                            <b class="mono">R$ {{ form.freight_value }}</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Viagem</span>
                            <b class="mono">{{ form.travel_start_at }} → {{ form.travel_end_at }}</b>
                        </div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]">
                            <span class="text-[var(--muted)]">Veículos</span>
                            <b class="mono">{{ props.vehicles.filter((v) => form.vehicle_ids.includes(v.id)).map((v) => v.plate).join(' + ') || '—' }}</b>
                        </div>
                    </div>
                </template>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] pt-4">
                    <button
                        type="button"
                        class="va-btn"
                        @click="step > 1 ? (step -= 1) : $inertia.visit('/app/emissoes/ciot')"
                    >
                        {{ step === 1 ? 'Voltar' : 'Anterior' }}
                    </button>

                    <div class="flex flex-wrap gap-2">
                        <button v-if="step < 3" type="button" class="va-btn va-btn-primary" @click="step += 1">
                            Continuar
                        </button>
                        <template v-else>
                            <button type="button" class="va-btn" :disabled="form.processing" @click="submit(false)">
                                {{ isEdit ? 'Salvar alterações' : 'Salvar rascunho' }}
                            </button>
                            <button type="submit" class="va-btn va-btn-good" :disabled="form.processing">
                                {{ isEdit ? 'Salvar e emitir' : 'Criar e emitir' }}
                            </button>
                        </template>
                    </div>
                </div>
            </form>

            <StickySummary
                :route-value="`${form.origin.cidade || 'Origem'}, ${form.origin.uf || 'UF'} → ${form.destination.cidade || 'Destino'}, ${form.destination.uf || 'UF'}`"
                :rows="summaryRows"
                total-label="Frete total"
                :total-value="form.freight_value ? `R$ ${form.freight_value}` : 'R$ 0,00'"
                help-text="Apenas o código IBGE (7 dígitos) é enviado no payload ANTT; o CEP é usado para lookup e MDF-e."
            />
        </div>
    </AppShell>
</template>
