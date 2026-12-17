<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Banknote,
    Bell,
    Box,
    Building2,
    Calculator,
    CarFront,
    ClipboardList,
    ExternalLink,
    FileText,
    History,
    Inbox,
    Layers,
    LogOut,
    Mail,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Shield,
    Ticket,
    Truck,
    Users,
    X,
} from 'lucide-vue-next';
import AnttFreightCalculator from '@/Components/AnttFreightCalculator.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import { initials } from '@/lib/format';
import type { BreadcrumbItem, SharedProps } from '@/types/fiscal';

const props = defineProps<{
    activeModule:
        | 'registers'
        | 'cte-batches'
        | 'cte'
        | 'mdfe'
        | 'ciot'
        | 'payment-batches'
        | 'integration-inbox'
        | 'companies'
        | 'vehicles'
        | 'drivers'
        | 'activity-logs'
        | 'microsoft-graph';
    breadcrumbs: BreadcrumbItem[];
}>();

const SIDEBAR_STORAGE_KEY = 'remoco_sidebar_collapsed';
const sidebarCollapsed = ref(false);
const mobileDrawerOpen = ref(false);
const showAnttModal = ref(false);
const showAlertsPopover = ref(false);
const alertsPopoverRef = ref<HTMLElement | null>(null);

onMounted(() => {
    try {
        sidebarCollapsed.value = window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
    } catch {
        // Ignore storage restrictions
    }
    window.addEventListener('keydown', onKeyDown);
    document.addEventListener('mousedown', onDocumentClick);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeyDown);
    document.removeEventListener('mousedown', onDocumentClick);
});

const removeNavigateListener = router.on('navigate', () => {
    mobileDrawerOpen.value = false;
    showAlertsPopover.value = false;
});

onBeforeUnmount(() => {
    removeNavigateListener();
});

function toggleSidebar(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    try {
        window.localStorage.setItem(SIDEBAR_STORAGE_KEY, sidebarCollapsed.value ? '1' : '0');
    } catch {
        // Ignore storage restrictions
    }
}

function onKeyDown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        mobileDrawerOpen.value = false;
        showAlertsPopover.value = false;
    }
}

function onDocumentClick(event: MouseEvent): void {
    if (!showAlertsPopover.value) {
        return;
    }
    const target = event.target as HTMLElement;
    if (alertsPopoverRef.value?.contains(target) || target.closest('[data-alerts-trigger]')) {
        return;
    }
    showAlertsPopover.value = false;
}

function logout(): void {
    router.post('/app/logout');
}

const page = usePage<{
    auth: SharedProps['auth'];
    flash: SharedProps['flash'];
    fiscal: SharedProps['fiscal'];
    alerts: SharedProps['alerts'];
}>();

const user = computed(() => page.props.auth.user);
const fiscal = computed(() => page.props.fiscal);
const alerts = computed(() => page.props.alerts);

const alertsAttentionCount = computed(() => {
    const a = alerts.value;
    if (!a) {
        return 0;
    }
    const certWarn = a.certificate.tone === 'bad' || a.certificate.tone === 'warn' ? 1 : 0;
    return a.inbox_alert + a.inbox_pending + a.open_ciots + certWarn;
});

const hasUrgentAlert = computed(() => {
    const a = alerts.value;
    if (!a) {
        return false;
    }
    return a.inbox_alert > 0 || a.certificate.tone === 'bad';
});

interface ToastItem {
    id: number;
    tone: 'good' | 'warn' | 'bad';
    message: string;
}

const toasts = ref<ToastItem[]>([]);
let nextToastId = 1;

function pushToast(tone: ToastItem['tone'], message: string): void {
    const id = nextToastId++;
    toasts.value.push({ id, tone, message });
    window.setTimeout(() => {
        toasts.value = toasts.value.filter((t) => t.id !== id);
    }, 5200);
}

watch(
    () => [page.props.flash.success, page.props.flash.warning, page.props.flash.error],
    ([success, warning, error]) => {
        if (success) {
            pushToast('good', success);
        }
        if (warning) {
            pushToast('warn', warning);
        }
        if (error) {
            pushToast('bad', error);
        }
    },
    { immediate: true },
);

const operationsNavItems = [
    { key: 'registers', label: 'Registros', href: '/app/operacional/registros', icon: ClipboardList },
] as const;

