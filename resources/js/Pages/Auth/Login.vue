<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Box, Lock, Mail } from 'lucide-vue-next';

const props = defineProps<{
    app_name: string;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

function submit(): void {
    form.post('/app/login', {
        onFinish: () => {
            form.reset('password');
        },
    });
}
</script>

<template>
    <Head title="Entrar · remoco." />

    <div class="flex min-h-screen items-center justify-center bg-[var(--bg)] px-4 py-10">
        <div class="w-full max-w-[400px]">
            <div class="mb-6 flex flex-col items-center text-center">
                <div class="mb-3 grid h-12 w-12 place-items-center rounded-[13px] bg-[var(--accent)] text-white shadow-[0_10px_25px_rgba(37,99,235,0.28)]">
                    <Box class="h-6 w-6" :stroke-width="1.8" />
                </div>
                <h1 class="m-0 text-[24px] font-bold tracking-[-0.8px] text-[var(--text)]">
                    remoco.
                </h1>
                <p class="mt-1 mb-0 text-[12px] text-[var(--muted)]">
                    {{ props.app_name }} · Gestão Operacional e Fiscal
                </p>
            </div>

            <form class="va-card flex flex-col gap-4 p-6" @submit.prevent="submit">
                <div>
                    <h2 class="m-0 text-[16px] font-semibold text-[var(--text)]">Acessar sistema</h2>
                    <p class="mt-0.5 mb-0 text-[11px] text-[var(--muted)]">
                        Informe suas credenciais para continuar.
                    </p>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="email" class="text-[11px] font-semibold text-[var(--text)]">E-mail</label>
                    <div class="relative">
                        <Mail class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-[var(--muted)]" />
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="voce@empresa.com.br"
                            class="va-input !pl-9"
                        />
                    </div>
                    <small v-if="form.errors.email" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.email }}</small>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="password" class="text-[11px] font-semibold text-[var(--text)]">Senha</label>
                    <div class="relative">
                        <Lock class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-[var(--muted)]" />
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••"
                            class="va-input !pl-9"
                        />
                    </div>
                    <small v-if="form.errors.password" class="text-[10px] text-[var(--bad-text)]">{{ form.errors.password }}</small>
                </div>

                <label class="flex cursor-pointer items-center gap-2 text-[11px] text-[var(--muted)]">
                    <input v-model="form.remember" type="checkbox" class="accent-[var(--accent)]" />
                    <span>Manter sessão conectada</span>
                </label>

                <button type="submit" class="va-btn va-btn-primary w-full justify-center py-2.5 text-[12px]" :disabled="form.processing">
                    {{ form.processing ? 'Entrando...' : 'Entrar' }}
                </button>
            </form>
        </div>
    </div>
</template>
