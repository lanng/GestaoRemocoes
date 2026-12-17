<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';

interface SelectOption {
    value: string;
    label: string;
}

interface VehiclePayload {
    id: number;
    plate: string;
    type: string;
    axles: number;
    rntrc: string;
    renavam: string;
    tare_kg: number | string;
    capacity_kg: number | string;
    capacity_m3: number | string;
    type_rod: string;
    body_type: string;
    uf: string;
    line: string;
    description: string;
    is_active: boolean;
}

const props = defineProps<{
    vehicle: VehiclePayload | null;
    options: {
        types: SelectOption[];
        type_rod: SelectOption[];
        body_type: SelectOption[];
        lines: SelectOption[];
    };
}>();

const isEdit = computed(() => props.vehicle !== null);

const form = useForm({
    plate: props.vehicle?.plate ?? '',
    type: props.vehicle?.type ?? 'automotor',
    axles: props.vehicle?.axles ?? 2,
    rntrc: props.vehicle?.rntrc ?? '',
    renavam: props.vehicle?.renavam ?? '',
    tare_kg: props.vehicle?.tare_kg ?? '',
    capacity_kg: props.vehicle?.capacity_kg ?? '',
    capacity_m3: props.vehicle?.capacity_m3 ?? '',
    type_rod: props.vehicle?.type_rod ?? '01',
    body_type: props.vehicle?.body_type ?? '01',
    uf: props.vehicle?.uf ?? 'SP',
    line: props.vehicle?.line ?? '',
    description: props.vehicle?.description ?? '',
    is_active: props.vehicle?.is_active ?? true,
});

const isAutomotor = computed(() => form.type === 'automotor');
const isTrailer = computed(() => form.type === 'reboque');

function submit(): void {
    if (isEdit.value && props.vehicle) {
        form.put(`/app/cadastros/frota/${props.vehicle.id}`);
    } else {
        form.post('/app/cadastros/frota');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Editar ${props.vehicle?.plate}` : 'Novo veículo · Cadastros'" />

    <AppShell
        active-module="vehicles"
        :breadcrumbs="[
            { label: 'Cadastros' },
            { label: 'Frota', href: '/app/cadastros/frota' },
            { label: isEdit ? props.vehicle?.plate ?? 'Editar' : 'Novo veículo' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.8px]">
                    {{ isEdit ? `Editar veículo ${props.vehicle?.plate}` : 'Novo veículo da frota' }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Configure placa, eixos, tara, rodado, carroceria e linha operacional para CIOT e MDF-e.
                </p>
            </div>
            <Link href="/app/cadastros/frota" class="va-btn no-underline">
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Voltar para frota</span>
            </Link>
        </div>

        <form class="flex max-w-[920px] flex-col gap-4" @submit.prevent="submit">
            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Identificação do veículo</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Placa (7 caracteres) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.plate" type="text" required maxlength="7" class="va-input mono uppercase" placeholder="ABC1D23" />
                        <small v-if="form.errors.plate" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.plate }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Tipo <span class="text-[var(--accent)]">*</span></label>
                        <select v-model="form.type" required class="va-input">
                            <option v-for="opt in props.options.types" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                        <small v-if="form.errors.type" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.type }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Eixos (1 a 4) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model.number="form.axles" type="number" min="1" max="4" required class="va-input mono" />
                        <small v-if="form.errors.axles" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.axles }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">RNTRC (9 dígitos)</label>
                        <input v-model="form.rntrc" type="text" maxlength="9" class="va-input mono" placeholder="000000000" />
                        <small v-if="form.errors.rntrc" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.rntrc }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">RENAVAM (9 a 11 dígitos)</label>
                        <input v-model="form.renavam" type="text" maxlength="11" class="va-input mono" />
                        <small v-if="form.errors.renavam" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.renavam }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">UF do licenciamento</label>
                        <input v-model="form.uf" type="text" maxlength="2" class="va-input uppercase" placeholder="SP" />
                        <small v-if="form.errors.uf" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.uf }}</small>
                    </div>
                </div>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Especificações técnicas (MDF-e / ANTT)</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Tara (kg) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.tare_kg" type="number" min="0" max="999999" required class="va-input mono" />
                        <small v-if="form.errors.tare_kg" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.tare_kg }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">
                            Capacidade (kg)
                            <span v-if="isTrailer" class="text-[var(--accent)]">*</span>
                        </label>
                        <input v-model="form.capacity_kg" type="number" min="0" max="999999" :required="isTrailer" class="va-input mono" />
                        <small v-if="form.errors.capacity_kg" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.capacity_kg }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Capacidade (m³)</label>
                        <input v-model="form.capacity_m3" type="number" min="0" max="999" class="va-input mono" />
                        <small v-if="form.errors.capacity_m3" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.capacity_m3 }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">
                            Tipo de rodado
                            <span v-if="isAutomotor" class="text-[var(--accent)]">*</span>
                        </label>
                        <select v-model="form.type_rod" :required="isAutomotor" class="va-input">
                            <option value="">—</option>
                            <option v-for="opt in props.options.type_rod" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                        <small v-if="form.errors.type_rod" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.type_rod }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Tipo de carroceria <span class="text-[var(--accent)]">*</span></label>
                        <select v-model="form.body_type" required class="va-input">
                            <option v-for="opt in props.options.body_type" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                        <small v-if="form.errors.body_type" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.body_type }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Linha operacional</label>
                        <select v-model="form.line" class="va-input">
                            <option v-for="opt in props.options.lines" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                        <small class="text-[10px] text-[var(--muted)]">Vazio = disponível para todas as linhas.</small>
                        <small v-if="form.errors.line" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.line }}</small>
                    </div>

                    <div class="flex flex-col gap-1 md:col-span-3">
                        <label class="text-[11px] font-semibold">Descrição</label>
                        <input v-model="form.description" type="text" maxlength="150" class="va-input" placeholder="Ex: Cegonha 4 eixos / Bitrem tanque álcool" />
                        <small v-if="form.errors.description" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.description }}</small>
                    </div>
                </div>
            </div>

            <div class="va-card flex flex-wrap items-center justify-between gap-4 p-4">
                <label class="flex cursor-pointer items-center gap-2.5 text-[12px] font-medium">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                    <span>Veículo ativo (disponível na emissão)</span>
                </label>

                <div class="flex items-center gap-2">
                    <Link href="/app/cadastros/frota" class="va-btn no-underline">Cancelar</Link>
                    <button type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                        {{ form.processing ? 'Salvando...' : isEdit ? 'Salvar alterações' : 'Cadastrar veículo' }}
                    </button>
                </div>
            </div>
        </form>
    </AppShell>
</template>
