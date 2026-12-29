<?php

namespace App\Http\Controllers\App\Operations;

use App\Enums\CompanyEnum;
use App\Enums\CteDocumentStatusEnum;
use App\Enums\RegisterStatusEnum;
use App\Exports\RegistersExport;
use App\Exports\RegistersJsonExport;
use App\Filament\Resources\RegisterResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Operations\UpsertRegisterRequest;
use App\Models\CteDocument;
use App\Models\IntegrationInboxItem;
use App\Models\Register;
use App\Services\Cte\CreateCteEmissionBatch;
use App\Services\MicrosoftGraph\RemovalRequests\ResolveRemovalRequestImport;
use App\Services\PdfExtractorService;
use App\Services\WhatsappExtractorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel as ExcelExcel;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class RegisterController extends Controller
{
    /** @var array<int, string> */
    private const OPERATIONAL_FILTER_STATUSES = [
        RegisterStatusEnum::COLLECTED->value,
        RegisterStatusEnum::PENDING->value,
        RegisterStatusEnum::AVAILABLE->value,
        RegisterStatusEnum::PENDING_DAILY_RATES->value,
    ];

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $company = (string) $request->query('company', '');
        $cteFilter = (string) $request->query('cte_autorizado', '');
        $towYard = trim((string) $request->query('tow_yard', ''));
        $search = trim((string) $request->query('search', ''));
        $perPage = in_array((int) $request->query('per_page', 25), [25, 50, 100], true)
            ? (int) $request->query('per_page', 25)
            : 25;

        $originCities = array_values(array_filter(
            is_array($request->query('origin_cities')) ? $request->query('origin_cities') : [],
            static fn (mixed $v): bool => is_string($v) && trim($v) !== '',
        ));
        if ($originCities === [] && filled($request->query('origin_city'))) {
            $originCities = [(string) $request->query('origin_city')];
        }

        $destinationCities = array_values(array_filter(
            is_array($request->query('destination_cities')) ? $request->query('destination_cities') : [],
            static fn (mixed $v): bool => is_string($v) && trim($v) !== '',
        ));
        if ($destinationCities === [] && filled($request->query('destination_city'))) {
            $destinationCities = [(string) $request->query('destination_city')];
        }

        $colorFilters = [];
        foreach (RegisterResource::SPREADSHEET_COLUMN_COLOR_ATTRIBUTES as $column => $attribute) {
            $raw = (string) $request->query($attribute, '');
            $allowed = RegisterResource::spreadsheetColumnColorOptions($column);
            $colorFilters[$attribute] = array_key_exists($raw, $allowed) ? $raw : '';
        }

        $deadlineWithdrawFrom = $this->validDateFilter($request->query('deadline_withdraw_from'));
        $deadlineWithdrawUntil = $this->validDateFilter($request->query('deadline_withdraw_until'));
        $deadlineDeliveryFrom = $this->validDateFilter($request->query('deadline_delivery_from'));
        $deadlineDeliveryUntil = $this->validDateFilter($request->query('deadline_delivery_until'));

        $query = Register::query()
            ->withExists('unresolvedRemovalImports')
            ->with('unresolvedRemovalImports:id,register_id,status,alerts,failure_reason')
            ->with('latestAuthorizedCteDocument');

        if (in_array($company, ['copart', 'millan'], true)) {
            $query->where('company', $company);
        }

        if ($cteFilter === 'with') {
            $query->whereHas('cteDocuments', fn (Builder $q): Builder => $q->where('status', CteDocumentStatusEnum::AUTHORIZED));
        } elseif ($cteFilter === 'without') {
            $query->whereDoesntHave('cteDocuments', fn (Builder $q): Builder => $q->where('status', CteDocumentStatusEnum::AUTHORIZED));
        }

        $deadlineAlertDate = today('America/Sao_Paulo')->toDateString();
        $hasActiveOperationalColorFilter = false;
        $hasActiveCargoFormationColorFilter = false;

        foreach (RegisterResource::SPREADSHEET_COLUMN_COLOR_ATTRIBUTES as $column => $attribute) {
            $color = $colorFilters[$attribute];

            if ($color === '') {
                continue;
            }

            if ($color === 'red' && in_array($attribute, ['vehicle_model_color', 'origin_city_color'], true)) {
                $hasActiveCargoFormationColorFilter = true;
            } else {
                $hasActiveOperationalColorFilter = true;
            }

            $deadlineAttribute = RegisterResource::SPREADSHEET_DEADLINE_COLOR_ATTRIBUTES[$attribute] ?? null;

            if ($color === 'automatic') {
                $query->where(function (Builder $q) use ($attribute, $deadlineAttribute, $deadlineAlertDate): void {
                    if ($deadlineAttribute === null) {
                        $q->whereNull($attribute)->orWhere($attribute, 'black');

                        return;
                    }

                    $q->where($attribute, 'black')
                        ->orWhere(function (Builder $nested) use ($attribute, $deadlineAttribute, $deadlineAlertDate): void {
                            $nested->whereNull($attribute)
                                ->where(function (Builder $inner) use ($deadlineAttribute, $deadlineAlertDate): void {
                                    $inner->whereNull($deadlineAttribute)
                                        ->orWhereDate($deadlineAttribute, '>', $deadlineAlertDate)
                                        ->orWhereNotIn('status', RegisterResource::SPREADSHEET_DEADLINE_ALERT_STATUSES);
                                });
                        });
                });

                continue;
            }

            if ($deadlineAttribute !== null && $color === 'red') {
                $query->where(function (Builder $q) use ($attribute, $deadlineAttribute, $deadlineAlertDate): void {
                    $q->where($attribute, 'red')
                        ->orWhere(function (Builder $nested) use ($attribute, $deadlineAttribute, $deadlineAlertDate): void {
                            $nested->whereNull($attribute)
                                ->whereDate($deadlineAttribute, '<=', $deadlineAlertDate)
                                ->whereIn('status', RegisterResource::SPREADSHEET_DEADLINE_ALERT_STATUSES);
                        });
                });

                continue;
            }

            $query->where($attribute, $color);
        }

        $hasActiveCityFilter = false;

        if ($originCities !== []) {
            $query->whereIn('origin_city', $originCities);
            $hasActiveCityFilter = true;
        }

        if ($destinationCities !== []) {
            $query->whereIn('destination_city', $destinationCities);
            $hasActiveCityFilter = true;
        }

        if ($status !== '' && RegisterStatusEnum::tryFrom($status) !== null) {
            $query->where('status', $status);
        } elseif ($hasActiveOperationalColorFilter || $hasActiveCityFilter) {
            $query->whereIn('status', self::OPERATIONAL_FILTER_STATUSES);
        } elseif ($hasActiveCargoFormationColorFilter) {
            $query->whereIn('status', [
                ...self::OPERATIONAL_FILTER_STATUSES,
                RegisterStatusEnum::ANALYSIS->value,
            ]);
        }

        if ($towYard !== '') {
            $query->where('tow_yard', $towYard);
        }

        if ($deadlineWithdrawFrom !== null) {
            $query->whereDate('deadline_withdraw', '>=', $deadlineWithdrawFrom);
        }
        if ($deadlineWithdrawUntil !== null) {
            $query->whereDate('deadline_withdraw', '<=', $deadlineWithdrawUntil);
        }
        if ($deadlineDeliveryFrom !== null) {
            $query->whereDate('deadline_delivery', '>=', $deadlineDeliveryFrom);
        }
        if ($deadlineDeliveryUntil !== null) {
            $query->whereDate('deadline_delivery', '<=', $deadlineDeliveryUntil);
        }

        if ($search !== '') {
            $plates = $this->extractPlateList($search);

            if ($plates !== null) {
                $query->where(function (Builder $builder) use ($plates): void {
                    foreach ($plates as $plate) {
                        $builder->orWhereRaw("UPPER(REPLACE(vehicle_plate, '-', '')) = ?", [$plate]);
                    }
                });
            } else {
                $query->where(function (Builder $builder) use ($search): void {
                    $builder->whereLike('vehicle_plate', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('vehicle_model', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('origin_city', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('destination_city', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('vehicle_id', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('insurance', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('tow_yard', "%{$search}%", caseSensitive: false)
                        ->orWhereHas('cteDocuments', fn (Builder $q): Builder => $q->whereLike('cte_number', "%{$search}%", caseSensitive: false));
                });
            }
        }

        $query->orderByRaw("
            CASE status
                WHEN 'analysis' THEN 0
                WHEN 'pending' THEN 1
                WHEN 'pending daily rates' THEN 2
                WHEN 'available' THEN 3
                WHEN 'collected' THEN 4
                WHEN 'delivered' THEN 5
                WHEN 'paid' THEN 6
                ELSE 7
            END ASC
        ")->orderBy('deadline_withdraw', 'asc');

        $registers = $query->paginate($perPage)->withQueryString()->through(
            fn (Register $record): array => $this->presentRow($record),
        );

        $colorFilterChoices = [];
        foreach (RegisterResource::SPREADSHEET_COLUMN_COLOR_ATTRIBUTES as $column => $attribute) {
            $colorFilterChoices[$attribute] = collect(RegisterResource::spreadsheetColumnColorOptions($column))
                ->map(static fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all();
        }

        return Inertia::render('Operations/Registers/Index', [
            'registers' => $registers,
            'filters' => [
                'status' => $status,
                'company' => $company,
                'cte_autorizado' => $cteFilter,
                'origin_cities' => $originCities,
                'destination_cities' => $destinationCities,
                'tow_yard' => $towYard,
                'deadline_withdraw_from' => $deadlineWithdrawFrom ?? '',
                'deadline_withdraw_until' => $deadlineWithdrawUntil ?? '',
                'deadline_delivery_from' => $deadlineDeliveryFrom ?? '',
                'deadline_delivery_until' => $deadlineDeliveryUntil ?? '',
                ...$colorFilters,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'kpis' => [
                'pending_and_analysis' => Register::query()->whereIn('status', [
                    RegisterStatusEnum::ANALYSIS->value,
                    RegisterStatusEnum::PENDING->value,
                    RegisterStatusEnum::PENDING_DAILY_RATES->value,
                ])->count(),
                'available' => Register::query()->where('status', RegisterStatusEnum::AVAILABLE->value)->count(),
                'collected' => Register::query()->where('status', RegisterStatusEnum::COLLECTED->value)->count(),
                'delivered_and_paid' => Register::query()->whereIn('status', [
                    RegisterStatusEnum::DELIVERED->value,
                    RegisterStatusEnum::PAID->value,
                ])->count(),
            ],
            'status_options' => $this->statusOptions(),
            'condition_options' => array_keys(RegisterResource::VEHICLE_CONDITION_OPTIONS),
            'origin_cities' => $this->cityFilterOptions('origin_city', $status, $originCities),
            'destination_cities' => $this->cityFilterOptions('destination_city', $status, $destinationCities),
            'tow_yards' => RegisterResource::spreadsheetTowYardFilterOptions(),
            'color_filter_choices' => $colorFilterChoices,
            'color_choices' => [
                'vehicle_plate_color' => [
                    ['value' => 'automatic', 'label' => 'Automático — sem marcação'],
                    ['value' => 'blue', 'label' => 'Azul — região afastada'],
                ],
                'vehicle_model_color' => [
                    ['value' => 'automatic', 'label' => 'Automático — sem marcação'],
                    ['value' => 'red', 'label' => 'Vermelho — carga formada para cegonha'],
                ],
                'origin_city_color' => [
                    ['value' => 'automatic', 'label' => 'Automático — sem marcação'],
                    ['value' => 'red', 'label' => 'Vermelho — próxima carga formada'],
                ],
                'destination_city_color' => [
                    ['value' => 'automatic', 'label' => 'Automático — sem marcação'],
                    ['value' => 'red', 'label' => 'Vermelho — ligar com urgência'],
                    ['value' => 'yellow', 'label' => 'Amarelo — veículo com pendências'],
                    ['value' => 'green', 'label' => 'Verde — coleta hoje'],
                ],
                'deadline_withdraw_color' => [
                    ['value' => 'automatic', 'label' => 'Automático — por prazo'],
                    ['value' => 'black', 'label' => 'Sem marcação'],
                    ['value' => 'red', 'label' => 'Vermelho — prazo vencendo'],
                ],
                'deadline_delivery_color' => [
                    ['value' => 'automatic', 'label' => 'Automático — por prazo'],
                    ['value' => 'black', 'label' => 'Sem marcação'],
                    ['value' => 'red', 'label' => 'Vermelho — prazo vencendo'],
                ],
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Operations/Registers/Form', [
            'register' => null,
            'status_options' => $this->statusOptions(),
            'condition_options' => array_keys(RegisterResource::VEHICLE_CONDITION_OPTIONS),
        ]);
    }

    public function store(UpsertRegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->handleUploadedFiles($request, $data);

        unset($data['pdf_file'], $data['consignor_letter_file'], $data['remove_pdf'], $data['remove_consignor_letter']);

        $register = Register::query()->create($data);

        return redirect()
            ->route('app.operations.registers.show', $register)
            ->with('success', "Registro {$register->vehicle_plate} criado com sucesso.");
    }

    public function show(Register $register): Response
    {
        $register->load([
            'latestAuthorizedCteDocument',
            'cteDocuments' => fn ($q) => $q->latest('id'),
            'unresolvedRemovalImports:id,register_id,status,alerts,failure_reason',
        ]);

        return Inertia::render('Operations/Registers/Show', [
            'register' => [
                'id' => $register->id,
                'company' => $register->company instanceof CompanyEnum ? $register->company->value : (string) $register->company,
                'company_label' => $register->company instanceof CompanyEnum ? ($register->company->getLabel() ?? $register->company->value) : (string) $register->company,
                'vehicle_model' => $register->vehicle_model,
                'vehicle_plate' => $register->vehicle_plate,
                'vehicle_id' => $register->vehicle_id,
                'origin_city' => $register->origin_city,
                'destination_city' => $register->destination_city,
                'deadline_withdraw' => $register->deadline_withdraw?->format('d/m/Y'),
                'deadline_delivery' => $register->deadline_delivery?->format('d/m/Y'),
                'collected_date' => $register->collected_date?->format('d/m/Y'),
                'delivery_confirmed_at' => $register->delivery_confirmed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'payment_deferred_at' => $register->payment_deferred_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'driver' => $register->driver,
                'driver_plate' => $register->driver_plate,
                'status' => $register->status->value,
                'status_label' => $register->status->labelPt(),
                'status_tone' => $this->statusTone($register->status),
                'tow_yard' => $register->tow_yard,
                'condition' => $register->condition,
                'payment_code' => $register->payment_code,
                'insurance' => $register->insurance,
                'fipe_value' => $register->fipe_value !== null ? (float) $register->fipe_value : null,
                'value' => $register->value !== null ? (float) $register->value : null,
                'notes' => $register->notes,
                'pdf_url' => filled($register->pdf_path) ? Storage::disk('s3')->url($register->pdf_path) : null,
                'consignor_letter_url' => filled($register->consignor_letter_path) ? Storage::disk('s3')->url($register->consignor_letter_path) : null,
                'latest_cte' => $register->latestAuthorizedCteDocument ? [
                    'id' => $register->latestAuthorizedCteDocument->id,
                    'cte_number' => $register->latestAuthorizedCteDocument->cte_number,
                    'series' => $register->latestAuthorizedCteDocument->series,
                    'issued_at' => $register->latestAuthorizedCteDocument->issued_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                ] : null,
                'cte_documents' => $register->cteDocuments->map(static fn (CteDocument $doc): array => [
                    'id' => $doc->id,
                    'cte_number' => $doc->cte_number,
                    'series' => $doc->series,
                    'status_label' => $doc->status->label(),
                    'batch_id' => $doc->cte_emission_batch_id,
                    'authorized_at' => $doc->authorized_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                ])->values(),
                'integration_alert' => $this->integrationAlertPayload($register),
                'created_at' => $register->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            ],
            'status_options' => $this->statusOptions(),
        ]);
    }

    public function edit(Register $register): Response
    {
        return Inertia::render('Operations/Registers/Form', [
            'register' => [
                'id' => $register->id,
                'company' => $register->company instanceof CompanyEnum ? $register->company->value : (string) $register->company,
                'vehicle_model' => $register->vehicle_model ?? '',
                'vehicle_plate' => $register->vehicle_plate ?? '',
                'vehicle_id' => $register->vehicle_id !== null ? (string) $register->vehicle_id : '',
                'origin_city' => $register->origin_city ?? '',
                'destination_city' => $register->destination_city ?? '',
                'deadline_withdraw' => $register->deadline_withdraw?->format('Y-m-d') ?? '',
                'deadline_delivery' => $register->deadline_delivery?->format('Y-m-d') ?? '',
                'collected_date' => $register->collected_date?->format('Y-m-d') ?? '',
                'driver' => $register->driver ?? '',
                'driver_plate' => $register->driver_plate ?? '',
                'status' => $register->status->value,
                'tow_yard' => $register->tow_yard ?? '',
                'condition' => $register->condition ?? '',
                'payment_code' => $register->payment_code ?? '',
                'insurance' => $register->insurance ?? '',
                'fipe_value' => $register->fipe_value !== null ? number_format((float) $register->fipe_value, 2, ',', '.') : '',
                'value' => $register->value !== null ? number_format((float) $register->value, 2, ',', '.') : '',
                'notes' => $register->notes ?? '',
                'pdf_url' => filled($register->pdf_path) ? Storage::disk('s3')->url($register->pdf_path) : null,
                'consignor_letter_url' => filled($register->consignor_letter_path) ? Storage::disk('s3')->url($register->consignor_letter_path) : null,
            ],
            'status_options' => $this->statusOptions(),
            'condition_options' => array_keys(RegisterResource::VEHICLE_CONDITION_OPTIONS),
        ]);
    }

    public function update(UpsertRegisterRequest $request, Register $register): RedirectResponse
    {
        $data = $request->validated();
        $this->handleUploadedFiles($request, $data, $register);

        unset($data['pdf_file'], $data['consignor_letter_file'], $data['remove_pdf'], $data['remove_consignor_letter']);

        $register->update($data);

        return redirect()
            ->route('app.operations.registers.show', $register)
            ->with('success', "Registro {$register->vehicle_plate} atualizado com sucesso.");
    }

    public function destroy(Register $register): RedirectResponse
    {
        $plate = $register->vehicle_plate;
        $register->delete();

        return redirect()
            ->route('app.operations.registers.index')
            ->with('success', "Registro {$plate} excluído com sucesso.");
    }

    public function extractPdf(Request $request, PdfExtractorService $extractor): JsonResponse
    {
        $request->validate([
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $file = $request->file('pdf');
        $tempLocalPath = tempnam(sys_get_temp_dir(), 'pdf_process_');

        if (! is_string($tempLocalPath)) {
            return response()->json(['message' => 'Não foi possível preparar o arquivo PDF.'], 422);
        }

        try {
            file_put_contents($tempLocalPath, $file->get());
            $extracted = $extractor->extractData($tempLocalPath);

            if (isset($extracted['error'])) {
                return response()->json(['message' => (string) $extracted['error']], 422);
            }

            foreach (['deadline_withdraw', 'deadline_delivery'] as $dateKey) {
                if (! empty($extracted[$dateKey])) {
                    try {
                        $extracted[$dateKey] = Carbon::createFromFormat('d/m/Y', (string) $extracted[$dateKey])->format('Y-m-d');
                    } catch (Throwable) {
                        unset($extracted[$dateKey]);
                    }
                }
            }

            return response()->json(['data' => $extracted]);
        } catch (Throwable $exception) {
            return response()->json(['message' => 'Erro ao extrair dados do PDF: '.$exception->getMessage()], 422);
        } finally {
            if (file_exists($tempLocalPath)) {
                unlink($tempLocalPath);
            }
        }
    }

    public function extractWhatsapp(Request $request, WhatsappExtractorService $extractor): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:4000'],
        ]);

        try {
            $extracted = $extractor->extractData($validated['text']);

            return response()->json(['data' => $extracted]);
        } catch (Throwable $exception) {
            return response()->json(['message' => 'Erro ao processar o texto: '.$exception->getMessage()], 422);
        }
    }

    public function updateCondition(Request $request, Register $register): RedirectResponse
    {
        $validated = $request->validate([
            'condition' => ['nullable', 'string', Rule::in(array_keys(RegisterResource::VEHICLE_CONDITION_OPTIONS))],
        ]);

        $register->update(['condition' => $validated['condition'] ?: null]);

        return back();
    }

    public function updateCellColor(Request $request, Register $register): RedirectResponse
    {
        $allowedAttributes = array_values(RegisterResource::SPREADSHEET_COLUMN_COLOR_ATTRIBUTES);

        $validated = $request->validate([
            'attribute' => ['required', 'string', Rule::in($allowedAttributes)],
            'color' => ['required', 'string', Rule::in(['automatic', 'black', 'blue', 'red', 'yellow', 'green'])],
        ]);

        $register->update([
            $validated['attribute'] => $validated['color'] === 'automatic' ? null : $validated['color'],
        ]);

        return back();
    }

    public function updateStatus(Request $request, Register $register): RedirectResponse
    {
        $validated = $this->validateStatusPayload($request);
        $this->applyStatusUpdate($register, $validated);

        return back()->with('success', "Situação de {$register->vehicle_plate} atualizada.");
    }

    public function bulkUpdateStatus(Request $request): RedirectResponse
    {
        $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:registers,id'],
        ]);

        $validated = $this->validateStatusPayload($request);
        $records = Register::query()->whereIn('id', $request->input('ids'))->get();

        foreach ($records as $record) {
            $this->applyStatusUpdate($record, $validated);
        }

        return back()->with('success', "Situação atualizada em {$records->count()} registro(s).");
    }

    public function createCteBatch(Request $request, CreateCteEmissionBatch $creator): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:registers,id'],
            'execution_mode' => ['required', 'string', Rule::in(['dry_run', 'live'])],
            'confirm_reemission' => ['boolean'],
            'reemission_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $records = Register::query()->whereIn('id', $validated['ids'])->get();

        try {
            $batch = $creator->handle(
                $records,
                $request->user(),
                $validated['execution_mode'],
                reemissionConfirmed: (bool) ($validated['confirm_reemission'] ?? false),
                reemissionReason: $validated['reemission_reason'] ?? null,
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->implode(' ');

            return back()->with('error', $message ?: 'Não foi possível criar o lote de CT-e.');
        }

        return redirect()
            ->route('app.fiscal.batches.show', $batch)
            ->with('success', "Lote de CT-e #{$batch->id} criado. Revise antes de aprovar a execução.");
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:registers,id'],
        ]);

        $records = Register::query()->whereIn('id', $validated['ids'])->get();
        $filename = 'registros-'.now()->format('d-m-Y').'.xlsx';

        return Excel::download(new RegistersExport($records), $filename, ExcelExcel::XLSX);
    }

    public function exportJson(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:registers,id'],
        ]);

        $records = Register::query()->whereIn('id', $validated['ids'])->get();
        $filename = 'registros-'.now()->format('d-m-Y').'.json';

        return (new RegistersJsonExport($records))->download($filename);
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:registers,id'],
        ]);

        $records = Register::query()->whereIn('id', $validated['ids'])->get();
        $count = $records->count();

        foreach ($records as $record) {
            $record->delete();
        }

        return back()->with('success', "{$count} registro(s) excluído(s) com sucesso.");
    }

    public function acknowledgeIntegration(
        Request $request,
        Register $register,
        ResolveRemovalRequestImport $resolver,
    ): RedirectResponse {
        $item = $register->unresolvedRemovalImports()->first();

        if ($item === null || $item->status !== 'alert') {
            return back()->with('warning', 'Nenhuma pendência de alerta para registrar ciência.');
        }

        try {
            $resolver->acknowledge($item, $request->user());

            return back()->with('success', 'Ciência registrada com sucesso.');
        } catch (Throwable $exception) {
            return back()->with('error', 'Não foi possível registrar a ciência: '.$exception->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleUploadedFiles(UpsertRegisterRequest $request, array &$data, ?Register $existing = null): void
    {
        $bucketDir = (string) config('awss3.s3_bucket', '');

        if ($request->boolean('remove_pdf') && $existing !== null && filled($existing->pdf_path)) {
            Storage::disk('s3')->delete($existing->pdf_path);
            $data['pdf_path'] = null;
        }

        if ($request->hasFile('pdf_file') && ($data['company'] ?? 'copart') === 'copart') {
            $file = $request->file('pdf_file');
            $filename = $file->getClientOriginalName();
            $path = $file->storeAs($bucketDir, $filename, ['disk' => 's3', 'visibility' => 'public']);

            if (is_string($path)) {
                $data['pdf_path'] = $path;
            }
        }

        if ($request->boolean('remove_consignor_letter') && $existing !== null && filled($existing->consignor_letter_path)) {
            Storage::disk('s3')->delete($existing->consignor_letter_path);
            $data['consignor_letter_path'] = null;
        }

        if ($request->hasFile('consignor_letter_file') && ($data['company'] ?? 'copart') === 'copart') {
            $plate = strtoupper(str_replace('-', '', (string) ($data['vehicle_plate'] ?? $existing?->vehicle_plate ?? '')));
            $filename = "CartaDoComitente {$plate}.pdf";
            $path = $request->file('consignor_letter_file')->storeAs($bucketDir, $filename, ['disk' => 's3', 'visibility' => 'public']);

            if (is_string($path)) {
                $data['consignor_letter_path'] = $path;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateStatusPayload(Request $request): array
    {
        return $request->validate([
            'status' => ['required', 'string', Rule::enum(RegisterStatusEnum::class)],
            'collected_date' => ['nullable', 'date', Rule::requiredIf($request->input('status') === RegisterStatusEnum::COLLECTED->value)],
            'driver' => ['nullable', 'string', 'max:30'],
            'driver_plate' => ['nullable', 'string', 'max:7'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyStatusUpdate(Register $record, array $data): void
    {
        $updateData = ['status' => $data['status']];

        if ($data['status'] === RegisterStatusEnum::COLLECTED->value) {
            if (filled($data['collected_date'] ?? null)) {
                $updateData['collected_date'] = $data['collected_date'];
            }
            if (filled($data['driver'] ?? null)) {
                $updateData['driver'] = $data['driver'];
            }
            if (filled($data['driver_plate'] ?? null)) {
                $updateData['driver_plate'] = strtoupper((string) $data['driver_plate']);
            }
        }

        $record->update($updateData);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(Register $record): array
    {
        $destinationWithInsurance = filled($record->insurance)
            ? "{$record->destination_city} - {$record->insurance}"
            : (string) $record->destination_city;

        return [
            'id' => $record->id,
            'company' => $record->company instanceof CompanyEnum ? $record->company->value : (string) $record->company,
            'vehicle_plate' => $record->vehicle_plate,
            'vehicle_model' => $record->vehicle_model,
            'origin_city' => $record->origin_city,
            'destination_city' => $record->destination_city,
            'destination_display' => $destinationWithInsurance,
            'insurance' => $record->insurance,
            'deadline_withdraw' => $record->deadline_withdraw?->format('d/m') ?? '—',
            'deadline_delivery' => $record->deadline_delivery?->format('d/m') ?? '—',
            'status' => $record->status->value,
            'status_label' => $record->status->labelPt(),
            'status_tone' => $this->statusTone($record->status),
            'tow_yard' => $record->tow_yard,
            'condition' => $record->condition ?? '',
            'value' => $record->value !== null ? (float) $record->value : null,
            'driver' => $record->driver,
            'driver_plate' => $record->driver_plate,
            'collected_date' => $record->collected_date?->format('Y-m-d'),
            'pdf_url' => filled($record->pdf_path) ? Storage::disk('s3')->url($record->pdf_path) : null,
            'latest_cte_number' => $record->latestAuthorizedCteDocument?->cte_number,
            'latest_cte_id' => $record->latestAuthorizedCteDocument?->id,
            'integration_alert' => $this->integrationAlertPayload($record),
            'colors' => [
                'vehicle_plate_color' => $record->vehicle_plate_color,
                'vehicle_model_color' => $record->vehicle_model_color,
                'origin_city_color' => $record->origin_city_color,
                'destination_city_color' => $record->destination_city_color,
                'deadline_withdraw_color' => $this->effectiveCellColor($record, 'deadline_withdraw_color'),
                'deadline_delivery_color' => $this->effectiveCellColor($record, 'deadline_delivery_color'),
            ],
            'raw_colors' => [
                'vehicle_plate_color' => $record->vehicle_plate_color ?? 'automatic',
                'vehicle_model_color' => $record->vehicle_model_color ?? 'automatic',
                'origin_city_color' => $record->origin_city_color ?? 'automatic',
                'destination_city_color' => $record->destination_city_color ?? 'automatic',
                'deadline_withdraw_color' => $record->deadline_withdraw_color ?? 'automatic',
                'deadline_delivery_color' => $record->deadline_delivery_color ?? 'automatic',
            ],
        ];
    }

    private function effectiveCellColor(Register $record, string $attribute): ?string
    {
        $color = $record->{$attribute};
        $deadlineAttribute = RegisterResource::SPREADSHEET_DEADLINE_COLOR_ATTRIBUTES[$attribute] ?? null;

        if ($color === null
            && $deadlineAttribute !== null
            && in_array($record->status->value, RegisterResource::SPREADSHEET_DEADLINE_ALERT_STATUSES, true)) {
            $deadline = $record->{$deadlineAttribute};

            if ($deadline !== null && $deadline->toDateString() <= today('America/Sao_Paulo')->toDateString()) {
                return 'red';
            }
        }

        return $color;
    }

    /**
     * @return array{id: int, status: string, summary: string}|null
     */
    private function integrationAlertPayload(Register $record): ?array
    {
        /** @var IntegrationInboxItem|null $item */
        $item = $record->relationLoaded('unresolvedRemovalImports')
            ? $record->getRelation('unresolvedRemovalImports')->first()
            : $record->unresolvedRemovalImports()->first();

        if ($item === null) {
            return null;
        }

        $summary = $item->hasRemovalAlert()
            ? implode(', ', $item->removalAlertLabels())
            : ($item->failureReasonLabel() ?? 'Revisão pendente');

        return [
            'id' => $item->id,
            'status' => $item->status,
            'summary' => $summary,
        ];
    }

    /**
     * @return list<string>|null
     */
    private function extractPlateList(string $search): ?array
    {
        $tokens = preg_split('/[\s,;]+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $plates = [];

        foreach ($tokens as $token) {
            $plate = strtoupper(str_replace('-', '', $token));

            if (preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $plate) !== 1) {
                return null;
            }

            $plates[] = $plate;
        }

        return count($plates) >= 2 ? array_values(array_unique($plates)) : null;
    }

    /**
     * @param  array<int, string>  $selected
     * @return array<int, string>
     */
    private function cityFilterOptions(string $column, string $status, array $selected = []): array
    {
        $query = Register::query()
            ->whereNotNull($column)
            ->where($column, '!=', '');

        if ($status !== '' && RegisterStatusEnum::tryFrom($status) !== null) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', self::OPERATIONAL_FILTER_STATUSES);
        }

        $cities = $query->distinct()->orderBy($column)->pluck($column)->all();

        if ($selected !== []) {
            $cities = array_values(array_unique([...$cities, ...$selected]));
            sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return $cities;
    }

    private function validDateFilter(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            return null;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]) ? $value : null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            static fn (RegisterStatusEnum $s): array => ['value' => $s->value, 'label' => $s->labelPt()],
            RegisterStatusEnum::cases(),
        );
    }

    private function statusTone(RegisterStatusEnum $status): string
    {
        return match ($status) {
            RegisterStatusEnum::DELIVERED, RegisterStatusEnum::PAID => 'good',
            RegisterStatusEnum::COLLECTED, RegisterStatusEnum::AVAILABLE, RegisterStatusEnum::INVOICED => 'processing',
            RegisterStatusEnum::PENDING, RegisterStatusEnum::PENDING_DAILY_RATES, RegisterStatusEnum::ANALYSIS => 'warn',
            RegisterStatusEnum::CANCELLED => 'bad',
        };
    }
}
