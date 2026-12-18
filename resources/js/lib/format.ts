export function formatBRL(value: number | null | undefined): string {
    if (value === null || value === undefined || Number.isNaN(value)) {
        return '—';
    }
    return new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    }).format(value);
}

export function formatBRLFromCents(cents: number | null | undefined): string {
    if (cents === null || cents === undefined || Number.isNaN(cents)) {
        return '—';
    }
    return formatBRL(cents / 100);
}

export function formatPtbrNumber(value: number | null | undefined, decimals = 2): string {
    if (value === null || value === undefined || Number.isNaN(value)) {
        return '0,00';
    }
    return new Intl.NumberFormat('pt-BR', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(value);
}

export function parsePtbrNumber(raw: string | number | null | undefined): number {
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? raw : 0;
    }
    const stripped = String(raw ?? '').replace(/[^\d.,-]/g, '');
    if (!stripped) {
        return 0;
    }

    let normalized: string;
    if (stripped.includes(',')) {
        normalized = stripped.replace(/\./g, '').replace(',', '.');
    } else if (/^-?\d+\.\d{1,2}$/.test(stripped)) {
        normalized = stripped;
    } else {
        normalized = stripped.replace(/\./g, '');
    }

    const parsed = Number.parseFloat(normalized);
    return Number.isFinite(parsed) ? parsed : 0;
}

export function initials(name: string | null | undefined): string {
    if (!name) {
        return 'OP';
    }
    const parts = name.trim().split(/\s+/);
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}
