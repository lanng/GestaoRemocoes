<?php

namespace App\Http\Middleware;

use App\Enums\CiotStatusEnum;
use App\Models\Ciot;
use App\Models\IntegrationInboxItem;
use App\Models\MdfeDocument;
use App\Services\Dfe\SefazCertificate;
use App\Services\Dfe\SefazException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if (
            $request->isMethod('GET')
            && $request->is('app', 'app/*')
            && ! $request->is('app/api/*')
            && $request->hasSession()
            && $request->session()->has(RedirectAdminToNewUi::SESSION_KEY)
        ) {
            $request->session()->forget(RedirectAdminToNewUi::SESSION_KEY);
        }

        $user = $request->user();
        $tpAmb = (string) config('dfe.tp_amb', '2');

        return [
            ...parent::share($request),
            'csrf_token' => fn (): string => csrf_token(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'can_access_system' => $user->email === config('authuser.user'),
                ] : null,
            ],
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'warning' => fn (): ?string => $request->session()->get('warning'),
                'error' => fn (): ?string => $request->session()->get('error'),
            ],
            'fiscal' => [
                'open_ciots_count' => fn (): int => $user
                    ? Ciot::query()->where('status', CiotStatusEnum::ISSUED->value)->count()
                    : 0,
                'tp_amb' => $tpAmb,
                'environment_label' => $tpAmb === '1' ? 'Produção' : 'Homologação',
                'app_name' => (string) config('app.name', 'Copart Remoções'),
            ],
            'alerts' => fn (): ?array => $user ? $this->buildOperationalAlerts() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOperationalAlerts(): array
    {
        $openCiots = Ciot::query()->where('status', CiotStatusEnum::ISSUED->value);
        $openCiotsCount = (clone $openCiots)->count();
        $oldestOpen = (clone $openCiots)->orderBy('issued_at')->first();

        return [
            'inbox_pending' => IntegrationInboxItem::query()->where('status', 'pending')->count(),
            'inbox_alert' => IntegrationInboxItem::query()->where('status', 'alert')->count(),
            'open_ciots' => $openCiotsCount,
            'oldest_open_ciot' => $oldestOpen ? [
                'number' => $oldestOpen->ciot_number ?? "#{$oldestOpen->id}",
                'date' => $oldestOpen->issued_at?->timezone('America/Sao_Paulo')->format('d/m/Y'),
            ] : null,
            'open_mdfes' => MdfeDocument::query()->where('fiscal_status_code', '100')->count(),
            'certificate' => $this->certificateStatus(),
        ];
    }

    /**
     * @return array{value: string, footnote: string, tone: string}
     */
    private function certificateStatus(): array
    {
        try {
            $certificate = new SefazCertificate;
            $expiresAt = $certificate->expiresAt()->timezone('America/Sao_Paulo');
            $days = $certificate->daysUntilExpiry();

            if ($days <= 0) {
                return [
                    'value' => 'Vencido',
                    'footnote' => 'Venceu em '.$expiresAt->format('d/m/Y'),
                    'tone' => 'bad',
                ];
            }

            return [
                'value' => $days.' '.($days === 1 ? 'dia' : 'dias'),
                'footnote' => 'Vence em '.$expiresAt->format('d/m/Y'),
                'tone' => $days <= 30 ? 'bad' : ($days <= 60 ? 'warn' : 'good'),
            ];
        } catch (SefazException) {
            // Fall back to explicit valid_to config if PFX is not readable
        }

        $validTo = config('ciot.cert_valid_to');
        $expiresAt = null;

        if (is_string($validTo) && $validTo !== '') {
            try {
                $expiresAt = CarbonImmutable::parse($validTo);
            } catch (Throwable) {
                $expiresAt = null;
            }
        }

        if ($expiresAt === null) {
            return [
                'value' => 'Não configurado',
                'footnote' => 'Defina DFE_CERT_PATH / CIOT_CERT_PATH',
                'tone' => 'neutral',
            ];
        }

        $days = (int) now()->diffInDays($expiresAt, false);

        if ($days <= 0) {
            return [
                'value' => 'Vencido',
                'footnote' => 'Venceu em '.$expiresAt->format('d/m/Y'),
                'tone' => 'bad',
            ];
        }

        return [
            'value' => "{$days} dias",
            'footnote' => 'Vence em '.$expiresAt->format('d/m/Y'),
            'tone' => $days <= 30 ? 'bad' : ($days <= 60 ? 'warn' : 'good'),
        ];
    }
}
