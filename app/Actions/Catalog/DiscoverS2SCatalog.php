<?php

namespace App\Actions\Catalog;

use App\Models\Menu;
use App\Models\Warung;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class DiscoverS2SCatalog
{
    /**
     * Execute S2S catalog discovery for eligible menus and warungs.
     *
     * @return array{
     *     featured: Collection<int, Menu>,
     *     latest: Collection<int, Menu>
     * }
     */
    public function execute(int $featuredLimit = 10, int $latestLimit = 10, ?CarbonImmutable $nowUtc = null): array
    {
        $policyVersion = (string) config('temuka.policy_version');
        $instant = $nowUtc ?? CarbonImmutable::now('UTC');

        // 1. Ambil warung kandidat yang aktif, disetujui, publikasi Temuka aktif dengan versi kebijakan yang cocok,
        // dan belum dicabut persetujuannya. Kolom dipilih secara eksplisit.
        $candidateWarungs = Warung::query()
            ->select([
                'id',
                'kode',
                'nama',
                'alamat',
                'latitude',
                'longitude',
                'telepon',
                'logo',
                'timezone',
                'tanggal_mulai',
                'tanggal_berakhir',
                'aktif',
                'pendaftaran_disetujui',
                'publikasi_temuka',
                'temuka_policy_version',
                'pencabutan_temuka_pada',
            ])
            ->where('aktif', true)
            ->where('pendaftaran_disetujui', true)
            ->where('publikasi_temuka', true)
            ->where('temuka_policy_version', $policyVersion)
            ->whereNull('pencabutan_temuka_pada')
            ->get();

        // 2. Terapkan verifikasi kelayakan langganan via Warung::allowsAccessAt() sebagai sumber kebenaran.
        $eligibleWarungs = $candidateWarungs
            ->filter(fn (Warung $warung): bool => $warung->allowsAccessAt($instant))
            ->keyBy('id');

        if ($eligibleWarungs->isEmpty()) {
            return [
                'featured' => new Collection,
                'latest' => new Collection,
            ];
        }

        $selectColumns = [
            'menus.id',
            'menus.warung_id',
            'menus.kategori_menu_id',
            'menus.kode',
            'menus.nama',
            'menus.harga',
            'menus.gambar',
            'menus.deskripsi',
            'menus.aktif',
            'menus.tersedia',
            'menus.created_at',
            'menus.updated_at',
        ];

        // 3. Featured: Penawaran pilihan sumber (mengutamakan menu berfoto secara adil, tanpa membebani pemilik warung)
        $featuredRaw = Menu::query()
            ->select($selectColumns)
            ->whereIn('menus.warung_id', $eligibleWarungs->keys())
            ->where('menus.aktif', true)
            ->where('menus.tersedia', true)
            ->with([
                'kategoriMenu' => function ($categoryQuery): void {
                    $categoryQuery->select(['id', 'nama']);
                },
            ])
            ->orderByRaw('(CASE WHEN menus.gambar IS NOT NULL AND TRIM(menus.gambar) != "" THEN 0 ELSE 1 END) ASC')
            ->orderBy('menus.id', 'asc')
            ->limit($featuredLimit)
            ->get();

        // 4. Latest: Penawaran terbaru berdasarkan waktu publikasi (menggunakan created_at sebagai estimasi historis)
        $latestRaw = Menu::query()
            ->select($selectColumns)
            ->whereIn('menus.warung_id', $eligibleWarungs->keys())
            ->where('menus.aktif', true)
            ->where('menus.tersedia', true)
            ->with([
                'kategoriMenu' => function ($categoryQuery): void {
                    $categoryQuery->select(['id', 'nama']);
                },
            ])
            ->orderBy('menus.created_at', 'desc')
            ->orderBy('menus.id', 'desc')
            ->limit($latestLimit)
            ->get();

        // 5. Kaitkan relasi warung dari memory untuk mencegah N+1 query
        $featured = new Collection;
        foreach ($featuredRaw as $menu) {
            $warung = $eligibleWarungs->get($menu->warung_id);
            if ($warung !== null) {
                $menu->setRelation('warung', $warung);
                $featured->push($menu);
            }
        }

        $latest = new Collection;
        foreach ($latestRaw as $menu) {
            $warung = $eligibleWarungs->get($menu->warung_id);
            if ($warung !== null) {
                $menu->setRelation('warung', $warung);
                $latest->push($menu);
            }
        }

        return [
            'featured' => $featured,
            'latest' => $latest,
        ];
    }
}
