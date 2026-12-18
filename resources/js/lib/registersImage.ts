import { formatBRL } from '@/lib/format';

export interface RegisterImageRow {
    vehicle_plate: string;
    vehicle_model: string;
    origin_city: string;
    destination_display: string;
    deadline_withdraw: string;
    deadline_delivery: string;
    status_label: string;
    tow_yard: string | null;
    condition: string | null;
    value: number | null;
    colors: {
        vehicle_plate_color: string | null;
        vehicle_model_color: string | null;
        origin_city_color: string | null;
        destination_city_color: string | null;
        deadline_withdraw_color: string | null;
        deadline_delivery_color: string | null;
    };
}

export async function copyRegistersAsImage(
    rows: RegisterImageRow[],
    filenamePrefix = 'registros',
): Promise<string | null> {
    if (rows.length === 0) {
        return null;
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
        return null;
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

    return new Promise((resolve) => {
        canvas.toBlob(async (blob) => {
            if (!blob) {
                resolve(null);
                return;
            }
            try {
                if (navigator.clipboard && typeof ClipboardItem !== 'undefined') {
                    await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                    resolve('Imagem copiada para a área de transferência!');
                    return;
                }
            } catch {
                // Fall through to PNG download
            }

            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `${filenamePrefix}-${new Date().toISOString().slice(0, 10)}.png`;
            a.click();
            URL.revokeObjectURL(url);
            resolve('PNG baixado (área de transferência bloqueada pelo navegador).');
        }, 'image/png');
    });
}
