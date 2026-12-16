<?php

namespace App\Http\Middleware;

use App\Enums\CiotStatusEnum;
use App\Models\Ciot;
use Illuminate\Http\Request;
use Inertia\Middleware;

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
        $user = $request->user();
        $tpAmb = (string) config('dfe.tp_amb', '2');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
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
        ];
    }
}
