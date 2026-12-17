<?php

namespace App\Http\Requests\App\Catalog;

use App\Enums\CiotLineEnum;
use App\Models\MdfeDriver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertDriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $line = (string) $this->input('line', '');

        $this->merge([
            'cpf' => preg_replace('/\D/', '', (string) $this->input('cpf', '')) ?? '',
            'is_default' => $line === CiotLineEnum::VehicleRemoval->value && $this->boolean('is_default'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var MdfeDriver|null $driver */
        $driver = $this->route('mdfeDriver');

        return [
            'name' => ['required', 'string', 'max:255'],
            'cpf' => ['required', 'string', 'regex:/^[0-9]{11}$/', Rule::unique('mdfe_drivers', 'cpf')->ignore($driver?->id)],
            'line' => ['required', 'string', Rule::in(array_map(static fn (CiotLineEnum $l): string => $l->value, CiotLineEnum::cases()))],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome completo do motorista.',
            'cpf.required' => 'Informe o CPF do motorista.',
            'cpf.regex' => 'O CPF deve conter exatamente 11 dígitos numéricos (com ou sem pontuação).',
            'cpf.unique' => 'Já existe um motorista cadastrado com este CPF.',
            'line.required' => 'Selecione o tipo de emissão do motorista.',
        ];
    }
}
