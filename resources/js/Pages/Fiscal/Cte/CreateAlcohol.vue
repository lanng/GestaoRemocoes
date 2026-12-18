<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { CheckCircle2, FileText, MapPin, Upload } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import AnttFreightCalculator from '@/Components/AnttFreightCalculator.vue';
import PtbrInput from '@/Components/PtbrInput.vue';
import StickySummary from '@/Components/StickySummary.vue';
import { formatBRL, formatPtbrNumber, parsePtbrNumber } from '@/lib/format';
import type { AnttCalculationResult, FleetVehicleOption } from '@/types/fiscal';

interface NfeParty {
    cnpj: string;
    cpf: string;
    name: string;
    ie: string;
    street: string;
    number: string;
    complement: string;
    district: string;
    ibge: string;
    city: string;
    state: string;
    zipcode: string;
}

interface NfeDocumentPreview {
    access_key: string;
    number: string;
    series: string;
    source_filename: string;
    cargo_value: string;
    cargo_liters: string;
    net_weight_kg: string;
    protocol: string;
}

interface AlcoholPreview {
    documents: NfeDocumentPreview[];
    rem: NfeParty;
    recipient: NfeParty;
    delivery: NfeParty;
    delivery_missing_fields: string[];
    cargo_value: string;
    cargo_liters: string;
    net_weight_kg: string;
}

const props = defineProps<{
    vehicles: FleetVehicleOption[];
    cargo_types: Array<{ value: string; label: string }>;
    defaults: { today: string; tomorrow: string };
}>();

const preview = ref<AlcoholPreview | null>(null);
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

const fieldLabels: Record<string, string> = {
    cnpj: 'CNPJ',
    cpf: 'CPF',
    name: 'Razão social / Nome',
    ie: 'Inscrição Estadual',
    street: 'Logradouro',
    number: 'Número',
    complement: 'Complemento',
    district: 'Bairro',
    ibge: 'Código IBGE (7 dígitos)',
    city: 'Município',
    state: 'UF (2 letras)',
    zipcode: 'CEP (8 dígitos)',
};

const missingFields = computed<string[]>(() => preview.value?.delivery_missing_fields ?? []);

const originIbge = computed<string | null>(() => {
    const ibge = preview.value?.rem?.ibge;
    return ibge && ibge.length === 7 ? ibge : null;
});

const destinationIbge = computed<string | null>(() => {
    const ibge = preview.value?.delivery?.ibge;
    if (ibge && ibge.length === 7) {
        return ibge;
    }
    const compIbge = form.delivery_complements.ibge?.replace(/\D/g, '');
    return compIbge && compIbge.length === 7 ? compIbge : null;
});

const routeSummary = computed<string | undefined>(() => {
    if (!preview.value) {
        return undefined;
    }
    const orig = `${preview.value.rem.city || 'Origem'}, ${preview.value.rem.state || 'UF'}`;
    const destCity = preview.value.delivery.city || form.delivery_complements.city || 'Destino';
    const destUf = preview.value.delivery.state || form.delivery_complements.state || 'UF';
    return `${orig} → ${destCity}, ${destUf}`;
});

function formatAddress(party: NfeParty): string {
    const parts = [
        party.street,
        party.number ? `nº ${party.number}` : '',
        party.complement,
        party.district,
    ].filter(Boolean);
    const cityUf = [party.city, party.state].filter(Boolean).join('/');
    if (cityUf) {
        parts.push(cityUf);
    }
    if (party.zipcode) {
        parts.push(`CEP ${party.zipcode}`);
    }
    return parts.join(', ') || 'Endereço incompleto no XML';
}

