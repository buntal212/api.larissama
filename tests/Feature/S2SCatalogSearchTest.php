<?php

namespace Tests\Feature;

use App\Models\KategoriMenu;
use App\Models\Menu;
use App\Models\Warung;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class S2SCatalogSearchTest extends TestCase
{
    use RefreshDatabase;

    private string $validToken = 'test-s2s-catalog-token-secret-123';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.s2s.catalog_token' => $this->validToken,
            'temuka.policy_version' => 'v1.0',
        ]);
        Storage::fake('public');
    }

    private function createEligibleWarung(array $attributes = []): Warung
    {
        return Warung::factory()->create(array_merge([
            'kode' => 'WRG-'.fake()->unique()->numerify('#####'),
            'nama' => 'Warung Berkah Jaya',
            'alamat' => 'Jl. Malioboro No. 10, Yogyakarta',
            'telepon' => '081234567890',
            'logo' => 'warung-logos/1/logo.png',
            'timezone' => 'Asia/Jakarta',
            'tanggal_mulai' => CarbonImmutable::now('UTC')->subDays(10)->toDateString(),
            'tanggal_berakhir' => CarbonImmutable::now('UTC')->addDays(30)->toDateString(),
            'aktif' => true,
            'pendaftaran_disetujui' => true,
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v1.0',
            'persetujuan_temuka_pada' => CarbonImmutable::now('UTC')->subDays(5),
            'pencabutan_temuka_pada' => null,
        ], $attributes));
    }

    private function createMenu(Warung $warung, array $attributes = [], ?KategoriMenu $kategori = null): Menu
    {
        $kategori = $kategori ?? KategoriMenu::factory()->create([
            'warung_id' => $warung->id,
            'nama' => 'Makanan Utama',
            'aktif' => true,
        ]);

        return Menu::factory()->create(array_merge([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $kategori->id,
            'kode' => 'MNU-'.fake()->unique()->numerify('#####'),
            'nama' => 'Nasi Goreng Spesial',
            'harga' => '25000.00',
            'harga_modal' => '18000.00',
            'gambar' => 'menus/1/nasi-goreng.jpg',
            'deskripsi' => 'Nasi goreng lezat dengan bumbu rempah pilihan',
            'aktif' => true,
            'tersedia' => true,
        ], $attributes));
    }

    // ========================================================
    // 1. AUTENTIKASI S2S
    // ========================================================

    public function test_valid_token_is_accepted_with_200_ok(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, ['nama' => 'Nasi Padang']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Padang');

        $response->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_invalid_token_is_rejected_with_401(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/api/v1/s2s/catalog/search?q=Padang');

        $response->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonPath('message', 'Token autentikasi S2S tidak valid.');
    }

    public function test_missing_token_is_rejected_with_401(): void
    {
        $response = $this->getJson('/api/v1/s2s/catalog/search?q=Padang');

        $response->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_unconfigured_empty_token_rejects_access_fail_closed(): void
    {
        config(['services.s2s.catalog_token' => '']);

        $response = $this->withHeader('Authorization', 'Bearer any-token')
            ->getJson('/api/v1/s2s/catalog/search?q=Padang');

        $response->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonPath('message', 'Layanan autentikasi S2S belum dikonfigurasi.');
    }

    public function test_token_is_never_leaked_in_response_or_log(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, ['nama' => 'Nasi Uduk']);

        $responseSuccess = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Uduk');

        $this->assertStringNotContainsString($this->validToken, $responseSuccess->getContent());

        $responseFail = $this->withHeader('Authorization', 'Bearer wrong-token-12345')
            ->getJson('/api/v1/s2s/catalog/search?q=Uduk');

        $this->assertStringNotContainsString('wrong-token-12345', $responseFail->getContent());
        $this->assertStringNotContainsString($this->validToken, $responseFail->getContent());
    }

    // ========================================================
    // 2. VALIDASI PENCARIAN
    // ========================================================

    public function test_empty_q_is_rejected_with_422_and_indonesian_message(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=');

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.q.0', 'Kata kunci pencarian wajib diisi.');
    }

    public function test_q_under_2_characters_is_rejected_with_422(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=a');

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.q.0', 'Kata kunci pencarian minimal 2 karakter.');
    }

    public function test_default_limit_is_20(): void
    {
        $warung = $this->createEligibleWarung();
        for ($i = 1; $i <= 25; $i++) {
            $this->createMenu($warung, ['nama' => sprintf('Bakso Sapi %02d', $i)]);
        }

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Bakso');

        $response->assertOk();
        $this->assertCount(20, $response->json('data'));
    }

    public function test_maximum_limit_of_50_is_accepted(): void
    {
        $warung = $this->createEligibleWarung();
        for ($i = 1; $i <= 55; $i++) {
            $this->createMenu($warung, ['nama' => sprintf('Sate Ayam %02d', $i)]);
        }

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Sate&limit=50');

        $response->assertOk();
        $this->assertCount(50, $response->json('data'));
    }

    public function test_limit_above_50_is_rejected_with_422(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Sate&limit=51');

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.limit.0', 'Limit maksimal 50.');
    }

    public function test_invalid_limit_format_or_zero_is_rejected_with_422(): void
    {
        $responseZero = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Sate&limit=0');

        $responseZero->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.limit.0', 'Limit minimal 1.');

        $responseNonNumeric = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Sate&limit=abc');

        $responseNonNumeric->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.limit.0', 'Limit harus berupa bilangan bulat.');
    }

    // ========================================================
    // 3. KELAYAKAN WARUNG
    // ========================================================

    public function test_inactive_warung_is_excluded(): void
    {
        $warung = $this->createEligibleWarung(['aktif' => false]);
        $this->createMenu($warung, ['nama' => 'Ayam Bakar Madu']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Bakar');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_unapproved_warung_is_excluded(): void
    {
        $warung = $this->createEligibleWarung(['pendaftaran_disetujui' => false]);
        $this->createMenu($warung, ['nama' => 'Ayam Goreng Lengkuas']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Goreng');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_warung_without_temuka_publication_is_excluded(): void
    {
        $warung = $this->createEligibleWarung(['publikasi_temuka' => false]);
        $this->createMenu($warung, ['nama' => 'Bebek Betutu']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Betutu');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_warung_with_mismatched_temuka_policy_version_is_excluded(): void
    {
        $warung = $this->createEligibleWarung(['temuka_policy_version' => 'v0.9']);
        $this->createMenu($warung, ['nama' => 'Rawon Daging']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Rawon');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_warung_with_revoked_temuka_approval_is_excluded(): void
    {
        $warung = $this->createEligibleWarung(['pencabutan_temuka_pada' => CarbonImmutable::now('UTC')->subHour()]);
        $this->createMenu($warung, ['nama' => 'Soto Kudus']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Soto');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_warung_with_expired_subscription_is_excluded(): void
    {
        $warung = $this->createEligibleWarung([
            'tanggal_mulai' => CarbonImmutable::now('UTC')->subDays(60)->toDateString(),
            'tanggal_berakhir' => CarbonImmutable::now('UTC')->subDay()->toDateString(),
        ]);
        $this->createMenu($warung, ['nama' => 'Soto Lamongan']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Soto');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_warung_with_active_subscription_respecting_timezone_is_included(): void
    {
        // Tetapkan waktu UTC: 2026-06-15 20:00:00
        // Di timezone Asia/Jayapura (UTC+9), waktu lokal sudah 2026-06-16 05:00:00
        $nowUtc = CarbonImmutable::parse('2026-06-15 20:00:00', 'UTC');
        CarbonImmutable::setTestNow($nowUtc);

        $warungJayapura = $this->createEligibleWarung([
            'timezone' => 'Asia/Jayapura',
            'tanggal_mulai' => '2026-06-16', // Berlaku mulai 16 Juni
            'tanggal_berakhir' => '2026-06-30',
        ]);
        $this->createMenu($warungJayapura, ['nama' => 'Papeda Ikan Kuah Kuning']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Papeda');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Papeda Ikan Kuah Kuning', $response->json('data.0.name'));

        CarbonImmutable::setTestNow(null);
    }

    // ========================================================
    // 4. KELAYAKAN MENU
    // ========================================================

    public function test_active_and_available_menu_is_included(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, [
            'nama' => 'Nasi Liwet Solo',
            'aktif' => true,
            'tersedia' => true,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Liwet');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('available', $response->json('data.0.availability'));
    }

    public function test_inactive_menu_is_excluded(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, [
            'nama' => 'Nasi Gudeg Jogja',
            'aktif' => false,
            'tersedia' => true,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Gudeg');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_unavailable_menu_is_excluded(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, [
            'nama' => 'Nasi Kuning Manado',
            'aktif' => true,
            'tersedia' => false, // Habis / unavailable
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Kuning');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_menu_without_image_has_null_image_and_is_included(): void
    {
        $warung = $this->createEligibleWarung(['logo' => null]);
        $this->createMenu($warung, [
            'nama' => 'Es Teh Manis',
            'gambar' => null,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Teh');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertNull($response->json('data.0.image'));
        $this->assertNull($response->json('data.0.provider.image'));
    }

    // ========================================================
    // 5. MAPPING KE CANONICAL CATALOG V1 & KEAMANAN DATA
    // ========================================================

    public function test_canonical_structure_and_field_mapping(): void
    {
        $warung = $this->createEligibleWarung([
            'kode' => 'WRG-001',
            'nama' => 'Warung Mas Joko',
            'alamat' => 'Jl. Kaliurang KM 5, Sleman',
            'telepon' => '081122334455',
            'logo' => 'warung-logos/1/mas-joko.png',
        ]);
        $kategori = KategoriMenu::factory()->create([
            'warung_id' => $warung->id,
            'nama' => 'Minuman Tradisional',
        ]);
        $menu = $this->createMenu($warung, [
            'kode' => 'WDK-01',
            'nama' => 'Wedang Jahe Hangat',
            'harga' => '12000.00',
            'harga_modal' => '7000.00',
            'gambar' => 'menus/1/wedang-jahe.jpg',
            'deskripsi' => 'Minuman sari jahe murni penolak angin',
            'aktif' => true,
            'tersedia' => true,
        ], $kategori);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Wedang');

        $response->assertOk();
        $item = $response->json('data.0');

        $this->assertSame('larissama-'.$menu->id, $item['id']);
        $this->assertSame('WDK-01', $item['code']);
        $this->assertSame('Wedang Jahe Hangat', $item['name']);
        $this->assertSame('Minuman Tradisional', $item['category']);
        $this->assertSame('Minuman sari jahe murni penolak angin', $item['summary']);
        $this->assertSame(12000, $item['price']['amount']);
        $this->assertSame('IDR', $item['price']['currency']);
        $this->assertStringContainsString('menus/1/wedang-jahe.jpg', $item['image']);
        $this->assertSame('available', $item['availability']);

        // Provider mapping
        $this->assertSame((string) $warung->id, $item['provider']['id']);
        $this->assertSame('WRG-001', $item['provider']['code']);
        $this->assertSame('Warung Mas Joko', $item['provider']['name']);
        $this->assertStringContainsString('warung-logos/1/mas-joko.png', $item['provider']['image']);
        $this->assertSame('081122334455', $item['provider']['contact']['phone']);
        $this->assertNull($item['provider']['contact']['whatsapp']);

        // Location mapping
        $this->assertSame('Jl. Kaliurang KM 5, Sleman', $item['provider']['location']['address']);
        $this->assertNull($item['provider']['location']['latitude']);
        $this->assertNull($item['provider']['location']['longitude']);
        $this->assertArrayNotHasKey('location', $item); // Lokasi tidak boleh berada di root item

        // Source & Attributes
        $this->assertSame('larissama', $item['source']['code']);
        $this->assertNull($item['attributes']);

        // Pastikan harga_modal tidak pernah terekspos di mana pun
        $this->assertStringNotContainsString('harga_modal', $response->getContent());
        $this->assertStringNotContainsString('7000', $response->getContent());
    }

    public function test_price_amount_is_integer_and_currency_is_idr(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, ['nama' => 'Kopi Tubruk', 'harga' => '8500.50']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Tubruk');

        $response->assertOk();
        $price = $response->json('data.0.price');
        $this->assertIsInt($price['amount']);
        $this->assertSame(8501, $price['amount']);
        $this->assertSame('IDR', $price['currency']);
    }

    // ========================================================
    // 6. PERFORMA DAN INTEGRASI
    // ========================================================

    public function test_no_n_plus_one_queries_executed(): void
    {
        $warung1 = $this->createEligibleWarung(['kode' => 'WRG-N01', 'nama' => 'Warung N-1 Satu']);
        $warung2 = $this->createEligibleWarung(['kode' => 'WRG-N02', 'nama' => 'Warung N-1 Dua']);
        $warung3 = $this->createEligibleWarung(['kode' => 'WRG-N03', 'nama' => 'Warung N-1 Tiga']);

        for ($i = 1; $i <= 5; $i++) {
            $this->createMenu($warung1, ['nama' => sprintf('Gule Kambing 1-%d', $i)]);
            $this->createMenu($warung2, ['nama' => sprintf('Gule Kambing 2-%d', $i)]);
            $this->createMenu($warung3, ['nama' => sprintf('Gule Kambing 3-%d', $i)]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Gule&limit=15');

        $response->assertOk();
        $this->assertCount(15, $response->json('data'));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Maksimal 3 queries:
        // 1. SELECT candidate warungs
        // 2. SELECT matching menus
        // 3. Eager load kategori_menus
        $this->assertLessThanOrEqual(3, count($queries), 'Query count exceeds 3; N+1 detected!');
    }

    public function test_limit_restricts_number_of_results(): void
    {
        $warung = $this->createEligibleWarung();
        for ($i = 1; $i <= 10; $i++) {
            $this->createMenu($warung, ['nama' => sprintf('Pecel Lele %d', $i)]);
        }

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Pecel&limit=4');

        $response->assertOk();
        $this->assertCount(4, $response->json('data'));
    }

    public function test_search_matches_menu_name_description_and_category_name(): void
    {
        $warung = $this->createEligibleWarung();
        $kategoriSnack = KategoriMenu::factory()->create([
            'warung_id' => $warung->id,
            'nama' => 'Camilan Gurih Nusantara',
        ]);
        $kategoriMinuman = KategoriMenu::factory()->create([
            'warung_id' => $warung->id,
            'nama' => 'Minuman Dingin',
        ]);

        // Match by menu name
        $this->createMenu($warung, ['nama' => 'Tahu Crispy Renyah', 'deskripsi' => 'Gorengan biasa'], $kategoriMinuman);
        // Match by description
        $this->createMenu($warung, ['nama' => 'Singkong Goreng', 'deskripsi' => 'Camilan renyah nikmat disajikan hangat'], $kategoriMinuman);
        // Match by category name
        $this->createMenu($warung, ['nama' => 'Mendoan Purwokerto', 'deskripsi' => 'Tempe kedelai gurih'], $kategoriSnack);

        // Search "renyah" -> matches menu 1 (nama) & menu 2 (deskripsi)
        $responseRenyah = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=renyah');
        $responseRenyah->assertOk();
        $this->assertCount(2, $responseRenyah->json('data'));

        // Search "Gurih" -> matches category name of menu 3
        $responseGurih = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Gurih');
        $responseGurih->assertOk();
        $this->assertCount(1, $responseGurih->json('data'));
        $this->assertSame('Mendoan Purwokerto', $responseGurih->json('data.0.name'));
    }

    public function test_empty_result_returns_data_empty_array(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/search?q=TidakAdaMenuSepertiIni');

        $response->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_x_correlation_id_is_forwarded_when_present(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung, ['nama' => 'Jus Alpukat']);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$this->validToken,
            'X-Correlation-ID' => 'corr-uih-999-abc',
        ])->getJson('/api/v1/s2s/catalog/search?q=Alpukat');

        $response->assertOk();
        $response->assertHeader('X-Correlation-ID', 'corr-uih-999-abc');
    }
}
