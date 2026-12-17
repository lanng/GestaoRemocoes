<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Camera,
    Check,
    ChevronRight,
    ClipboardList,
    Clock,
    FileCode2,
    FileSpreadsheet,
    FileText,
    Filter,
    Layers,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Trash2,
    Truck,
    X,
} from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import KpiCard from '@/Components/KpiCard.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import StatusPill from '@/Components/StatusPill.vue';
import { formatBRL } from '@/lib/format';
import type { Paginated, PillTone } from '@/types/fiscal';

type ColorAttr =
    | 'vehicle_plate_color'
    | 'vehicle_model_color'
    | 'origin_city_color'
    | 'destination_city_color'
    | 'deadline_withdraw_color'
    | 'deadline_delivery_color';

type FilterColumn =
    | 'vehicle_plate'
    | 'vehicle_model'
    | 'origin_city'
    | 'destination_city'
    | 'deadline_withdraw'
    | 'deadline_delivery'
    | 'status'
    | 'tow_yard';

interface RegisterRow {
    id: number;
    company: string;
    vehicle_plate: string;
    vehicle_model: string;
    origin_city: string;
    destination_city: string;
    destination_display: string;
    insurance: string | null;
    deadline_withdraw: string;
    deadline_delivery: string;
    status: string;
    status_label: string;
    status_tone: PillTone;
    tow_yard: string | null;
    condition: string;
    value: number | null;
    driver: string | null;
    driver_plate: string | null;
    collected_date: string | null;
    pdf_url: string | null;
    latest_cte_number: string | null;
    latest_cte_id: number | null;
    integration_alert: { id: number; status: string; summary: string } | null;
    colors: Record<ColorAttr, string | null>;
    raw_colors: Record<ColorAttr, string>;
}

interface FiltersState {
    status: string;
    company: string;
    cte_autorizado: string;
    origin_cities: string[];
    destination_cities: string[];
    tow_yard: string;
    deadline_withdraw_from: string;
    deadline_withdraw_until: string;
    deadline_delivery_from: string;
    deadline_delivery_until: string;
    vehicle_plate_color: string;
    vehicle_model_color: string;
    origin_city_color: string;
    destination_city_color: string;
    deadline_withdraw_color: string;
    deadline_delivery_color: string;
    search: string;
    per_page: number;
}

const props = defineProps<{
    registers: Paginated<RegisterRow>;
    filters: FiltersState;
    kpis: {
        pending_and_analysis: number;
        available: number;
        collected: number;
        delivered_and_paid: number;
    };
    status_options: Array<{ value: string; label: string }>;
    condition_options: string[];
    origin_cities: string[];
    destination_cities: string[];
    tow_yards: string[];
    color_filter_choices: Record<ColorAttr, Array<{ value: string; label: string }>>;
    color_choices: Record<ColorAttr, Array<{ value: string; label: string }>>;
}>();

const search = ref(props.filters.search);
const company = ref(props.filters.company);
const cteFilter = ref(props.filters.cte_autorizado);
const perPage = ref(props.filters.per_page);

const selectedIds = ref<number[]>([]);
const busy = ref(false);
const copyFeedback = ref<string | null>(null);
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

// Floating column filter popover state
const openPopover = ref<FilterColumn | null>(null);
const popoverPos = ref<{ top: number; left: number }>({ top: 0, left: 0 });
const popoverSearch = ref('');
const popoverRef = ref<HTMLElement | null>(null);
const dateDraft = ref({ from: '', until: '' });

// Cell color modal
const colorTarget = ref<{ row: RegisterRow; attr: ColorAttr; label: string } | null>(null);
const colorValue = ref('automatic');

// Single or bulk status modal
const statusTarget = ref<RegisterRow | null>(null);
const bulkStatusOpen = ref(false);
const statusForm = ref({
    status: 'pending',
    collected_date: new Date().toISOString().slice(0, 10),
    driver: '',
    driver_plate: '',
});

// Create CT-e batch modal
const batchModalOpen = ref(false);
const batchForm = ref({
    execution_mode: 'dry_run',
    confirm_reemission: false,
    reemission_reason: '',
});

// Bulk delete modal
const bulkDeleteOpen = ref(false);

const allSelected = computed(() =>
    props.registers.data.length > 0 && props.registers.data.every((r) => selectedIds.value.includes(r.id)),
);

const selectedRows = computed(() =>
    props.registers.data.filter((r) => selectedIds.value.includes(r.id)),
);

const selectedWithAuthorizedCte = computed(() =>
    selectedRows.value.filter((r) => r.latest_cte_number !== null),
);

const activeFilterCount = computed(() => {
    let count = 0;
    const f = props.filters;
    if (f.status) count++;
    if (f.company) count++;
    if (f.cte_autorizado) count++;
    if (f.origin_cities.length > 0) count++;
    if (f.destination_cities.length > 0) count++;
    if (f.tow_yard) count++;
    if (f.deadline_withdraw_from || f.deadline_withdraw_until) count++;
    if (f.deadline_delivery_from || f.deadline_delivery_until) count++;
    if (f.vehicle_plate_color) count++;
    if (f.vehicle_model_color) count++;
    if (f.origin_city_color) count++;
    if (f.destination_city_color) count++;
    if (f.deadline_withdraw_color) count++;
    if (f.deadline_delivery_color) count++;
    if (f.search) count++;
    return count;
});

function isColumnActive(col: FilterColumn): boolean {
    const f = props.filters;
    switch (col) {
        case 'vehicle_plate':
            return f.vehicle_plate_color !== '';
        case 'vehicle_model':
            return f.vehicle_model_color !== '';
        case 'origin_city':
            return f.origin_city_color !== '' || f.origin_cities.length > 0;
        case 'destination_city':
            return f.destination_city_color !== '' || f.destination_cities.length > 0;
        case 'deadline_withdraw':
            return f.deadline_withdraw_color !== '' || f.deadline_withdraw_from !== '' || f.deadline_withdraw_until !== '';
        case 'deadline_delivery':
            return f.deadline_delivery_color !== '' || f.deadline_delivery_from !== '' || f.deadline_delivery_until !== '';
        case 'status':
            return f.status !== '';
        case 'tow_yard':
            return f.tow_yard !== '';
    }
}

