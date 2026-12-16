<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { Upload } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import AnttFreightCalculator from '@/Components/AnttFreightCalculator.vue';
import StickySummary from '@/Components/StickySummary.vue';
import { formatBRL, parsePtbrNumber } from '@/lib/format';
import type { AnttCalculationResult, FleetVehicleOption } from '@/types/fiscal';

const props = defineProps<{
    vehicles: FleetVehicleOption[];
    cargo_types: Array<{ value: string; label: string }>;
    defaults: { today: string; tomorrow: string };
}>();

const preview = ref<Record<string, unknown> | null>(null);
const previewError = ref<string | null>(null);
const previewLoading = ref(false);
const anttResult = ref<AnttCalculationResult | null>(null);

const form = useForm({
    files: [] as File[],
    freight_value: '',
    delivery_date: props.defaults.tomorrow,
    delivery_complements: {} as Record<string, string>,
    queue_now: false,
});

const missingFields = computed<string[]>(() => {
    const raw = preview.value?.delivery_missing_fields;
    return Array.isArray(raw) ? raw.map(String) : [];
});

const originIbge = computed<string | null>(() => {
    const rem = preview.value?.rem as Record<string, unknown> | undefined;
    return typeof rem?.ibge === 'string' ? rem.ibge : null;
});

const destinationIbge = computed<string | null>(() => {
    const delivery = preview.value?.delivery_party as Record<string, unknown> | undefined;
    if (typeof delivery?.ibge === 'string' && delivery.ibge.length === 7) {
        return delivery.ibge;
    }
    if (typeof form.delivery_complements.ibge === 'string' && form.delivery_complements.ibge.length === 7) {
        return form.delivery_complements.ibge;
    }
    return null;
});

