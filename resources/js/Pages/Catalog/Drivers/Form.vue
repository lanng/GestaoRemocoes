<script setup lang="ts">
import { computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';

interface LineOption {
    value: string;
    label: string;
}

interface DriverPayload {
    id: number;
    name: string;
    cpf: string;
    line: string;
    is_default: boolean;
    is_active: boolean;
}

const props = defineProps<{
    driver: DriverPayload | null;
    line_options: LineOption[];
}>();

const isEdit = computed(() => props.driver !== null);

const form = useForm({
    name: props.driver?.name ?? '',
    cpf: props.driver?.cpf ?? '',
    line: props.driver?.line ?? props.line_options[0]?.value ?? 'vehicle_removal',
    is_default: props.driver?.is_default ?? false,
    is_active: props.driver?.is_active ?? true,
});

watch(
    () => form.line,
    (line) => {
        if (line !== 'vehicle_removal') {
            form.is_default = false;
        }
    },
);

function submit(): void {
    if (isEdit.value && props.driver) {
        form.put(`/app/cadastros/motoristas/${props.driver.id}`);
    } else {
        form.post('/app/cadastros/motoristas');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Editar ${props.driver?.name}` : 'Novo motorista · Cadastros'" />

    <AppShell
        active-module="drivers"
        :breadcrumbs="[
            { label: 'Cadastros' },
            { label: 'Motoristas MDF-e', href: '/app/cadastros/motoristas' },
            { label: isEdit ? props.driver?.name ?? 'Editar' : 'Novo motorista' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.8px]">
                    {{ isEdit ? 'Editar motorista' : 'Novo motorista MDF-e' }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Informe os dados fiscais do condutor e a modalidade em que atua.
                </p>
            </div>
            <Link href="/app/cadastros/motoristas" class="va-btn no-underline">
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Voltar para motoristas</span>
            </Link>
        </div>

        <form class="flex max-w-[780px] flex-col gap-4" @submit.prevent="submit">
            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Identificação fiscal</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Nome completo <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.name" type="text" required maxlength="255" class="va-input" placeholder="Ex: João da Silva" />
                        <small v-if="form.errors.name" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.name }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">CPF (11 dígitos) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.cpf" type="text" required maxlength="14" class="va-input mono" placeholder="000.000.000-00" />
                        <small class="text-[10px] text-[var(--muted)]">Aceita CPF com ou sem pontuação.</small>
                        <small v-if="form.errors.cpf" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.cpf }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Tipo de emissão <span class="text-[var(--accent)]">*</span></label>
                        <select v-model="form.line" required class="va-input">
                            <option v-for="opt in props.line_options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                        <small v-if="form.errors.line" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.line }}</small>
                    </div>

                    <div
                        v-if="form.line === 'vehicle_removal'"
                        class="flex flex-col justify-center rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-3"
                    >
                        <label class="flex cursor-pointer items-center justify-between gap-3 text-[12px] font-medium">
                            <div>
                                <span class="block font-semibold text-[var(--text)]">Motorista fixo da remoção de veículos</span>
                                <small class="block text-[10px] font-normal text-[var(--muted)]">
                                    Vem pré-selecionado automaticamente nos MDF-es de remoção e lotes.
                                </small>
                            </div>
                            <input v-model="form.is_default" type="checkbox" class="h-4 w-4 shrink-0 accent-[var(--accent)]" />
                        </label>
                    </div>
                </div>
            </div>

            <div class="va-card flex flex-wrap items-center justify-between gap-4 p-4">
                <label class="flex cursor-pointer items-center gap-2.5 text-[12px] font-medium">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                    <span>Motorista ativo (disponível no MDF-e)</span>
                </label>

                <div class="flex items-center gap-2">
                    <Link href="/app/cadastros/motoristas" class="va-btn no-underline">Cancelar</Link>
                    <button type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                        {{ form.processing ? 'Salvando...' : isEdit ? 'Salvar alterações' : 'Cadastrar motorista' }}
                    </button>
                </div>
            </div>
        </form>
    </AppShell>
</template>