const navItems = [
    { key: 'cte-batches', label: 'Lotes de CT-e', href: '/app/emissoes/lotes-cte', icon: Layers },
    { key: 'cte', label: 'CT-e', href: '/app/emissoes/cte', icon: FileText },
    { key: 'mdfe', label: 'MDF-e', href: '/app/emissoes/mdfe', icon: Truck },
    { key: 'ciot', label: 'CIOT', href: '/app/emissoes/ciot', icon: Ticket },
] as const;

const financialNavItems = [
    { key: 'integration-inbox', label: 'Integrações por e-mail', href: '/app/financeiro/integracoes', icon: Inbox },
    { key: 'payment-batches', label: 'Lotes de pagamento', href: '/app/financeiro/pagamentos', icon: Banknote },
] as const;

const catalogNavItems = [
    { key: 'companies', label: 'Empresas', href: '/app/cadastros/empresas', icon: Building2 },
    { key: 'vehicles', label: 'Frota', href: '/app/cadastros/frota', icon: CarFront },
    { key: 'drivers', label: 'Motoristas MDF-e', href: '/app/cadastros/motoristas', icon: Users },
] as const;

const systemNavItems = [
    { key: 'activity-logs', label: 'Logs de atividades', href: '/app/sistema/auditoria', icon: History },
    { key: 'microsoft-graph', label: 'Outlook', href: '/app/sistema/outlook', icon: Mail },
] as const;
</script>

