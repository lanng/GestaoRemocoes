<?php

namespace App\Http\Controllers\App\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\Catalog\StoreCompanyRequest;
use App\Http\Requests\App\Catalog\UpdateCompanyRequest;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $chip = (string) $request->query('chip', 'all');
        $search = trim((string) $request->query('search', ''));

        $query = Company::query()->orderBy('name');

        if ($chip === 'active') {
            $query->where('is_active', true);
        } elseif ($chip === 'copart') {
            $query->where('is_copart_yard', true);
        } elseif ($chip === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search) ?? '';

            $query->where(function ($builder) use ($search, $digits): void {
                $builder->whereLike('name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('city', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('state', "%{$search}%", caseSensitive: false);

                if ($digits !== '') {
                    $builder->orWhereLike('cnpj', "%{$digits}%", caseSensitive: false);
                }
            });
        }

        $companies = $query->paginate(15)->withQueryString()->through(
            fn (Company $company): array => $this->presentRow($company),
        );

        return Inertia::render('Catalog/Companies/Index', [
            'companies' => $companies,
            'filters' => [
                'chip' => $chip,
                'search' => $search,
            ],
            'kpis' => [
                'total' => Company::query()->count(),
                'active' => Company::query()->where('is_active', true)->count(),
                'copart_yards' => Company::query()->where('is_copart_yard', true)->count(),
                'inactive' => Company::query()->where('is_active', false)->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Catalog/Companies/Form', [
            'company' => null,
        ]);
    }

    public function store(StoreCompanyRequest $request): RedirectResponse
    {
        $company = Company::query()->create($request->validated());

        return redirect()
            ->route('app.catalog.companies.index')
            ->with('success', "Empresa \"{$company->name}\" cadastrada com sucesso.");
    }

    public function edit(Company $company): Response
    {
        return Inertia::render('Catalog/Companies/Form', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'cnpj' => $company->cnpj,
                'ie' => $company->ie ?? '',
                'is_copart_yard' => (bool) $company->is_copart_yard,
                'zipcode' => $company->zipcode ?? '',
                'street' => $company->street ?? '',
                'number' => $company->number ?? '',
                'complement' => $company->complement ?? '',
                'district' => $company->district ?? '',
                'city' => $company->city ?? '',
                'state' => $company->state ?? '',
                'ibge_code' => $company->ibge_code ?? '',
                'is_active' => (bool) $company->is_active,
            ],
        ]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): RedirectResponse
    {
        $company->update($request->validated());

        return redirect()
            ->route('app.catalog.companies.index')
            ->with('success', "Empresa \"{$company->name}\" atualizada com sucesso.");
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(Company $company): array
    {
        $cnpj = (string) $company->cnpj;
        $formattedCnpj = strlen($cnpj) === 14
            ? sprintf(
                '%s.%s.%s/%s-%s',
                substr($cnpj, 0, 2),
                substr($cnpj, 2, 3),
                substr($cnpj, 5, 3),
                substr($cnpj, 8, 4),
                substr($cnpj, 12, 2),
            )
            : $cnpj;

        return [
            'id' => $company->id,
            'name' => $company->name,
            'cnpj' => $formattedCnpj,
            'ie' => $company->ie,
            'city' => $company->city,
            'state' => $company->state,
            'ibge_code' => $company->ibge_code,
            'is_copart_yard' => (bool) $company->is_copart_yard,
            'is_active' => (bool) $company->is_active,
        ];
    }
}
