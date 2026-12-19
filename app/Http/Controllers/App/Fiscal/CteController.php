<?php

namespace App\Http\Controllers\App\Fiscal;

use App\Enums\AnttCargoTypeEnum;
use App\Enums\CteDocumentStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\CiotVehicle;
use App\Models\City;
use App\Models\Company;
use App\Models\CteDocument;
use App\Services\Cte\ConsolidateAlcoholNfes;
use App\Services\Cte\CreateAlcoholCteDocument;
use App\Services\Cte\CreateGeneralCargoCteDocument;
use App\Services\Cte\EditRejectedCteDocument;
use App\Services\Cte\ImportNfeXml;
use App\Services\Cte\QueueCteDocumentEmission;
use App\Services\Cte\ReconcileCteDocumentWithSefaz;
use App\Services\Cte\RemoveDraftCteDocument;
use App\Services\Cte\UpdateGeneralCargoCteDraft;
use App\Services\Dfe\CancelCteDocument;
use App\Services\Dfe\DownloadFiscalDocumentArchive;
use App\Services\Dfe\GenerateDactePdf;
use App\Support\PtbrNumeric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CteController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $status = (string) $request->query('status', '');
        $emitter = (string) $request->query('emitter', '');
        $search = trim((string) $request->query('search', ''));

        $query = CteDocument::query()
            ->with(['register'])
            ->orderByRaw('CASE WHEN status != ? AND authorized_at IS NULL THEN 0 ELSE 1 END ASC', [CteDocumentStatusEnum::SUPERSEDED->value])
            ->orderByDesc('cte_number')
            ->orderByDesc('created_at');

        if ($chip === 'authorized') {
            $query->where('status', CteDocumentStatusEnum::AUTHORIZED->value);
        } elseif ($chip === 'attention') {
            $query->whereIn('status', [
                CteDocumentStatusEnum::REJECTED->value,
                CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION->value,
                CteDocumentStatusEnum::RECONCILIATION_REQUIRED->value,
            ]);
        } elseif ($chip === 'draft') {
            $query->where('status', CteDocumentStatusEnum::DRAFT->value);
        } elseif ($chip === 'processing') {
            $query->whereIn('status', [
                CteDocumentStatusEnum::QUEUED->value,
                CteDocumentStatusEnum::AUTHORIZING->value,
            ]);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($emitter !== '') {
            $query->where('emitter', $emitter);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->whereLike('cte_number', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('access_key', "%{$search}%", caseSensitive: false)
                    ->orWhereHas('register', fn ($r) => $r->whereLike('vehicle_plate', "%{$search}%", caseSensitive: false));
            });
        }

        $documents = $query->paginate(15)->withQueryString()->through(
            fn (CteDocument $doc): array => $this->presentRow($doc)
        );

        return Inertia::render('Fiscal/Cte/Index', [
            'documents' => $documents,
            'filters' => [
                'chip' => $chip,
                'status' => $status,
                'emitter' => $emitter,
                'search' => $search,
            ],
            'kpis' => [
                'total' => CteDocument::query()->count(),
                'authorized' => CteDocument::query()->where('status', CteDocumentStatusEnum::AUTHORIZED->value)->count(),
                'processing' => CteDocument::query()->whereIn('status', [CteDocumentStatusEnum::QUEUED->value, CteDocumentStatusEnum::AUTHORIZING->value])->count(),
                'attention' => CteDocument::query()->whereIn('status', [
                    CteDocumentStatusEnum::REJECTED->value,
                    CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION->value,
                    CteDocumentStatusEnum::RECONCILIATION_REQUIRED->value,
                ])->count(),
                'draft' => CteDocument::query()->where('status', CteDocumentStatusEnum::DRAFT->value)->count(),
            ],
            'status_options' => collect(CteDocumentStatusEnum::cases())
                ->map(static fn (CteDocumentStatusEnum $s): array => ['value' => $s->value, 'label' => $s->label()])
                ->values(),
            'default_period' => [
                'start' => now('America/Sao_Paulo')->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'),
                'end' => now('America/Sao_Paulo')->subMonthNoOverflow()->endOfMonth()->format('Y-m-d'),
            ],
        ]);
    }

    public function createAvulso(): Response
    {
        return Inertia::render('Fiscal/Cte/CreateAvulso', [
            'companies' => Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'cnpj', 'ie', 'city', 'state', 'ibge_code', 'zipcode'])
                ->map(static fn (Company $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'cnpj' => $c->cnpj,
                    'ie' => $c->ie,
                    'city' => $c->city,
                    'state' => $c->state,
                    'ibge_code' => $c->ibge_code,
                    'cep' => $c->zipcode,
                ])
                ->values(),
            'cities' => City::query()
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'ibge_code', 'name', 'state'])
                ->map(static fn (City $c): array => [
                    'id' => $c->id,
                    'ibge_code' => $c->ibge_code,
                    'name' => $c->name,
                    'uf' => $c->state,
                ])
                ->values(),
            'vehicles' => $this->activeVehicles(),
            'cargo_types' => AnttCargoTypeEnum::options(),
        ]);
    }

    public function storeAvulso(Request $request, CreateGeneralCargoCteDocument $creator): RedirectResponse
    {
        $validated = $request->validate([
            'origin_document_mode' => ['required', 'in:nfe,other'],
            'nfe_keys' => ['nullable', 'string'],
            'carta_number' => ['nullable', 'string', 'max:20'],
            'carta_issued_on' => ['nullable', 'date'],
            'origin' => ['required', 'array'],
            'origin.ibge' => ['required', 'string', 'size:7'],
            'origin.name' => ['required', 'string', 'max:100'],
            'origin.uf' => ['required', 'string', 'size:2'],
            'destination' => ['required', 'array'],
            'destination.ibge' => ['required', 'string', 'size:7'],
            'destination.name' => ['required', 'string', 'max:100'],
            'destination.uf' => ['required', 'string', 'size:2'],
            'cfop' => ['nullable', 'string', 'max:4'],
            'nat_op' => ['required', 'string', 'max:60'],
            'rem_company_id' => ['required', 'integer', 'exists:companies,id'],
            'dest_company_id' => ['required', 'integer', 'exists:companies,id'],
            'taker_code' => ['required', 'in:0,3,4'],
            'ind_ietoma' => ['required', 'in:1,2,9'],
            'taker_is_transport_company' => ['required', 'in:0,1'],
            'taker' => ['nullable', 'array'],
            'cargo' => ['required', 'array'],
            'cargo.value' => ['required', 'string'],
            'cargo.predominant_product' => ['required', 'string', 'max:60'],
            'cargo.other_category' => ['nullable', 'string', 'max:30'],
            'cargo.measurements' => ['required', 'array', 'min:1'],
            'freight' => ['required', 'array'],
            'freight.total' => ['required', 'string'],
            'freight.receivable' => ['required', 'string'],
            'freight.components' => ['nullable', 'array'],
        ]);

        try {
            $validated['cargo']['value'] = PtbrNumeric::normalize($validated['cargo']['value'] ?? null) ?? $validated['cargo']['value'];
            $validated['freight']['total'] = PtbrNumeric::normalize($validated['freight']['total'] ?? null) ?? $validated['freight']['total'];
            $validated['freight']['receivable'] = PtbrNumeric::normalize($validated['freight']['receivable'] ?? null) ?? $validated['freight']['receivable'];

            foreach ($validated['cargo']['measurements'] ?? [] as $idx => $measurement) {
                if (isset($measurement['quantity'])) {
                    $validated['cargo']['measurements'][$idx]['quantity'] = PtbrNumeric::normalize($measurement['quantity']) ?? $measurement['quantity'];
                }
            }

            foreach ($validated['freight']['components'] ?? [] as $idx => $component) {
                if (isset($component['value'])) {
                    $validated['freight']['components'][$idx]['value'] = PtbrNumeric::normalize($component['value']) ?? $component['value'];
                }
            }

            $document = $creator->handle($validated);

            return redirect()->route('app.fiscal.cte.show', $document)
                ->with('success', 'Rascunho de CT-e avulso criado com sucesso.');
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function createAlcohol(): Response
    {
        return Inertia::render('Fiscal/Cte/CreateAlcohol', [
            'vehicles' => $this->activeVehicles(),
            'cargo_types' => AnttCargoTypeEnum::options(),
            'defaults' => [
                'today' => now('America/Sao_Paulo')->format('Y-m-d'),
                'tomorrow' => now('America/Sao_Paulo')->addDay()->format('Y-m-d'),
            ],
        ]);
    }

    public function previewAlcoholXmls(
        Request $request,
        ImportNfeXml $importer,
        ConsolidateAlcoholNfes $consolidator,
    ): JsonResponse {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240'],
        ]);

        try {
            $parsed = [];
            foreach ($request->file('files', []) as $file) {
                $xml = (string) file_get_contents($file->getRealPath());
                $parsed[] = $importer->handle($xml, $file->getClientOriginalName());
            }

            $consolidated = $consolidator->handle($parsed);

            return response()->json($consolidated);
        } catch (Throwable $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function storeAlcohol(
        Request $request,
        CreateAlcoholCteDocument $creator,
        QueueCteDocumentEmission $queuer,
    ): RedirectResponse {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240'],
            'freight_value' => ['required', 'string'],
            'delivery_date' => ['required', 'date'],
            'delivery_complements' => ['nullable', 'array'],
            'queue_now' => ['nullable', 'boolean'],
        ]);

        try {
            $complements = $request->input('delivery_complements', []);
            $filesPayload = [];
            foreach ($request->file('files', []) as $file) {
                $filesPayload[] = [
                    'filename' => $file->getClientOriginalName(),
                    'xml' => (string) file_get_contents($file->getRealPath()),
                    'operator_complements' => is_array($complements) ? $complements : null,
                ];
            }

            $normalizedFreight = PtbrNumeric::normalize($request->input('freight_value')) ?? (string) $request->input('freight_value');

            $document = $creator->handle(
                files: $filesPayload,
                freightValue: $normalizedFreight,
                operator: $request->user(),
                deliveryDate: (string) $request->input('delivery_date'),
            );

            if ($request->boolean('queue_now')) {
                try {
                    $queuer->handle($document);

                    return redirect()->route('app.fiscal.cte.show', $document)
                        ->with('success', 'CT-e de álcool salvo e enfileirado para emissão.');
                } catch (Throwable $queueError) {
                    return redirect()->route('app.fiscal.cte.show', $document)
                        ->with('warning', 'Rascunho salvo, mas o enfileiramento falhou: '.$queueError->getMessage());
                }
            }

            return redirect()->route('app.fiscal.cte.show', $document)
                ->with('success', 'Rascunho de CT-e de álcool salvo.');
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function show(
        CteDocument $cteDocument,
        ReconcileCteDocumentWithSefaz $reconciler,
        EditRejectedCteDocument $rejectedEditor,
        RemoveDraftCteDocument $draftRemover,
    ): Response {
        $cteDocument->load(['nfeDocuments', 'mdfeDocuments', 'events', 'register']);
        $snapshot = is_array($cteDocument->snapshot) ? $cteDocument->snapshot : [];
        $line = (string) ($snapshot['line'] ?? 'vehicle_removal');

        $canCancel = $cteDocument->status === CteDocumentStatusEnum::AUTHORIZED
            && $cteDocument->emitter === 'direct'
            && filled($cteDocument->access_key)
            && filled($cteDocument->protocol)
            && $cteDocument->fiscal_status_code !== '101'
            && ! $cteDocument->mdfeDocuments->contains(
                static fn ($m): bool => $m->status === CteDocumentStatusEnum::AUTHORIZED && $m->fiscal_status_code !== '101'
            );

        return Inertia::render('Fiscal/Cte/Show', [
            'document' => [
                'id' => $cteDocument->id,
                'cte_number' => $cteDocument->cte_number,
                'series' => $cteDocument->series,
                'line' => $line,
                'line_label' => $this->lineLabel($line),
                'emitter' => $cteDocument->emitter,
                'status' => $cteDocument->status->value,
                'status_label' => $cteDocument->status->label(),
                'tone' => $this->statusTone($cteDocument->status),
                'access_key' => $cteDocument->access_key,
                'protocol' => $cteDocument->protocol,
                'fiscal_status_code' => $cteDocument->fiscal_status_code,
                'fiscal_status_message' => $cteDocument->fiscal_status_message,
                'error_code' => $cteDocument->error_code,
                'error_message' => $cteDocument->error_message,
                'replacement_reason' => $cteDocument->replacement_reason,
                'authorized_at' => $cteDocument->authorized_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'created_at' => $cteDocument->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'batch_id' => $cteDocument->cte_emission_batch_id,
                'snapshot' => $snapshot,
                'nfes' => $cteDocument->nfeDocuments->map(static fn ($n): array => [
                    'id' => $n->id,
                    'number' => $n->number,
                    'series' => $n->series,
                    'source_filename' => $n->source_filename,
                    'access_key' => $n->access_key,
                    'has_xml' => filled($n->xml_path),
                    'extracted_data' => $n->extracted_data ?? [],
                ])->values(),
                'mdfes' => $cteDocument->mdfeDocuments->map(static fn ($m): array => [
                    'id' => $m->id,
                    'mdfe_number' => $m->mdfe_number,
                    'status_label' => $m->status?->label() ?? '—',
                    'fiscal_status_code' => $m->fiscal_status_code,
                    'access_key' => $m->access_key,
                ])->values(),
                'events' => $cteDocument->events->sortByDesc('id')->map(static fn ($e): array => [
                    'id' => $e->id,
                    'event_type' => $e->event_type,
                    'attempt' => $e->attempt,
                    'status' => $e->status,
                    'protocol' => $e->protocol,
                    'error_code' => $e->error_code,
                    'error_message' => $e->error_message,
                    'created_at' => $e->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s'),
                ])->values(),
                'can' => [
                    'queue' => $cteDocument->status === CteDocumentStatusEnum::DRAFT,
                    'edit_draft' => $line === 'general_cargo' && $draftRemover->canRemove($cteDocument),
                    'delete_draft' => $draftRemover->canRemove($cteDocument),
                    'consult_sefaz' => $reconciler->canConsult($cteDocument),
                    'edit_rejected' => $rejectedEditor->canEdit($cteDocument),
                    'retry_rejected' => $rejectedEditor->canRetry($cteDocument),
                    'supersede' => $rejectedEditor->canSupersede($cteDocument),
                    'cancel' => $canCancel,
                    'download_xml' => filled($cteDocument->xml_path),
                    'download_pdf' => filled($cteDocument->pdf_path) || filled($cteDocument->xml_path),
                ],
                'rejected_form' => $rejectedEditor->canEdit($cteDocument) ? $rejectedEditor->formData($cteDocument) : null,
            ],
        ]);
    }

    public function queue(CteDocument $cteDocument, QueueCteDocumentEmission $queuer): RedirectResponse
    {
        try {
            $queuer->handle($cteDocument);

            return back()->with('success', 'CT-e enfileirado para emissão.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function updateDraft(Request $request, CteDocument $cteDocument, UpdateGeneralCargoCteDraft $updater): RedirectResponse
    {
        try {
            $updater->handle($cteDocument, $request->all());

            return back()->with('success', 'Rascunho de CT-e atualizado.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function destroy(CteDocument $cteDocument, RemoveDraftCteDocument $remover): RedirectResponse
    {
        try {
            $remover->handle($cteDocument);

            return redirect()->route('app.fiscal.cte.index')->with('success', 'Rascunho de CT-e excluído.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function consultSefaz(CteDocument $cteDocument, ReconcileCteDocumentWithSefaz $reconciler): RedirectResponse
    {
        try {
            $result = $reconciler->handle($cteDocument);

            return back()->with('success', $result['message'] ?? 'Consulta realizada na SEFAZ.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function updateRejected(Request $request, CteDocument $cteDocument, EditRejectedCteDocument $editor): RedirectResponse
    {
        try {
            $editor->save($cteDocument, $request->all());

            return back()->with('success', 'CT-e rejeitado atualizado e XML validado. Clique em Reenviar CT-e para transmitir.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function retryRejected(CteDocument $cteDocument, EditRejectedCteDocument $editor): RedirectResponse
    {
        try {
            $editor->enqueue($cteDocument);

            return back()->with('success', 'CT-e reenfileirado mantendo mesmo número e série.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function supersedeRejected(Request $request, CteDocument $cteDocument, EditRejectedCteDocument $editor): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        try {
            $editor->supersede($cteDocument, $validated['reason']);

            return back()->with('success', 'CT-e marcado como substituído.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function cancel(Request $request, CteDocument $cteDocument, CancelCteDocument $canceler): RedirectResponse
    {
        $validated = $request->validate([
            'justification' => ['required', 'string', 'min:15', 'max:255'],
        ]);

        try {
            $canceler->handle($cteDocument, $validated['justification']);

            return back()->with('success', 'Evento de cancelamento enviado à SEFAZ.');
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function downloadXml(CteDocument $cteDocument): StreamedResponse|RedirectResponse
    {
        if (blank($cteDocument->xml_path) || ! Storage::disk('dfe')->exists($cteDocument->xml_path)) {
            return back()->with('error', 'XML do CT-e não disponível no storage.');
        }

        $filename = ($cteDocument->access_key ?: 'cte-'.$cteDocument->id).'-cte.xml';

        return Storage::disk('dfe')->download($cteDocument->xml_path, $filename);
    }

    public function downloadDacte(Request $request, CteDocument $cteDocument, GenerateDactePdf $generator): StreamedResponse|RedirectResponse
    {
        $regenerate = $request->boolean('regenerate');

        if (($regenerate || blank($cteDocument->pdf_path) || ! Storage::disk('dfe')->exists((string) $cteDocument->pdf_path)) && filled($cteDocument->xml_path)) {
            try {
                $generator->handle($cteDocument);
                $cteDocument->refresh();
            } catch (Throwable $exception) {
                return back()->with('error', $exception->getMessage());
            }
        }

        if (blank($cteDocument->pdf_path) || ! Storage::disk('dfe')->exists($cteDocument->pdf_path)) {
            return back()->with('error', 'DACTE não disponível.');
        }

        $filename = ($cteDocument->access_key ?: 'cte-'.$cteDocument->id).'-dacte.pdf';

        return Storage::disk('dfe')->download($cteDocument->pdf_path, $filename);
    }

    public function downloadXmlsByPeriod(Request $request, DownloadFiscalDocumentArchive $archiver): StreamedResponse|RedirectResponse
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $start = now('America/Sao_Paulo')->parse($validated['start_date'])->startOfDay()->utc();
        $end = now('America/Sao_Paulo')->parse($validated['end_date'])->endOfDay()->utc();

        $files = CteDocument::query()
            ->whereBetween('issued_at', [$start, $end])
            ->whereNotNull('xml_path')
            ->get()
            ->map(static fn (CteDocument $doc): array => [
                'path' => (string) $doc->xml_path,
                'name' => ($doc->access_key ?: 'cte-'.$doc->id).'-cte.xml',
            ]);

        $response = $archiver->handle($files, "cte-xmls-{$validated['start_date']}-a-{$validated['end_date']}.zip");

        if ($response === null) {
            return back()->with('warning', 'Nenhum XML de CT-e encontrado no período informado.');
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(CteDocument $doc): array
    {
        $snapshot = is_array($doc->snapshot) ? $doc->snapshot : [];
        $line = (string) ($snapshot['line'] ?? 'vehicle_removal');

        return [
            'id' => $doc->id,
            'cte_number' => $doc->cte_number ?? '—',
            'status' => $doc->status->value,
            'status_label' => $doc->status->label(),
            'tone' => $this->statusTone($doc->status),
            'cStat' => $doc->fiscal_status_code,
            'line' => $line,
            'line_label' => $this->lineLabel($line),
            'emitter_label' => $doc->emitter === 'direct' ? 'Sistema' : 'Emissor antigo',
            'plate' => $doc->register?->vehicle_plate ?? '—',
            'origin' => ($snapshot['origin']['name'] ?? '—').'/'.($snapshot['origin']['uf'] ?? '—'),
            'destination' => ($snapshot['destination']['name'] ?? '—').'/'.($snapshot['destination']['uf'] ?? '—'),
            'value' => isset($snapshot['value']) ? (float) $snapshot['value'] : (isset($snapshot['freight']['total']) ? (float) $snapshot['freight']['total'] : null),
            'authorized_at' => $doc->authorized_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'created_at' => $doc->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'has_xml' => filled($doc->xml_path),
            'has_pdf' => filled($doc->pdf_path) || filled($doc->xml_path),
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function activeVehicles()
    {
        return CiotVehicle::query()
            ->where('is_active', true)
            ->orderBy('plate')
            ->get(['id', 'plate', 'type', 'axles', 'line', 'tare_kg', 'uf'])
            ->map(static fn (CiotVehicle $v): array => [
                'id' => $v->id,
                'plate' => $v->plate,
                'type' => $v->type,
                'axles' => (int) $v->axles,
                'line' => $v->line,
                'tare_kg' => $v->tare_kg !== null ? (int) $v->tare_kg : null,
                'uf' => $v->uf,
            ])
            ->values();
    }

    private function lineLabel(string $line): string
    {
        return match ($line) {
            'tank_alcohol' => 'Tanque de álcool',
            'general_cargo' => 'Carga geral avulso',
            default => 'Remoção de veículos',
        };
    }

    private function statusTone(CteDocumentStatusEnum $status): string
    {
        return match ($status) {
            CteDocumentStatusEnum::AUTHORIZED, CteDocumentStatusEnum::DRY_RUN_COMPLETED => 'good',
            CteDocumentStatusEnum::QUEUED, CteDocumentStatusEnum::AUTHORIZING => 'processing',
            CteDocumentStatusEnum::RECONCILIATION_REQUIRED => 'warn',
            CteDocumentStatusEnum::REJECTED,
            CteDocumentStatusEnum::FAILED_BEFORE_AUTHORIZATION,
            CteDocumentStatusEnum::CANCELLED => 'bad',
            default => 'neutral',
        };
    }
}
