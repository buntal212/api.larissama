<?php

namespace App\Actions\Catalog;

use App\Models\Menu;
use App\Models\Warung;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SearchS2SCatalog
{
    /**
     * Execute S2S catalog search for eligible menus and warungs.
     *
     * @return Collection<int, Menu>
     */
    public function execute(string $query, int $limit = 20, ?CarbonImmutable $nowUtc = null): Collection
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
        // Ini memperhitungkan timezone per-warung tanpa asumsi tanggal global server.
        $eligibleWarungs = $candidateWarungs
            ->filter(fn (Warung $warung): bool => $warung->allowsAccessAt($instant))
            ->keyBy('id');

        if ($eligibleWarungs->isEmpty()) {
            return new Collection;
        }

        // 3. Cari menu yang aktif dan tersedia pada warung yang memenuhi syarat.
        // Kolom dipilih secara eksplisit (tanpa harga_modal dan tanpa atribut).
        $searchTerm = trim($query);

        $menus = Menu::query()
            ->select([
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
            ])
            ->whereIn('menus.warung_id', $eligibleWarungs->keys())
            ->where('menus.aktif', true)
            ->where('menus.tersedia', true)
            ->where(function (Builder $builder) use ($searchTerm): void {
                $builder->where('menus.nama', 'like', '%'.$searchTerm.'%')
                    ->orWhere('menus.deskripsi', 'like', '%'.$searchTerm.'%')
                    ->orWhereHas('kategoriMenu', function (Builder $category) use ($searchTerm): void {
                        $category->where('nama', 'like', '%'.$searchTerm.'%');
                    });
            })
            ->with([
                'kategoriMenu' => function ($categoryQuery): void {
                    $categoryQuery->select(['id', 'nama']);
                },
            ])
            ->orderBy('menus.id', 'asc')
            ->limit($limit)
            ->get();

        // 4. Kaitkan relasi warung dari memory untuk mencegah N+1 query dan pastikan integritas relasi.
        $validMenus = new Collection;
        foreach ($menus as $menu) {
            $warung = $eligibleWarungs->get($menu->warung_id);
            if ($warung instanceof Warung) {
                $menu->setRelation('warung', $warung);
                $validMenus->push($menu);
            }
        }

        return $validMenus;
    }
}
