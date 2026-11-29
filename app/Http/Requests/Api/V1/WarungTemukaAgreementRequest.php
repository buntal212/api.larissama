<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class WarungTemukaAgreementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'setuju' => ['required', 'boolean', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'setuju.required' => 'Pernyataan persetujuan wajib diisi.',
            'setuju.boolean' => 'Format persetujuan harus berupa boolean.',
            'setuju.accepted' => 'Pernyataan persetujuan publikasi Temuka wajib dicentang.',
        ];
    }
}