function togglePopover(col: FilterColumn, event: MouseEvent): void {
    if (openPopover.value === col) {
        openPopover.value = null;
        return;
    }

    const trigger = event.currentTarget as HTMLElement;
    const rect = trigger.getBoundingClientRect();
    const popoverWidth = 272;
    const maxLeft = Math.max(12, window.innerWidth - popoverWidth - 16);
    popoverPos.value = {
        top: rect.bottom + 6,
        left: Math.min(Math.max(12, rect.left - 40), maxLeft),
    };
    popoverSearch.value = '';

    if (col === 'deadline_withdraw') {
        dateDraft.value = {
            from: props.filters.deadline_withdraw_from,
            until: props.filters.deadline_withdraw_until,
        };
    } else if (col === 'deadline_delivery') {
        dateDraft.value = {
            from: props.filters.deadline_delivery_from,
            until: props.filters.deadline_delivery_until,
        };
    }

    openPopover.value = col;
}

function onDocumentClick(event: MouseEvent): void {
    if (!openPopover.value) {
        return;
    }
    const target = event.target as HTMLElement;
    if (popoverRef.value?.contains(target) || target.closest('[data-col-filter-trigger]')) {
        return;
    }
    openPopover.value = null;
}

function onKeyDown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        openPopover.value = null;
    }
}

onMounted(() => {
    document.addEventListener('mousedown', onDocumentClick);
    document.addEventListener('keydown', onKeyDown);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDocumentClick);
    document.removeEventListener('keydown', onKeyDown);
});

function buildQuery(overrides: Partial<FiltersState> = {}): Record<string, string | number | string[]> {
    const merged: FiltersState = {
        ...props.filters,
        search: search.value,
        company: company.value,
        cte_autorizado: cteFilter.value,
        per_page: perPage.value,
        ...overrides,
    };

    const query: Record<string, string | number | string[]> = {};
    for (const [k, v] of Object.entries(merged)) {
        if (Array.isArray(v)) {
            if (v.length > 0) {
                query[k] = v;
            }
        } else if (v !== '' && v !== null && v !== undefined) {
            if (k === 'per_page' && v === 25) {
                continue;
            }
            query[k] = v as string | number;
        }
    }
    return query;
}

