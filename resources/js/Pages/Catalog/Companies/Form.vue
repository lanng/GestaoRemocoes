<script setup lang="ts">
import { computed, ref } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Loader2, Search } from 'lucide-vue-next';
import AppShell from '@/Layouts/AppShell.vue';
import SearchSelect, { type SearchSelectOption } from '@/Components/SearchSelect.vue';

interface CompanyPayload {
    id: number;
    name: string;
    cnpj: string;
    ie: string;
    is_copart_yard: boolean;
    zipcode: string;
    street: string;
    number: string;
    complement: string;
    district: string;
    city: string;
    state: string;
    ibge_code: string;
    is_active: boolean;
}

const props = defineProps<{
    company: CompanyPayload | null;
}>();

const isEdit = computed(() => props.company !== null);
const cepLoading = ref(false);

const form = useForm({
    name: props.company?.name ?? '',
    cnpj: props.company?.cnpj ?? '',
    ie: props.company?.ie ?? '',
    is_copart_yard: props.company?.is_copart_yard ?? false,
    zipcode: props.company?.zipcode ?? '',
    street: props.company?.street ?? '',
    number: props.company?.number ?? '',
    complement: props.company?.complement ?? '',
    district: props.company?.district ?? '',
    city: props.company?.city ?? '',
    state: props.company?.state ?? '',
    ibge_code: props.company?.ibge_code ?? '',
    is_active: props.company?.is_active ?? true,
});

function mapRemoteCities(data: unknown): SearchSelectOption[] {
    const items = (data as { items?: Array<{ ibge_code: string; name: string; uf: string }> })?.items ?? [];

    return items.map((c) => ({
        value: c.ibge_code,
        label: `${c.name} / ${c.uf}`,
        sublabel: `IBGE ${c.ibge_code}`,
        meta: { name: c.name, uf: c.uf, ibge: c.ibge_code },
    }));
}

function onCitySelected(opt: SearchSelectOption | null): void {
    if (!opt?.meta) {
        return;
    }
    form.city = String(opt.meta.name ?? '');
    form.state = String(opt.meta.uf ?? '');
    form.ibge_code = String(opt.meta.ibge ?? '');
}

async function lookupCep(): Promise<void> {
    const digits = form.zipcode.replace(/\D/g, '');
    if (digits.length !== 8) {
        return;
    }
    cepLoading.value = true;
    try {
        const { data } = await axios.get(`/app/api/cep/${digits}`);
        if (data.cidade) {
            form.city = data.cidade;
        }
        if (data.uf) {
            form.state = data.uf;
        }
        if (data.ibge) {
            form.ibge_code = data.ibge;
        }
        if (data.logradouro) {
            form.street = data.logradouro;
        }
        if (data.bairro) {
            form.district = data.bairro;
        }
    } catch {
        // Falha silenciosa: operador pode preencher manualmente
    } finally {
        cepLoading.value = false;
    }
}

