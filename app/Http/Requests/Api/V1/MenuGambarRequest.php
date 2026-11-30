<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Foundation\Http\FormRequest;

#[FailOnUnknownFields]
class MenuGambarRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor instanceof User) {
            return false;
        }

        $menu = Menu::query()->find($this->route('id'));
        if (! $menu instanceof Menu) {
            return false;
        }

        return $actor->can('update', $menu);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'gambar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
