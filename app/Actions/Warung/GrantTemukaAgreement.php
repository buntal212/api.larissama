<?php

namespace App\Actions\Warung;

use App\Models\User;
use App\Models\Warung;
use App\Models\WarungTemukaAgreement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class GrantTemukaAgreement
{
    /**
     * Grant Temuka publication agreement atomically.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{status: string, message: string, warung: Warung}
     */
    public function execute(User $user, array $metadata = []): array
    {
        $activePolicyVersion = (string) config('temuka.policy_version');

        return DB::transaction(function () use ($user, $metadata, $activePolicyVersion): array {
            /** @var Warung $warung */
            $warung = Warung::query()
                ->where('id', $user->warung_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Cek kondisi idempotensi: persetujuan sudah aktif untuk versi kebijakan yang sama
            if ($warung->publikasi_temuka
                && $warung->temuka_policy_version === $activePolicyVersion
                && $warung->pencabutan_temuka_pada === null) {
                return [
                    'status' => 'sudah_disetujui',
                    'message' => 'Persetujuan publikasi Temuka sudah aktif untuk versi kebijakan ini.',
                    'warung' => $warung,
                ];
            }

            $nowUtc = CarbonImmutable::now('UTC');

            // Perbarui status warung
            $warung->publikasi_temuka = true;
            $warung->temuka_policy_version = $activePolicyVersion;
            $warung->persetujuan_temuka_pada = $nowUtc;
            $warung->pencabutan_temuka_pada = null;
            $warung->save();

            // Catat log audit persetujuan append-only
            WarungTemukaAgreement::query()->create([
                'warung_id' => $warung->id,
                'user_id' => $user->id,
                'tipe' => 'persetujuan',
                'versi_kebijakan' => $activePolicyVersion,
                'metadata' => $metadata ?: null,
                'created_at' => $nowUtc,
            ]);

            return [
                'status' => 'berhasil_disetujui',
                'message' => 'Persetujuan publikasi Temuka berhasil diberikan.',
                'warung' => $warung,
            ];
        });
    }
}