async function onFilesSelected(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const files = input.files ? Array.from(input.files) : [];
    form.files = files;
    preview.value = null;
    previewError.value = null;

    if (files.length === 0) {
        return;
    }

    const fd = new FormData();
    files.forEach((f) => fd.append('files[]', f));
    previewLoading.value = true;

    try {
        const { data } = await axios.post<Record<string, unknown>>('/app/emissoes/cte/alcool/preview', fd);
        preview.value = data;
    } catch (error: unknown) {
        if (axios.isAxiosError(error) && error.response?.data?.message) {
            previewError.value = String(error.response.data.message);
        } else {
            previewError.value = 'Não foi possível validar os XMLs de NF-e.';
        }
    } finally {
        previewLoading.value = false;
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

function submit(queueNow: boolean): void {
    form.queue_now = queueNow;
    form.post('/app/emissoes/cte/alcool', { forceFormData: true });
}
</script>

<template>
    <Head title="Novo CT-e de álcool" />

    <AppShell
        active-module="cte"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'CT-e', href: '/app/emissoes/cte' },
            { label: 'Novo CT-e de álcool' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Novo CT-e de álcool (Tanque)
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Importe de 1 a 10 XMLs de NF-e modelo 55 autorizados e valide o piso mínimo ANTT antes de emitir.
                </p>
            </div>
            <Link href="/app/emissoes/cte/novo-avulso" class="va-btn no-underline">
                Trocar para CT-e avulso
            </Link>
        </div>

        <div class="grid grid-cols-1 items-start gap-4.5 lg:grid-cols-[minmax(0,1fr)_295px]">
            <form class="va-card p-6" @submit.prevent="submit(true)">
                <div class="va-eyebrow">CT-E ÁLCOOL · IMPORTAÇÃO DE NF-E</div>
                <h2 class="mt-1 mb-1 text-[16px] font-semibold">Importar NF-es autorizadas (modelo 55)</h2>
                <p class="mt-0 mb-4 text-[12px] text-[var(--muted)]">
                    Valida protNFe (cStat 100/150), mesmo remetente/destinatário/entrega, NCM de álcool e peso líquido &gt; 0.
                </p>

                <label class="mb-4 flex cursor-pointer items-center justify-between gap-3 rounded-[8px] border border-dashed border-[#b9c6e8] bg-[var(--bg)] p-4">
                    <div class="flex items-center gap-3">
                        <Upload class="h-5 w-5 text-[var(--accent)]" />
                        <div>
                            <b class="block text-[12px]">
                                {{ form.files.length > 0 ? `${form.files.length} XML(s) selecionado(s)` : 'Clique para selecionar XMLs de NF-e (.xml)' }}
                            </b>
                            <small class="text-[10px] text-[var(--muted)]">
                                {{ previewLoading ? 'Consolidando XMLs...' : 'Até 10 arquivos · máx. 10 MB cada' }}
                            </small>
                        </div>
                    </div>
                    <input type="file" accept=".xml,text/xml,application/xml" multiple class="hidden" @change="onFilesSelected" />
                </label>

                <div v-if="previewError" class="va-note va-note-bad mb-4">
                    {{ previewError }}
                </div>

                <div v-if="missingFields.length > 0" class="mb-4 rounded-[8px] border border-[#f3dcab] bg-[var(--warn-bg)] p-4">
                    <strong class="mb-2 block text-[12px] text-[var(--warn-text)]">
                        Complementar dados ausentes da entrega física
                    </strong>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div v-for="field in missingFields" :key="field" class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold uppercase">{{ field }} *</label>
                            <input v-model="form.delivery_complements[field]" type="text" required class="va-input" />
                        </div>
                    </div>
                </div>

                <div class="mb-4 border-t border-[var(--line)] pt-4">
                    <AnttFreightCalculator
                        initial-cargo-type="02"
                        :initial-composicao="false"
                        :initial-alto-desempenho="true"
                        :initial-retorno-vazio="true"
                        :origin-ibge="originIbge"
                        :destination-ibge="destinationIbge"
                        :vehicles="props.vehicles"
                        :cargo-types="props.cargo_types"
                        @calculated="anttResult = $event"
                        @apply="form.freight_value = $event.formatted"
                    />
                </div>

                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Valor do frete (R$) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.freight_value" type="text" inputmode="decimal" placeholder="Ex: 4.850,00" class="va-input mono" />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Previsão de entrega <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.delivery_date" type="date" :min="props.defaults.today" class="va-input" />
                    </div>
                    <div v-if="floorDeficit > 0 && anttResult" class="va-note va-note-warn md:col-span-2">
                        <strong class="block">
                            Valor abaixo do piso mínimo ANTT ({{ formatBRL(anttResult.minimum_freight) }} — diferença de {{ formatBRL(floorDeficit) }})
                        </strong>
                        A ANTT pode rejeitar o CIOT de lotação com erro <b>B80</b>. Aviso não-bloqueante.
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] pt-4">
                    <Link href="/app/emissoes/cte" class="va-btn no-underline">Voltar</Link>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="va-btn" :disabled="form.processing" @click="submit(false)">
                            Salvar rascunho
                        </button>
                        <button type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                            Salvar e enfileirar emissão
                        </button>
                    </div>
                </div>
            </form>

            <StickySummary
                :rows="[
                    { label: 'Modalidade', value: 'Tanque de álcool' },
                    { label: 'XMLs selecionados', value: String(form.files.length), mono: true },
                    { label: 'Previsão entrega', value: form.delivery_date, mono: true },
                    ...(anttResult ? [{ label: 'Piso ANTT', value: `${formatBRL(anttResult.minimum_freight)} (${floorDeficit > 0 ? 'B80' : 'OK'})`, mono: true }] : []),
                ]"
                total-label="Valor do frete"
                :total-value="form.freight_value ? `R$ ${form.freight_value}` : 'R$ 0,00'"
                help-text="Em produção, tomador fiscal em SP não pode ter IE = ISENTO."
            />
        </div>
    </AppShell>
</template>
