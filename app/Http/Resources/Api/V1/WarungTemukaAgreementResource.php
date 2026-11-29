<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Warung;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Warung
 */
class WarungTemukaAgreementResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $activeVersion = (string) config('temuka.policy_version');

        return [
            'policy_version' => $activeVersion,
            'publikasi_temuka' => (bool) $this->publikasi_temuka,
            'temuka_policy_version' => $this->temuka_policy_version,
            'persetujuan_temuka_pada' => $this->persetujuan_temuka_pada?->copy()->utc()->toISOString(),
            'pencabutan_temuka_pada' => $this->pencabutan_temuka_pada?->copy()->utc()->toISOString(),
            'status' => $this->resolveStatus($activeVersion),
            'can_manage' => $request->user()?->role === 'owner',
        ];
    }

    private function resolveStatus(string $activeVersion): string
    {
        if ($this->publikasi_temuka
            && $this->temuka_policy_version === $activeVersion
            && $this->pencabutan_temuka_pada === null) {
            return 'aktif';
        }

        if ($this->publikasi_temuka && $this->temuka_policy_version !== $activeVersion) {
            return 'kebijakan_usang';
        }

        if (! $this->publikasi_temuka && $this->pencabutan_temuka_pada !== null) {
            return 'sudah_dicabut';
        }

        return 'belum_disetujui';
    }
}
