<?php

namespace App\Http\Controllers\App\System;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeSystemUser($request);

        $logName = (string) $request->query('log_name', '');
        $search = trim((string) $request->query('search', ''));

        $query = Activity::query()
            ->with('causer')
            ->latest('created_at')
            ->latest('id');

        if ($logName !== '') {
            $query->where('log_name', $logName);
        }

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->whereLike('description', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('log_name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('subject_type', "%{$search}%", caseSensitive: false);
            });
        }

        $activities = $query->paginate(25)->withQueryString()->through(
            fn (Activity $activity): array => [
                'id' => $activity->id,
                'created_at' => $activity->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s'),
                'log_name' => $activity->log_name,
                'description' => $activity->description,
                'causer_name' => $activity->causer?->name ?? 'Sistema',
                'subject_label' => $this->subjectLabel((string) $activity->subject_type),
                'subject_id' => $activity->subject_id,
            ],
        );

        $logNames = Activity::query()
            ->whereNotNull('log_name')
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name')
            ->all();

        return Inertia::render('System/ActivityLogs/Index', [
            'activities' => $activities,
            'log_names' => $logNames,
            'filters' => [
                'log_name' => $logName,
                'search' => $search,
            ],
        ]);
    }

    public function show(Request $request, Activity $activity): Response
    {
        $this->authorizeSystemUser($request);

        $activity->load('causer');
        $properties = $activity->properties?->toArray() ?? [];
        $old = is_array($properties['old'] ?? null) ? $properties['old'] : [];
        $attributes = is_array($properties['attributes'] ?? null) ? $properties['attributes'] : [];
        $keys = array_values(array_unique([...array_keys($old), ...array_keys($attributes)]));

        $changes = array_map(static fn (string $key): array => [
            'field' => $key,
            'old' => array_key_exists($key, $old) ? (is_scalar($old[$key]) ? (string) $old[$key] : json_encode($old[$key])) : null,
            'new' => array_key_exists($key, $attributes) ? (is_scalar($attributes[$key]) ? (string) $attributes[$key] : json_encode($attributes[$key])) : null,
        ], $keys);

        return Inertia::render('System/ActivityLogs/Show', [
            'activity' => [
                'id' => $activity->id,
                'created_at' => $activity->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s'),
                'log_name' => $activity->log_name,
                'description' => $activity->description,
                'causer_name' => $activity->causer?->name ?? 'Sistema',
                'subject_label' => $this->subjectLabel((string) $activity->subject_type),
                'subject_id' => $activity->subject_id,
                'changes' => $changes,
            ],
        ]);
    }

    private function authorizeSystemUser(Request $request): void
    {
        if ($request->user()?->email !== config('authuser.user')) {
            abort(403, 'Acesso restrito ao administrador do sistema.');
        }
    }

    private function subjectLabel(string $subjectType): string
    {
        return match (class_basename($subjectType)) {
            'Register' => 'Registro',
            'Ciot' => 'CIOT',
            'User' => 'Usuário',
            'CteDocument' => 'CT-e',
            'MdfeDocument' => 'MDF-e',
            'PaymentBatch' => 'Lote de pagamento',
            'Company' => 'Empresa',
            default => class_basename($subjectType) ?: '—',
        };
    }
}
