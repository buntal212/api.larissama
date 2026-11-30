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

class S2SCatalogDiscoveryTest extends TestCase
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
            'nama' => 'Ayam Geprek Sambal Korek',
            'harga' => 20000.00,
            'gambar' => 'menu-images/1/ayam.jpg',
            'deskripsi' => 'Ayam goreng renyah dengan ulekan cabai pedas',
            'aktif' => true,
            'tersedia' => true,
            'created_at' => CarbonImmutable::now('UTC')->subHours(2),
            'updated_at' => CarbonImmutable::now('UTC')->subHour(),
        ], $attributes));
    }

    public function test_valid_token_is_accepted_with_200_ok(): void
    {
        $warung = $this->createEligibleWarung();
        $this->createMenu($warung);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'featured',
                    'latest',
                ],
            ]);
    }

    public function test_invalid_token_is_rejected_with_401(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/api/v1/s2s/catalog/discovery');

        $response->assertStatus(401);
    }

    public function test_missing_token_is_rejected_with_401(): void
    {
        $response = $this->getJson('/api/v1/s2s/catalog/discovery');

        $response->assertStatus(401);
    }

    public function test_limit_boundaries_are_enforced(): void
    {
        // featured_limit > 20 rejected
        $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery?featured_limit=21')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['featured_limit']);

        // featured_limit < 1 rejected
        $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery?featured_limit=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['featured_limit']);

        // latest_limit > 20 rejected
        $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery?latest_limit=21')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latest_limit']);

        // latest_limit < 1 rejected
        $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery?latest_limit=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latest_limit']);
    }

    public function test_returns_featured_and_latest_groups_with_canonical_metadata(): void
    {
        $warung = $this->createEligibleWarung();
        $menu1 = $this->createMenu($warung, [
            'nama' => 'Menu Satu',
            'created_at' => CarbonImmutable::now('UTC')->subHours(5),
        ]);
        $menu2 = $this->createMenu($warung, [
            'nama' => 'Menu Dua',
            'created_at' => CarbonImmutable::now('UTC')->subHours(1),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery?featured_limit=5&latest_limit=5');

        $response->assertStatus(200);

        $json = $response->json();
        $this->assertArrayHasKey('featured', $json['data']);
        $this->assertArrayHasKey('latest', $json['data']);
        $this->assertCount(2, $json['data']['featured']);
        $this->assertCount(2, $json['data']['latest']);

        // Verify published_at and updated_at
        $featuredItem = $json['data']['featured'][0];
        $this->assertArrayHasKey('published_at', $featuredItem);
        $this->assertArrayHasKey('updated_at', $featuredItem);
        $this->assertNotNull($featuredItem['published_at']);
        $this->assertSame('larissama', $featuredItem['source']['code']);

        // Verify latest ordering (most recent first)
        $latestItem0 = $json['data']['latest'][0];
        $latestItem1 = $json['data']['latest'][1];
        $this->assertSame('larissama-'.$menu2->id, $latestItem0['id']);
        $this->assertSame('larissama-'.$menu1->id, $latestItem1['id']);
    }

    public function test_excludes_ineligible_warungs_and_menus(): void
    {
        // Inactive warung
        $wInactive = $this->createEligibleWarung(['aktif' => false]);
        $this->createMenu($wInactive);

        // Unapproved warung
        $wUnapproved = $this->createEligibleWarung(['pendaftaran_disetujui' => false]);
        $this->createMenu($wUnapproved);

        // Revoked temuka consent
        $wRevoked = $this->createEligibleWarung(['pencabutan_temuka_pada' => CarbonImmutable::now('UTC')->subDay()]);
        $this->createMenu($wRevoked);

        // Expired subscription
        $wExpired = $this->createEligibleWarung([
            'tanggal_mulai' => CarbonImmutable::now('UTC')->subDays(20)->toDateString(),
            'tanggal_berakhir' => CarbonImmutable::now('UTC')->subDays(2)->toDateString(),
        ]);
        $this->createMenu($wExpired);

        // Eligible warung with inactive and unavailable menus
        $wEligible = $this->createEligibleWarung();
        $this->createMenu($wEligible, ['aktif' => false]);
        $this->createMenu($wEligible, ['tersedia' => false]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery');

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'featured' => [],
                    'latest' => [],
                ],
            ]);
    }

    public function test_no_n_plus_one_queries_executed(): void
    {
        $warung1 = $this->createEligibleWarung();
        $warung2 = $this->createEligibleWarung();
        $this->createMenu($warung1);
        $this->createMenu($warung1);
        $this->createMenu($warung2);
        $this->createMenu($warung2);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'Bearer '.$this->validToken)
            ->getJson('/api/v1/s2s/catalog/discovery?featured_limit=10&latest_limit=10')
            ->assertStatus(200);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 1 query warung, 1 query featured menus, 1 query latest menus, plus kategoriMenu relations
        // Should not exceed 6 queries total regardless of item count
        $this->assertLessThanOrEqual(6, count($queries), 'N+1 query detected during discovery');
    }
}
