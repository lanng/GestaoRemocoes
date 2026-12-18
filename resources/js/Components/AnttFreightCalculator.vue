<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { Calculator, RefreshCw } from 'lucide-vue-next';
import PtbrInput from '@/Components/PtbrInput.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL, formatPtbrNumber, parsePtbrNumber } from '@/lib/format';
import type { AnttCalculationResult, FleetVehicleOption } from '@/types/fiscal';

const props = withDefaults(
    defineProps<{
        initialDistanceKm?: string | number;
        initialCargoType?: string;
        initialComposicao?: boolean;
        initialAltoDesempenho?: boolean;
        initialRetornoVazio?: boolean;
        initialAxles?: number;
        initialVehicleIds?: number[];
        vehicles?: FleetVehicleOption[];
        cargoTypes?: Array<{ value: string; label: string }>;
        originIbge?: string | null;
        destinationIbge?: string | null;
        syncedFromParent?: boolean;
        showApplyButton?: boolean;
        fractionedHint?: boolean;
    }>(),
    {
        initialDistanceKm: '',
        initialCargoType: '05',
        initialComposicao: false,
        initialAltoDesempenho: true,
        initialRetornoVazio: true,
        initialAxles: 6,
        initialVehicleIds: () => [],
        vehicles: () => [],
        cargoTypes: () => [],
        originIbge: null,
        destinationIbge: null,
        syncedFromParent: false,
        showApplyButton: true,
        fractionedHint: false,
    },
);

const emit = defineEmits<{
    apply: [payload: { minimum_freight: number; formatted: string; result: AnttCalculationResult }];
    calculated: [result: AnttCalculationResult | null];
}>();

const validAxles = [2, 3, 4, 5, 6, 7, 9];

const distanceKm = ref<string>(
    props.initialDistanceKm !== '' && props.initialDistanceKm !== null
        ? String(props.initialDistanceKm)
        : '',
);
const cargoType = ref<string>(props.initialCargoType);
const composicao = ref<boolean>(props.initialComposicao);
const altoDesempenho = ref<boolean>(props.initialAltoDesempenho);
const retornoVazio = ref<boolean>(props.initialRetornoVazio);
const axles = ref<number>(props.initialAxles);
const selectedVehicleIds = ref<number[]>([...props.initialVehicleIds]);

const localVehicles = ref<FleetVehicleOption[]>([...props.vehicles]);
const localCargoTypes = ref<Array<{ value: string; label: string }>>([...props.cargoTypes]);

const loading = ref(false);
const distanceLoading = ref(false);
const errorMessage = ref<string | null>(null);
const result = ref<AnttCalculationResult | null>(null);

const rawAxlesSum = computed(() =>
    localVehicles.value
        .filter((v) => selectedVehicleIds.value.includes(v.id))
        .reduce((sum, v) => sum + v.axles, 0),
);

watch(
    () => [props.initialDistanceKm, props.initialComposicao, props.initialAltoDesempenho, props.initialRetornoVazio, props.initialAxles, props.initialVehicleIds],
    ([d, comp, ad, rv, ax, vids]) => {
        if (!props.syncedFromParent) {
            return;
        }
        distanceKm.value = d !== undefined && d !== null ? String(d) : '';
        composicao.value = Boolean(comp);
        altoDesempenho.value = Boolean(ad);
        retornoVazio.value = Boolean(rv);
        if (typeof ax === 'number' && validAxles.includes(ax)) {
            axles.value = ax;
        }
        if (Array.isArray(vids)) {
            selectedVehicleIds.value = [...vids];
        }
    },
    { deep: true },
);

let debounceTimer: number | undefined;

function scheduleCalculate(): void {
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(() => {
        void calculate();
    }, 250);
}

async function calculate(): Promise<void> {
    const km = parsePtbrNumber(distanceKm.value);
    if (km <= 0) {
        result.value = null;
        emit('calculated', null);
        return;
    }

    loading.value = true;
    errorMessage.value = null;

    try {
        const { data } = await axios.post<AnttCalculationResult>('/app/api/antt-freight/calculate', {
            distance_km: km,
            axles: axles.value,
            cargo_type: cargoType.value,
            composicao: composicao.value,
            alto_desempenho: altoDesempenho.value,
            retorno_vazio: retornoVazio.value,
        });
        result.value = data;
        emit('calculated', data);
    } catch (error: unknown) {
        if (axios.isAxiosError(error) && error.response?.data?.message) {
            errorMessage.value = String(error.response.data.message);
        } else {
            errorMessage.value = 'Não foi possível calcular o piso mínimo ANTT.';
        }
        result.value = null;
        emit('calculated', null);
    } finally {
        loading.value = false;
    }
}

