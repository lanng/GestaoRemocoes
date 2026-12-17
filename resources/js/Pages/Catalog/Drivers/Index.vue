<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, ChevronRight, Plus, Search, Star, Trash2, Users } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { Paginated } from '@/types/fiscal';

interface DriverRow {
    id: number;
    name: string;
    cpf_masked: string;
    line: string;
    line_label: string;
    is_default: boolean;
    is_active: boolean;
}

const props = defineProps<{
    drivers: Paginated<DriverRow>;
    filters: { chip: string; search: string };
    kpis: { total: number; active: number; vehicle_removal: number; tank_alcohol: number };
}>();

const search = ref(props.filters.search);
const deleteTarget = ref<DriverRow | null>(null);
const busy = ref(false);

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    router.get(
        '/app/cadastros/motoristas',
        {
            chip: overrides.chip ?? props.filters.chip,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function submitDelete(): void {
    if (!deleteTarget.value) {
        return;
    }
    busy.value = true;
    router.delete(`/app/cadastros/motoristas/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            deleteTarget.value = null;
        },
    });
}

const chips: Array<{ key: string; label: string; count?: number }> = [
    { key: 'all', label: 'Todos', count: props.kpis.total },
    { key: 'active', label: 'Ativos', count: props.kpis.active },
    { key: 'vehicle_removal', label: 'Remoção de veículos', count: props.kpis.vehicle_removal },
    { key: 'tank_alcohol', label: 'Tanque de álcool', count: props.kpis.tank_alcohol },
    { key: 'general_cargo', label: 'Carga geral' },
];
</script>

<template>
    <Head title="Motoristas · Cadastros" />

    <AppShell active-module="drivers" :breadcrumbs="[{ label: 'Cadastros' }, { label: 'Motoristas MDF-e' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Motoristas MDF-e
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Condutores habilitados por modalidade operacional e definição do motorista padrão de remoção.
                </p>
            </div>
            <Link href="/app/cadastros/motoristas/novo" class="va-btn va-btn-primary no-underline">
                <Plus class="h-3.5 w-3.5" />
                <span>Novo motorista</span>
            </Link>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total cadastrados" :value="props.kpis.total" footnote="Todos os tipos de emissão" :icon="Users" />
            <KpiCard label="Ativos" :value="props.kpis.active" footnote="Selecionáveis no MDF-e" :icon="Check" tone="good" />
            <KpiCard label="Remoção de veículos" :value="props.kpis.vehicle_removal" footnote="Operação Copart" :icon="Users" />
            <KpiCard label="Tanque de álcool" :value="props.kpis.tank_alcohol" footnote="Operação granel líquido" :icon="Users" />
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--line)] px-4.5 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="item in chips"
                        :key="item.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-1 text-[11px]"
                        :class="
                            props.filters.chip === item.key
                                ? 'border-[#cfd8ff] bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--text)]'
                        "
                        @click="applyFilters({ chip: item.key })"
                    >
                        <span>{{ item.label }}</span>
                        <span v-if="item.count !== undefined" class="mono text-[10px] opacity-80">{{ item.count }}</span>
                    </button>
                </div>

                <div class="flex min-w-[220px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                    <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Buscar nome ou CPF..."
                        class="w-full border-0 bg-transparent text-[11px] outline-none"
                        @keyup.enter="applyFilters()"
                    />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Motorista</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CPF</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Tipo de emissão</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="driver in props.drivers.data" :key="driver.id" class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]">
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/cadastros/motoristas/${driver.id}/editar`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Users class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="block text-[12px] text-[var(--text)]">{{ driver.name }}</strong>
                                        <span
                                            v-if="driver.is_default"
                                            class="mt-0.5 inline-flex items-center gap-1 rounded-[4px] bg-[var(--soft)] px-1.5 py-0.5 text-[9px] font-bold text-[var(--accent)] uppercase"
                                        >
                                            <Star class="h-2.5 w-2.5" />
                                            Fixo na remoção
                                        </span>
                                    </div>
                                </Link>
                            </td>
                            <td class="mono px-3.5 py-3 text-[11px] text-[var(--text)]">{{ driver.cpf_masked }}</td>
                            <td class="px-3.5 py-3">
                                <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-bold uppercase">{{ driver.line_label }}</span>
                            </td>
                            <td class="px-3.5 py-3">
                                <StatusPill :tone="driver.is_active ? 'good' : 'neutral'" :label="driver.is_active ? 'Ativo' : 'Inativo'" />
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <Link :href="`/app/cadastros/motoristas/${driver.id}/editar`" class="va-btn va-btn-sm no-underline">
                                        Editar
                                    </Link>
                                    <button
                                        type="button"
                                        class="va-btn va-btn-danger va-btn-sm"
                                        title="Excluir motorista"
                                        @click="deleteTarget = driver"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                    <Link :href="`/app/cadastros/motoristas/${driver.id}/editar`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.drivers.data.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum motorista encontrado com os filtros atuais.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.drivers" item-label="motoristas" />
        </div>

        <ConfirmModal
            :open="deleteTarget !== null"
            eyebrow="Exclusão de cadastro"
            :title="`Excluir motorista ${deleteTarget?.name ?? ''}`"
            subtitle="Esta ação remove o motorista do cadastro de MDF-e. MDF-es já emitidos mantêm o snapshot original."
            confirm-label="Confirmar exclusão"
            confirm-variant="danger"
            :loading="busy"
            @close="deleteTarget = null"
            @confirm="submitDelete"
        />
    </AppShell>
</template>
