<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Warung;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class S2SCatalogItemResource extends JsonResource
{
    /**
     * Transform the resource into an array adhering to UIH Canonical Catalog v1.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Warung $warung */
        $warung = $this->warung;

        return [
            'id' => 'larissama-'.$this->id,
            'code' => $this->kode,
            'name' => $this->nama,
            'category' => $this->kategoriMenu?->nama,
            'summary' => $this->deskripsi,
            'price' => [
                'amount' => (int) round((float) $this->harga),
                'currency' => 'IDR',
            ],
            'image' => $this->resolvePublicUrl($this->gambar),
            'availability' => $this->tersedia ? 'available' : 'unavailable',
            'provider' => [
                'id' => (string) $warung->id,
                'code' => $warung->kode,
                'name' => $warung->nama,
                'image' => $this->resolvePublicUrl($warung->logo),
                'contact' => [
                    'phone' => ($warung->telepon !== null && trim($warung->telepon) !== '') ? trim($warung->telepon) : null,
                    'whatsapp' => null,
                ],
                'location' => [
                    'address' => ($warung->alamat !== null && trim($warung->alamat) !== '') ? trim($warung->alamat) : null,
                    'latitude' => $warung->latitude !== null ? (float) $warung->latitude : null,
                    'longitude' => $warung->longitude !== null ? (float) $warung->longitude : null,
                ],
            ],
            'source' => [
                'code' => 'larissama',
            ],
            'attributes' => null,
            'published_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function resolvePublicUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $trimmed = trim($path);
        if (in_array(strtolower((string) parse_url($trimmed, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return $trimmed;
        }

        return Storage::disk('public')->url($trimmed);
    }
}
