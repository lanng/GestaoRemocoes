<script setup lang="ts">
import { computed, ref } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink, FileText, Loader2, Sparkles, Upload } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';

interface RegisterPayload {
    id: number;
    company: string;
    vehicle_model: string;
    vehicle_plate: string;
    vehicle_id: string;
    origin_city: string;
    destination_city: string;
    deadline_withdraw: string;
    deadline_delivery: string;
    collected_date: string;
    driver: string;
    driver_plate: string;
    status: string;
    tow_yard: string;
    condition: string;
    payment_code: string;
    insurance: string;
    fipe_value: string;
    value: string;
    notes: string;
    pdf_url: string | null;
    consignor_letter_url: string | null;
}

const props = defineProps<{
    register: RegisterPayload | null;
    status_options: Array<{ value: string; label: string }>;
    condition_options: string[];
}>();

const isEdit = computed(() => props.register !== null);
const extractLoading = ref(false);
const extractMessage = ref<{ tone: 'good' | 'bad'; text: string } | null>(null);

const form = useForm({
    _method: props.register ? 'PUT' : 'POST',
    company: props.register?.company ?? 'copart',
    vehicle_model: props.register?.vehicle_model ?? '',
    vehicle_plate: props.register?.vehicle_plate ?? '',
    origin_city: props.register?.origin_city ?? '',
    destination_city: props.register?.destination_city ?? '',
    vehicle_id: props.register?.vehicle_id ?? '',
    deadline_withdraw: props.register?.deadline_withdraw ?? '',
    deadline_delivery: props.register?.deadline_delivery ?? '',
    collected_date: props.register?.collected_date ?? '',
    driver: props.register?.driver ?? '',
    driver_plate: props.register?.driver_plate ?? '',
    status: props.register?.status ?? 'pending',
    tow_yard: props.register?.tow_yard ?? '',
    condition: props.register?.condition ?? '',
    payment_code: props.register?.payment_code ?? '',
    insurance: props.register?.insurance ?? '',
    fipe_value: props.register?.fipe_value ?? '',
    value: props.register?.value ?? '',
    notes: props.register?.notes ?? '',
    pdf_file: null as File | null,
    consignor_letter_file: null as File | null,
    remove_pdf: false,
    remove_consignor_letter: false,
});

async function onPdfSelected(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    form.pdf_file = file;
    form.remove_pdf = false;

    if (!file) {
        return;
    }

    extractLoading.value = true;
    extractMessage.value = null;

    try {
        const payload = new FormData();
        payload.append('pdf', file);
        const { data } = await axios.post('/app/operacional/registros/extrair-pdf', payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        const extracted = data.data ?? {};
        if (extracted.vehicle_model) {
            form.vehicle_model = extracted.vehicle_model;
        }
        if (extracted.vehicle_plate) {
            form.vehicle_plate = extracted.vehicle_plate;
        }
        if (extracted.origin_city) {
            form.origin_city = extracted.origin_city;
        }
        if (extracted.destination_city) {
            form.destination_city = extracted.destination_city;
        }
        if (extracted.vehicle_id) {
            form.vehicle_id = String(extracted.vehicle_id);
        }
        if (extracted.insurance) {
            form.insurance = extracted.insurance;
        }
        if (extracted.deadline_withdraw) {
            form.deadline_withdraw = extracted.deadline_withdraw;
        }
        if (extracted.deadline_delivery) {
            form.deadline_delivery = extracted.deadline_delivery;
        }
        if (Array.isArray(extracted.origin_phones) && extracted.origin_phones.length > 0) {
            const phoneLine = `Telefones Origem: ${extracted.origin_phones.join(' / ')}`;
            form.notes = form.notes ? `${form.notes}\n${phoneLine}` : phoneLine;
        }

        extractMessage.value = {
            tone: 'good',
            text: 'Dados extraídos do PDF com sucesso. Revise e complete os valores antes de salvar.',
        };
    } catch (error: unknown) {
        const msg = axios.isAxiosError(error) ? error.response?.data?.message : null;
        extractMessage.value = {
            tone: 'bad',
            text: msg || 'Não foi possível extrair os dados automaticamente do PDF.',
        };
    } finally {
        extractLoading.value = false;
    }
}

function onConsignorSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.consignor_letter_file = input.files?.[0] ?? null;
    form.remove_consignor_letter = false;
}

