<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, ChevronRight, Plus, Search, Truck } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { Paginated } from '@/types/fiscal';

interface VehicleRow {
    id: number;
    plate: string;
    type: string;
    type_label: string;
    axles: number;
    rntrc: string | null;
    renavam: string | null;
    tare_kg: number | null;
    capacity_kg: number | null;
    uf: string | null;
    line: string | null;
    line_label: string;
    description: string | null;
    is_active: boolean;
}

const props = defineProps<{
    vehicles: Paginated<VehicleRow>;
    filters: { chip: string; search: string };
    kpis: { total: number; automotor: number; reboque: number; active: number };
}>();

const search = ref(props.filters.search);

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    router.get(
        '/app/cadastros/frota',
        {
            chip: overrides.chip ?? props.filters.chip,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const chips: Array<{ key: string; label: string; count: number }> = [
    { key: 'all', label: 'Todos', count: props.kpis.total },
    { key: 'automotor', label: 'Automotores', count: props.kpis.automotor },
    { key: 'reboque', label: 'Reboques', count: props.kpis.reboque },
    { key: 'active', label: 'Ativos', count: props.kpis.active },
];
</script>

<template>
    <Head title="Frota · Cadastros" />

    <AppShell active-module="vehicles" :breadcrumbs="[{ label: 'Cadastros' }, { label: 'Frota' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Veículos da frota
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Automotores e reboques utilizados na composição de CIOT, MDF-e e cálculo de eixos ANTT.
                </p>
            </div>
            <Link href="/app/cadastros/frota/novo" class="va-btn va-btn-primary no-underline">
                <Plus class="h-3.5 w-3.5" />
                <span>Novo veículo</span>
            </Link>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total da frota" :value="props.kpis.total" footnote="Unidades cadastradas" :icon="Truck" />
            <KpiCard label="Automotores" :value="props.kpis.automotor" footnote="Caminhões e cavalos mecânicos" :icon="Truck" />
            <KpiCard label="Reboques" :value="props.kpis.reboque" footnote="Carretas e implementos" :icon="Truck" />
            <KpiCard label="Ativos" :value="props.kpis.active" footnote="Disponíveis na emissão" :icon="Check" tone="good" />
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
                        <span class="mono text-[10px] opacity-80">{{ item.count }}</span>
                    </button>
                </div>

                <div class="flex min-w-[240px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                    <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Buscar placa, RNTRC, RENAVAM..."
                        class="w-full border-0 bg-transparent text-[11px] outline-none"
                        @keyup.enter="applyFilters()"
                    />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Placa / descrição</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Tipo / linha</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">RNTRC / RENAVAM</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Eixos / tara</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="v in props.vehicles.data" :key="v.id" class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]">
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/cadastros/frota/${v.id}/editar`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Truck class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <strong class="mono block text-[12px] text-[var(--text)]">{{ v.plate }} <span v-if="v.uf" class="font-normal text-[var(--muted)]">({{ v.uf }})</span></strong>
                                        <small class="block text-[10px] text-[var(--muted)]">{{ v.description || 'Sem descrição' }}</small>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span
                                        class="rounded-[4px] px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                        :class="v.type === 'automotor' ? 'bg-[var(--soft)] text-[var(--accent)]' : 'bg-[var(--neutral-bg)] text-[var(--neutral-text)]'"
                                    >
                                        {{ v.type_label }}
                                    </span>
                                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-semibold text-[var(--neutral-text)] uppercase">
                                        {{ v.line_label }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="mono text-[11px] text-[var(--text)]">RNTRC: {{ v.rntrc || '—' }}</div>
                                <small class="mono block text-[10px] text-[var(--muted)]">RENAVAM: {{ v.renavam || '—' }}</small>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <div class="font-medium text-[var(--text)]">{{ v.axles }} eixo(s)</div>
                                <small class="mono block text-[10px] text-[var(--muted)]">
                                    Tara: {{ v.tare_kg ?? '—' }} kg
                                    <template v-if="v.capacity_kg"> · Cap: {{ v.capacity_kg }} kg</template>
                                </small>
                            </td>
                            <td class="px-3.5 py-3">
                                <StatusPill :tone="v.is_active ? 'good' : 'neutral'" :label="v.is_active ? 'Ativo' : 'Inativo'" />
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <Link :href="`/app/cadastros/frota/${v.id}/editar`" class="va-btn va-btn-sm no-underline">
                                        Editar
                                    </Link>
                                    <Link :href="`/app/cadastros/frota/${v.id}/editar`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.vehicles.data.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum veículo encontrado com os filtros atuais.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.vehicles" item-label="veículos" />
        </div>
    </AppShell>
</template>
