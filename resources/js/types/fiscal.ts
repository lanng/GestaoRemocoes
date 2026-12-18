export type PillTone = 'good' | 'bad' | 'processing' | 'warn' | 'neutral';

export interface BreadcrumbItem {
    label: string;
    href?: string;
}

export interface SharedProps {
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            can_access_system?: boolean;
        } | null;
    };
    flash: {
        success: string | null;
        warning: string | null;
        error: string | null;
    };
    fiscal: {
        open_ciots_count: number;
        tp_amb: string;
        environment_label: string;
        app_name: string;
    };
    alerts: {
        inbox_pending: number;
        inbox_alert: number;
        open_ciots: number;
        oldest_open_ciot: { number: string; date: string | null } | null;
        open_mdfes: number;
        certificate: { value: string; footnote: string; tone: PillTone };
    } | null;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface CompanyOption {
    id: number;
    name: string;
    cnpj: string;
    ie: string | null;
    city: string | null;
    state: string | null;
    ibge_code: string | null;
    cep: string | null;
}

export interface CityOption {
    id?: number;
    ibge_code: string;
    name: string;
    uf: string;
}

export interface FleetVehicleOption {
    id: number;
    plate: string;
    type: 'automotor' | 'reboque';
    axles: number;
    line: string | null;
    tare_kg: number | null;
    uf: string | null;
}

export interface MdfeDriverOption {
    id: number;
    name: string;
    cpf_masked: string;
    line: string;
    is_default: boolean;
}

export interface AnttCalculationResult {
    source: 'live' | 'fallback';
    table_code: 'A' | 'B' | 'C' | 'D';
    table_label: string;
    portaria_name: string;
    effective_from: string | null;
    distance_km: number;
    axles: number;
    cargo_type: string;
    cargo_type_label: string;
    composicao: boolean;
    alto_desempenho: boolean;
    retorno_vazio: boolean;
    ccd: number;
    cc: number;
    outbound_value: number;
    empty_return_value: number;
    minimum_freight: number;
    minimum_freight_cents: number;
    updated_local_cache: boolean;
}