async function extractFromWhatsapp(): Promise<void> {
    if (form.company !== 'millan' || !form.notes.trim() || form.notes.trim().startsWith('Contato:')) {
        return;
    }
    extractLoading.value = true;
    extractMessage.value = null;

    try {
        const { data } = await axios.post('/app/operacional/registros/extrair-whatsapp', { text: form.notes });
        const extracted = data.data ?? {};
        if (Object.keys(extracted).length === 0) {
            return;
        }

        const contactPhone = extracted.contact_phone;
        if (extracted.vehicle_model) {
            form.vehicle_model = extracted.vehicle_model;
        }
        if (extracted.vehicle_plate) {
            form.vehicle_plate = extracted.vehicle_plate;
        }
        if (extracted.origin_city) {
            form.origin_city = extracted.origin_city;
        }
        if (extracted.destination_city) {
            form.destination_city = extracted.destination_city;
        }
        if (extracted.vehicle_id) {
            form.vehicle_id = String(extracted.vehicle_id);
        }
        if (extracted.deadline_withdraw) {
            form.deadline_withdraw = extracted.deadline_withdraw;
        }
        if (extracted.deadline_delivery) {
            form.deadline_delivery = extracted.deadline_delivery;
        }
        if (extracted.insurance) {
            form.insurance = extracted.insurance;
        }
        form.notes = contactPhone ? `Contato: ${contactPhone}` : '';

        extractMessage.value = {
            tone: 'good',
            text: 'Campos preenchidos com base na mensagem do WhatsApp. Revise antes de salvar.',
        };
    } catch (error: unknown) {
        const msg = axios.isAxiosError(error) ? error.response?.data?.message : null;
        extractMessage.value = {
            tone: 'bad',
            text: msg || 'Não foi possível extrair dados da mensagem.',
        };
    } finally {
        extractLoading.value = false;
    }
}

function submit(): void {
    const url = isEdit.value && props.register
        ? `/app/operacional/registros/${props.register.id}`
        : '/app/operacional/registros';

    form.post(url, { forceFormData: true });
}
</script>

