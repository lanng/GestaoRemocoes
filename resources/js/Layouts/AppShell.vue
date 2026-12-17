<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Box,
    Building2,
    Calculator,
    CarFront,
    ClipboardList,
    ExternalLink,
    FileText,
    Layers,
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
    activeModule: 'registers' | 'cte-batches' | 'cte' | 'mdfe' | 'ciot' | 'companies' | 'vehicles' | 'drivers';
    breadcrumbs: BreadcrumbItem[];
}>();

const showAnttModal = ref(false);

const page = usePage<{
    auth: SharedProps['auth'];
    flash: SharedProps['flash'];
    fiscal: SharedProps['fiscal'];
}>();

const user = computed(() => page.props.auth.user);
const fiscal = computed(() => page.props.fiscal);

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

const catalogNavItems = [
    { key: 'companies', label: 'Empresas', href: '/app/cadastros/empresas', icon: Building2 },
    { key: 'vehicles', label: 'Frota', href: '/app/cadastros/frota', icon: CarFront },
    { key: 'drivers', label: 'Motoristas MDF-e', href: '/app/cadastros/motoristas', icon: Users },
] as const;

const adminLinks = [
    { label: 'Painel Filament', href: '/admin' },
];
</script>

<template>
    <div class="grid min-h-screen grid-cols-1 lg:grid-cols-[224px_minmax(0,1fr)]">
        <aside class="flex flex-col gap-4 border-b border-[var(--line)] bg-[var(--surface)] px-3.5 py-4.5 lg:border-r lg:border-b-0">
            <Link href="/app/emissoes/mdfe" class="flex items-center gap-2.5 px-1 text-[17px] font-bold tracking-[-0.6px] text-[var(--text)] no-underline">
                <div class="grid h-[30px] w-[30px] place-items-center rounded-[9px] bg-[var(--accent)] text-white">
                    <Box class="h-[18px] w-[18px]" :stroke-width="1.8" />
                </div>
                <span>remoco.</span>
            </Link>

            <div class="flex items-center gap-2.5 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] px-2.5 py-2">
                <div class="grid h-[27px] w-[27px] shrink-0 place-items-center rounded-[6px] bg-[var(--soft)] text-[10px] font-bold text-[var(--accent)]">
                    CR
                </div>
                <div class="min-w-0">
                    <strong class="block truncate text-[11px] leading-tight text-[var(--text)]">
                        {{ fiscal.app_name }}
                    </strong>
                    <small class="block truncate text-[10px] text-[var(--muted)]">
                        {{ fiscal.environment_label }} · SEFAZ/ANTT
                    </small>
                </div>
            </div>

            <nav class="flex flex-col gap-1">
                <div class="px-2 pt-1.5 pb-1 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase">
                    Operacional
                </div>
                <Link
                    v-for="item in operationsNavItems"
                    :key="item.key"
                    :href="item.href"
                    class="flex w-full items-center gap-2.5 rounded-[7px] px-2.5 py-2 text-[12px] no-underline transition-colors"
                    :class="
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'
                    "
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>

            <nav class="flex flex-col gap-1">
                <div class="px-2 pt-1.5 pb-1 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase">
                    Emissões
                </div>
                <Link
                    v-for="item in navItems"
                    :key="item.key"
                    :href="item.href"
                    class="flex w-full items-center gap-2.5 rounded-[7px] px-2.5 py-2 text-[12px] no-underline transition-colors"
                    :class="
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'
                    "
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span>{{ item.label }}</span>
                    <span
                        v-if="item.key === 'ciot' && fiscal.open_ciots_count > 0"
                        class="mono ml-auto rounded-full bg-[var(--warn-bg)] px-1.5 py-0.5 text-[10px] font-bold text-[var(--warn-text)]"
                    >
                        {{ fiscal.open_ciots_count }}
                    </span>
                </Link>
            </nav>

            <nav class="flex flex-col gap-1">
                <div class="px-2 pt-1.5 pb-1 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase">
                    Cadastros
                </div>
                <Link
                    v-for="item in catalogNavItems"
                    :key="item.key"
                    :href="item.href"
                    class="flex w-full items-center gap-2.5 rounded-[7px] px-2.5 py-2 text-[12px] no-underline transition-colors"
                    :class="
                        props.activeModule === item.key
                            ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                            : 'font-medium text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'
                    "
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.7" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>

            <nav class="hidden flex-col gap-1 lg:flex">
                <div class="px-2 pt-1.5 pb-1 text-[9px] font-semibold tracking-[0.1em] text-[var(--muted)] uppercase">
                    Outros módulos (Admin)
                </div>
                <a
                    v-for="link in adminLinks"
                    :key="link.href"
                    :href="link.href"
                    class="flex w-full items-center justify-between gap-2 rounded-[7px] px-2.5 py-1.5 text-[11px] font-medium text-[var(--muted)] no-underline transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)]"
                >
                    <span>{{ link.label }}</span>
                    <ExternalLink class="h-3 w-3 opacity-60" />
                </a>
            </nav>

            <div class="mt-auto hidden items-center gap-2.5 border-t border-[var(--line)] pt-3 lg:flex">
                <div class="grid h-[30px] w-[30px] shrink-0 place-items-center rounded-full bg-[var(--soft)] text-[11px] font-bold text-[var(--accent)]">
                    {{ initials(user?.name) }}
                </div>
                <div class="min-w-0">
                    <strong class="block truncate text-[11px] text-[var(--text)]">{{ user?.name || 'Operador' }}</strong>
                    <small class="block truncate text-[10px] text-[var(--muted)]">{{ user?.email || 'Sessão ativa' }}</small>
                </div>
            </div>
        </aside>

        <div class="flex min-w-0 flex-col">
            <header class="flex h-16 items-center justify-between gap-3 border-b border-[var(--line)] bg-[var(--surface)] px-5 lg:px-9">
                <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-[var(--muted)]">
                    <template v-for="(crumb, idx) in props.breadcrumbs" :key="idx">
                        <span v-if="idx > 0">›</span>
                        <Link
                            v-if="crumb.href && idx < props.breadcrumbs.length - 1"
                            :href="crumb.href"
                            class="text-[var(--muted)] no-underline hover:text-[var(--accent)] hover:underline"
                        >
                            {{ crumb.label }}
                        </Link>
                        <b v-else class="font-semibold text-[var(--text)]">{{ crumb.label }}</b>
                    </template>
                </div>

                <div class="flex items-center gap-2.5 text-[11px] text-[var(--muted)]">
                    <button
                        type="button"
                        class="va-btn va-btn-sm"
                        @click="showAnttModal = true"
                    >
                        <Calculator class="h-3.5 w-3.5 text-[var(--accent)]" />
                        <span>Calculadora ANTT</span>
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
                    <div class="hidden h-[26px] w-[26px] place-items-center rounded-full bg-[var(--soft)] text-[10px] font-bold text-[var(--accent)] sm:grid">
                        {{ initials(user?.name) }}
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1520px] flex-1 px-5 pt-7 pb-24 lg:px-9">
                <slot />
            </main>
        </div>
    </div>

    <div class="fixed right-5 bottom-5 z-[80] flex flex-col gap-2">
        <div
            v-for="toast in toasts"
            :key="toast.id"
            class="flex max-w-[380px] items-start justify-between gap-3 rounded-[9px] border px-3.5 py-2.5 text-[11px] font-medium shadow-[0_8px_30px_#0002]"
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
