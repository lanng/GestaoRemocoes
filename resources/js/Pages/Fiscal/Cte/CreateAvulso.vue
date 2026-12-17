<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import AnttFreightCalculator from '@/Components/AnttFreightCalculator.vue';
import SearchSelect, { type SearchSelectOption } from '@/Components/SearchSelect.vue';
import StepperNav from '@/Components/StepperNav.vue';
import StickySummary from '@/Components/StickySummary.vue';
import { formatBRL, parsePtbrNumber } from '@/lib/format';
import type { AnttCalculationResult, CityOption, CompanyOption, FleetVehicleOption } from '@/types/fiscal';

const props = defineProps<{
    companies: CompanyOption[];
    cities: CityOption[];
    vehicles: FleetVehicleOption[];
    cargo_types: Array<{ value: string; label: string }>;
}>();

const step = ref(1);
const anttResult = ref<AnttCalculationResult | null>(null);

const firstCity = props.cities[0] ?? { ibge_code: '3550308', name: 'São Paulo', uf: 'SP' };
const secondCity = props.cities[1] ?? firstCity;

const form = useForm({
    origin_document_mode: 'nfe' as 'nfe' | 'other',
    nfe_keys: '',
    carta_number: '',
    carta_issued_on: '',
    origin: {
        ibge: firstCity.ibge_code,
        name: firstCity.name,
        uf: firstCity.uf,
    },
    destination: {
        ibge: secondCity.ibge_code,
        name: secondCity.name,
        uf: secondCity.uf,
    },
    cfop: '5353',
    nat_op: 'PREST SERV TRANSPORTE',
    rem_company_id: props.companies[0]?.id ?? null,
    dest_company_id: props.companies[1]?.id ?? props.companies[0]?.id ?? null,
    taker_code: '0' as '0' | '3' | '4',
    ind_ietoma: '1' as '1' | '2' | '9',
    taker_is_transport_company: '0' as '0' | '1',
    taker: {
        cnpj: '',
        cpf: '',
        name: '',
        ie: '',
        street: '',
        number: '',
        complement: '',
        district: '',
        ibge: firstCity.ibge_code,
        city: firstCity.name,
        uf: firstCity.uf,
        zipcode: '',
    },
    cargo: {
        value: '',
        predominant_product: '',
        other_category: '',
        measurements: [
            { unit: '01', measure: 'PESO BRUTO', quantity: '' },
        ],
    },
    freight: {
        total: '',
        receivable: '',
        components: [] as Array<{ name: string; value: string }>,
    },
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

function onCityChosen(side: 'origin' | 'destination', opt: SearchSelectOption | null): void {
    if (!opt?.meta) {
        return;
    }
    form[side].ibge = String(opt.meta.ibge ?? '');
    form[side].name = String(opt.meta.name ?? '');
    form[side].uf = String(opt.meta.uf ?? '');
}

const suggestedCfop = computed(() => {
    if (form.origin.uf === 'SP') {
        return form.destination.uf === 'SP' ? '5353' : '';
    }
    return form.origin.uf === form.destination.uf ? '5932' : '6932';
});

const floorDeficit = computed(() => {
    if (!anttResult.value) {
        return 0;
    }
    const freight = parsePtbrNumber(form.freight.total);
    if (freight <= 0 || freight >= anttResult.value.minimum_freight) {
        return 0;
    }
    return Number((anttResult.value.minimum_freight - freight).toFixed(2));
});

const summaryRows = computed(() => {
    const rows = [
        { label: 'Originário', value: form.origin_document_mode === 'nfe' ? 'NF-e' : 'Carta de remoção' },
        { label: 'CFOP', value: form.cfop || 'A definir', mono: true },
        { label: 'Tomador', value: form.taker_code === '0' ? 'Remetente' : form.taker_code === '3' ? 'Destinatário' : 'Outro' },
        { label: 'Medidas', value: `${form.cargo.measurements.length} item(ns)` },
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

function applyFloor(formatted: string): void {
    form.freight.total = formatted;
    form.freight.receivable = formatted;
}

function submit(): void {
    form.post('/app/emissoes/cte/avulso');
}
</script>

<template>
    <Head title="Novo CT-e avulso" />

    <AppShell
        active-module="cte"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'CT-e', href: '/app/emissoes/cte' },
            { label: 'Novo CT-e avulso' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Novo CT-e avulso (Carga geral)
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Suporta NF-e ou Carta de remoção, tomador "Outro", medidas da carga, componentes do frete e Calculadora ANTT.
                </p>
            </div>
            <Link href="/app/emissoes/cte/novo-alcool" class="va-btn no-underline">
                Trocar para CT-e de álcool
            </Link>
        </div>

        <StepperNav
            :current="step"
            :steps="[
                { id: 1, label: 'Documento e rota' },
                { id: 2, label: 'Partes e tomador' },
                { id: 3, label: 'Carga, frete e piso ANTT' },
            ]"
            @select="step = $event"
        />

        <div class="grid grid-cols-1 items-start gap-4.5 lg:grid-cols-[minmax(0,1fr)_295px]">
            <form class="va-card p-6" @submit.prevent="submit">
                <template v-if="step === 1">
                    <div class="va-eyebrow">CT-E AVULSO · ETAPA 1 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Documento originário e rota física</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Escolha entre NF-e ou Carta de remoção e defina os municípios físicos de início e término.
                    </p>

                    <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                        <div class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-[11px] font-semibold">Documento originário <span class="text-[var(--accent)]">*</span></label>
                            <select v-model="form.origin_document_mode" class="va-input">
                                <option value="nfe">NF-e (chaves de acesso)</option>
                                <option value="other">Outros documentos / Carta de remoção</option>
                            </select>
                        </div>

                        <template v-if="form.origin_document_mode === 'nfe'">
                            <div class="flex flex-col gap-1 md:col-span-2">
                                <label class="text-[11px] font-semibold">Chaves de acesso NF-e (44 dígitos, 1 a 10)</label>
                                <textarea v-model="form.nfe_keys" rows="3" class="va-input mono" placeholder="Uma chave por linha ou separadas por vírgula..." />
                            </div>
                        </template>

                        <template v-else>
                            <div class="flex flex-col gap-1">
                                <label class="text-[11px] font-semibold">Número da carta (opcional)</label>
                                <input v-model="form.carta_number" type="text" maxlength="20" class="va-input" />
                            </div>
                            <div class="flex flex-col gap-1">
                                <label class="text-[11px] font-semibold">Data de emissão da carta (opcional)</label>
                                <input v-model="form.carta_issued_on" type="date" class="va-input" />
                            </div>
                        </template>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Município físico de início <span class="text-[var(--accent)]">*</span></label>
                            <SearchSelect
                                :model-value="form.origin.ibge"
                                remote-url="/app/api/cities/search"
                                :remote-mapper="mapRemoteCities"
                                :initial-label="`${form.origin.name} / ${form.origin.uf}`"
                                :initial-sublabel="`IBGE ${form.origin.ibge}`"
                                placeholder="Pesquisar município de início..."
                                search-placeholder="Digite a cidade ou IBGE..."
                                @select="onCityChosen('origin', $event)"
                            />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Município físico de término <span class="text-[var(--accent)]">*</span></label>
                            <SearchSelect
                                :model-value="form.destination.ibge"
                                remote-url="/app/api/cities/search"
                                :remote-mapper="mapRemoteCities"
                                :initial-label="`${form.destination.name} / ${form.destination.uf}`"
                                :initial-sublabel="`IBGE ${form.destination.ibge}`"
                                placeholder="Pesquisar município de término..."
                                search-placeholder="Digite a cidade ou IBGE..."
                                @select="onCityChosen('destination', $event)"
                            />
                        </div>

                        <div v-if="form.origin.uf !== 'SP'" class="va-note va-note-warn md:col-span-2">
                            <strong class="block">Atenção tributária (Origem fora de SP: {{ form.origin.uf }})</strong>
                            Operação iniciada fora de SP exige revisão de ICMS e CFOP {{ form.origin.uf === form.destination.uf ? '5932' : '6932' }}.
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">CFOP (4 dígitos)</label>
                            <input v-model="form.cfop" type="text" maxlength="4" class="va-input mono" />
                            <small class="text-[10px] text-[var(--muted)]">
                                {{ suggestedCfop ? `Sugestão para ${form.origin.uf}→${form.destination.uf}: ${suggestedCfop}` : 'Interestadual a partir de SP: use prefixo 6 (ex: 6353).' }}
                            </small>
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Natureza da operação <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.nat_op" type="text" maxlength="60" class="va-input" />
                        </div>
                    </div>
                </template>

                <template v-if="step === 2">
                    <div class="va-eyebrow">CT-E AVULSO · ETAPA 2 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Partes e tomador do serviço</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Selecione remetente, destinatário e defina as regras fiscais do tomador.
                    </p>

                    <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Remetente <span class="text-[var(--accent)]">*</span></label>
                            <SearchSelect
                                :model-value="form.rem_company_id"
                                :options="companyOptions"
                                placeholder="Pesquisar remetente..."
                                search-placeholder="Digite nome, CNPJ ou cidade..."
                                @update:model-value="$event !== null && (form.rem_company_id = Number($event))"
                            />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Destinatário <span class="text-[var(--accent)]">*</span></label>
                            <SearchSelect
                                :model-value="form.dest_company_id"
                                :options="companyOptions"
                                placeholder="Pesquisar destinatário..."
                                search-placeholder="Digite nome, CNPJ ou cidade..."
                                @update:model-value="$event !== null && (form.dest_company_id = Number($event))"
                            />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Tomador do serviço <span class="text-[var(--accent)]">*</span></label>
                            <select v-model="form.taker_code" class="va-input">
                                <option value="0">0 · Remetente</option>
                                <option value="3">3 · Destinatário</option>
                                <option value="4">4 · Outro (informar cadastro)</option>
                            </select>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Indicador da IE do tomador <span class="text-[var(--accent)]">*</span></label>
                            <select v-model="form.ind_ietoma" class="va-input">
                                <option value="1">1 · Contribuinte ICMS</option>
                                <option value="2">2 · Contribuinte isento de inscrição</option>
                                <option value="9">9 · Não contribuinte</option>
                            </select>
                        </div>
                        <div class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-[11px] font-semibold">Tomador é transportadora? <span class="text-[var(--accent)]">*</span></label>
                            <select v-model="form.taker_is_transport_company" class="va-input">
                                <option value="0">Não</option>
                                <option value="1">Sim (bloqueia emissão — subcontratação não permitida)</option>
                            </select>
                        </div>

                        <div v-if="form.taker_code === '4'" class="rounded-[10px] border border-[#cfd8ff] bg-[#fafbff] p-4 md:col-span-2">
                            <div class="va-eyebrow mb-3">Cadastro do Tomador "Outro"</div>
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                                <input v-model="form.taker.cnpj" type="text" placeholder="CNPJ (ou informe CPF)" class="va-input mono" />
                                <input v-model="form.taker.cpf" type="text" placeholder="CPF" class="va-input mono" />
                                <input v-model="form.taker.name" type="text" placeholder="Razão social / Nome *" class="va-input" />
                                <input v-model="form.taker.ie" type="text" placeholder="IE (ou ISENTO)" class="va-input" />
                                <input v-model="form.taker.street" type="text" placeholder="Logradouro *" class="va-input" />
                                <input v-model="form.taker.number" type="text" placeholder="Número *" class="va-input" />
                                <input v-model="form.taker.district" type="text" placeholder="Bairro *" class="va-input" />
                                <input v-model="form.taker.zipcode" type="text" placeholder="CEP (8 dígitos) *" class="va-input mono" />
                            </div>
                        </div>
                    </div>
                </template>

                <template v-if="step === 3">
                    <div class="va-eyebrow">CT-E AVULSO · ETAPA 3 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Carga, medidas, piso mínimo ANTT e frete</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Calcule o piso mínimo da ANTT antes de definir o valor da prestação.
                    </p>

                    <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Valor total da carga (R$) <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.cargo.value" type="text" inputmode="decimal" placeholder="Ex: 54.000,00" class="va-input mono" />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Produto predominante <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.cargo.predominant_product" type="text" maxlength="60" placeholder="Ex: VEICULO AUTOMOTOR" class="va-input" />
                        </div>
                        <div class="flex flex-col gap-1 md:col-span-2">
                            <label class="text-[11px] font-semibold">Outras características da carga (opcional)</label>
                            <input v-model="form.cargo.other_category" type="text" maxlength="30" class="va-input" />
                        </div>

                        <div class="md:col-span-2">
                            <div class="mb-1.5 flex items-center justify-between">
                                <label class="text-[11px] font-semibold">Medidas da carga <span class="text-[var(--accent)]">*</span></label>
                                <button
                                    type="button"
                                    class="va-btn va-btn-sm"
                                    @click="form.cargo.measurements.push({ unit: '01', measure: 'PESO BRUTO', quantity: '' })"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Adicionar medida</span>
                                </button>
                            </div>
                            <div class="flex flex-col gap-2">
                                <div
                                    v-for="(m, idx) in form.cargo.measurements"
                                    :key="idx"
                                    class="grid grid-cols-1 items-end gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 sm:grid-cols-[140px_1fr_120px_32px]"
                                >
                                    <select v-model="m.unit" class="va-input">
                                        <option value="00">00 · m³</option>
                                        <option value="01">01 · kg</option>
                                        <option value="02">02 · toneladas</option>
                                        <option value="03">03 · unidades</option>
                                        <option value="04">04 · litros</option>
                                        <option value="05">05 · MMBTU</option>
                                    </select>
                                    <input v-model="m.measure" type="text" maxlength="20" placeholder="PESO BRUTO, VEICULOS..." class="va-input" />
                                    <input v-model="m.quantity" type="text" inputmode="decimal" placeholder="1420,00" class="va-input mono" />
                                    <button
                                        type="button"
                                        class="grid h-8 w-8 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--bad-text)]"
                                        :disabled="form.cargo.measurements.length <= 1"
                                        @click="form.cargo.measurements.splice(idx, 1)"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="md:col-span-2">
                            <AnttFreightCalculator
                                initial-cargo-type="05"
                                :origin-ibge="form.origin.ibge"
                                :destination-ibge="form.destination.ibge"
                                :vehicles="props.vehicles"
                                :cargo-types="props.cargo_types"
                                @calculated="anttResult = $event"
                                @apply="applyFloor($event.formatted)"
                            />
                        </div>

                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Valor total da prestação (R$) <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.freight.total" type="text" inputmode="decimal" placeholder="Ex: 2.155,00" class="va-input mono" />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Valor a receber (R$) <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.freight.receivable" type="text" inputmode="decimal" placeholder="Ex: 2.155,00" class="va-input mono" />
                        </div>

                        <div v-if="floorDeficit > 0 && anttResult" class="va-note va-note-warn md:col-span-2">
                            <strong class="block">
                                Valor abaixo do piso mínimo ANTT ({{ formatBRL(anttResult.minimum_freight) }} — diferença de {{ formatBRL(floorDeficit) }})
                            </strong>
                            A ANTT pode rejeitar o CIOT de lotação com erro <b>B80</b>. Aviso não-bloqueante.
                        </div>

                        <div class="md:col-span-2">
                            <div class="mb-1.5 flex items-center justify-between">
                                <label class="text-[11px] font-semibold">Componentes do frete (opcional)</label>
                                <button
                                    type="button"
                                    class="va-btn va-btn-sm"
                                    @click="form.freight.components.push({ name: '', value: '' })"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Adicionar componente</span>
                                </button>
                            </div>
                            <div class="flex flex-col gap-2">
                                <div
                                    v-for="(comp, idx) in form.freight.components"
                                    :key="idx"
                                    class="grid grid-cols-1 items-end gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 sm:grid-cols-[1fr_150px_32px]"
                                >
                                    <input v-model="comp.name" type="text" maxlength="15" placeholder="Ex: FRETE VALOR" class="va-input" />
                                    <input v-model="comp.value" type="text" inputmode="decimal" placeholder="0,00" class="va-input mono" />
                                    <button
                                        type="button"
                                        class="grid h-8 w-8 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--bad-text)]"
                                        @click="form.freight.components.splice(idx, 1)"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] pt-4">
                    <button type="button" class="va-btn" @click="step > 1 ? (step -= 1) : $inertia.visit('/app/emissoes/cte')">
                        {{ step === 1 ? 'Voltar' : 'Anterior' }}
                    </button>
                    <button v-if="step < 3" type="button" class="va-btn va-btn-primary" @click="step += 1">
                        Continuar
                    </button>
                    <button v-else type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                        Salvar rascunho
                    </button>
                </div>
            </form>

            <StickySummary
                :route-value="`${form.origin.name}, ${form.origin.uf} → ${form.destination.name}, ${form.destination.uf}`"
                :rows="summaryRows"
                total-label="Valor do frete"
                :total-value="form.freight.total ? `R$ ${form.freight.total}` : 'R$ 0,00'"
                help-text="CT-e avulso é salvo como rascunho; o enfileiramento ocorre na tela de detalhes."
            />
        </div>
    </AppShell>
</template>
