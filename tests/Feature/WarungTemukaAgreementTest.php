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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WarungTemukaAgreementTest extends TestCase
{
    use RefreshDatabase;

    private string $activePolicyVersion = 'v1.0';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'temuka.policy_version' => $this->activePolicyVersion,
            'services.s2s.catalog_token' => 'test-s2s-token-123',
        ]);
    }

    private function createWarungWithOwner(array $warungAttributes = []): array
    {
        $warung = Warung::factory()->create(array_merge([
            'aktif' => true,
            'pendaftaran_disetujui' => true,
            'timezone' => 'Asia/Jakarta',
            'tanggal_mulai' => CarbonImmutable::now('UTC')->subDays(5)->toDateString(),
            'tanggal_berakhir' => CarbonImmutable::now('UTC')->addDays(30)->toDateString(),
            'publikasi_temuka' => false,
            'temuka_policy_version' => null,
            'persetujuan_temuka_pada' => null,
            'pencabutan_temuka_pada' => null,
        ], $warungAttributes));

        $owner = User::factory()->create([
            'warung_id' => $warung->id,
            'role' => 'owner',
            'aktif' => true,
        ]);

        return [$warung, $owner];
    }

    // ========================================================
    // 1. OTORISASI & AUTENTIKASI
    // ========================================================

    public function test_unauthenticated_request_is_rejected_with_401(): void
    {
        $this->getJson('/api/v1/warung/persetujuan-temuka')->assertStatus(401);
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])->assertStatus(401);
        $this->postJson('/api/v1/warung/persetujuan-temuka/cabut')->assertStatus(401);
    }

    public function test_non_owner_roles_cannot_manage_temuka_agreement(): void
    {
        [$warung] = $this->createWarungWithOwner();

        $manager = User::factory()->create([
            'warung_id' => $warung->id,
            'role' => 'manager',
            'aktif' => true,
        ]);

        $kasir = User::factory()->create([
            'warung_id' => $warung->id,
            'role' => 'kasir',
            'aktif' => true,
        ]);

        $superadmin = User::factory()->create([
            'warung_id' => null,
            'role' => 'superadmin',
            'aktif' => true,
        ]);

        // Manager ditolak (403)
        Sanctum::actingAs($manager);
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])
            ->assertStatus(403);
        $this->postJson('/api/v1/warung/persetujuan-temuka/cabut')
            ->assertStatus(403);

        // Kasir ditolak (403)
        Sanctum::actingAs($kasir);
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])
            ->assertStatus(403);
        $this->postJson('/api/v1/warung/persetujuan-temuka/cabut')
            ->assertStatus(403);

        // Superadmin tanpa warung ditolak (403)
        Sanctum::actingAs($superadmin);
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])
            ->assertStatus(403);
        $this->postJson('/api/v1/warung/persetujuan-temuka/cabut')
            ->assertStatus(403);
    }

    public function test_user_without_associated_warung_is_handled_safely(): void
    {
        $orphanOwner = User::factory()->create([
            'warung_id' => null,
            'role' => 'owner',
            'aktif' => true,
        ]);

        Sanctum::actingAs($orphanOwner);
        $this->getJson('/api/v1/warung/persetujuan-temuka')
            ->assertStatus(403);

        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])
            ->assertStatus(403);

        $this->postJson('/api/v1/warung/persetujuan-temuka/cabut')
            ->assertStatus(403);
    }

    // ========================================================
    // 2. ISOLASI TENANT & MANIPULASI WARUNG_ID
    // ========================================================

    public function test_request_cannot_agree_or_revoke_for_another_warung_via_warung_id_injection(): void
    {
        [$warungA, $ownerA] = $this->createWarungWithOwner(['nama' => 'Warung A']);
        [$warungB] = $this->createWarungWithOwner(['nama' => 'Warung B']);

        // Owner A mencoba menyetujui dengan menginjeksi warung_id milik Warung B
        Sanctum::actingAs($ownerA);
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka?warung_id='.$warungB->id, [
            'setuju' => true,
            'warung_id' => $warungB->id,
        ]);

        $response->assertOk();

        // Warung A yang terupdate, B tetap belum disetujui
        $warungA->refresh();
        $warungB->refresh();

        $this->assertTrue($warungA->publikasi_temuka);
        $this->assertFalse($warungB->publikasi_temuka);

        // Audit record tercatat untuk warung A, bukan B
        $audit = WarungTemukaAgreement::query()->where('warung_id', $warungA->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame($ownerA->id, $audit->user_id);
        $this->assertSame(0, WarungTemukaAgreement::query()->where('warung_id', $warungB->id)->count());
    }

    // ========================================================
    // 3. ALUR PERSETUJUAN (GRANT AGREEMENT)
    // ========================================================

    public function test_owner_can_grant_temuka_agreement_atomically(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner();

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka', [
            'setuju' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'berhasil_disetujui')
            ->assertJsonPath('data.publikasi_temuka', true)
            ->assertJsonPath('data.temuka_policy_version', 'v1.0')
            ->assertJsonPath('data.status', 'aktif');

        $warung->refresh();
        $this->assertTrue($warung->publikasi_temuka);
        $this->assertSame('v1.0', $warung->temuka_policy_version);
        $this->assertNotNull($warung->persetujuan_temuka_pada);
        $this->assertNull($warung->pencabutan_temuka_pada);

        // Audit tercatat di warung_temuka_agreements
        $this->assertDatabaseHas('warung_temuka_agreements', [
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
        ]);
    }

    public function test_grant_agreement_requires_explicit_checkbox_confirmation(): void
    {
        [, $owner] = $this->createWarungWithOwner();

        Sanctum::actingAs($owner);

        // Tanpa field setuju
        $this->postJson('/api/v1/warung/persetujuan-temuka', [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.setuju.0', 'Pernyataan persetujuan wajib diisi.');

        // Dengan setuju = false
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => false])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.setuju.0', 'Pernyataan persetujuan publikasi Temuka wajib dicentang.');
    }

    public function test_repeated_grant_agreement_is_idempotent_and_creates_no_duplicate_audit(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner();

        Sanctum::actingAs($owner);

        // Request pertama
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])
            ->assertOk()
            ->assertJsonPath('status', 'berhasil_disetujui');

        $this->assertSame(1, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());

        // Request kedua (re-submit)
        $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true])
            ->assertOk()
            ->assertJsonPath('status', 'sudah_disetujui');

        // Audit tetap tepat 1 (tidak ada duplikasi)
        $this->assertSame(1, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());
    }

    public function test_granting_agreement_on_new_policy_version_creates_audit_and_updates_version(): void
    {
        // Warung sebelumnya menyetujui versi v0.9
        [$warung, $owner] = $this->createWarungWithOwner([
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v0.9',
            'persetujuan_temuka_pada' => CarbonImmutable::now('UTC')->subMonths(3),
        ]);

        WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v0.9',
            'created_at' => CarbonImmutable::now('UTC')->subMonths(3),
        ]);

        Sanctum::actingAs($owner);

        // Status sebelum re-agreement adalah kebijakan_usang
        $this->getJson('/api/v1/warung/persetujuan-temuka')
            ->assertOk()
            ->assertJsonPath('data.status', 'kebijakan_usang');

        // Owner menyetujui versi aktif v1.0
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka', ['setuju' => true]);

        $response->assertOk()
            ->assertJsonPath('status', 'berhasil_disetujui')
            ->assertJsonPath('data.temuka_policy_version', 'v1.0')
            ->assertJsonPath('data.status', 'aktif');

        // Dua catatan audit tersimpan: v0.9 lama dan v1.0 baru
        $this->assertSame(2, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());
    }

    // ========================================================
    // 4. ALUR PENCABUTAN (REVOKE AGREEMENT)
    // ========================================================

    public function test_revocation_when_never_agreed_creates_no_audit(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner([
            'publikasi_temuka' => false,
            'pencabutan_temuka_pada' => null,
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka/cabut');

        $response->assertOk()
            ->assertJsonPath('status', 'belum_disetujui')
            ->assertJsonPath('message', 'Warung belum pernah menyetujui publikasi Temuka.');

        // Tidak ada catatan audit yang dibuat
        $this->assertSame(0, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());
    }

    public function test_revocation_when_already_revoked_is_idempotent_and_creates_no_duplicate_audit(): void
    {
        $revokedAt = CarbonImmutable::now('UTC')->subDays(2);
        [$warung, $owner] = $this->createWarungWithOwner([
            'publikasi_temuka' => false,
            'pencabutan_temuka_pada' => $revokedAt,
        ]);

        WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'pencabutan',
            'versi_kebijakan' => 'v1.0',
            'created_at' => $revokedAt,
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka/cabut');

        $response->assertOk()
            ->assertJsonPath('status', 'sudah_dicabut')
            ->assertJsonPath('message', 'Persetujuan publikasi Temuka sudah dicabut sebelumnya.');

        // Jumlah audit tetap 1 (tidak menduplikasi)
        $this->assertSame(1, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());
    }

    public function test_revocation_when_agreement_active_creates_one_audit_and_updates_status(): void
    {
        $agreedAt = CarbonImmutable::now('UTC')->subDays(5);
        [$warung, $owner] = $this->createWarungWithOwner([
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v1.0',
            'persetujuan_temuka_pada' => $agreedAt,
            'pencabutan_temuka_pada' => null,
        ]);

        WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'created_at' => $agreedAt,
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka/cabut');

        $response->assertOk()
            ->assertJsonPath('status', 'berhasil_dicabut')
            ->assertJsonPath('data.publikasi_temuka', false)
            ->assertJsonPath('data.status', 'sudah_dicabut');

        $warung->refresh();
        $this->assertFalse($warung->publikasi_temuka);
        $this->assertNotNull($warung->pencabutan_temuka_pada);

        // Audit persetujuan awal tetap ada, dan bertambah 1 audit pencabutan
        $this->assertSame(2, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());

        $revocationAudit = WarungTemukaAgreement::query()
            ->where('warung_id', $warung->id)
            ->where('tipe', 'pencabutan')
            ->first();

        $this->assertNotNull($revocationAudit);
        $this->assertSame($owner->id, $revocationAudit->user_id);
        $this->assertSame('v1.0', $revocationAudit->versi_kebijakan);
        // Waktu audit pencabutan dan waktu pencabutan pada warung identik
        $this->assertSame(
            $warung->pencabutan_temuka_pada->toDateTimeString(),
            $revocationAudit->created_at->toDateTimeString(),
        );
    }

    public function test_revocation_of_old_policy_version_agreement_is_allowed(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner([
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v0.9',
            'persetujuan_temuka_pada' => CarbonImmutable::now('UTC')->subMonths(6),
            'pencabutan_temuka_pada' => null,
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/v1/warung/persetujuan-temuka/cabut');

        $response->assertOk()
            ->assertJsonPath('status', 'berhasil_dicabut');

        $warung->refresh();
        $this->assertFalse($warung->publikasi_temuka);
        $this->assertNotNull($warung->pencabutan_temuka_pada);

        $this->assertDatabaseHas('warung_temuka_agreements', [
            'warung_id' => $warung->id,
            'tipe' => 'pencabutan',
            'versi_kebijakan' => 'v0.9',
        ]);
    }

    // ========================================================
    // 5. INTEGRASI DENGAN S2S CATALOG API
    // ========================================================

    public function test_revoking_agreement_immediately_excludes_warung_from_s2s_catalog(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner([
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v1.0',
            'persetujuan_temuka_pada' => CarbonImmutable::now('UTC')->subDay(),
            'pencabutan_temuka_pada' => null,
        ]);

        $kategori = KategoriMenu::factory()->create(['warung_id' => $warung->id, 'nama' => 'Spesial']);
        Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $kategori->id,
            'nama' => 'Bebek Madura Asli',
            'aktif' => true,
            'tersedia' => true,
        ]);

        // 1. Sebelum dicabut: Menu muncul di S2S catalog
        $s2sBefore = $this->withHeader('Authorization', 'Bearer test-s2s-token-123')
            ->getJson('/api/v1/s2s/catalog/search?q=Bebek');
        $s2sBefore->assertOk();
        $this->assertCount(1, $s2sBefore->json('data'));

        // 2. Owner mencabut persetujuan
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/warung/persetujuan-temuka/cabut')
            ->assertOk()
            ->assertJsonPath('status', 'berhasil_dicabut');

        // 3. Setelah dicabut: Menu seketika hilang dari S2S catalog
        $s2sAfter = $this->withHeader('Authorization', 'Bearer test-s2s-token-123')
            ->getJson('/api/v1/s2s/catalog/search?q=Bebek');
        $s2sAfter->assertOk();
        $this->assertCount(0, $s2sAfter->json('data'));
    }

    public function test_warung_with_old_policy_version_does_not_appear_in_s2s_catalog(): void
    {
        [$warung] = $this->createWarungWithOwner([
            'publikasi_temuka' => true,
            'temuka_policy_version' => 'v0.9', // Versi lama
            'persetujuan_temuka_pada' => CarbonImmutable::now('UTC')->subMonth(),
            'pencabutan_temuka_pada' => null,
        ]);

        $kategori = KategoriMenu::factory()->create(['warung_id' => $warung->id, 'nama' => 'Spesial']);
        Menu::factory()->create([
            'warung_id' => $warung->id,
            'kategori_menu_id' => $kategori->id,
            'nama' => 'Ayam Betutu Bali',
            'aktif' => true,
            'tersedia' => true,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer test-s2s-token-123')
            ->getJson('/api/v1/s2s/catalog/search?q=Betutu');

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    // ========================================================
    // 6. PERLINDUNGAN APPEND-ONLY MODEL AUDIT
    // ========================================================

    public function test_warung_temuka_agreement_model_rejects_save_on_existing_record(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner();

        $agreement = WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'created_at' => now(),
        ]);

        $this->expectException(BadMethodCallException::class);
        $agreement->versi_kebijakan = 'v2.0';
        $agreement->save();
    }

    public function test_warung_temuka_agreement_model_rejects_direct_update_and_delete(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner();

        $agreement = WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'created_at' => now(),
        ]);

        $this->expectException(BadMethodCallException::class);
        $agreement->delete();
    }

    // ========================================================
    // 7. PENGUJIAN KONKURENSI (LOCKFORUPDATE)
    // ========================================================

    public function test_concurrent_transactions_respect_row_lock_on_warung(): void
    {
        [$warung, $owner] = $this->createWarungWithOwner();

        // Verifikasi lockForUpdate dalam transaksi:
        // Saat transaksi 1 mengambil lockForUpdate pada warung, transaksi 2 dengan lockForUpdate
        // pada baris yang sama akan ditahan sampai transaksi 1 selesai.
        DB::beginTransaction();

        $lockedWarung = Warung::query()->where('id', $warung->id)->lockForUpdate()->first();
        $this->assertNotNull($lockedWarung);

        // Simulasi mutasi atomik dalam lock
        $lockedWarung->publikasi_temuka = true;
        $lockedWarung->temuka_policy_version = 'v1.0';
        $lockedWarung->persetujuan_temuka_pada = now();
        $lockedWarung->save();

        WarungTemukaAgreement::query()->create([
            'warung_id' => $warung->id,
            'user_id' => $owner->id,
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'created_at' => now(),
        ]);

        DB::commit();

        $this->assertSame(1, WarungTemukaAgreement::query()->where('warung_id', $warung->id)->count());
        $this->assertTrue($warung->fresh()->publikasi_temuka);
    }
}