<template>
    <div
        class="grid min-h-screen grid-cols-1 transition-[grid-template-columns] duration-200"
        :class="sidebarCollapsed ? 'lg:grid-cols-[68px_minmax(0,1fr)]' : 'lg:grid-cols-[224px_minmax(0,1fr)]'"
    >
        <!-- Mobile backdrop -->
        <div
            v-if="mobileDrawerOpen"
            class="fixed inset-0 z-[65] bg-black/40 backdrop-blur-[1px] lg:hidden"
            @click="mobileDrawerOpen = false"
        />

        <!-- Sidebar (slide-over drawer on mobile, collapsible rail on desktop) -->
        <aside
            class="fixed inset-y-0 left-0 z-[70] flex w-[240px] flex-col gap-3.5 overflow-y-auto border-r border-[var(--line)] bg-[var(--surface)] py-4.5 transition-transform duration-200 lg:static lg:z-auto lg:w-auto lg:translate-x-0"
            :class="[
                mobileDrawerOpen ? 'translate-x-0 shadow-[0_20px_50px_#0004]' : '-translate-x-full',
                sidebarCollapsed ? 'lg:px-2.5' : 'px-3.5',
            ]"
        >
            <div class="flex items-center justify-between gap-2 px-1">
                <Link
                    href="/app/operacional/registros"
                    class="flex items-center gap-2.5 text-[17px] font-bold tracking-[-0.6px] text-[var(--text)] no-underline"
                    :class="sidebarCollapsed ? 'lg:mx-auto' : ''"
                    title="remoco."
                >
                    <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-[9px] bg-[var(--accent)] text-white">
                        <Box class="h-[18px] w-[18px]" :stroke-width="1.8" />
                    </div>
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">remoco.</span>
                </Link>

                <button
                    type="button"
                    class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] lg:hidden"
                    aria-label="Fechar menu"
                    @click="mobileDrawerOpen = false"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <div
                class="flex items-center gap-2.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] py-2"
                :class="sidebarCollapsed ? 'px-2.5 lg:justify-center lg:px-1.5' : 'px-2.5'"
                :title="sidebarCollapsed ? `${fiscal.app_name} · ${fiscal.environment_label}` : undefined"
            >
                <div class="grid h-[27px] w-[27px] shrink-0 place-items-center rounded-[6px] bg-[var(--soft)] text-[10px] font-bold text-[var(--accent)]">
                    CR
                </div>
                <div class="min-w-0" :class="sidebarCollapsed ? 'lg:hidden' : ''">
                    <strong class="block truncate text-[11px] leading-tight text-[var(--text)]">
                        {{ fiscal.app_name }}
                    </strong>
                    <small class="block truncate text-[10px] text-[var(--muted)]">
                        {{ fiscal.environment_label }} · SEFAZ/ANTT
                    </small>
                </div>
            </div>

            <nav class="flex flex-col gap-1">
                <div
                    class="px-2 pt-1 pb-0.5 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                >
                    Operacional
                </div>
                <Link
                    v-for="item in operationsNavItems"
                    :key="item.key"
                    :href="item.href"
                    :title="sidebarCollapsed ? item.label : undefined"
                    class="flex w-full items-center gap-2.5 rounded-[7px] py-2 text-[12px] no-underline transition-colors"
                    :class="[
                        sidebarCollapsed ? 'px-2.5 lg:justify-center lg:px-0' : 'px-2.5',
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]',
                    ]"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                </Link>
            </nav>

            <nav class="flex flex-col gap-1">
                <div
                    class="px-2 pt-1 pb-0.5 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                >
                    Emissões
                </div>
                <Link
                    v-for="item in navItems"
                    :key="item.key"
                    :href="item.href"
                    :title="sidebarCollapsed ? item.label : undefined"
                    class="relative flex w-full items-center gap-2.5 rounded-[7px] py-2 text-[12px] no-underline transition-colors"
                    :class="[
                        sidebarCollapsed ? 'px-2.5 lg:justify-center lg:px-0' : 'px-2.5',
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]',
                    ]"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                    <span
                        v-if="item.key === 'ciot' && fiscal.open_ciots_count > 0"
                        class="mono rounded-full bg-[var(--warn-bg)] px-1.5 py-0.5 text-[10px] font-bold text-[var(--warn-text)]"
                        :class="sidebarCollapsed ? 'ml-auto lg:absolute lg:top-0.5 lg:right-0.5 lg:ml-0 lg:px-1 lg:py-0 lg:text-[8px]' : 'ml-auto'"
                    >
                        {{ fiscal.open_ciots_count }}
                    </span>
                </Link>
            </nav>

            <nav class="flex flex-col gap-1">
                <div
                    class="px-2 pt-1 pb-0.5 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                >
                    Financeiro
                </div>
                <Link
                    v-for="item in financialNavItems"
                    :key="item.key"
                    :href="item.href"
                    :title="sidebarCollapsed ? item.label : undefined"
                    class="relative flex w-full items-center gap-2.5 rounded-[7px] py-2 text-[12px] no-underline transition-colors"
                    :class="[
                        sidebarCollapsed ? 'px-2.5 lg:justify-center lg:px-0' : 'px-2.5',
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]',
                    ]"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                    <span
                        v-if="item.key === 'integration-inbox' && alerts && alerts.inbox_pending + alerts.inbox_alert > 0"
                        class="mono rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                        :class="[
                            alerts.inbox_alert > 0 ? 'bg-[var(--bad-bg)] text-[var(--bad-text)]' : 'bg-[var(--warn-bg)] text-[var(--warn-text)]',
                            sidebarCollapsed ? 'ml-auto lg:absolute lg:top-0.5 lg:right-0.5 lg:ml-0 lg:px-1 lg:py-0 lg:text-[8px]' : 'ml-auto',
                        ]"
                    >
                        {{ alerts.inbox_pending + alerts.inbox_alert }}
                    </span>
                </Link>
            </nav>

            <nav class="flex flex-col gap-1">
                <div
                    class="px-2 pt-1 pb-0.5 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                >
                    Cadastros
                </div>
                <Link
                    v-for="item in catalogNavItems"
                    :key="item.key"
                    :href="item.href"
                    :title="sidebarCollapsed ? item.label : undefined"
                    class="flex w-full items-center gap-2.5 rounded-[7px] py-2 text-[12px] no-underline transition-colors"
                    :class="[
                        sidebarCollapsed ? 'px-2.5 lg:justify-center lg:px-0' : 'px-2.5',
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]',
                    ]"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                </Link>
            </nav>

            <nav v-if="user?.can_access_system" class="flex flex-col gap-1">
                <div
                    class="px-2 pt-1 pb-0.5 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase"
                    :class="sidebarCollapsed ? 'lg:hidden' : ''"
                >
                    Sistema
                </div>
                <Link
                    v-for="item in systemNavItems"
                    :key="item.key"
                    :href="item.href"
                    :title="sidebarCollapsed ? item.label : undefined"
                    class="flex w-full items-center gap-2.5 rounded-[7px] py-2 text-[12px] no-underline transition-colors"
                    :class="[
                        sidebarCollapsed ? 'px-2.5 lg:justify-center lg:px-0' : 'px-2.5',
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]',
                    ]"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">{{ item.label }}</span>
                </Link>
            </nav>

            <div class="mt-auto flex flex-col gap-2 border-t border-[var(--line)] pt-3">
                <a
                    href="/admin"
                    :title="sidebarCollapsed ? 'Painel Filament' : undefined"
                    class="flex w-full items-center gap-2 rounded-[7px] py-1.5 text-[11px] font-medium text-[var(--muted)] no-underline transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)]"
                    :class="sidebarCollapsed ? 'justify-between px-2.5 lg:justify-center lg:px-0' : 'justify-between px-2.5'"
                >
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">Painel Filament</span>
                    <ExternalLink class="h-3.5 w-3.5 shrink-0 opacity-60" />
                </a>

                <div
                    class="flex items-center gap-2"
                    :class="sidebarCollapsed ? 'lg:flex-col lg:justify-center' : 'justify-between'"
                >
                    <div
                        class="flex min-w-0 items-center gap-2"
                        :title="sidebarCollapsed ? `${user?.name || 'Operador'} (${user?.email || ''})` : undefined"
                    >
                        <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-full bg-[var(--soft)] text-[11px] font-bold text-[var(--accent)]">
                            {{ initials(user?.name) }}
                        </div>
                        <div class="min-w-0" :class="sidebarCollapsed ? 'lg:hidden' : ''">
                            <strong class="block truncate text-[11px] text-[var(--text)]">{{ user?.name || 'Operador' }}</strong>
                            <small class="block truncate text-[10px] text-[var(--muted)]">{{ user?.email || 'Sessão ativa' }}</small>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="grid h-7 w-7 shrink-0 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:border-[var(--bad-text)]/40 hover:bg-[var(--bad-bg)] hover:text-[var(--bad-text)]"
                        title="Sair do sistema"
                        @click="logout"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </aside>

        <div class="flex min-w-0 flex-col">
            <header class="sticky top-0 z-40 flex h-14 items-center justify-between gap-2 border-b border-[var(--line)] bg-[var(--surface)]/95 px-4 backdrop-blur-sm lg:h-16 lg:px-8">
                <div class="flex min-w-0 items-center gap-2">
                    <button
                        type="button"
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-[7px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] lg:hidden"
                        aria-label="Abrir menu"
                        @click="mobileDrawerOpen = true"
                    >
                        <Menu class="h-4 w-4" />
                    </button>

                    <button
                        type="button"
                        class="hidden h-8 w-8 shrink-0 place-items-center rounded-[7px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] lg:grid"
                        :title="sidebarCollapsed ? 'Expandir menu lateral' : 'Recolher menu lateral'"
                        @click="toggleSidebar"
                    >
                        <PanelLeftOpen v-if="sidebarCollapsed" class="h-4 w-4" />
                        <PanelLeftClose v-else class="h-4 w-4" />
                    </button>

                    <div class="flex min-w-0 items-center gap-1.5 truncate text-[11px] text-[var(--muted)]">
                        <template v-for="(crumb, idx) in props.breadcrumbs" :key="idx">
                            <span v-if="idx > 0" class="shrink-0">›</span>
                            <Link
                                v-if="crumb.href && idx < props.breadcrumbs.length - 1"
                                :href="crumb.href"
                                class="truncate text-[var(--muted)] no-underline hover:text-[var(--accent)] hover:underline"
                            >
                                {{ crumb.label }}
                            </Link>
                            <b v-else class="truncate font-semibold text-[var(--text)]">{{ crumb.label }}</b>
                        </template>
                    </div>
                </div>

                <div class="relative flex shrink-0 items-center gap-2 text-[11px] text-[var(--muted)]">
                    <!-- Quick-access Operational Status / Alerts Popover -->
                    <button
                        v-if="alerts"
                        type="button"
                        data-alerts-trigger
                        class="va-btn va-btn-sm relative"
                        :class="
                            hasUrgentAlert
                                ? '!border-[var(--bad-text)]/40 !bg-[var(--bad-bg)] !text-[var(--bad-text)]'
                                : alertsAttentionCount > 0
                                  ? '!border-[var(--warn-text)]/40 !bg-[var(--warn-bg)] !text-[var(--warn-text)]'
                                  : ''
                        "
                        title="Resumo operacional: pendências de e-mail, certificado A1 e CIOTs em aberto"
                        @click="showAlertsPopover = !showAlertsPopover"
                    >
                        <Bell class="h-3.5 w-3.5" />
                        <span class="hidden md:inline">Resumo</span>
                        <span
                            v-if="alertsAttentionCount > 0"
                            class="mono rounded-full px-1.5 py-0.2 text-[10px] font-bold"
                            :class="hasUrgentAlert ? 'bg-[var(--bad-text)] text-white' : 'bg-[var(--warn-text)] text-white'"
                        >
                            {{ alertsAttentionCount }}
                        </span>
                    </button>

                    <!-- Operational Status Popover Panel -->
                    <div
                        v-if="showAlertsPopover && alerts"
                        ref="alertsPopoverRef"
                        class="fixed top-15 right-4 z-[85] w-[320px] max-w-[calc(100vw-2rem)] rounded-[12px] border border-[var(--line)] bg-[var(--surface)] p-3.5 shadow-[0_16px_42px_#0002] sm:absolute sm:top-10 sm:right-0"
                    >
                        <div class="mb-2.5 flex items-center justify-between border-b border-[var(--line)] pb-2">
                            <span class="text-[10px] font-bold tracking-[0.08em] text-[var(--muted)] uppercase">
                                Painel Rápido · Operação
                            </span>
                            <button type="button" class="text-[var(--muted)] hover:text-[var(--text)]" @click="showAlertsPopover = false">
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </div>

                        <div class="flex flex-col gap-2">
                            <Link
                                :href="alerts.inbox_alert > 0 ? '/app/financeiro/integracoes?status=alert' : '/app/financeiro/integracoes?status=pending'"
                                class="flex items-start gap-2.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 no-underline transition-colors hover:border-[#cfd8ff] hover:bg-[var(--soft)]"
                            >
                                <div
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-[7px]"
                                    :class="
                                        alerts.inbox_alert > 0
                                            ? 'bg-[var(--bad-bg)] text-[var(--bad-text)]'
                                            : alerts.inbox_pending > 0
                                              ? 'bg-[var(--warn-bg)] text-[var(--warn-text)]'
                                              : 'bg-[var(--good-bg)] text-[var(--good-text)]'
                                    "
                                >
                                    <AlertTriangle v-if="alerts.inbox_alert > 0" class="h-4 w-4" />
                                    <Inbox v-else class="h-4 w-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <strong class="text-[11px] text-[var(--text)]">Pendências de E-mail</strong>
                                        <span class="mono text-[11px] font-bold text-[var(--text)]">
                                            {{ alerts.inbox_alert + alerts.inbox_pending }}
                                        </span>
                                    </div>
                                    <small class="block text-[10px] text-[var(--muted)]">
                                        {{ alerts.inbox_alert }} alerta(s) · {{ alerts.inbox_pending }} pendente(s)
                                    </small>
                                </div>
                            </Link>

                            <Link
                                href="/app/emissoes/ciot?chip=open"
                                class="flex items-start gap-2.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 no-underline transition-colors hover:border-[#cfd8ff] hover:bg-[var(--soft)]"
                            >
                                <div
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-[7px]"
                                    :class="alerts.open_ciots > 0 ? 'bg-[var(--warn-bg)] text-[var(--warn-text)]' : 'bg-[var(--good-bg)] text-[var(--good-text)]'"
                                >
                                    <Ticket class="h-4 w-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <strong class="text-[11px] text-[var(--text)]">CIOTs em aberto</strong>
                                        <span class="mono text-[11px] font-bold text-[var(--text)]">{{ alerts.open_ciots }}</span>
                                    </div>
                                    <small class="block truncate text-[10px] text-[var(--muted)]">
                                        {{
                                            alerts.oldest_open_ciot
                                                ? `Mais antigo: ${alerts.oldest_open_ciot.number} (${alerts.oldest_open_ciot.date || '—'})`
                                                : 'Nenhum CIOT aguardando encerramento'
                                        }}
                                    </small>
                                </div>
                            </Link>

                            <div class="flex items-start gap-2.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5">
                                <div
                                    class="grid h-8 w-8 shrink-0 place-items-center rounded-[7px]"
                                    :class="
                                        alerts.certificate.tone === 'bad'
                                            ? 'bg-[var(--bad-bg)] text-[var(--bad-text)]'
                                            : alerts.certificate.tone === 'warn'
                                              ? 'bg-[var(--warn-bg)] text-[var(--warn-text)]'
                                              : alerts.certificate.tone === 'good'
                                                ? 'bg-[var(--good-bg)] text-[var(--good-text)]'
                                                : 'bg-[var(--neutral-bg)] text-[var(--neutral-text)]'
                                    "
                                >
                                    <Shield class="h-4 w-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <strong class="text-[11px] text-[var(--text)]">Certificado A1 (SEFAZ/ANTT)</strong>
                                        <span class="mono text-[11px] font-bold text-[var(--text)]">{{ alerts.certificate.value }}</span>
                                    </div>
                                    <small class="block text-[10px] text-[var(--muted)]">{{ alerts.certificate.footnote }}</small>
                                </div>
                            </div>

                            <Link
                                href="/app/emissoes/mdfe?chip=authorized"
                                class="flex items-start gap-2.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 no-underline transition-colors hover:border-[#cfd8ff] hover:bg-[var(--soft)]"
                            >
                                <div class="grid h-8 w-8 shrink-0 place-items-center rounded-[7px] bg-[var(--soft)] text-[var(--accent)]">
                                    <Truck class="h-4 w-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <strong class="text-[11px] text-[var(--text)]">MDF-es em trânsito (100)</strong>
                                        <span class="mono text-[11px] font-bold text-[var(--text)]">{{ alerts.open_mdfes }}</span>
                                    </div>
                                    <small class="block text-[10px] text-[var(--muted)]">Aguardando encerramento</small>
                                </div>
                            </Link>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="va-btn va-btn-sm"
                        title="Calculadora de Piso Mínimo ANTT"
                        @click="showAnttModal = true"
                    >
                        <Calculator class="h-3.5 w-3.5 text-[var(--accent)]" />
                        <span class="hidden sm:inline">Calculadora ANTT</span>
                    </button>
                    <span
                        class="rounded-[4px] px-2 py-0.5 text-[9px] font-bold tracking-[0.06em] uppercase"
                        :class="
                            fiscal.tp_amb === '1'
                                ? 'bg-[var(--good-bg)] text-[var(--good-text)]'
                                : 'bg-[var(--warn-bg)] text-[var(--warn-text)]'
                        "
                    >
                        {{ fiscal.environment_label }}
                    </span>
                </div>
            </header>

            <main
                class="mx-auto w-full flex-1 px-4 pt-5 pb-24 transition-[max-width] duration-200 lg:px-8 lg:pt-7"
                :class="sidebarCollapsed ? 'max-w-[1760px]' : 'max-w-[1520px]'"
            >
                <slot />
            </main>
        </div>
    </div>

    <div class="fixed right-4 bottom-4 z-[80] flex flex-col gap-2 sm:right-5 sm:bottom-5">
        <div
            v-for="toast in toasts"
            :key="toast.id"
            class="flex max-w-[360px] items-start justify-between gap-3 rounded-[9px] border px-3.5 py-2.5 text-[11px] font-medium shadow-[0_8px_30px_#0002]"
            :class="
                toast.tone === 'good'
                    ? 'border-[#508b73] bg-[#203d34] text-[#e8fff7]'
                    : toast.tone === 'warn'
                      ? 'border-[#b5892a] bg-[#3d3115] text-[#fff6dc]'
                      : 'border-[#b24a59] bg-[#411b22] text-[#ffe8ec]'
            "
        >
            <span>{{ toast.message }}</span>
            <button type="button" class="opacity-70 hover:opacity-100" @click="toasts = toasts.filter((t) => t.id !== toast.id)">
                <X class="h-3.5 w-3.5" />
            </button>
        </div>
    </div>

    <ConfirmModal
        :open="showAnttModal"
        eyebrow="Calculadora Rápida · ANTT"
        title="Piso Mínimo de Frete ANTT"
        max-width="lg"
        @close="showAnttModal = false"
    >
        <AnttFreightCalculator :show-apply-button="false" initial-distance-km="500,00" />
        <template #footer>
            <button type="button" class="va-btn va-btn-primary" @click="showAnttModal = false">
                Fechar
            </button>
        </template>
    </ConfirmModal>

    <slot name="global-modals" />
</template>
