<?php

namespace App\Http\Requests\App\Catalog;

use App\Models\CiotVehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'plate' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input('plate', '')) ?? ''),
            'rntrc' => preg_replace('/\D/', '', (string) $this->input('rntrc', '')) ?: null,
            'renavam' => preg_replace('/\D/', '', (string) $this->input('renavam', '')) ?: null,
            'uf' => filled($this->input('uf')) ? strtoupper(trim((string) $this->input('uf'))) : null,
            'line' => filled($this->input('line')) ? (string) $this->input('line') : null,
            'tare_kg' => $this->input('tare_kg') === '' ? null : $this->input('tare_kg'),
            'capacity_kg' => $this->input('capacity_kg') === '' ? null : $this->input('capacity_kg'),
            'capacity_m3' => $this->input('capacity_m3') === '' ? null : $this->input('capacity_m3'),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var CiotVehicle|null $vehicle */
        $vehicle = $this->route('ciotVehicle');
        $type = (string) $this->input('type', CiotVehicle::TYPE_AUTOMOTOR);

        return [
            'plate' => ['required', 'string', 'size:7', Rule::unique('ciot_vehicles', 'plate')->ignore($vehicle?->id)],
            'type' => ['required', 'string', Rule::in([CiotVehicle::TYPE_AUTOMOTOR, CiotVehicle::TYPE_TRAILER])],
            'axles' => ['required', 'integer', 'min:1', 'max:4'],
            'rntrc' => ['nullable', 'string', 'regex:/^[0-9]{9}$/'],
            'renavam' => ['nullable', 'string', 'regex:/^[0-9]{9,11}$/'],
            'tare_kg' => ['required', 'integer', 'min:0', 'max:999999'],
            'capacity_kg' => [
                $type === CiotVehicle::TYPE_TRAILER ? 'required' : 'nullable',
                'integer',
                'min:0',
                'max:999999',
            ],
            'capacity_m3' => ['nullable', 'integer', 'min:0', 'max:999'],
            'type_rod' => [
                $type === CiotVehicle::TYPE_AUTOMOTOR ? 'required' : 'nullable',
                'string',
                Rule::in(['01', '02', '03', '04', '05', '06']),
            ],
            'body_type' => ['required', 'string', Rule::in(['00', '01', '02', '03', '04', '05'])],
            'uf' => ['nullable', 'string', 'size:2'],
            'line' => ['nullable', 'string', Rule::in(['vehicle_removal', 'tank_alcohol'])],
            'description' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plate.required' => 'Informe a placa do veículo.',
            'plate.size' => 'A placa deve ter exatamente 7 caracteres (sem hífen).',
            'plate.unique' => 'Já existe um veículo cadastrado com esta placa.',
            'type.required' => 'Selecione o tipo do veículo (Automotor ou Reboque).',
            'axles.required' => 'Informe a quantidade de eixos.',
            'axles.min' => 'O veículo deve ter ao menos 1 eixo.',
            'axles.max' => 'Informe no máximo 4 eixos por unidade (composição soma os eixos).',
            'rntrc.regex' => 'O RNTRC deve conter exatamente 9 dígitos numéricos.',
            'renavam.regex' => 'O RENAVAM deve conter de 9 a 11 dígitos numéricos.',
            'tare_kg.required' => 'Informe a tara do veículo em kg.',
            'capacity_kg.required' => 'A capacidade em kg é obrigatória para reboques.',
            'type_rod.required' => 'Selecione o tipo de rodado para veículos automotores.',
            'body_type.required' => 'Selecione o tipo de carroceria.',
            'uf.size' => 'A UF do licenciamento deve conter 2 letras.',
        ];
    }
}
