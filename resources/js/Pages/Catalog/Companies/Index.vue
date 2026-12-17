<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Check, ChevronRight, MapPin, Plus, Search } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import type { Paginated } from '@/types/fiscal';

interface CompanyRow {
    id: number;
    name: string;
    cnpj: string;
    ie: string | null;
    city: string | null;
    state: string | null;
    ibge_code: string | null;
    is_copart_yard: boolean;
    is_active: boolean;
}

const props = defineProps<{
    companies: Paginated<CompanyRow>;
    filters: { chip: string; search: string };
    kpis: { total: number; active: number; copart_yards: number; inactive: number };
}>();

const search = ref(props.filters.search);

function applyFilters(overrides: Partial<typeof props.filters> = {}): void {
    router.get(
        '/app/cadastros/empresas',
        {
            chip: overrides.chip ?? props.filters.chip,
            search: overrides.search ?? search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const chips: Array<{ key: string; label: string; count: number }> = [
    { key: 'all', label: 'Todas', count: props.kpis.total },
    { key: 'active', label: 'Ativas', count: props.kpis.active },
    { key: 'copart', label: 'Pátios Copart', count: props.kpis.copart_yards },
    { key: 'inactive', label: 'Inativas', count: props.kpis.inactive },
];
</script>

<template>
    <Head title="Empresas · Cadastros" />

    <AppShell active-module="companies" :breadcrumbs="[{ label: 'Cadastros' }, { label: 'Empresas' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Empresas e Pátios
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Cadastro fiscal neutro de pátios Copart, seguradoras, distribuidoras e destinatários usados no CT-e e CIOT.
                </p>
            </div>
            <Link href="/app/cadastros/empresas/nova" class="va-btn va-btn-primary no-underline">
                <Plus class="h-3.5 w-3.5" />
                <span>Nova empresa</span>
            </Link>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Total cadastradas" :value="props.kpis.total" footnote="Base fiscal unificada" :icon="Building2" />
            <KpiCard label="Empresas ativas" :value="props.kpis.active" footnote="Disponíveis na emissão" :icon="Check" tone="good" />
            <KpiCard label="Pátios Copart" :value="props.kpis.copart_yards" footnote="Exibidos nos CIOTs de lote" :icon="MapPin" tone="neutral" />
            <KpiCard label="Inativas" :value="props.kpis.inactive" footnote="Ocultas nas novas emissões" :icon="Building2" :tone="props.kpis.inactive > 0 ? 'warn' : 'neutral'" />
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
                        placeholder="Buscar razão social, CNPJ ou cidade..."
                        class="w-full border-0 bg-transparent text-[11px] outline-none"
                        @keyup.enter="applyFilters()"
                    />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Razão social</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">CNPJ / IE</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Cidade / UF</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Situação</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="company in props.companies.data" :key="company.id" class="border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]">
                            <td class="px-3.5 py-3">
                                <Link :href="`/app/cadastros/empresas/${company.id}/editar`" class="flex items-center gap-2.5 no-underline">
                                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                        <Building2 class="h-4 w-4" />
                                    </div>
                                    <div class="min-w-0">
                                        <strong class="block text-[12px] text-[var(--text)]">{{ company.name }}</strong>
                                        <span
                                            v-if="company.is_copart_yard"
                                            class="mt-0.5 inline-block rounded-[4px] bg-[var(--soft)] px-1.5 py-0.5 text-[9px] font-bold text-[var(--accent)] uppercase"
                                        >
                                            Pátio Copart
                                        </span>
                                    </div>
                                </Link>
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="mono text-[11px] font-medium text-[var(--text)]">{{ company.cnpj }}</div>
                                <small class="mono block text-[10px] text-[var(--muted)]">IE: {{ company.ie || 'Não contribuinte' }}</small>
                            </td>
                            <td class="px-3.5 py-3 text-[11px]">
                                <div class="text-[var(--text)]">{{ company.city || '—' }} / {{ company.state || '—' }}</div>
                                <small v-if="company.ibge_code" class="mono block text-[10px] text-[var(--muted)]">IBGE {{ company.ibge_code }}</small>
                            </td>
                            <td class="px-3.5 py-3">
                                <StatusPill :tone="company.is_active ? 'good' : 'neutral'" :label="company.is_active ? 'Ativa' : 'Inativa'" />
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex items-center justify-end gap-1.5">
                                    <Link :href="`/app/cadastros/empresas/${company.id}/editar`" class="va-btn va-btn-sm no-underline">
                                        Editar
                                    </Link>
                                    <Link :href="`/app/cadastros/empresas/${company.id}/editar`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.companies.data.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhuma empresa encontrada com os filtros atuais.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.companies" item-label="empresas" />
        </div>
    </AppShell>
</template>
