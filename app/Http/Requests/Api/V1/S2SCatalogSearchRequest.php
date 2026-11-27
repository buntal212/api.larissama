<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class S2SCatalogSearchRequest extends FormRequest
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
            'q' => ['required', 'string', 'min:2'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'q.required' => 'Kata kunci pencarian wajib diisi.',
            'q.string' => 'Kata kunci pencarian harus berupa teks.',
            'q.min' => 'Kata kunci pencarian minimal 2 karakter.',
            'limit.integer' => 'Limit harus berupa bilangan bulat.',
            'limit.min' => 'Limit minimal 1.',
            'limit.max' => 'Limit maksimal 50.',
        ];
    }
}
