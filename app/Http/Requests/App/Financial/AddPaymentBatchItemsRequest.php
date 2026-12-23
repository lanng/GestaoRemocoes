<?php

namespace App\Http\Requests\App\Financial;

use Illuminate\Foundation\Http\FormRequest;

class AddPaymentBatchItemsRequest extends FormRequest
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
            'register_ids' => ['required', 'array', 'min:1'],
            'register_ids.*' => ['integer', 'distinct', 'exists:registers,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'register_ids.required' => 'Selecione ao menos uma placa para adicionar ao lote.',
            'register_ids.array' => 'A seleção de placas informada é inválida.',
            'register_ids.min' => 'Selecione ao menos uma placa para adicionar ao lote.',
            'register_ids.*.integer' => 'Um ou mais registros informados são inválidos.',
            'register_ids.*.distinct' => 'Selecione placas sem duplicação.',
            'register_ids.*.exists' => 'Um ou mais registros selecionados não foram encontrados.',
        ];
    }
}
