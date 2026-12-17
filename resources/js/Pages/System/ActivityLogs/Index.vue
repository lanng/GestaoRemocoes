<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, History, Search } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import type { Paginated } from '@/types/fiscal';

interface ActivityRow {
    id: number;
    created_at: string | null;
    log_name: string | null;
    description: string;
    causer_name: string;
    subject_label: string;
    subject_id: number | null;
}

const props = defineProps<{
    activities: Paginated<ActivityRow>;
    log_names: string[];
    filters: { log_name: string; search: string };
}>();

const search = ref(props.filters.search);
const logName = ref(props.filters.log_name);

function applyFilters(): void {
    router.get(
        '/app/sistema/auditoria',
        {
            log_name: logName.value,
            search: search.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <Head title="Auditoria · Sistema" />

    <AppShell active-module="activity-logs" :breadcrumbs="[{ label: 'Sistema' }, { label: 'Logs de Atividades' }]">
        <div class="mb-5">
            <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                Logs de Atividades
            </h1>
            <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                Histórico de auditoria de alterações em registros, CIOTs, CT-es, MDF-es e pagamentos.
            </p>
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-[var(--line)] px-4 py-3">
                <select v-model="logName" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters">
                    <option value="">Todos os logs</option>
                    <option v-for="name in props.log_names" :key="name" :value="name">{{ name }}</option>
                </select>

                <div class="flex min-w-[240px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                    <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Buscar descrição, log ou entidade..."
                        class="w-full border-0 bg-transparent text-[11px] outline-none"
                        @keyup.enter="applyFilters"
                    />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Data e hora</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Log / Entidade</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ação</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Usuário</th>
                            <th class="px-3.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Detalhes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.activities.data"
                            :key="row.id"
                            class="cursor-pointer border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]/60"
                            @click="router.visit(`/app/sistema/auditoria/${row.id}`)"
                        >
                            <td class="mono px-3.5 py-2.5 text-[11px] text-[var(--muted)]">{{ row.created_at || '—' }}</td>
                            <td class="px-3.5 py-2.5">
                                <div class="flex items-center gap-1.5">
                                    <History class="h-3.5 w-3.5 text-[var(--accent)]" />
                                    <span class="rounded-[4px] bg-[var(--neutral-bg)] px-1.5 py-0.5 text-[9px] font-bold uppercase">{{ row.subject_label }}</span>
                                    <span v-if="row.subject_id" class="mono text-[10px] text-[var(--muted)]">#{{ row.subject_id }}</span>
                                </div>
                                <small class="block text-[10px] text-[var(--muted)]">{{ row.log_name || 'default' }}</small>
                            </td>
                            <td class="px-3.5 py-2.5 font-medium text-[var(--text)]">{{ row.description }}</td>
                            <td class="px-3.5 py-2.5 text-[11px]">{{ row.causer_name }}</td>
                            <td class="px-3.5 py-2.5" @click.stop>
                                <div class="flex justify-end">
                                    <Link :href="`/app/sistema/auditoria/${row.id}`" class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]">
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.activities.data.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum registro de atividade encontrado.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.activities" item-label="atividades" />
        </div>
    </AppShell>
</template>
