<?php

namespace App\Http\Requests\App\Fiscal;

use App\Enums\CiotLineEnum;
use App\Enums\CiotOperationTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCiotRequest extends FormRequest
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
            'line' => ['required', 'string', Rule::enum(CiotLineEnum::class)],
            'operation_type' => ['required', 'string', Rule::enum(CiotOperationTypeEnum::class)],
            'payer_id' => ['required', 'integer', 'exists:companies,id'],
            'delivery_payer_id' => ['required', 'integer', 'exists:companies,id'],
            'additional_payers' => ['nullable', 'array'],
            'additional_payers.*' => ['string', 'max:20'],
            'origin' => ['required', 'array'],
            'origin.cep' => ['required', 'string', 'min:8', 'max:10'],
            'origin.cidade' => ['required', 'string', 'max:100'],
            'origin.uf' => ['required', 'string', 'size:2'],
            'origin.ibge' => ['required', 'string', 'size:7'],
            'destination' => ['required', 'array'],
            'destination.cep' => ['nullable', 'string', 'max:10'],
            'destination.cidade' => ['required', 'string', 'max:100'],
            'destination.uf' => ['required', 'string', 'size:2'],
            'destination.ibge' => ['required', 'string', 'size:7'],
            'distance_km' => ['required', 'string'],
            'freight_value' => ['required', 'string'],
            'cargo_weight_kg' => ['nullable', 'string'],
            'vehicle_ids' => ['required', 'array', 'min:1'],
            'vehicle_ids.*' => ['integer', 'exists:ciot_vehicles,id'],
            'travel_start_at' => ['required', 'date'],
            'travel_end_at' => ['required', 'date', 'after_or_equal:travel_start_at'],
            'indicators' => ['nullable', 'array'],
            'indicators.ind_alto_desempenho' => ['nullable', 'boolean'],
            'indicators.ind_retorno_vazio' => ['nullable', 'boolean'],
            'indicators.composicao_veicular' => ['nullable', 'boolean'],
            'emit_now' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'origin.ibge.size' => 'O código IBGE de origem deve ter exatamente 7 dígitos.',
            'destination.ibge.size' => 'O código IBGE de destino deve ter exatamente 7 dígitos.',
            'vehicle_ids.required' => 'Selecione ao menos um veículo automotor da frota.',
            'travel_end_at.after_or_equal' => 'A data final da viagem deve ser igual ou posterior ao início.',
        ];
    }
}