<template>
    <Head :title="isEdit ? `Editar ${props.register?.vehicle_plate}` : 'Novo registro · Operacional'" />

    <AppShell
        active-module="registers"
        :breadcrumbs="[
            { label: 'Operacional' },
            { label: 'Registros', href: '/app/operacional/registros' },
            { label: isEdit ? props.register?.vehicle_plate ?? 'Editar' : 'Novo registro' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.8px]">
                    {{ isEdit ? `Editar registro · ${props.register?.vehicle_plate}` : 'Novo registro de remoção' }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Para Copart, envie o PDF da Carta de Remoção para preencher automaticamente. Para Millan, cole o texto nas observações.
                </p>
            </div>
            <Link href="/app/operacional/registros" class="va-btn no-underline">
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Voltar para registros</span>
            </Link>
        </div>

        <div
            v-if="extractMessage"
            class="mb-4 max-w-[980px]"
            :class="extractMessage.tone === 'good' ? 'va-note va-note-good' : 'va-note va-note-bad'"
        >
            {{ extractMessage.text }}
        </div>

        <form class="flex max-w-[980px] flex-col gap-4" @submit.prevent="submit">
            <div v-if="form.company === 'copart'" class="va-card border-[#cfd8ff] bg-[var(--soft)]/40 p-5">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <div class="va-eyebrow">Carta de Remoção (PDF · extração automática)</div>
                    <span v-if="extractLoading" class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-[var(--accent)]">
                        <Loader2 class="h-3.5 w-3.5 animate-spin" />
                        Extraindo dados do PDF...
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="va-btn va-btn-primary cursor-pointer">
                        <Upload class="h-3.5 w-3.5" />
                        <span>{{ form.pdf_file ? form.pdf_file.name : 'Selecionar PDF da Carta de Remoção' }}</span>
                        <input type="file" accept="application/pdf" class="hidden" @change="onPdfSelected" />
                    </label>
                    <a
                        v-if="props.register?.pdf_url && !form.remove_pdf"
                        :href="props.register.pdf_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="va-btn va-btn-sm no-underline"
                    >
                        <FileText class="h-3.5 w-3.5" />
                        <span>Ver PDF atual</span>
                        <ExternalLink class="h-3 w-3 opacity-60" />
                    </a>
                    <label v-if="props.register?.pdf_url" class="flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--muted)]">
                        <input v-model="form.remove_pdf" type="checkbox" class="accent-[var(--accent)]" />
                        <span>Remover PDF atual</span>
                    </label>
                </div>
                <small v-if="form.errors.pdf_file" class="mt-1.5 block text-[10px] text-[var(--bad-text)]">{{ form.errors.pdf_file }}</small>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Dados do veículo e empresa</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Empresa <span class="text-[var(--accent)]">*</span></label>
                        <select v-model="form.company" required class="va-input">
                            <option value="copart">Copart</option>
                            <option value="millan">Millan</option>
                        </select>
                        <small v-if="form.errors.company" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.company }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Placa do veículo <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.vehicle_plate" type="text" required maxlength="7" class="va-input mono uppercase" placeholder="ABC1D23" />
                        <small v-if="form.errors.vehicle_plate" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.vehicle_plate }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Código do veículo <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.vehicle_id" type="text" inputmode="numeric" required class="va-input mono" />
                        <small v-if="form.errors.vehicle_id" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.vehicle_id }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Veículo / Modelo <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.vehicle_model" type="text" required maxlength="30" class="va-input" />
                        <small v-if="form.errors.vehicle_model" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.vehicle_model }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Cidade origem <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.origin_city" type="text" required maxlength="50" class="va-input" />
                        <small v-if="form.errors.origin_city" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.origin_city }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Cidade destino <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.destination_city" type="text" required maxlength="50" class="va-input" />
                        <small v-if="form.errors.destination_city" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.destination_city }}</small>
                    </div>
                </div>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Datas, situação e operação</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Data limite recolha <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.deadline_withdraw" type="date" required class="va-input" />
                        <small v-if="form.errors.deadline_withdraw" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.deadline_withdraw }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Data limite entrega <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.deadline_delivery" type="date" required class="va-input" />
                        <small v-if="form.errors.deadline_delivery" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.deadline_delivery }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Data da recolha efetiva</label>
                        <input v-model="form.collected_date" type="date" class="va-input" />
                        <small v-if="form.errors.collected_date" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.collected_date }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Situação <span class="text-[var(--accent)]">*</span></label>
                        <select v-model="form.status" required class="va-input">
                            <option v-for="opt in props.status_options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                        <small v-if="form.errors.status" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.status }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Condição</label>
                        <select v-model="form.condition" class="va-input">
                            <option value="">—</option>
                            <option v-for="opt in props.condition_options" :key="opt" :value="opt">{{ opt }}</option>
                        </select>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Pátio / Local</label>
                        <input v-model="form.tow_yard" type="text" maxlength="50" class="va-input" />
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Motorista</label>
                        <input v-model="form.driver" type="text" maxlength="30" class="va-input" />
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Placa guincho</label>
                        <input v-model="form.driver_plate" type="text" maxlength="7" class="va-input mono uppercase" />
                    </div>
                </div>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Financeiro e seguradora</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-4">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Valor frete (R$) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.value" type="text" inputmode="decimal" required class="va-input mono" placeholder="0,00" />
                        <small v-if="form.errors.value" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.value }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Valor FIPE (R$)</label>
                        <input v-model="form.fipe_value" type="text" inputmode="decimal" class="va-input mono" placeholder="0,00" />
                        <small v-if="form.errors.fipe_value" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.fipe_value }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Seguradora</label>
                        <input v-model="form.insurance" type="text" class="va-input" />
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Código pagamento</label>
                        <input v-model="form.payment_code" type="text" class="va-input mono" />
                    </div>
                </div>
            </div>

            <div class="va-card p-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div class="va-eyebrow">Observações e Carta do Comitente</div>
                    <button
                        v-if="form.company === 'millan'"
                        type="button"
                        class="va-btn va-btn-sm"
                        :disabled="extractLoading"
                        @click="extractFromWhatsapp"
                    >
                        <Sparkles class="h-3.5 w-3.5 text-[var(--accent)]" />
                        <span>Extrair dados do WhatsApp</span>
                    </button>
                </div>

                <div class="flex flex-col gap-3.5">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Observações</label>
                        <textarea
                            v-model="form.notes"
                            rows="5"
                            maxlength="1500"
                            class="va-input"
                            :placeholder="form.company === 'millan' ? 'Cole aqui a mensagem do WhatsApp para extrair os campos automaticamente...' : 'Telefones de contato, instruções de coleta...'"
                            @blur="extractFromWhatsapp"
                        />
                        <small v-if="form.errors.notes" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.notes }}</small>
                    </div>

                    <div v-if="form.company === 'copart'" class="flex flex-wrap items-center gap-3 border-t border-[var(--line)] pt-3">
                        <label class="va-btn va-btn-sm cursor-pointer">
                            <Upload class="h-3.5 w-3.5" />
                            <span>{{ form.consignor_letter_file ? form.consignor_letter_file.name : 'Anexar Carta do Comitente (PDF)' }}</span>
                            <input type="file" accept="application/pdf" class="hidden" @change="onConsignorSelected" />
                        </label>
                        <a
                            v-if="props.register?.consignor_letter_url && !form.remove_consignor_letter"
                            :href="props.register.consignor_letter_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="va-btn va-btn-sm no-underline"
                        >
                            <FileText class="h-3.5 w-3.5" />
                            <span>Ver Carta do Comitente</span>
                            <ExternalLink class="h-3 w-3 opacity-60" />
                        </a>
                        <label v-if="props.register?.consignor_letter_url" class="flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--muted)]">
                            <input v-model="form.remove_consignor_letter" type="checkbox" class="accent-[var(--accent)]" />
                            <span>Remover atual</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="va-card flex items-center justify-end gap-2 p-4">
                <Link href="/app/operacional/registros" class="va-btn no-underline">Cancelar</Link>
                <button type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                    {{ form.processing ? 'Salvando...' : isEdit ? 'Salvar alterações' : 'Criar registro' }}
                </button>
            </div>
        </form>
    </AppShell>
</template>
