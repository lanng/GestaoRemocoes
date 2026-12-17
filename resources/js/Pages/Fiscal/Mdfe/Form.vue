<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import StepperNav from '@/Components/StepperNav.vue';
import StickySummary from '@/Components/StickySummary.vue';
import type { CompanyOption, FleetVehicleOption, MdfeDriverOption } from '@/types/fiscal';

const props = defineProps<{
    batch_id: number | null;
    line_options: Array<{ value: string; label: string }>;
    eligible_ctes_by_line: Record<string, Array<{ id: number; label: string }>>;
    eligible_ciots_by_line: Record<string, Array<{ id: number; label: string }>>;
    drivers: MdfeDriverOption[];
    companies: CompanyOption[];
    vehicles: FleetVehicleOption[];
    cargo_types: Array<{ value: string; label: string }>;
    default_endorsement: string;
    is_homologation: boolean;
    defaults: { today: string; tomorrow: string };
}>();

const step = ref(1);
const brUfs = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

const initialEligibleCtes = props.eligible_ctes_by_line['vehicle_removal'] ?? [];

const form = useForm({
    batch_id: props.batch_id,
    line: 'vehicle_removal',
    cte_document_ids: props.batch_id ? initialEligibleCtes.map((c) => c.id) : ([] as number[]),
    ciot_mode: 'existing' as 'existing' | 'new',
    ciot_id: (props.eligible_ciots_by_line['vehicle_removal'] ?? [])[0]?.id ?? null,
    general_cargo: {
        type: '05',
        ncm: '',
        weight_kg: '',
    },
    driver_id: props.drivers[0]?.id ?? null,
    route_ufs: [] as string[],
    endorsements: [{ number: props.default_endorsement || '' }],
    homologation_fixture: false,
    fixture_insurer_name: '',
    fixture_insurer_cnpj: '',
    fixture_policy_number: '',
});

const eligibleCtes = computed(() => props.eligible_ctes_by_line[form.line] ?? []);
const eligibleCiots = computed(() => props.eligible_ciots_by_line[form.line] ?? []);
const isSingleCte = computed(() => form.line !== 'vehicle_removal');

const lineDrivers = computed(() => {
    const profile = form.line === 'tank_alcohol' ? 'tank_alcohol' : 'vehicle_removal';
    return props.drivers.filter((d) => d.line === profile);
});

watch(
    () => form.line,
    () => {
        form.cte_document_ids = [];
        form.ciot_id = eligibleCiots.value[0]?.id ?? null;
        form.driver_id = lineDrivers.value.find((d) => d.is_default)?.id ?? lineDrivers.value[0]?.id ?? null;
    },
);

function toggleCte(id: number): void {
    if (isSingleCte.value) {
        form.cte_document_ids = [id];
        return;
    }
    const idx = form.cte_document_ids.indexOf(id);
    if (idx >= 0) {
        form.cte_document_ids.splice(idx, 1);
    } else {
        form.cte_document_ids.push(id);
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

function submit(): void {
    form.post('/app/emissoes/mdfe');
}
</script>

<template>
    <Head title="Preparar MDF-e" />

    <AppShell
        active-module="mdfe"
        :breadcrumbs="[
            { label: 'Emissões' },
            { label: 'MDF-e', href: '/app/emissoes/mdfe' },
            { label: 'Preparar MDF-e' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">Preparar MDF-e</h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.batch_id ? `Lote de origem #${props.batch_id}` : 'Seleção independente de CT-es autorizados, CIOT, motorista, percurso e averbações.' }}
                </p>
            </div>
            <Link href="/app/emissoes/mdfe" class="va-btn no-underline">Cancelar</Link>
        </div>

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
            <form class="va-card p-6" @submit.prevent="submit">
                <template v-if="step === 1">
                    <div class="va-eyebrow">MDF-E · ETAPA 1 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">CT-es autorizados e CIOT da operação</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Remoção aceita múltiplos CT-es na ordem; Tanque de álcool e Carga geral exigem exatamente 1 CT-e.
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
                                <option value="new">Criar e emitir um novo CIOT</option>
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

                        <div v-else class="va-note va-note-info md:col-span-2">
                            <strong class="block">Criar novo CIOT</strong>
                            Para gerar um novo CIOT com Calculadora ANTT completa e vinculá-lo a este MDF-e, você pode criá-lo em
                            <Link href="/app/emissoes/ciot/novo" class="font-semibold underline">Novo CIOT</Link> e selecioná-lo aqui.
                        </div>
                    </div>
                </template>

                <template v-if="step === 2">
                    <div class="va-eyebrow">MDF-E · ETAPA 2 DE 3</div>
                    <h2 class="mt-1 mb-1 text-[16px] font-semibold">Dados do MDF-e, motorista, percurso e seguro</h2>
                    <p class="mt-0 mb-4.5 text-[12px] text-[var(--muted)]">
                        Veículo, origem e destino são derivados automaticamente do CIOT selecionado.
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
                        Confira os dados antes de preparar e enviar para autorização na SEFAZ.
                    </p>
                    <div class="grid grid-cols-1 gap-x-6 gap-y-2 md:grid-cols-2">
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">Modalidade</span><b>{{ form.line }}</b></div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">CT-es selecionados</span><b class="mono">{{ form.cte_document_ids.length }}</b></div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">UFs de percurso</span><b>{{ form.route_ufs.join(', ') || 'Intraestadual' }}</b></div>
                        <div class="flex justify-between border-b border-[var(--line)] py-2 text-[11px]"><span class="text-[var(--muted)]">Averbações</span><b>{{ form.endorsements.length }}</b></div>
                    </div>
                </template>

                <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--line)] pt-4">
                    <button type="button" class="va-btn" @click="step > 1 ? (step -= 1) : $inertia.visit('/app/emissoes/mdfe')">
                        {{ step === 1 ? 'Voltar' : 'Anterior' }}
                    </button>
                    <button v-if="step < 3" type="button" class="va-btn va-btn-primary" @click="step += 1">Continuar</button>
                    <button v-else type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                        Preparar e enfileirar MDF-e
                    </button>
                </div>
            </form>

            <StickySummary
                :rows="[
                    { label: 'Modalidade', value: props.line_options.find((l) => l.value === form.line)?.label || form.line },
                    { label: 'CT-es', value: `${form.cte_document_ids.length} selecionado(s)`, mono: true },
                    { label: 'UFs percurso', value: form.route_ufs.join(', ') || 'Intraestadual' },
                    { label: 'Averbações', value: String(form.endorsements.length), mono: true },
                ]"
                total-label="Emissão direta"
                total-value="SEFAZ 58"
                help-text="Em MDF-e com 1 CT-e, valida CEP de 8 dígitos na origem e destino (inf_lotacao)."
            />
        </div>
    </AppShell>
</template>
