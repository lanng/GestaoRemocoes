<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Check, ExternalLink, Mail } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import StatusPill from '@/Components/StatusPill.vue';

const props = defineProps<{
    connection: {
        is_active: boolean;
        account_email: string | null;
        last_synced_at: string | null;
        last_error: string | null;
    } | null;
    connect_url: string;
}>();
</script>

<template>
    <Head title="Integração Outlook · Sistema" />

    <AppShell active-module="microsoft-graph" :breadcrumbs="[{ label: 'Sistema' }, { label: 'Integração Outlook' }]">
        <div class="mb-5">
            <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                Integração Outlook (Microsoft Graph)
            </h1>
            <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                Conexão OAuth da caixa de e-mails utilizada para leitura automática de pedidos de remoção, checklists e avisos de CT-e.
            </p>
        </div>

        <div class="va-card max-w-[680px] p-6">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="grid h-9 w-9 place-items-center rounded-[9px] bg-[var(--soft)] text-[var(--accent)]">
                        <Mail class="h-4.5 w-4.5" />
                    </div>
                    <div>
                        <strong class="block text-[14px]">Conexão Microsoft Graph</strong>
                        <small class="text-[11px] text-[var(--muted)]">Sincronização automática de e-mails</small>
                    </div>
                </div>
                <StatusPill
                    :tone="props.connection?.is_active ? 'good' : 'warn'"
                    :label="props.connection?.is_active ? 'Conectada' : 'Desconectada'"
                />
            </div>

            <div v-if="props.connection?.is_active" class="flex flex-col gap-3 rounded-[9px] border border-[var(--line)] bg-[var(--bg)] p-4 text-[12px]">
                <div class="flex items-center gap-2 text-[var(--good-text)]">
                    <Check class="h-4 w-4" />
                    <span>Conta ativa: <strong>{{ props.connection.account_email }}</strong></span>
                </div>
                <div>
                    <span class="text-[var(--muted)]">Última sincronização: </span>
                    <strong class="mono">{{ props.connection.last_synced_at || 'Ainda não sincronizado' }}</strong>
                </div>
                <div v-if="props.connection.last_error" class="va-note va-note-bad">
                    <strong class="block">Último erro</strong>
                    {{ props.connection.last_error }}
                </div>
            </div>

            <div v-else class="flex flex-col items-start gap-4 rounded-[9px] border border-[var(--line)] bg-[var(--bg)] p-4 text-[12px]">
                <p class="m-0 text-[var(--muted)]">
                    Nenhuma conta Outlook está conectada no momento. Clique abaixo para autorizar a caixa de entrada via Microsoft Graph.
                </p>
                <a :href="props.connect_url" class="va-btn va-btn-primary no-underline">
                    <Mail class="h-3.5 w-3.5" />
                    <span>Conectar Outlook</span>
                    <ExternalLink class="h-3 w-3 opacity-70" />
                </a>
            </div>
        </div>
    </AppShell>
</template>
