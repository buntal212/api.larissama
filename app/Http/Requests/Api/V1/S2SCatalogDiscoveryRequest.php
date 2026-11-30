<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class S2SCatalogDiscoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'featured_limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'latest_limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'featured_limit.integer' => 'Batas featured harus berupa bilangan bulat.',
            'featured_limit.min' => 'Batas featured minimal bernilai 1.',
            'featured_limit.max' => 'Batas featured maksimal bernilai 20.',
            'latest_limit.integer' => 'Batas latest harus berupa bilangan bulat.',
            'latest_limit.min' => 'Batas latest minimal bernilai 1.',
            'latest_limit.max' => 'Batas latest maksimal bernilai 20.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'status' => 'error',
                'message' => 'Parameter permintaan tidak valid.',
                'errors' => $validator->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY)
        );
    }
}
