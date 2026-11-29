<?php

namespace App\Actions\Warung;

use App\Models\User;
use App\Models\Warung;
use App\Models\WarungTemukaAgreement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RevokeTemukaAgreement
{
    /**
     * Revoke Temuka publication agreement atomically.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{status: string, message: string, warung: Warung}
     */
    public function execute(User $user, array $metadata = []): array
    {
        return DB::transaction(function () use ($user, $metadata): array {
            /** @var Warung $warung */
            $warung = Warung::query()
                ->where('id', $user->warung_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Kondisi 1: Belum pernah menyetujui (publikasi_temuka=false, pencabutan_temuka_pada=null)
            if (! $warung->publikasi_temuka && $warung->pencabutan_temuka_pada === null) {
                return [
                    'status' => 'belum_disetujui',
                    'message' => 'Warung belum pernah menyetujui publikasi Temuka.',
                    'warung' => $warung,
                ];
            }

            // Kondisi 2: Sudah dicabut (publikasi_temuka=false, pencabutan_temuka_pada!=null)
            if (! $warung->publikasi_temuka && $warung->pencabutan_temuka_pada !== null) {
                return [
                    'status' => 'sudah_dicabut',
                    'message' => 'Persetujuan publikasi Temuka sudah dicabut sebelumnya.',
                    'warung' => $warung,
                ];
            }

            // Kondisi 3: Persetujuan masih aktif (termasuk persetujuan versi lama)
            $nowUtc = CarbonImmutable::now('UTC');
            $policyVersion = $warung->temuka_policy_version ?? (string) config('temuka.policy_version');

            $warung->publikasi_temuka = false;
            $warung->pencabutan_temuka_pada = $nowUtc;
            $warung->save();

            // Catat satu audit pencabutan
            WarungTemukaAgreement::query()->create([
                'warung_id' => $warung->id,
                'user_id' => $user->id,
                'tipe' => 'pencabutan',
                'versi_kebijakan' => $policyVersion,
                'metadata' => $metadata ?: null,
                'created_at' => $nowUtc,
            ]);

            return [
                'status' => 'berhasil_dicabut',
                'message' => 'Persetujuan publikasi Temuka berhasil dicabut.',
                'warung' => $warung,
            ];
        });
    }
}