async function recalculateDistance(): Promise<void> {
    if (!props.originIbge || !props.destinationIbge) {
        return;
    }

    distanceLoading.value = true;
    errorMessage.value = null;

    try {
        const { data } = await axios.post<{ distance_km: number }>('/app/api/cities/distance', {
            origin_ibge: props.originIbge,
            destination_ibge: props.destinationIbge,
        });
        distanceKm.value = formatPtbrNumber(data.distance_km, 2);
        await calculate();
    } catch (error: unknown) {
        if (axios.isAxiosError(error) && error.response?.data?.message) {
            errorMessage.value = String(error.response.data.message);
        }
    } finally {
        distanceLoading.value = false;
    }
}

function toggleVehicle(id: number): void {
    const idx = selectedVehicleIds.value.indexOf(id);
    if (idx >= 0) {
        selectedVehicleIds.value.splice(idx, 1);
    } else {
        selectedVehicleIds.value.push(id);
    }

    const chosen = localVehicles.value.filter((v) => selectedVehicleIds.value.includes(v.id));
    const sum = chosen.reduce((acc, v) => acc + v.axles, 0);
    if (validAxles.includes(sum)) {
        axles.value = sum;
    }
    composicao.value = chosen.length > 1 || chosen.some((v) => v.type === 'reboque');
}

function applyFloor(): void {
    if (!result.value) {
        return;
    }
    emit('apply', {
        minimum_freight: result.value.minimum_freight,
        formatted: formatPtbrNumber(result.value.minimum_freight, 2),
        result: result.value,
    });
}

watch([distanceKm, cargoType, composicao, altoDesempenho, retornoVazio, axles], () => {
    scheduleCalculate();
});

watch(
    () => [props.originIbge, props.destinationIbge],
    ([o, d], [prevO, prevD]) => {
        if (!props.syncedFromParent && o && d && (o !== prevO || d !== prevD)) {
            void recalculateDistance();
        }
    },
);

onMounted(async () => {
    if (localCargoTypes.value.length === 0 || localVehicles.value.length === 0) {
        try {
            const { data } = await axios.get<{
                cargo_types: Array<{ value: string; label: string }>;
                vehicles: FleetVehicleOption[];
            }>('/app/api/antt-freight/bootstrap');
            if (localCargoTypes.value.length === 0) {
                localCargoTypes.value = data.cargo_types;
            }
            if (localVehicles.value.length === 0) {
                localVehicles.value = data.vehicles;
            }
        } catch {
            // Silent fallback if bootstrap endpoint fails
        }
    }

    if (parsePtbrNumber(distanceKm.value) > 0) {
        await calculate();
    } else if (!props.syncedFromParent && props.originIbge && props.destinationIbge) {
        await recalculateDistance();
    }
});
</script>

