<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Models\Warung;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class CurrentWarungUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor instanceof User && $actor->can('updateCurrent', Warung::class);
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'required', 'string', 'min:1', 'max:150'],
            'alamat' => ['sometimes', 'nullable', 'string'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'telepon' => ['sometimes', 'nullable', 'string', 'min:1', 'max:30'],
            'timezone' => ['sometimes', 'required', 'string', 'timezone'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->all() === []) {
                $validator->errors()->add('data', 'Minimal satu field harus dikirim.');
            }

            $hasLatKey = $this->has('latitude');
            $hasLngKey = $this->has('longitude');

            if ($hasLatKey !== $hasLngKey) {
                $missingField = $hasLatKey ? 'longitude' : 'latitude';
                $validator->errors()->add($missingField, 'Koordinat latitude dan longitude harus keduanya dikirim.');
                $validator->errors()->add('coordinates', 'Koordinat latitude dan longitude harus keduanya dikirim.');
            } elseif ($hasLatKey && $hasLngKey) {
                $lat = $this->input('latitude');
                $lng = $this->input('longitude');

                $latFilled = $lat !== null && $lat !== '';
                $lngFilled = $lng !== null && $lng !== '';

                if ($latFilled !== $lngFilled) {
                    $missingField = $latFilled ? 'longitude' : 'latitude';
                    $validator->errors()->add($missingField, 'Koordinat latitude dan longitude harus keduanya diisi atau keduanya dikosongkan.');
                    $validator->errors()->add('coordinates', 'Koordinat latitude dan longitude harus keduanya diisi atau keduanya dikosongkan.');
                }
            }
        }];
    }
}
