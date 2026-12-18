<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';

const props = defineProps<{
    activity: {
        id: number;
        created_at: string | null;
        log_name: string | null;
        description: string;
        causer_name: string;
        subject_label: string;
        subject_id: number | null;
        changes: Array<{ field: string; old: string | null; new: string | null }>;
    };
}>();
</script>

<template>
    <Head :title="`Log #${props.activity.id} · Auditoria`" />

    <AppShell
        active-module="activity-logs"
        :breadcrumbs="[
            { label: 'Sistema' },
            { label: 'Logs de Atividades', href: '/app/sistema/auditoria' },
            { label: `#${props.activity.id}` },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.8px]">
                    {{ props.activity.description }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.activity.subject_label }} #{{ props.activity.subject_id || '—' }} · {{ props.activity.causer_name }} · {{ props.activity.created_at }}
                </p>
            </div>
            <Link href="/app/sistema/auditoria" class="va-btn no-underline">
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Voltar</span>
            </Link>
        </div>

        <div class="va-card overflow-hidden">
            <div class="border-b border-[var(--line)] px-4.5 py-3">
                <h2 class="m-0 text-[14px] font-semibold">Alterações registradas ({{ props.activity.changes.length }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[12px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Campo</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Valor anterior</th>
                            <th class="px-3.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Novo valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in props.activity.changes" :key="row.field" class="border-b border-[var(--line)] last:border-b-0">
                            <td class="mono px-3.5 py-2.5 font-semibold">{{ row.field }}</td>
                            <td class="px-3.5 py-2.5 text-[var(--muted)]">{{ row.old ?? '—' }}</td>
                            <td class="px-3.5 py-2.5 font-medium text-[var(--accent)]">{{ row.new ?? '—' }}</td>
                        </tr>
                        <tr v-if="props.activity.changes.length === 0">
                            <td colspan="3" class="px-4 py-8 text-center text-[12px] text-[var(--muted)]">
                                Nenhum campo detalhado registrado nesta atividade.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppShell>
</template>
