<?php

namespace Tests\Feature;

use App\Models\KategoriMenu;
use App\Models\Menu;
use App\Models\User;
use App\Models\Warung;
use App\Models\WarungTemukaAgreement;
use BadMethodCallException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TemukaIntegrationDatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_tersedia_column_defaults_to_true_at_database_level(): void
    {
        $warung = Warung::factory()->create();
        $kategori = KategoriMenu::factory()->create(['warung_id' => $warung->id]);

        // Insert directly via DB facade omitting 'tersedia' to verify database schema default
        $id = DB::table('menus')->insertGetId([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $kategori->id,
            'kode' => 'MNU-TEST-01',
            'nama' => 'Menu Uji Default Tersedia',
            'harga' => 15000.00,
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rawRecord = DB::table('menus')->where('id', $id)->first();
        $this->assertEquals(1, $rawRecord->tersedia);

        $eloquentRecord = Menu::query()->find($id);
        $this->assertTrue($eloquentRecord->tersedia);
    }

    public function test_legacy_menu_records_retain_tersedia_status_after_migration(): void
    {
        $warung = Warung::factory()->create();
        $kategori = KategoriMenu::factory()->create(['warung_id' => $warung->id]);

        $menu = Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $kategori->id,
            'nama' => 'Menu Warisan',
        ]);

        $this->assertTrue($menu->fresh()->tersedia);
        $this->assertTrue($menu->fresh()->aktif);
    }

    public function test_warung_temuka_publication_columns_have_expected_defaults_and_nullability(): void
    {
        // Insert directly via DB facade to verify database schema defaults
        $id = DB::table('warungs')->insertGetId([
            'kode' => 'WRG-TMK-DEF',
            'nama' => 'Warung Uji Temuka Default',
            'aktif' => true,
            'pendaftaran_disetujui' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rawRecord = DB::table('warungs')->where('id', $id)->first();
        $this->assertEquals(0, $rawRecord->publikasi_temuka);
        $this->assertNull($rawRecord->temuka_policy_version);
        $this->assertNull($rawRecord->persetujuan_temuka_pada);
        $this->assertNull($rawRecord->pencabutan_temuka_pada);

        $warung = Warung::query()->find($id);
        $this->assertFalse($warung->publikasi_temuka);
        $this->assertNull($warung->temuka_policy_version);
        $this->assertNull($warung->persetujuan_temuka_pada);
        $this->assertNull($warung->pencabutan_temuka_pada);
    }

    public function test_warung_temuka_agreement_table_structure_and_relations(): void
    {
        $warung = Warung::factory()->create();
        $owner = User::factory()->create([
            'warung_id' => $warung->id,
            'role' => 'owner',
        ]);

        $now = CarbonImmutable::now()->startOfSecond();

        $agreement = WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'metadata' => ['ip' => '192.168.1.1', 'action' => 'initial_consent'],
            'created_at' => $now,
        ]);

        $this->assertDatabaseHas('warung_temuka_agreements', [
            'id' => $agreement->id,
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
        ]);

        // Test relations
        $this->assertTrue($agreement->warung->is($warung));
        $this->assertTrue($agreement->user->is($owner));
        $this->assertTrue($warung->temukaAgreements()->where('id', $agreement->id)->exists());
    }

    public function test_warung_temuka_agreement_has_no_updated_at_column(): void
    {
        $this->assertTrue(Schema::hasColumn('warung_temuka_agreements', 'created_at'));
        $this->assertFalse(Schema::hasColumn('warung_temuka_agreements', 'updated_at'));
    }

    public function test_warung_temuka_agreement_model_rejects_normal_update_and_delete(): void
    {
        $warung = Warung::factory()->create();
        $owner = User::factory()->create(['warung_id' => $warung->id, 'role' => 'owner']);

        $agreement = WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'metadata' => null,
            'created_at' => now(),
        ]);

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('WarungTemukaAgreement is append-only and cannot be updated.');

        $agreement->update(['tipe' => 'pencabutan']);
    }

    public function test_warung_temuka_agreement_model_rejects_delete(): void
    {
        $warung = Warung::factory()->create();
        $owner = User::factory()->create(['warung_id' => $warung->id, 'role' => 'owner']);

        $agreement = WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'metadata' => null,
            'created_at' => now(),
        ]);

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('WarungTemukaAgreement is append-only and cannot be deleted.');

        $agreement->delete();
    }

    public function test_temuka_policy_version_and_s2s_token_configs_can_be_read(): void
    {
        $this->assertSame('v1.0', config('temuka.policy_version'));
        $this->assertNull(config('services.s2s.catalog_token'));

        config(['temuka.policy_version' => 'v1.1']);
        config(['services.s2s.catalog_token' => 'test-s2s-token-123']);

        $this->assertSame('v1.1', config('temuka.policy_version'));
        $this->assertSame('test-s2s-token-123', config('services.s2s.catalog_token'));
    }
}
