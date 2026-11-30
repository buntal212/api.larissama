<?php

namespace Tests\Feature;

use App\Models\KategoriMenu;
use App\Models\Menu;
use App\Models\User;
use App\Models\Warung;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WarungLocationAndMenuGambarTest extends TestCase
{
    use RefreshDatabase;

    private string $s2sToken = 'test-s2s-catalog-token-secret-123';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.s2s.catalog_token' => $this->s2sToken,
            'temuka.policy_version' => 'v1.0',
        ]);
        Storage::fake('public');
    }

    private function fakePngFile(string $filename = 'test.png', int $extraBytes = 0): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=', true);
        if ($extraBytes > 0) {
            $png .= str_repeat('x', $extraBytes);
        }

        return UploadedFile::fake()->createWithContent($filename, $png);
    }

    public function test_owner_can_save_valid_coordinates_as_numeric_float(): void
    {
        $warung = Warung::factory()->create([
            'latitude' => null,
            'longitude' => null,
        ]);
        $owner = User::factory()->create(['warung_id' => $warung->id, 'role' => 'owner']);
        $token = $owner->createToken('location-test')->plainTextToken;

        $payload = [
            'latitude' => -7.797068,
            'longitude' => 110.370529,
        ];

        $response = $this->withToken($token)
            ->patchJson('/api/v1/warung', $payload)
            ->assertOk();

        $this->assertOperationResponseMatchesOpenApi($response, '/warung', 'patch');

        $data = $response->json('data');
        $this->assertSame(-7.797068, $data['latitude']);
        $this->assertSame(110.370529, $data['longitude']);
        $this->assertIsFloat($data['latitude']);
        $this->assertIsFloat($data['longitude']);

        // Check GET endpoint also returns floats
        $getResponse = $this->withToken($token)
            ->getJson('/api/v1/warung')
            ->assertOk();

        $this->assertOperationResponseMatchesOpenApi($getResponse, '/warung', 'get');
        $getData = $getResponse->json('data');
        $this->assertSame(-7.797068, $getData['latitude']);
        $this->assertSame(110.370529, $getData['longitude']);
        $this->assertIsFloat($getData['latitude']);
        $this->assertIsFloat($getData['longitude']);

        $warung->refresh();
        $this->assertEquals(-7.797068, $warung->latitude);
        $this->assertEquals(110.370529, $warung->longitude);
    }

    public function test_coordinates_outside_bounds_rejected_with_422(): void
    {
        $warung = Warung::factory()->create();
        $owner = User::factory()->create(['warung_id' => $warung->id, 'role' => 'owner']);
        $token = $owner->createToken('location-test')->plainTextToken;

        // Latitude > 90
        $this->withToken($token)
            ->patchJson('/api/v1/warung', ['latitude' => 90.0001, 'longitude' => 110.0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        // Latitude < -90
        $this->withToken($token)
            ->patchJson('/api/v1/warung', ['latitude' => -90.0001, 'longitude' => 110.0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        // Longitude > 180
        $this->withToken($token)
            ->patchJson('/api/v1/warung', ['latitude' => 0.0, 'longitude' => 180.0001])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        // Longitude < -180
        $this->withToken($token)
            ->patchJson('/api/v1/warung', ['latitude' => 0.0, 'longitude' => -180.0001])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);
    }

    public function test_single_coordinate_rejected_with_422(): void
    {
        $warung = Warung::factory()->create();
        $owner = User::factory()->create(['warung_id' => $warung->id, 'role' => 'owner']);
        $token = $owner->createToken('location-test')->plainTextToken;

        // Only latitude
        $res1 = $this->withToken($token)
            ->patchJson('/api/v1/warung', ['latitude' => -7.797068])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        $this->assertStringContainsString('keduanya', $res1->json('errors.longitude.0'));

        // Only longitude
        $res2 = $this->withToken($token)
            ->patchJson('/api/v1/warung', ['longitude' => 110.370529])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $this->assertStringContainsString('keduanya', $res2->json('errors.latitude.0'));

        // One is null and other is numeric
        $res3 = $this->withToken($token)
            ->patchJson('/api/v1/warung', ['latitude' => -7.797068, 'longitude' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['longitude']);

        $this->assertStringContainsString('keduanya', $res3->json('errors.longitude.0'));
    }

    public function test_setting_both_coordinates_null_removes_coordinates(): void
    {
        $warung = Warung::factory()->create([
            'latitude' => -7.797068,
            'longitude' => 110.370529,
        ]);
        $owner = User::factory()->create(['warung_id' => $warung->id, 'role' => 'owner']);
        $token = $owner->createToken('location-test')->plainTextToken;

        $response = $this->withToken($token)
            ->patchJson('/api/v1/warung', [
                'latitude' => null,
                'longitude' => null,
            ])
            ->assertOk();

        $this->assertOperationResponseMatchesOpenApi($response, '/warung', 'patch');
        $this->assertNull($response->json('data.latitude'));
        $this->assertNull($response->json('data.longitude'));

        $warung->refresh();
        $this->assertNull($warung->latitude);
        $this->assertNull($warung->longitude);
    }

    public function test_owner_cannot_update_other_warung_coordinates(): void
    {
        $warungA = Warung::factory()->create(['latitude' => -7.0, 'longitude' => 110.0]);
        $warungB = Warung::factory()->create(['latitude' => -6.0, 'longitude' => 106.0]);
        $ownerA = User::factory()->create(['warung_id' => $warungA->id, 'role' => 'owner']);
        $tokenA = $ownerA->createToken('location-test')->plainTextToken;

        // Owner A updating current warung affects only Warung A
        $this->withToken($tokenA)
            ->patchJson('/api/v1/warung?warung_id='.$warungB->id, [
                'latitude' => -8.0,
                'longitude' => 112.0,
            ])
            ->assertOk();

        $this->assertEquals(-8.0, $warungA->fresh()->latitude);
        $this->assertEquals(-6.0, $warungB->fresh()->latitude);
    }

    public function test_menu_gambar_upload_success_and_stored_on_public_disk(): void
    {
        $warung = Warung::factory()->create();
        $category = KategoriMenu::factory()->create(['warung_id' => $warung->id]);
        $menu = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $category->id,
            'gambar' => null,
        ]);
        $manager = User::factory()->create(['warung_id' => $warung->id, 'role' => 'manager']);
        $token = $manager->createToken('menu-gambar-test')->plainTextToken;

        $file = $this->fakePngFile('bakso.png');

        $response = $this->withToken($token)
            ->post("/api/v1/menus/{$menu->id}/gambar", [
                'gambar' => $file,
            ])
            ->assertOk();

        $this->assertOperationResponseMatchesOpenApi($response, '/menus/{id}/gambar', 'post');

        $menu->refresh();
        $this->assertNotNull($menu->gambar);
        $this->assertStringStartsWith("menu-images/{$warung->id}/", $menu->gambar);
        Storage::disk('public')->assertExists($menu->gambar);

        $this->assertSame(Storage::disk('public')->url($menu->gambar), $response->json('data.gambar'));
    }

    public function test_menu_gambar_upload_rejects_non_image_and_oversized_file(): void
    {
        $warung = Warung::factory()->create();
        $category = KategoriMenu::factory()->create(['warung_id' => $warung->id]);
        $menu = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $category->id,
            'gambar' => null,
        ]);
        $manager = User::factory()->create(['warung_id' => $warung->id, 'role' => 'manager']);
        $token = $manager->createToken('menu-gambar-test')->plainTextToken;

        // Non image (txt file)
        $txtFile = UploadedFile::fake()->create('document.txt', 10, 'text/plain');
        $this->withToken($token)
            ->postJson("/api/v1/menus/{$menu->id}/gambar", ['gambar' => $txtFile])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['gambar']);

        // Oversized image (> 2MB = 2048 KB)
        $largeFile = $this->fakePngFile('huge.png', 2048 * 1024 + 100);
        $this->withToken($token)
            ->post("/api/v1/menus/{$menu->id}/gambar", ['gambar' => $largeFile])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['gambar']);

        $this->assertNull($menu->fresh()->gambar);
    }

    public function test_user_cannot_upload_or_delete_menu_gambar_of_another_warung(): void
    {
        $warungA = Warung::factory()->create();
        $categoryA = KategoriMenu::factory()->create(['warung_id' => $warungA->id]);
        $menuA = Menu::factory()->create([
            'warung_id' => $warungA->id,
            'kategori_menu_id' => $categoryA->id,
            'gambar' => 'menu-images/'.$warungA->id.'/original.jpg',
        ]);
        Storage::disk('public')->put($menuA->gambar, 'original-content');

        $warungB = Warung::factory()->create();
        $managerB = User::factory()->create(['warung_id' => $warungB->id, 'role' => 'manager']);
        $tokenB = $managerB->createToken('menu-gambar-test')->plainTextToken;

        // Attempt upload to Menu A by User B
        $file = $this->fakePngFile('attempt.png');
        $this->withToken($tokenB)
            ->post("/api/v1/menus/{$menuA->id}/gambar", ['gambar' => $file])
            ->assertForbidden();

        // Attempt delete on Menu A by User B
        $this->withToken($tokenB)
            ->deleteJson("/api/v1/menus/{$menuA->id}/gambar")
            ->assertForbidden();

        Storage::disk('public')->assertExists($menuA->gambar);
        $this->assertSame('menu-images/'.$warungA->id.'/original.jpg', $menuA->fresh()->gambar);
    }

    public function test_menu_gambar_replacement_cleans_up_old_file(): void
    {
        $warung = Warung::factory()->create();
        $category = KategoriMenu::factory()->create(['warung_id' => $warung->id]);
        $menu = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $category->id,
            'gambar' => null,
        ]);
        $manager = User::factory()->create(['warung_id' => $warung->id, 'role' => 'manager']);
        $token = $manager->createToken('menu-gambar-test')->plainTextToken;

        // First upload
        $firstFile = $this->fakePngFile('first.png');
        $this->withToken($token)
            ->post("/api/v1/menus/{$menu->id}/gambar", ['gambar' => $firstFile])
            ->assertOk();

        $firstPath = $menu->fresh()->gambar;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        // Replace upload
        $secondFile = $this->fakePngFile('second.png');
        $this->withToken($token)
            ->post("/api/v1/menus/{$menu->id}/gambar", ['gambar' => $secondFile])
            ->assertOk();

        $secondPath = $menu->fresh()->gambar;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }

    public function test_menu_gambar_delete_cleans_up_file_and_nulls_column(): void
    {
        $warung = Warung::factory()->create();
        $category = KategoriMenu::factory()->create(['warung_id' => $warung->id]);
        $path = "menu-images/{$warung->id}/to-delete.jpg";
        Storage::disk('public')->put($path, 'image-bytes');

        $menu = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $category->id,
            'gambar' => $path,
        ]);
        $manager = User::factory()->create(['warung_id' => $warung->id, 'role' => 'manager']);
        $token = $manager->createToken('menu-gambar-test')->plainTextToken;

        $response = $this->withToken($token)
            ->deleteJson("/api/v1/menus/{$menu->id}/gambar")
            ->assertOk();

        $this->assertOperationResponseMatchesOpenApi($response, '/menus/{id}/gambar', 'delete');
        $this->assertNull($response->json('data.gambar'));

        $this->assertNull($menu->fresh()->gambar);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_s2s_catalog_returns_coordinates_and_images_without_sensitive_data(): void
    {
        $logoPath = 'warung-logos/10/logo.png';
        Storage::disk('public')->put($logoPath, 'logo-bytes');

        $warung = Warung::factory()->create([
            'kode' => 'WRG-99887',
            'nama' => 'Warung S2S Lengkap',
            'alamat' => 'Jl. Kaliurang KM 5',
            'latitude' => -7.7583921,
            'longitude' => 110.3782910,
            'logo' => $logoPath,
            'aktif' => true,
            'pendaftaran_disetujui' => true,
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v1.0',
            'persetujuan_temuka_pada' => CarbonImmutable::now('UTC')->subDays(2),
            'pencabutan_temuka_pada' => null,
            'tanggal_mulai' => CarbonImmutable::now('UTC')->subDays(5)->toDateString(),
            'tanggal_berakhir' => CarbonImmutable::now('UTC')->addDays(20)->toDateString(),
        ]);

        $category = KategoriMenu::factory()->create([
            'warung_id' => $warung->id,
            'nama' => 'Spesial',
            'aktif' => true,
        ]);

        $menuImagePath = "menu-images/{$warung->id}/soto.jpg";
        Storage::disk('public')->put($menuImagePath, 'soto-bytes');

        $menuWithImage = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $category->id,
            'nama' => 'Soto Ayam Spesial',
            'deskripsi' => 'Soto ayam gurih hangat',
            'harga' => '18000.00',
            'harga_modal' => '12000.00',
            'gambar' => $menuImagePath,
            'aktif' => true,
            'tersedia' => true,
        ]);

        $menuWithoutImage = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $category->id,
            'nama' => 'Teh Manis Hangat',
            'harga' => '4000.00',
            'harga_modal' => '2000.00',
            'gambar' => null,
            'aktif' => true,
            'tersedia' => true,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->s2sToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Soto')
            ->assertOk();

        $this->assertOperationResponseMatchesOpenApi($response, '/s2s/catalog/search', 'get');

        $item = $response->json('data.0');
        $this->assertNotNull($item);
        $this->assertSame('larissama-'.$menuWithImage->id, $item['id']);
        $this->assertSame(Storage::disk('public')->url($menuImagePath), $item['image']);

        // Check provider location and logo
        $provider = $item['provider'];
        $this->assertSame(Storage::disk('public')->url($logoPath), $provider['image']);
        $this->assertSame('Jl. Kaliurang KM 5', $provider['location']['address']);
        $this->assertSame(-7.7583921, $provider['location']['latitude']);
        $this->assertSame(110.3782910, $provider['location']['longitude']);
        $this->assertIsFloat($provider['location']['latitude']);
        $this->assertIsFloat($provider['location']['longitude']);

        // Check search for menu without image
        $responseTeh = $this->withHeader('Authorization', 'Bearer '.$this->s2sToken)
            ->getJson('/api/v1/s2s/catalog/search?q=Teh')
            ->assertOk();

        $itemTeh = $responseTeh->json('data.0');
        $this->assertNotNull($itemTeh);
        $this->assertSame('larissama-'.$menuWithoutImage->id, $itemTeh['id']);
        $this->assertNull($itemTeh['image']);

        // Ensure sensitive fields like harga_modal are never exposed anywhere
        $rawJson = $response->getContent();
        $this->assertStringNotContainsString('harga_modal', $rawJson);
        $this->assertStringNotContainsString('12000.00', $rawJson);
    }
}