function applyFilters(overrides: Partial<FiltersState> = {}, closeMenu = false): void {
    selectedIds.value = [];
    if (closeMenu) {
        openPopover.value = null;
    }
    router.get('/app/operacional/registros', buildQuery(overrides), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function clearAllFilters(): void {
    search.value = '';
    company.value = '';
    cteFilter.value = '';
    openPopover.value = null;
    selectedIds.value = [];
    router.get('/app/operacional/registros', perPage.value !== 25 ? { per_page: perPage.value } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function clearColumn(col: FilterColumn): void {
    switch (col) {
        case 'vehicle_plate':
            applyFilters({ vehicle_plate_color: '' }, true);
            break;
        case 'vehicle_model':
            applyFilters({ vehicle_model_color: '' }, true);
            break;
        case 'origin_city':
            applyFilters({ origin_city_color: '', origin_cities: [] }, true);
            break;
        case 'destination_city':
            applyFilters({ destination_city_color: '', destination_cities: [] }, true);
            break;
        case 'deadline_withdraw':
            applyFilters({ deadline_withdraw_color: '', deadline_withdraw_from: '', deadline_withdraw_until: '' }, true);
            break;
        case 'deadline_delivery':
            applyFilters({ deadline_delivery_color: '', deadline_delivery_from: '', deadline_delivery_until: '' }, true);
            break;
        case 'status':
            applyFilters({ status: '' }, true);
            break;
        case 'tow_yard':
            applyFilters({ tow_yard: '' }, true);
            break;
    }
}

function toggleCityFilter(side: 'origin_cities' | 'destination_cities', city: string): void {
    const current = [...props.filters[side]];
    const idx = current.indexOf(city);
    if (idx >= 0) {
        current.splice(idx, 1);
    } else {
        current.push(city);
    }
    applyFilters({ [side]: current });
}

function applyDateRange(col: 'deadline_withdraw' | 'deadline_delivery'): void {
    if (col === 'deadline_withdraw') {
        applyFilters({
            deadline_withdraw_from: dateDraft.value.from,
            deadline_withdraw_until: dateDraft.value.until,
        }, true);
    } else {
        applyFilters({
            deadline_delivery_from: dateDraft.value.from,
            deadline_delivery_until: dateDraft.value.until,
        }, true);
    }
}

const filteredOriginCities = computed(() => {
    const q = popoverSearch.value.trim().toLowerCase();
    if (!q) return props.origin_cities;
    return props.origin_cities.filter((c) => c.toLowerCase().includes(q));
});

const filteredDestinationCities = computed(() => {
    const q = popoverSearch.value.trim().toLowerCase();
    if (!q) return props.destination_cities;
    return props.destination_cities.filter((c) => c.toLowerCase().includes(q));
});

const filteredTowYards = computed(() => {
    const q = popoverSearch.value.trim().toLowerCase();
    if (!q) return props.tow_yards;
    return props.tow_yards.filter((t) => t.toLowerCase().includes(q));
});

function colorDotClass(value: string): string {
    switch (value) {
        case 'blue':
            return 'bg-[#1d4ed8]';
        case 'red':
            return 'bg-[#dc2626]';
        case 'yellow':
            return 'bg-[#d97706]';
        case 'green':
            return 'bg-[#15803d]';
        default:
            return 'bg-[#9ca3af]';
    }
}

function toggleAll(): void {
    if (allSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = props.registers.data.map((r) => r.id);
    }
}

function toggleRow(id: number): void {
    const idx = selectedIds.value.indexOf(id);
    if (idx >= 0) {
        selectedIds.value.splice(idx, 1);
    } else {
        selectedIds.value.push(id);
    }
}

function openRegisterRow(row: RegisterRow, event: MouseEvent): void {
    const target = event.target as HTMLElement | null;
    if (target?.closest('a, button, input, select, textarea, label')) {
        return;
    }
    router.visit(`/app/operacional/registros/${row.id}`);
}

function cellColorClass(color: string | null): string {
    switch (color) {
        case 'blue':
            return 'text-[#1d4ed8] font-semibold';
        case 'red':
            return 'text-[#dc2626] font-semibold';
        case 'yellow':
            return 'text-[#b45309] font-semibold';
        case 'green':
            return 'text-[#15803d] font-semibold';
        default:
            return 'text-[var(--text)]';
    }
}

function openColorModal(row: RegisterRow, attr: ColorAttr, label: string): void {
    colorTarget.value = { row, attr, label };
    colorValue.value = row.raw_colors[attr] || 'automatic';
}

function saveCellColor(): void {
    if (!colorTarget.value) {
        return;
    }
    busy.value = true;
    router.patch(
        `/app/operacional/registros/${colorTarget.value.row.id}/cor`,
        { attribute: colorTarget.value.attr, color: colorValue.value },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                colorTarget.value = null;
            },
        },
    );
}

function updateCondition(row: RegisterRow, value: string): void {
    router.patch(
        `/app/operacional/registros/${row.id}/condicao`,
        { condition: value || null },
        { preserveScroll: true },
    );
}

function openStatusModal(row: RegisterRow): void {
    statusTarget.value = row;
    statusForm.value = {
        status: row.status,
        collected_date: row.collected_date || new Date().toISOString().slice(0, 10),
        driver: row.driver || '',
        driver_plate: row.driver_plate || '',
    };
}

function openBulkStatusModal(): void {
    bulkStatusOpen.value = true;
    statusForm.value = {
        status: 'collected',
        collected_date: new Date().toISOString().slice(0, 10),
        driver: '',
        driver_plate: '',
    };
}

function submitStatus(): void {
    busy.value = true;
    if (statusTarget.value) {
        router.post(`/app/operacional/registros/${statusTarget.value.id}/situacao`, statusForm.value, {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
                statusTarget.value = null;
            },
        });
    } else if (bulkStatusOpen.value) {
        router.post(
            '/app/operacional/registros/situacao-em-massa',
            { ids: selectedIds.value, ...statusForm.value },
            {
                preserveScroll: true,
                onSuccess: () => {
                    selectedIds.value = [];
                },
                onFinish: () => {
                    busy.value = false;
                    bulkStatusOpen.value = false;
                },
            },
        );
    }
}

function openBatchModal(): void {
    batchForm.value = {
        execution_mode: 'dry_run',
        confirm_reemission: false,
        reemission_reason: '',
    };
    batchModalOpen.value = true;
}

function submitCteBatch(): void {
    busy.value = true;
    router.post(
        '/app/operacional/registros/lote-cte',
        { ids: selectedIds.value, ...batchForm.value },
        {
            onSuccess: () => {
                selectedIds.value = [];
                batchModalOpen.value = false;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}

function submitBulkDelete(): void {
    busy.value = true;
    router.delete('/app/operacional/registros/excluir-em-massa', {
        data: { ids: selectedIds.value },
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = [];
        },
        onFinish: () => {
            busy.value = false;
            bulkDeleteOpen.value = false;
        },
    });
}

function submitDownloadForm(action: string): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = action;

    const tokenInput = document.createElement('input');
    tokenInput.type = 'hidden';
    tokenInput.name = '_token';
    tokenInput.value = csrfToken;
    form.appendChild(tokenInput);

    for (const id of selectedIds.value) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'ids[]';
        input.value = String(id);
        form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

async function copySelectedAsImage(): Promise<void> {
    const rows = selectedRows.value;
    if (rows.length === 0) {
        return;
    }

    const columns = [
        { header: 'Placa', width: 92 },
        { header: 'Modelo', width: 165 },
        { header: 'Origem', width: 170 },
        { header: 'Destino', width: 220 },
        { header: 'Coleta', width: 64 },
        { header: 'Entrega', width: 64 },
        { header: 'Situação', width: 100 },
        { header: 'Local', width: 110 },
        { header: 'Condição', width: 85 },
        { header: 'Valor', width: 96 },
    ];

    const padding = 16;
    const headerH = 34;
    const rowH = 30;
    const width = columns.reduce((acc, c) => acc + c.width, 0) + padding * 2;
    const height = headerH + rows.length * rowH + padding * 2;

    const scale = 2;
    const canvas = document.createElement('canvas');
    canvas.width = width * scale;
    canvas.height = height * scale;
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    ctx.scale(scale, scale);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, width, height);

    const colorHex = (c: string | null): string => {
        if (c === 'blue') return '#1d4ed8';
        if (c === 'red') return '#dc2626';
        if (c === 'yellow') return '#b45309';
        if (c === 'green') return '#15803d';
        return '#18181b';
    };

    let x = padding;
    ctx.fillStyle = '#f4f6fb';
    ctx.fillRect(padding, padding, width - padding * 2, headerH);
    ctx.strokeStyle = '#e5e7eb';
    ctx.strokeRect(padding, padding, width - padding * 2, headerH + rows.length * rowH);

    ctx.font = 'bold 11px Inter, system-ui, sans-serif';
    ctx.fillStyle = '#4b5563';
    for (const col of columns) {
        ctx.fillText(col.header, x + 8, padding + 21);
        x += col.width;
    }

    rows.forEach((row, idx) => {
        const y = padding + headerH + idx * rowH;
        if (idx % 2 === 1) {
            ctx.fillStyle = '#fafbfe';
            ctx.fillRect(padding, y, width - padding * 2, rowH);
        }
        ctx.strokeStyle = '#eceef4';
        ctx.beginPath();
        ctx.moveTo(padding, y);
        ctx.lineTo(width - padding, y);
        ctx.stroke();

        const cells: Array<{ text: string; color: string | null; bold?: boolean }> = [
            { text: row.vehicle_plate, color: row.colors.vehicle_plate_color, bold: true },
            { text: row.vehicle_model, color: row.colors.vehicle_model_color },
            { text: row.origin_city, color: row.colors.origin_city_color },
            { text: row.destination_display, color: row.colors.destination_city_color },
            { text: row.deadline_withdraw, color: row.colors.deadline_withdraw_color },
            { text: row.deadline_delivery, color: row.colors.deadline_delivery_color },
            { text: row.status_label, color: null },
            { text: row.tow_yard || '-', color: null },
            { text: row.condition || '-', color: null },
            { text: row.value !== null ? formatBRL(row.value) : '-', color: null },
        ];

        let cx = padding;
        cells.forEach((cell, cIdx) => {
            const maxChars = Math.floor(columns[cIdx].width / 6.5);
            const txt = cell.text.length > maxChars ? `${cell.text.slice(0, maxChars - 1)}…` : cell.text;
            ctx.font = `${cell.bold || cell.color ? '600' : '400'} 11px Inter, system-ui, sans-serif`;
            ctx.fillStyle = colorHex(cell.color);
            ctx.fillText(txt, cx + 8, y + 19);
            cx += columns[cIdx].width;
        });
    });

    canvas.toBlob(async (blob) => {
        if (!blob) {
            return;
        }
        try {
            if (navigator.clipboard && typeof ClipboardItem !== 'undefined') {
                await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                copyFeedback.value = 'Imagem copiada para a área de transferência!';
            } else {
                throw new Error('Clipboard API indisponível');
            }
        } catch {
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `registros-${new Date().toISOString().slice(0, 10)}.png`;
            a.click();
            URL.revokeObjectURL(url);
            copyFeedback.value = 'PNG baixado (área de transferência bloqueada pelo navegador).';
        }
        window.setTimeout(() => {
            copyFeedback.value = null;
        }, 3500);
    }, 'image/png');
}

const statusChips = computed(() => [
    { key: '', label: 'Todos' },
    { key: 'analysis', label: 'Análise' },
    { key: 'pending', label: 'Pendente' },
    { key: 'pending daily rates', label: 'Pen. Diária' },
    { key: 'available', label: 'Liberado' },
    { key: 'collected', label: 'Coletado' },
    { key: 'delivered', label: 'Entregue' },
    { key: 'paid', label: 'Pago' },
    { key: 'cancelled', label: 'Cancelado' },
]);
</script>

<template>
    <Head title="Registros · Operacional" />

    <AppShell active-module="registers" :breadcrumbs="[{ label: 'Operacional' }, { label: 'Registros de Remoção' }]">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[26px] leading-tight font-semibold tracking-[-0.9px]">
                    Registros de Remoção
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Planilha operacional com filtros por coluna (cores, cidades, datas e locais), condição inline e lotes de CT-e.
                </p>
            </div>
            <Link href="/app/operacional/registros/novo" class="va-btn va-btn-primary no-underline">
                <Plus class="h-3.5 w-3.5" />
                <span>Novo registro</span>
            </Link>
        </div>

        <div class="mb-4.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
            <KpiCard label="Pendentes / Análise" :value="props.kpis.pending_and_analysis" footnote="Aguardando liberação ou diária" :icon="Clock" :tone="props.kpis.pending_and_analysis > 0 ? 'warn' : 'neutral'" />
            <KpiCard label="Liberados" :value="props.kpis.available" footnote="Prontos para coleta" :icon="ClipboardList" />
            <KpiCard label="Coletados" :value="props.kpis.collected" footnote="Em trânsito / pátio" :icon="Truck" />
            <KpiCard label="Entregues / Pagos" :value="props.kpis.delivered_and_paid" footnote="Operações concluídas" :icon="Check" tone="good" />
        </div>

        <div v-if="copyFeedback" class="va-note va-note-good mb-3.5">
            {{ copyFeedback }}
        </div>

        <div class="va-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-[var(--line)] px-4 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="item in statusChips"
                        :key="item.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-1 text-[11px]"
                        :class="
                            props.filters.status === item.key
                                ? 'border-[#cfd8ff] bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                : 'border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:text-[var(--text)]'
                        "
                        @click="applyFilters({ status: item.key })"
                    >
                        <span>{{ item.label }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="company" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">Empresa</option>
                        <option value="copart">Copart</option>
                        <option value="millan">Millan</option>
                    </select>

                    <select v-model="cteFilter" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option value="">CT-e</option>
                        <option value="with">Com CT-e</option>
                        <option value="without">Sem CT-e</option>
                    </select>

                    <select v-model.number="perPage" class="va-input !w-auto !py-1.5 text-[11px]" @change="applyFilters()">
                        <option :value="25">25 / pág</option>
                        <option :value="50">50 / pág</option>
                        <option :value="100">100 / pág</option>
                    </select>

                    <div class="flex min-w-[230px] items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1">
                        <Search class="h-3.5 w-3.5 text-[var(--muted)]" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar placa(s), modelo, cidade..."
                            class="w-full border-0 bg-transparent text-[11px] outline-none"
                            @keyup.enter="applyFilters()"
                        />
                    </div>

                    <button
                        v-if="activeFilterCount > 0"
                        type="button"
                        class="va-btn va-btn-sm"
                        @click="clearAllFilters"
                    >
                        <X class="h-3 w-3" />
                        <span>Limpar ({{ activeFilterCount }})</span>
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[11px]">
                    <thead class="border-b border-[var(--line)] bg-[#fafbfe]">
                        <tr>
                            <th class="w-9 px-3 py-2.5 text-center">
                                <input type="checkbox" :checked="allSelected" class="accent-[var(--accent)]" @change="toggleAll" />
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Placa</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('vehicle_plate') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar cor da placa"
                                        @click="togglePopover('vehicle_plate', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Modelo</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('vehicle_model') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar cor do modelo"
                                        @click="togglePopover('vehicle_model', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Origem</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('origin_city') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar cidades e cor de origem"
                                        @click="togglePopover('origin_city', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Destino</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('destination_city') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar cidades e cor de destino"
                                        @click="togglePopover('destination_city', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2 py-2.5 text-center text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Coleta</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('deadline_withdraw') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar datas e cor da coleta"
                                        @click="togglePopover('deadline_withdraw', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2 py-2.5 text-center text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Entrega</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('deadline_delivery') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar datas e cor da entrega"
                                        @click="togglePopover('deadline_delivery', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Situação</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('status') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar situação"
                                        @click="togglePopover('status', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">
                                <div class="inline-flex items-center gap-1">
                                    <span>Local</span>
                                    <button
                                        type="button"
                                        data-col-filter-trigger
                                        class="grid h-5 w-5 place-items-center rounded-[4px] transition-colors"
                                        :class="isColumnActive('tow_yard') ? 'bg-[var(--soft)] text-[var(--accent)]' : 'text-[var(--muted)]/60 hover:bg-[var(--bg)] hover:text-[var(--text)]'"
                                        title="Filtrar local / pátio"
                                        @click="togglePopover('tow_yard', $event)"
                                    >
                                        <Filter class="h-3 w-3" />
                                    </button>
                                </div>
                            </th>
                            <th class="px-2.5 py-2.5 text-left text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Condição</th>
                            <th class="px-2.5 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Valor</th>
                            <th class="px-3 py-2.5 text-right text-[9px] font-semibold tracking-[0.05em] text-[var(--muted)] uppercase">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.registers.data"
                            :key="row.id"
                            class="cursor-pointer border-b border-[var(--line)] last:border-b-0 hover:bg-[var(--soft)]/60"
                            :class="selectedIds.includes(row.id) ? 'bg-[var(--soft)]' : ''"
                            @click="openRegisterRow(row, $event)"
                        >
                            <td class="px-3 py-2.5 text-center">
                                <input
                                    type="checkbox"
                                    :checked="selectedIds.includes(row.id)"
                                    class="accent-[var(--accent)]"
                                    @change="toggleRow(row.id)"
                                />
                            </td>
                            <td class="px-2.5 py-2.5">
                                <button
                                    type="button"
                                    class="mono cursor-pointer border-0 bg-transparent p-0 text-left text-[12px] font-bold hover:underline"
                                    :class="cellColorClass(row.colors.vehicle_plate_color)"
                                    title="Clique para alterar o destaque da placa"
                                    @click="openColorModal(row, 'vehicle_plate_color', 'Placa')"
                                >
                                    {{ row.vehicle_plate }}
                                </button>
                                <div v-if="row.latest_cte_number" class="mt-0.5">
                                    <Link
                                        :href="`/app/emissoes/cte/${row.latest_cte_id}`"
                                        class="mono inline-block rounded-[4px] bg-[var(--good-bg)] px-1.5 py-0.5 text-[9px] font-semibold text-[var(--good-text)] no-underline hover:underline"
                                    >
                                        CT-e {{ row.latest_cte_number }}
                                    </Link>
                                </div>
                            </td>
                            <td class="max-w-[175px] px-2.5 py-2.5">
                                <button
                                    type="button"
                                    class="cursor-pointer border-0 bg-transparent p-0 text-left text-[11px] hover:underline"
                                    :class="cellColorClass(row.colors.vehicle_model_color)"
                                    title="Clique para alterar o destaque do modelo"
                                    @click="openColorModal(row, 'vehicle_model_color', 'Modelo')"
                                >
                                    {{ row.vehicle_model }}
                                </button>
                            </td>
                            <td class="max-w-[180px] px-2.5 py-2.5">
                                <button
                                    type="button"
                                    class="cursor-pointer border-0 bg-transparent p-0 text-left text-[11px] hover:underline"
                                    :class="cellColorClass(row.colors.origin_city_color)"
                                    title="Clique para alterar o destaque da origem"
                                    @click="openColorModal(row, 'origin_city_color', 'Origem')"
                                >
                                    {{ row.origin_city }}
                                </button>
                            </td>
                            <td class="max-w-[230px] px-2.5 py-2.5">
                                <button
                                    type="button"
                                    class="cursor-pointer border-0 bg-transparent p-0 text-left text-[11px] hover:underline"
                                    :class="cellColorClass(row.colors.destination_city_color)"
                                    title="Clique para alterar o destaque do destino"
                                    @click="openColorModal(row, 'destination_city_color', 'Destino')"
                                >
                                    {{ row.destination_display }}
                                </button>
                            </td>
                            <td class="px-2 py-2.5 text-center">
                                <button
                                    type="button"
                                    class="mono cursor-pointer border-0 bg-transparent p-0 text-[11px] hover:underline"
                                    :class="cellColorClass(row.colors.deadline_withdraw_color)"
                                    title="Clique para alterar o destaque da coleta"
                                    @click="openColorModal(row, 'deadline_withdraw_color', 'Coleta')"
                                >
                                    {{ row.deadline_withdraw }}
                                </button>
                            </td>
                            <td class="px-2 py-2.5 text-center">
                                <button
                                    type="button"
                                    class="mono cursor-pointer border-0 bg-transparent p-0 text-[11px] hover:underline"
                                    :class="cellColorClass(row.colors.deadline_delivery_color)"
                                    title="Clique para alterar o destaque da entrega"
                                    @click="openColorModal(row, 'deadline_delivery_color', 'Entrega')"
                                >
                                    {{ row.deadline_delivery }}
                                </button>
                            </td>
                            <td class="px-2.5 py-2.5">
                                <div class="flex flex-col items-start gap-1">
                                    <StatusPill :tone="row.status_tone" :label="row.status_label" />
                                    <Link
                                        v-if="row.integration_alert"
                                        :href="`/app/financeiro/integracoes/${row.integration_alert.id}`"
                                        class="inline-flex items-center gap-1 rounded-[4px] bg-[var(--warn-bg)] px-1.5 py-0.5 text-[9px] font-semibold text-[var(--warn-text)] no-underline hover:underline"
                                        :title="`Revisão: ${row.integration_alert.summary}`"
                                    >
                                        <AlertTriangle class="h-2.5 w-2.5 shrink-0" />
                                        <span class="max-w-[110px] truncate">{{ row.integration_alert.summary }}</span>
                                    </Link>
                                </div>
                            </td>
                            <td class="max-w-[110px] px-2.5 py-2.5 text-[11px] text-[var(--muted)]">
                                {{ row.tow_yard || '—' }}
                            </td>
                            <td class="px-2.5 py-2.5">
                                <select
                                    :value="row.condition"
                                    class="va-input !w-[104px] !px-2 !py-1 text-[10px]"
                                    @change="updateCondition(row, ($event.target as HTMLSelectElement).value)"
                                >
                                    <option value="">—</option>
                                    <option v-for="opt in props.condition_options" :key="opt" :value="opt">{{ opt }}</option>
                                </select>
                            </td>
                            <td class="mono px-2.5 py-2.5 text-right text-[11px] font-semibold whitespace-nowrap text-[var(--text)]">
                                {{ row.value !== null ? formatBRL(row.value) : '—' }}
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="va-btn va-btn-sm"
                                        title="Atualizar situação"
                                        @click="openStatusModal(row)"
                                    >
                                        <RefreshCw class="h-3 w-3" />
                                    </button>
                                    <a
                                        v-if="row.pdf_url"
                                        :href="row.pdf_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="va-btn va-btn-sm no-underline"
                                        title="Abrir Carta de Remoção (PDF)"
                                    >
                                        <FileText class="h-3 w-3" />
                                    </a>
                                    <Link
                                        :href="`/app/operacional/registros/${row.id}/editar`"
                                        class="va-btn va-btn-sm no-underline"
                                        title="Editar registro"
                                    >
                                        <Pencil class="h-3 w-3" />
                                    </Link>
                                    <Link
                                        :href="`/app/operacional/registros/${row.id}`"
                                        class="grid h-7 w-7 place-items-center rounded-[6px] border border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:bg-[var(--soft)] hover:text-[var(--accent)]"
                                        title="Abrir detalhes"
                                    >
                                        <ChevronRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="props.registers.data.length === 0">
                            <td colspan="12" class="px-4 py-10 text-center text-[12px] text-[var(--muted)]">
                                Nenhum registro encontrado. Ajuste os filtros ou crie um novo registro.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar :meta="props.registers" item-label="registros" />
        </div>

        <!-- Column Header Filter Popover (Teleported to avoid table overflow clipping) -->
        <Teleport to="body">
            <div
                v-if="openPopover"
                ref="popoverRef"
                class="fixed z-[90] w-[272px] rounded-[10px] border border-[var(--line)] bg-[var(--surface)] p-3 shadow-[0_14px_38px_#0002]"
                :style="{ top: `${popoverPos.top}px`, left: `${popoverPos.left}px` }"
            >
                <div class="mb-2 flex items-center justify-between gap-2 border-b border-[var(--line)] pb-1.5">
                    <span class="text-[10px] font-bold tracking-[0.06em] text-[var(--muted)] uppercase">
                        {{
                            openPopover === 'vehicle_plate'
                                ? 'Filtrar Placa'
                                : openPopover === 'vehicle_model'
                                  ? 'Filtrar Modelo'
                                  : openPopover === 'origin_city'
                                    ? 'Filtrar Origem'
                                    : openPopover === 'destination_city'
                                      ? 'Filtrar Destino'
                                      : openPopover === 'deadline_withdraw'
                                        ? 'Filtrar Coleta'
                                        : openPopover === 'deadline_delivery'
                                          ? 'Filtrar Entrega'
                                          : openPopover === 'status'
                                            ? 'Filtrar Situação'
                                            : 'Filtrar Local / Pátio'
                        }}
                    </span>
                    <button
                        v-if="isColumnActive(openPopover)"
                        type="button"
                        class="text-[10px] font-semibold text-[var(--accent)] hover:underline"
                        @click="clearColumn(openPopover)"
                    >
                        Limpar
                    </button>
                </div>

                <!-- Color filter section (for all 6 colorable columns) -->
                <template
                    v-if="
                        openPopover === 'vehicle_plate' ||
                        openPopover === 'vehicle_model' ||
                        openPopover === 'origin_city' ||
                        openPopover === 'destination_city' ||
                        openPopover === 'deadline_withdraw' ||
                        openPopover === 'deadline_delivery'
                    "
                >
                    <div class="mb-1 text-[10px] font-semibold text-[var(--muted)]">Destaque por cor</div>
                    <div class="flex flex-col gap-1">
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-[6px] px-2 py-1.5 text-left text-[11px] transition-colors"
                            :class="
                                props.filters[`${openPopover}_color` as ColorAttr] === ''
                                    ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                    : 'text-[var(--text)] hover:bg-[var(--bg)]'
                            "
                            @click="applyFilters({ [`${openPopover}_color`]: '' }, openPopover === 'vehicle_plate' || openPopover === 'vehicle_model')"
                        >
                            <span class="h-2.5 w-2.5 rounded-full border border-[var(--line)] bg-white" />
                            <span>Todas as cores</span>
                        </button>
                        <button
                            v-for="opt in props.color_filter_choices[`${openPopover}_color` as ColorAttr]"
                            :key="opt.value"
                            type="button"
                            class="flex items-center gap-2 rounded-[6px] px-2 py-1.5 text-left text-[11px] transition-colors"
                            :class="
                                props.filters[`${openPopover}_color` as ColorAttr] === opt.value
                                    ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]'
                                    : 'text-[var(--text)] hover:bg-[var(--bg)]'
                            "
                            @click="applyFilters({ [`${openPopover}_color`]: opt.value }, openPopover === 'vehicle_plate' || openPopover === 'vehicle_model')"
                        >
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="colorDotClass(opt.value)" />
                            <span class="truncate">{{ opt.label }}</span>
                        </button>
                    </div>
                </template>

                <!-- Origin / Destination cities multi-select -->
                <template v-if="openPopover === 'origin_city' || openPopover === 'destination_city'">
                    <div class="mt-2.5 border-t border-[var(--line)] pt-2.5">
                        <div class="mb-1.5 text-[10px] font-semibold text-[var(--muted)]">
                            Cidades ({{ openPopover === 'origin_city' ? props.filters.origin_cities.length : props.filters.destination_cities.length }} selecionada(s))
                        </div>
                        <input
                            v-model="popoverSearch"
                            type="text"
                            placeholder="Pesquisar cidade..."
                            class="va-input mb-2 !py-1 text-[11px]"
                        />
                        <div class="max-h-[180px] overflow-y-auto pr-1">
                            <label
                                v-for="city in openPopover === 'origin_city' ? filteredOriginCities : filteredDestinationCities"
                                :key="city"
                                class="flex cursor-pointer items-center gap-2 rounded-[5px] px-1.5 py-1 text-[11px] hover:bg-[var(--bg)]"
                            >
                                <input
                                    type="checkbox"
                                    :checked="(openPopover === 'origin_city' ? props.filters.origin_cities : props.filters.destination_cities).includes(city)"
                                    class="accent-[var(--accent)]"
                                    @change="toggleCityFilter(openPopover === 'origin_city' ? 'origin_cities' : 'destination_cities', city)"
                                />
                                <span class="truncate">{{ city }}</span>
                            </label>
                            <div
                                v-if="(openPopover === 'origin_city' ? filteredOriginCities : filteredDestinationCities).length === 0"
                                class="py-2 text-center text-[10px] text-[var(--muted)]"
                            >
                                Nenhuma cidade encontrada.
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Date range for Coleta / Entrega -->
                <template v-if="openPopover === 'deadline_withdraw' || openPopover === 'deadline_delivery'">
                    <div class="mt-2.5 border-t border-[var(--line)] pt-2.5">
                        <div class="mb-1.5 text-[10px] font-semibold text-[var(--muted)]">Intervalo de datas</div>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="flex flex-col gap-0.5">
                                <label class="text-[10px] text-[var(--muted)]">De</label>
                                <input v-model="dateDraft.from" type="date" class="va-input !px-1.5 !py-1 text-[10px]" />
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <label class="text-[10px] text-[var(--muted)]">Até</label>
                                <input v-model="dateDraft.until" type="date" class="va-input !px-1.5 !py-1 text-[10px]" />
                            </div>
                        </div>
                        <button
                            type="button"
                            class="va-btn va-btn-primary va-btn-sm mt-2 w-full justify-center"
                            @click="applyDateRange(openPopover)"
                        >
                            Aplicar datas
                        </button>
                    </div>
                </template>

                <!-- Status list -->
                <template v-if="openPopover === 'status'">
                    <div class="flex max-h-[240px] flex-col gap-0.5 overflow-y-auto">
                        <button
                            type="button"
                            class="rounded-[6px] px-2 py-1.5 text-left text-[11px]"
                            :class="props.filters.status === '' ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]' : 'hover:bg-[var(--bg)]'"
                            @click="applyFilters({ status: '' }, true)"
                        >
                            Todas as situações
                        </button>
                        <button
                            v-for="opt in props.status_options"
                            :key="opt.value"
                            type="button"
                            class="rounded-[6px] px-2 py-1.5 text-left text-[11px]"
                            :class="props.filters.status === opt.value ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]' : 'hover:bg-[var(--bg)]'"
                            @click="applyFilters({ status: opt.value }, true)"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </template>

                <!-- Tow yard searchable list -->
                <template v-if="openPopover === 'tow_yard'">
                    <input
                        v-model="popoverSearch"
                        type="text"
                        placeholder="Pesquisar local / pátio..."
                        class="va-input mb-2 !py-1 text-[11px]"
                    />
                    <div class="flex max-h-[210px] flex-col gap-0.5 overflow-y-auto">
                        <button
                            type="button"
                            class="rounded-[6px] px-2 py-1.5 text-left text-[11px]"
                            :class="props.filters.tow_yard === '' ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]' : 'hover:bg-[var(--bg)]'"
                            @click="applyFilters({ tow_yard: '' }, true)"
                        >
                            Todos os locais
                        </button>
                        <button
                            v-for="yard in filteredTowYards"
                            :key="yard"
                            type="button"
                            class="truncate rounded-[6px] px-2 py-1.5 text-left text-[11px]"
                            :class="props.filters.tow_yard === yard ? 'bg-[var(--soft)] font-semibold text-[var(--accent)]' : 'hover:bg-[var(--bg)]'"
                            @click="applyFilters({ tow_yard: yard }, true)"
                        >
                            {{ yard }}
                        </button>
                        <div v-if="filteredTowYards.length === 0" class="py-2 text-center text-[10px] text-[var(--muted)]">
                            Nenhum local encontrado.
                        </div>
                    </div>
                </template>
            </div>
        </Teleport>

        <!-- Floating Bulk Action Bar -->
        <div
            v-if="selectedIds.length > 0"
            class="fixed bottom-5 left-1/2 z-50 flex -translate-x-1/2 flex-wrap items-center gap-2 rounded-[12px] border border-[#cfd8ff] bg-[var(--surface)] px-4 py-2.5 shadow-[0_12px_36px_#0003]"
        >
            <span class="mono rounded-full bg-[var(--soft)] px-2.5 py-0.5 text-[11px] font-bold text-[var(--accent)]">
                {{ selectedIds.length }} selecionado(s)
            </span>
            <button type="button" class="va-btn va-btn-primary va-btn-sm" @click="openBatchModal">
                <Layers class="h-3.5 w-3.5" />
                <span>Criar lote de CT-e</span>
            </button>
            <button type="button" class="va-btn va-btn-sm" @click="openBulkStatusModal">
                <RefreshCw class="h-3.5 w-3.5" />
                <span>Situação</span>
            </button>
            <button type="button" class="va-btn va-btn-sm" @click="copySelectedAsImage">
                <Camera class="h-3.5 w-3.5" />
                <span>Copiar imagem</span>
            </button>
            <button type="button" class="va-btn va-btn-sm" @click="submitDownloadForm('/app/operacional/registros/exportar-excel')">
                <FileSpreadsheet class="h-3.5 w-3.5" />
                <span>Excel</span>
            </button>
            <button type="button" class="va-btn va-btn-sm" @click="submitDownloadForm('/app/operacional/registros/exportar-json')">
                <FileCode2 class="h-3.5 w-3.5" />
                <span>JSON</span>
            </button>
            <button type="button" class="va-btn va-btn-danger va-btn-sm" @click="bulkDeleteOpen = true">
                <Trash2 class="h-3.5 w-3.5" />
                <span>Apagar</span>
            </button>
            <button type="button" class="va-btn va-btn-sm" @click="selectedIds = []">
                Desmarcar
            </button>
        </div>

        <!-- Cell Color Modal -->
        <ConfirmModal
            :open="colorTarget !== null"
            eyebrow="Destaque da planilha"
            :title="`Alterar cor de ${colorTarget?.label ?? ''} (${colorTarget?.row.vehicle_plate ?? ''})`"
            confirm-label="Aplicar cor"
            :loading="busy"
            @close="colorTarget = null"
            @confirm="saveCellColor"
        >
            <div v-if="colorTarget" class="flex flex-col gap-1.5">
                <label class="text-[11px] font-semibold">Destaque</label>
                <select v-model="colorValue" class="va-input">
                    <option v-for="opt in props.color_choices[colorTarget.attr]" :key="opt.value" :value="opt.value">
                        {{ opt.label }}
                    </option>
                </select>
            </div>
        </ConfirmModal>

        <!-- Single / Bulk Status Modal -->
        <ConfirmModal
            :open="statusTarget !== null || bulkStatusOpen"
            eyebrow="Atualização operacional"
            :title="statusTarget ? `Atualizar situação · ${statusTarget.vehicle_plate}` : `Atualizar situação de ${selectedIds.length} registro(s)`"
            confirm-label="Salvar situação"
            :loading="busy"
            @close="statusTarget = null; bulkStatusOpen = false"
            @confirm="submitStatus"
        >
            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Nova situação <span class="text-[var(--accent)]">*</span></label>
                    <select v-model="statusForm.status" class="va-input">
                        <option v-for="opt in props.status_options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </select>
                </div>

                <template v-if="statusForm.status === 'collected'">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Data da coleta <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="statusForm.collected_date" type="date" required class="va-input" />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Motorista</label>
                            <input v-model="statusForm.driver" type="text" maxlength="30" class="va-input" />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Placa guincho</label>
                            <input v-model="statusForm.driver_plate" type="text" maxlength="7" class="va-input mono uppercase" />
                        </div>
                    </div>
                </template>
            </div>
        </ConfirmModal>

        <!-- Create CT-e Batch Modal -->
        <ConfirmModal
            :open="batchModalOpen"
            eyebrow="Emissão em lote · CT-e"
            :title="`Criar lote de CT-e com ${selectedIds.length} registro(s)`"
            subtitle="O lote será criado em rascunho para revisão e conciliação antes de aprovar a transmissão."
            confirm-label="Criar lote de CT-e"
            :loading="busy"
            @close="batchModalOpen = false"
            @confirm="submitCteBatch"
        >
            <div class="flex flex-col gap-3">
                <div v-if="selectedWithAuthorizedCte.length > 0" class="va-note va-note-warn">
                    <strong class="block">Atenção: reemissão detectada</strong>
                    Os registros a seguir já possuem CT-e autorizado e serão marcados como reemissão:
                    <ul class="mt-1 mb-0 list-disc pl-4">
                        <li v-for="r in selectedWithAuthorizedCte" :key="r.id">
                            {{ r.vehicle_plate }} (Remoção #{{ r.id }}) — CT-e {{ r.latest_cte_number }}
                        </li>
                    </ul>
                </div>

                <div class="flex flex-col gap-1">
                    <label class="text-[11px] font-semibold">Modo de execução <span class="text-[var(--accent)]">*</span></label>
                    <select v-model="batchForm.execution_mode" class="va-input">
                        <option value="dry_run">Simulação (sem autorização fiscal)</option>
                        <option value="live">Emissão real</option>
                    </select>
                </div>

                <template v-if="selectedWithAuthorizedCte.length > 0">
                    <label class="flex cursor-pointer items-start gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-2.5 text-[11px]">
                        <input v-model="batchForm.confirm_reemission" type="checkbox" class="mt-0.5 accent-[var(--accent)]" />
                        <span>
                            <b class="block">Confirmo a reemissão dos CT-es listados</b>
                            <small class="text-[var(--muted)]">O CT-e anterior será marcado como substituído quando este lote for aprovado.</small>
                        </span>
                    </label>
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Motivo da reemissão (opcional)</label>
                        <input v-model="batchForm.reemission_reason" type="text" maxlength="255" class="va-input" placeholder="Ex.: recusado pelo contratante" />
                    </div>
                </template>
            </div>
        </ConfirmModal>

        <!-- Bulk Delete Modal -->
        <ConfirmModal
            :open="bulkDeleteOpen"
            eyebrow="Exclusão em massa"
            :title="`Apagar ${selectedIds.length} registro(s) selecionado(s)?`"
            subtitle="Os PDFs associados no S3 também serão removidos. Esta ação não pode ser desfeita."
            confirm-label="Confirmar exclusão"
            confirm-variant="danger"
            :loading="busy"
            @close="bulkDeleteOpen = false"
            @confirm="submitBulkDelete"
        />
    </AppShell>
</template>
