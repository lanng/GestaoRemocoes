<?php

namespace App\Http\Requests\App\Fiscal;

use App\Enums\AnttCargoTypeEnum;
use App\Services\Ciot\CalculateAnttMinimumFreight;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalculateAnttFreightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'distance_km' => ['required', 'numeric', 'gt:0'],
            'axles' => ['required', 'integer', Rule::in(CalculateAnttMinimumFreight::VALID_AXLES)],
            'cargo_type' => ['required', 'string', Rule::enum(AnttCargoTypeEnum::class)],
            'composicao' => ['required', 'boolean'],
            'alto_desempenho' => ['required', 'boolean'],
            'retorno_vazio' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'distance_km.required' => 'Informe a distância em quilômetros.',
            'distance_km.gt' => 'A distância deve ser maior que zero.',
            'axles.in' => 'Selecione uma faixa de eixos válida na tabela ANTT (2, 3, 4, 5, 6, 7 ou 9).',
            'cargo_type.required' => 'Selecione o tipo de carga ANTT.',
        ];
    }
}
