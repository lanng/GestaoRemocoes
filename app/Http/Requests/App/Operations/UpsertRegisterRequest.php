<?php

namespace App\Http\Requests\App\Operations;

use App\Enums\RegisterStatusEnum;
use App\Filament\Resources\RegisterResource;
use App\Models\Register;
use App\Support\PtbrNumeric;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $plate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input('vehicle_plate', '')) ?? '');
        $driverPlate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input('driver_plate', '')) ?? '');

        $this->merge([
            'vehicle_plate' => $plate,
            'driver_plate' => $driverPlate !== '' ? $driverPlate : null,
            'value' => PtbrNumeric::normalize($this->input('value')),
            'fipe_value' => filled($this->input('fipe_value')) ? PtbrNumeric::normalize($this->input('fipe_value')) : null,
            'collected_date' => filled($this->input('collected_date')) ? $this->input('collected_date') : null,
            'condition' => filled($this->input('condition')) ? $this->input('condition') : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Register|null $register */
        $register = $this->route('register');
        $isCopart = (string) $this->input('company', 'copart') === 'copart';
        $hasExistingPdf = $register !== null && filled($register->pdf_path);

        return [
            'company' => ['required', 'string', Rule::in(['copart', 'millan'])],
            'vehicle_model' => ['required', 'string', 'max:30'],
            'vehicle_plate' => [
                'required',
                'string',
                'max:7',
                Rule::unique('registers', 'vehicle_plate')->ignore($register?->id),
            ],
            'origin_city' => ['required', 'string', 'max:50'],
            'destination_city' => ['required', 'string', 'max:50'],
            'vehicle_id' => ['required', 'numeric'],
            'deadline_withdraw' => ['required', 'date'],
            'deadline_delivery' => ['required', 'date'],
            'collected_date' => ['nullable', 'date'],
            'driver' => ['nullable', 'string', 'max:30'],
            'driver_plate' => ['nullable', 'string', 'max:7'],
            'status' => ['required', 'string', Rule::enum(RegisterStatusEnum::class)],
            'tow_yard' => ['nullable', 'string', 'max:50'],
            'condition' => ['nullable', 'string', Rule::in(array_keys(RegisterResource::VEHICLE_CONDITION_OPTIONS))],
            'payment_code' => ['nullable', 'string', 'max:255'],
            'insurance' => ['nullable', 'string', 'max:255'],
            'fipe_value' => ['nullable', 'numeric', 'min:0'],
            'value' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'pdf_file' => [
                $isCopart && ! $hasExistingPdf ? 'nullable' : 'nullable',
                'file',
                'mimes:pdf',
                'max:20480',
            ],
            'consignor_letter_file' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
            'remove_pdf' => ['boolean'],
            'remove_consignor_letter' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company.required' => 'Selecione a empresa.',
            'vehicle_model.required' => 'Informe o modelo do veículo.',
            'vehicle_plate.required' => 'Informe a placa do veículo.',
            'vehicle_plate.unique' => 'Placa já cadastrada.',
            'origin_city.required' => 'Informe a cidade de origem.',
            'destination_city.required' => 'Informe a cidade de destino.',
            'vehicle_id.required' => 'Informe o código do veículo.',
            'vehicle_id.numeric' => 'O código do veículo deve ser numérico.',
            'deadline_withdraw.required' => 'Informe a data limite para recolha.',
            'deadline_delivery.required' => 'Informe a data limite de entrega.',
            'status.required' => 'Selecione a situação.',
            'value.required' => 'Informe o valor do frete.',
            'pdf_file.mimes' => 'A Carta de Remoção deve ser um arquivo PDF.',
            'consignor_letter_file.mimes' => 'A Carta do Comitente deve ser um arquivo PDF.',
        ];
    }
}
