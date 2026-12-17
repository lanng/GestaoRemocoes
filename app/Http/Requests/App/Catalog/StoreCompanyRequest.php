<?php

namespace App\Http\Requests\App\Catalog;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'cnpj' => Company::normalizeCnpj($this->input('cnpj')),
            'ie' => Company::normalizeIe($this->input('ie')),
            'zipcode' => preg_replace('/\D/', '', (string) $this->input('zipcode', '')) ?: null,
            'state' => filled($this->input('state')) ? strtoupper(trim((string) $this->input('state'))) : null,
            'ibge_code' => preg_replace('/\D/', '', (string) $this->input('ibge_code', '')) ?: null,
            'is_copart_yard' => $this->boolean('is_copart_yard'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'cnpj' => ['required', 'string', 'regex:/^[0-9]{14}$/', Rule::unique('companies', 'cnpj')],
            'ie' => ['nullable', 'string', 'regex:/^(?:[0-9]{1,14}|ISENTO)$/', 'not_in:0,1'],
            'is_copart_yard' => ['boolean'],
            'zipcode' => ['required', 'string', 'size:8'],
            'street' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'size:2'],
            'ibge_code' => ['required', 'string', 'regex:/^[0-9]{7}$/'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe a razão social da empresa.',
            'cnpj.required' => 'Informe o CNPJ.',
            'cnpj.regex' => 'Informe um CNPJ com 14 dígitos, com ou sem pontuação.',
            'cnpj.unique' => 'Já existe uma empresa cadastrada com este CNPJ.',
            'ie.regex' => 'Informe a IE numérica com até 14 dígitos, ISENTO ou deixe o campo vazio.',
            'ie.not_in' => 'Informe ISENTO para contribuinte isento ou deixe vazio para não contribuinte; 0 e 1 não são inscrições estaduais.',
            'zipcode.required' => 'Informe o CEP (8 dígitos).',
            'zipcode.size' => 'O CEP deve conter 8 dígitos.',
            'street.required' => 'Informe o logradouro.',
            'number.required' => 'Informe o número do endereço.',
            'district.required' => 'Informe o bairro.',
            'city.required' => 'Informe a cidade.',
            'state.required' => 'Informe a UF (2 letras).',
            'state.size' => 'A UF deve ter exatamente 2 letras.',
            'ibge_code.required' => 'Informe o código IBGE (7 dígitos).',
            'ibge_code.regex' => 'O código IBGE deve conter exatamente 7 dígitos numéricos.',
        ];
    }
}