function submit(): void {
    if (isEdit.value && props.company) {
        form.put(`/app/cadastros/empresas/${props.company.id}`);
    } else {
        form.post('/app/cadastros/empresas');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Editar ${props.company?.name}` : 'Nova empresa · Cadastros'" />

    <AppShell
        active-module="companies"
        :breadcrumbs="[
            { label: 'Cadastros' },
            { label: 'Empresas', href: '/app/cadastros/empresas' },
            { label: isEdit ? props.company?.name ?? 'Editar' : 'Nova empresa' },
        ]"
    >
        <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="m-0 text-[24px] leading-tight font-semibold tracking-[-0.8px]">
                    {{ isEdit ? 'Editar empresa' : 'Nova empresa' }}
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    Dados fiscais e endereço completos para emissão de CT-e, CIOT e MDF-e.
                </p>
            </div>
            <Link href="/app/cadastros/empresas" class="va-btn no-underline">
                <ArrowLeft class="h-3.5 w-3.5" />
                <span>Voltar para empresas</span>
            </Link>
        </div>

        <form class="flex max-w-[920px] flex-col gap-4" @submit.prevent="submit">
            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Identificação fiscal</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Razão social <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.name" type="text" required maxlength="255" class="va-input" placeholder="Ex: Copart do Brasil Organização de Leilões Ltda" />
                        <small v-if="form.errors.name" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.name }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">CNPJ (14 dígitos) <span class="text-[var(--accent)]">*</span></label>
                        <input v-model="form.cnpj" type="text" required class="va-input mono" placeholder="05.257.723/0001-30" />
                        <small class="text-[10px] text-[var(--muted)]">Aceita CNPJ com ou sem pontuação.</small>
                        <small v-if="form.errors.cnpj" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.cnpj }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Inscrição Estadual (IE)</label>
                        <input v-model="form.ie" type="text" class="va-input mono" placeholder="ISENTO ou somente números" />
                        <small class="text-[10px] text-[var(--muted)]">Informe ISENTO para contribuinte isento ou deixe vazio para não contribuinte.</small>
                        <small v-if="form.errors.ie" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.ie }}</small>
                    </div>

                    <div class="flex flex-col justify-center gap-2 rounded-[8px] border border-[var(--line)] bg-[var(--bg)] p-3">
                        <label class="flex cursor-pointer items-center justify-between gap-3 text-[12px] font-medium">
                            <div>
                                <span class="block font-semibold text-[var(--text)]">Pátio Copart</span>
                                <small class="block text-[10px] font-normal text-[var(--muted)]">
                                    Quando marcado, aparece nas opções de contratante/destinatário de CIOT gerado a partir de lotes.
                                </small>
                            </div>
                            <input v-model="form.is_copart_yard" type="checkbox" class="h-4 w-4 shrink-0 accent-[var(--accent)]" />
                        </label>
                    </div>
                </div>
            </div>

            <div class="va-card p-5">
                <div class="va-eyebrow mb-3">Endereço e localização IBGE</div>
                <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">
                            CEP (busca endereço e IBGE)
                            <span v-if="!isEdit" class="text-[var(--accent)]">*</span>
                        </label>
                        <div class="flex gap-1.5">
                            <input
                                v-model="form.zipcode"
                                type="text"
                                maxlength="9"
                                :required="!isEdit"
                                class="va-input mono"
                                placeholder="00000-000"
                                @blur="lookupCep"
                            />
                            <button type="button" class="va-btn va-btn-sm shrink-0" :disabled="cepLoading" @click="lookupCep">
                                <Loader2 v-if="cepLoading" class="h-3.5 w-3.5 animate-spin" />
                                <Search v-else class="h-3.5 w-3.5" />
                                <span>Buscar CEP</span>
                            </button>
                        </div>
                        <small v-if="form.errors.zipcode" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.zipcode }}</small>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">Autocompletar cidade (IBGE)</label>
                        <SearchSelect
                            :model-value="form.ibge_code || null"
                            remote-url="/app/api/cities/search"
                            :remote-mapper="mapRemoteCities"
                            :initial-label="form.city ? `${form.city} / ${form.state}` : ''"
                            :initial-sublabel="form.ibge_code ? `IBGE ${form.ibge_code}` : ''"
                            placeholder="Pesquisar cidade ou IBGE..."
                            @select="onCitySelected"
                        />
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">
                            Logradouro <span v-if="!isEdit" class="text-[var(--accent)]">*</span>
                        </label>
                        <input v-model="form.street" type="text" maxlength="255" :required="!isEdit" class="va-input" />
                        <small v-if="form.errors.street" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.street }}</small>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">
                                Número <span v-if="!isEdit" class="text-[var(--accent)]">*</span>
                            </label>
                            <input v-model="form.number" type="text" maxlength="20" :required="!isEdit" class="va-input" />
                            <small v-if="form.errors.number" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.number }}</small>
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Complemento</label>
                            <input v-model="form.complement" type="text" maxlength="100" class="va-input" />
                            <small v-if="form.errors.complement" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.complement }}</small>
                        </div>
                    </div>

                    <div class="flex flex-col gap-1">
                        <label class="text-[11px] font-semibold">
                            Bairro <span v-if="!isEdit" class="text-[var(--accent)]">*</span>
                        </label>
                        <input v-model="form.district" type="text" maxlength="100" :required="!isEdit" class="va-input" />
                        <small v-if="form.errors.district" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.district }}</small>
                    </div>

                    <div class="grid grid-cols-6 gap-2.5">
                        <div class="col-span-3 flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">Cidade <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.city" type="text" required maxlength="100" class="va-input" />
                            <small v-if="form.errors.city" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.city }}</small>
                        </div>
                        <div class="col-span-1 flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">UF <span class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.state" type="text" required maxlength="2" class="va-input uppercase" />
                            <small v-if="form.errors.state" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.state }}</small>
                        </div>
                        <div class="col-span-2 flex flex-col gap-1">
                            <label class="text-[11px] font-semibold">IBGE (7d) <span v-if="!isEdit" class="text-[var(--accent)]">*</span></label>
                            <input v-model="form.ibge_code" type="text" maxlength="7" :required="!isEdit" class="va-input mono" />
                            <small v-if="form.errors.ibge_code" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.ibge_code }}</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="va-card flex flex-wrap items-center justify-between gap-4 p-4">
                <label class="flex cursor-pointer items-center gap-2.5 text-[12px] font-medium">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-[var(--accent)]" />
                    <span>Empresa ativa (disponível nas emissões)</span>
                </label>

                <div class="flex items-center gap-2">
                    <Link href="/app/cadastros/empresas" class="va-btn no-underline">Cancelar</Link>
                    <button type="submit" class="va-btn va-btn-primary" :disabled="form.processing">
                        {{ form.processing ? 'Salvando...' : isEdit ? 'Salvar alterações' : 'Cadastrar empresa' }}
                    </button>
                </div>
            </div>
        </form>
    </AppShell>
</template>
