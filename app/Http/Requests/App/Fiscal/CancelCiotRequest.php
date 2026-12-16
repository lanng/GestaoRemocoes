<?php

namespace App\Http\Requests\App\Fiscal;

use Illuminate\Foundation\Http\FormRequest;

class CancelCiotRequest extends FormRequest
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
            'motivo' => ['required', 'string', 'min:1', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Informe o motivo do cancelamento do CIOT.',
            'motivo.max' => 'O motivo pode ter no máximo 500 caracteres.',
        ];
    }
}