async function onFilesSelected(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const files = input.files ? Array.from(input.files) : [];
    form.files = files;
    preview.value = null;
    previewError.value = null;
    form.delivery_complements = {};

    if (files.length === 0) {
        return;
    }

    const fd = new FormData();
    files.forEach((f) => fd.append('files[]', f));
    previewLoading.value = true;

    try {
        const { data } = await axios.post<AlcoholPreview>('/app/emissoes/cte/alcool/preview', fd);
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

                <label class="mb-4 flex cursor-pointer items-center justify-between gap-3 rounded-[8px] border border-dashed border-[#b9c6e8] bg-[var(--bg)] p-4 hover:border-[var(--accent)]">
                    <div class="flex items-center gap-3">
                        <Upload class="h-5 w-5 text-[var(--accent)]" />
                        <div>
                            <b class="block text-[12px]">
                                {{ form.files.length > 0 ? `${form.files.length} XML(s) selecionado(s)` : 'Clique para selecionar XMLs de NF-e (.xml)' }}
                            </b>
                            <small class="text-[10px] text-[var(--muted)]">
                                {{ previewLoading ? 'Lendo e consolidando XMLs...' : 'Até 10 arquivos · máx. 10 MB cada' }}
                            </small>
                        </div>
                    </div>
                    <input type="file" accept=".xml,text/xml,application/xml" multiple class="hidden" @change="onFilesSelected" />
                </label>

                <div v-if="previewError" class="va-note va-note-bad mb-4">
                    {{ previewError }}
                </div>

                <!-- Consolidated XML Preview -->
                <div v-if="preview" class="mb-4 rounded-[10px] border border-[#c3e6d8] bg-[#f8fdfb] p-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 text-[12px] font-semibold text-[var(--good-text)]">
                            <CheckCircle2 class="h-4 w-4" />
                            <span>{{ preview.documents.length }} NF-e(s) lida(s) e consolidada(s) com sucesso</span>
                        </div>
                        <span class="rounded-[4px] bg-[var(--good-bg)] px-2 py-0.5 text-[10px] font-semibold text-[var(--good-text)]">
                            Dados prontos para o CT-e
                        </span>
                    </div>

                    <div class="mb-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                        <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2">
                            <span class="block text-[10px] text-[var(--muted)]">Valor consolidado da carga</span>
                            <strong class="mono text-[15px] text-[var(--text)]">{{ formatBRL(Number(preview.cargo_value)) }}</strong>
                        </div>
                        <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2">
                            <span class="block text-[10px] text-[var(--muted)]">Litragem total</span>
                            <strong class="mono text-[15px] text-[var(--accent)]">{{ formatPtbrNumber(Number(preview.cargo_liters), 4) }} L</strong>
                        </div>
                        <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] px-3 py-2">
                            <span class="block text-[10px] text-[var(--muted)]">Peso líquido total</span>
                            <strong class="mono text-[15px] text-[var(--text)]">{{ formatPtbrNumber(Number(preview.net_weight_kg), 3) }} kg</strong>
                        </div>
                    </div>

                    <div class="mb-3 grid grid-cols-1 gap-2.5 md:grid-cols-3">
                        <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] p-3 text-[11px]">
                            <div class="va-eyebrow mb-1 flex items-center gap-1">
                                <MapPin class="h-3 w-3" /> Origem / Remetente
                            </div>
                            <b class="block text-[var(--text)]">{{ preview.rem.name }}</b>
                            <small class="mono block text-[10px] text-[var(--muted)]">
                                {{ preview.rem.cnpj || preview.rem.cpf }} · IBGE {{ preview.rem.ibge || '—' }}
                            </small>
                            <small class="mt-1 block text-[10px] text-[var(--muted)]">{{ formatAddress(preview.rem) }}</small>
                        </div>

                        <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] p-3 text-[11px]">
                            <div class="va-eyebrow mb-1">Tomador fiscal (Destinatário)</div>
                            <b class="block text-[var(--text)]">{{ preview.recipient.name }}</b>
                            <small class="mono block text-[10px] text-[var(--muted)]">
                                {{ preview.recipient.cnpj || preview.recipient.cpf }} · IE {{ preview.recipient.ie || '—' }}
                            </small>
                            <small class="mt-1 block text-[10px] text-[var(--muted)]">{{ formatAddress(preview.recipient) }}</small>
                        </div>

                        <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] p-3 text-[11px]">
                            <div class="va-eyebrow mb-1 flex items-center gap-1">
                                <MapPin class="h-3 w-3" /> Entrega física (Destino)
                            </div>
                            <b class="block text-[var(--text)]">{{ preview.delivery.name || preview.recipient.name }}</b>
                            <small class="mono block text-[10px] text-[var(--muted)]">
                                {{ preview.delivery.cnpj || preview.delivery.cpf || '—' }} · IBGE {{ preview.delivery.ibge || '—' }}
                            </small>
                            <small class="mt-1 block text-[10px] text-[var(--muted)]">{{ formatAddress(preview.delivery) }}</small>
                        </div>
                    </div>

                    <div class="rounded-[7px] border border-[var(--line)] bg-[var(--surface)] p-3">
                        <div class="va-eyebrow mb-2">NF-es incluídas nesta emissão</div>
                        <div class="flex flex-col gap-1.5">
                            <div
                                v-for="doc in preview.documents"
                                :key="doc.access_key"
                                class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--line)] pb-1.5 text-[11px] last:border-b-0 last:pb-0"
                            >
                                <div class="flex items-center gap-2">
                                    <FileText class="h-3.5 w-3.5 text-[var(--accent)]" />
                                    <div>
                                        <b class="mono">NF-e {{ doc.number }} / Série {{ doc.series }}</b>
                                        <small class="ml-1.5 text-[10px] text-[var(--muted)]">{{ doc.source_filename }}</small>
                                        <div class="mono text-[10px] text-[var(--muted)]">{{ doc.access_key }}</div>
                                    </div>
                                </div>
                                <div class="mono text-right text-[10px]">
                                    <b>{{ formatBRL(Number(doc.cargo_value)) }}</b> ·
                                    {{ formatPtbrNumber(Number(doc.cargo_liters), 4) }} L ·
                                    {{ formatPtbrNumber(Number(doc.net_weight_kg), 3) }} kg
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="missingFields.length > 0" class="mb-4 rounded-[8px] border border-[#f3dcab] bg-[var(--warn-bg)] p-4">
                    <strong class="mb-2 block text-[12px] text-[var(--warn-text)]">
                        Complementar dados ausentes da entrega física
                    </strong>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div v-for="field in missingFields" :key="field" class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">{{ fieldLabels[field] || field }} *</label>
                            <input v-model="form.delivery_complements[field]" type="text" required class="va-input" />
                        </div>
                    </div>
                </div>

                <div class="mb-4 border-t border-[var(--line)] pt-4">
                    <AnttFreightCalculator
                        initial-cargo-type="08"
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
                        <label class="text-[11px] font-semibold">Valor do frete <span class="text-[var(--accent)]">*</span></label>
                        <PtbrInput v-model="form.freight_value" mode="currency" placeholder="4.850,00" required />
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
                :route-value="routeSummary"
                :rows="[
                    { label: 'Modalidade', value: 'Tanque de álcool' },
                    { label: 'XMLs lidos', value: String(preview?.documents.length ?? form.files.length), mono: true },
                    ...(preview ? [
                        { label: 'Litragem', value: `${formatPtbrNumber(Number(preview.cargo_liters), 4)} L`, mono: true },
                        { label: 'Peso líquido', value: `${formatPtbrNumber(Number(preview.net_weight_kg), 3)} kg`, mono: true },
                        { label: 'Valor carga', value: formatBRL(Number(preview.cargo_value)), mono: true },
                    ] : []),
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