<template>
    <div class="rounded-[10px] border border-[#d5ddf5] bg-[#fbfcff] p-4">
        <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
            <div>
                <h3 class="m-0 flex items-center gap-1.5 text-[13px] font-semibold text-[var(--text)]">
                    <Calculator class="h-4 w-4 text-[var(--accent)]" />
                    <span>Piso Mínimo de Frete ANTT</span>
                </h3>
                <small class="mt-0.5 block text-[10px] text-[var(--muted)]">
                    {{ result?.portaria_name || 'Tabela vigente ANTT' }}
                    <template v-if="result?.effective_from"> · vigência {{ result.effective_from }}</template>
                    · Auxiliar de tela (não entra no XML fiscal do CT-e)
                </small>
            </div>
            <button
                type="button"
                class="va-btn va-btn-sm"
                :disabled="loading"
                @click="calculate"
            >
                <RefreshCw class="h-3.5 w-3.5" :class="loading ? 'animate-spin' : ''" />
                <span>{{ loading ? 'Calculando...' : 'Recalcular piso' }}</span>
            </button>
        </div>

        <div v-if="props.fractionedHint" class="va-note va-note-info mb-3">
            Operação <b>Fracionada</b>: a regra B80 da ANTT aplica-se a Lotação, mas a calculadora segue disponível como referência.
        </div>

        <div v-if="!props.syncedFromParent" class="mb-3 grid grid-cols-1 gap-3 md:grid-cols-[175px_1fr_130px]">
            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-[var(--text)]">Distância (km)</label>
                <div class="flex gap-1.5">
                    <PtbrInput
                        v-model="distanceKm"
                        mode="decimal"
                        suffix="km"
                        placeholder="574,20"
                    />
                    <button
                        v-if="props.originIbge && props.destinationIbge"
                        type="button"
                        class="va-btn va-btn-sm"
                        title="Recalcular distância rodoviária"
                        :disabled="distanceLoading"
                        @click="recalculateDistance"
                    >
                        <RefreshCw class="h-3.5 w-3.5" :class="distanceLoading ? 'animate-spin' : ''" />
                    </button>
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-[var(--text)]">Veículos da frota (opcional — soma eixos)</label>
                <div class="flex min-h-[36px] flex-wrap items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2 py-1">
                    <button
                        v-for="v in localVehicles"
                        :key="v.id"
                        type="button"
                        class="rounded-[5px] border px-2 py-0.5 text-[10px] font-medium transition-colors"
                        :class="
                            selectedVehicleIds.includes(v.id)
                                ? 'border-[#cfd8ff] bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--text)]'
                        "
                        @click="toggleVehicle(v.id)"
                    >
                        <span class="mono">{{ v.plate }}</span> ({{ v.axles }})
                    </button>
                    <span v-if="localVehicles.length === 0" class="text-[10px] text-[var(--muted)]">
                        Nenhum veículo ativo cadastrado
                    </span>
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-[var(--text)]">Eixos ANTT</label>
                <select v-model.number="axles" class="va-input">
                    <option v-for="a in validAxles" :key="a" :value="a">{{ a }} eixos</option>
                </select>
            </div>
        </div>

        <div v-else class="mb-3 grid grid-cols-1 gap-3 md:grid-cols-2">
            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-[var(--text)]">Eixos ANTT (derivado da frota ou ajuste manual)</label>
                <select v-model.number="axles" class="va-input">
                    <option v-for="a in validAxles" :key="a" :value="a">{{ a }} eixos</option>
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-[var(--text)]">Tipo de carga ANTT</label>
                <select v-model="cargoType" class="va-input">
                    <option v-for="ct in localCargoTypes" :key="ct.value" :value="ct.value">
                        {{ ct.label }}
                    </option>
                </select>
            </div>
        </div>

        <div v-if="rawAxlesSum === 8" class="va-note va-note-warn mb-3">
            <strong class="block">Soma da frota = 8 eixos (faixa inexistente na tabela ANTT)</strong>
            A tabela oficial da ANTT pula de 7 para 9 eixos. Confirme manualmente a faixa desejada no seletor acima.
        </div>

        <template v-if="!props.syncedFromParent">
            <div class="mb-3 flex flex-col gap-1">
                <label class="text-[11px] font-semibold text-[var(--text)]">Tipo de carga ANTT (12 categorias oficiais)</label>
                <select v-model="cargoType" class="va-input">
                    <option v-for="ct in localCargoTypes" :key="ct.value" :value="ct.value">
                        {{ ct.label }}
                    </option>
                </select>
            </div>

            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2 text-[11px] font-medium">
                    <span>Composição veicular</span>
                    <input v-model="composicao" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                </label>
                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2 text-[11px] font-medium">
                    <span>Alto desempenho</span>
                    <input v-model="altoDesempenho" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                </label>
                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-3 py-2 text-[11px] font-medium">
                    <span>Retorno vazio (92%)</span>
                    <input v-model="retornoVazio" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                </label>
            </div>
        </template>

        <div v-if="errorMessage" class="va-note va-note-bad mt-3">
            {{ errorMessage }}
        </div>

        <div v-if="result" class="mt-3 rounded-[8px] border border-[var(--line)] bg-[var(--surface)] p-3.5">
            <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2 border-b border-[var(--line)] pb-2">
                <StatusPill
                    :tone="result.source === 'live' ? 'good' : 'warn'"
                    :label="result.source === 'live' ? 'Oficial ANTT (ao vivo)' : 'Tabela local (fallback — ANTT indisponível)'"
                />
                <span class="text-[11px] text-[var(--muted)]">{{ result.table_label }}</span>
            </div>

            <div class="grid grid-cols-1 gap-x-4 gap-y-1 text-[11px] text-[var(--muted)] sm:grid-cols-2">
                <div>
                    CCD: <b class="mono text-[var(--text)]">R$ {{ formatPtbrNumber(result.ccd, 4) }}/km</b> ·
                    CC: <b class="mono text-[var(--text)]">{{ formatBRL(result.cc) }}</b>
                </div>
                <div>
                    Ida ({{ formatPtbrNumber(result.distance_km, 2) }} km × CCD + CC):
                    <b class="mono text-[var(--text)]">{{ formatBRL(result.outbound_value) }}</b>
                </div>
                <div>
                    Retorno vazio (92%):
                    <b class="mono text-[var(--text)]">
                        {{ result.retorno_vazio ? formatBRL(result.empty_return_value) : 'Não aplicado' }}
                    </b>
                </div>
                <div>
                    Cache local:
                    <b class="text-[var(--text)]">
                        {{ result.updated_local_cache ? 'Coeficiente sincronizado agora' : result.portaria_name }}
                    </b>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-[var(--line)] pt-3">
                <div>
                    <span class="block text-[10px] font-semibold tracking-[0.06em] text-[var(--muted)] uppercase">
                        Piso Mínimo ANTT
                    </span>
                    <strong class="mono text-[21px] font-bold tracking-[-0.6px] text-[var(--accent)]">
                        {{ formatBRL(result.minimum_freight) }}
                    </strong>
                </div>
                <button
                    v-if="props.showApplyButton"
                    type="button"
                    class="va-btn va-btn-primary va-btn-sm"
                    @click="applyFloor"
                >
                    Aplicar no valor do frete
                </button>
            </div>
        </div>
    </div>
</template>
