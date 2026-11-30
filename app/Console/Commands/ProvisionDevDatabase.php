<?php

namespace App\Console\Commands;

use App\Actions\Auth\RegisterWarung;
use App\Models\Warung;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProvisionDevDatabase extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dev:provision-local-warung
                            {--username=devowner : Username for the owner account}
                            {--email=owner@larissama.local : Email for the owner account}
                            {--password= : Password for the owner account}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Provision minimal sample warung and menu data for local development only';

    /**
     * Execute the console command.
     */
    public function handle(RegisterWarung $registerWarung): int
    {
        // Guard 1: Only local or testing environment allowed, NEVER production
        if (! app()->environment('local', 'testing')) {
            $this->error('Aborted: This command can only run in local or testing environments (APP_ENV=local|testing).');

            return self::FAILURE;
        }

        // Guard 2: Active database connection & configuration must target dev/test database
        $allowedDatabases = ['larissama_dev', 'larissama_test'];
        $currentDb = DB::connection()->getDatabaseName();
        $configDb = config('database.connections.mysql.database');

        if (! in_array($currentDb, $allowedDatabases, true) || ! in_array($configDb, $allowedDatabases, true)) {
            $this->error("Aborted: Connected database is '{$currentDb}' and config is '{$configDb}'. Expected one of: ".implode(', ', $allowedDatabases));

            return self::FAILURE;
        }

        // Guard 3: Do not overwrite existing data; stop if any warung exists
        if (Warung::query()->count() > 0) {
            $this->warn('Warung data already exists in database. Skipping provisioning to avoid duplication or data loss.');

            return self::SUCCESS;
        }

        $username = (string) ($this->option('username') ?: 'devowner');
        $email = (string) ($this->option('email') ?: 'owner@larissama.local');
        $password = (string) $this->option('password');

        if (empty($password)) {
            if ($this->input->isInteractive()) {
                $password = (string) $this->secret('Enter owner password (default: LocalDevSecret123!)');
            }
            if (empty($password)) {
                $password = 'LocalDevSecret123!';
            }
        }

        if (strlen($password) < 8) {
            $this->error('Aborted: Password must be at least 8 characters.');

            return self::FAILURE;
        }

        if ($this->input->isInteractive()) {
            $proceed = $this->confirm("Provision local sample warung with owner '{$username}' ({$email})?", true);
            if (! $proceed) {
                $this->info('Provisioning aborted by user.');

                return self::SUCCESS;
            }
        }

        $this->info('Starting provisioning of minimal sample data for local development...');

        DB::transaction(function () use ($registerWarung, $username, $email, $password) {
            $result = $registerWarung->execute([
                'nama' => 'Warung Laris Manis',
                'timezone' => 'Asia/Jakarta',
                'alamat' => 'Jl. Malioboro No. 12, Yogyakarta',
                'telepon' => '081234567890',
                'data_consent' => true,
                'data_notice_version' => 'v1.0',
                'owner' => [
                    'nama' => 'Pemilik Warung',
                    'username' => $username,
                    'email' => $email,
                    'password' => $password,
                ],
            ]);

            $warung = $result['warung'];

            // Note: No fake coordinates, fake Temuka agreements, or dummy transactions are created.
            // Coordinates and Temuka integration must be configured through proper UI/API flows.

            // Create sample category
            $kategori = $warung->kategoriMenus()->create([
                'nama' => 'Makanan Utama',
                'aktif' => true,
            ]);

            // Create minimal sample menu items
            $warung->menus()->createMany([
                [
                    'kategori_menu_id' => $kategori->id,
                    'kode' => 'MNU-001',
                    'nama' => 'Nasi Goreng Spesial',
                    'harga' => 25000,
                    'aktif' => true,
                    'tersedia' => true,
                ],
                [
                    'kategori_menu_id' => $kategori->id,
                    'kode' => 'MNU-002',
                    'nama' => 'Mie Goreng Jawa',
                    'harga' => 22000,
                    'aktif' => true,
                    'tersedia' => true,
                ],
                [
                    'kategori_menu_id' => $kategori->id,
                    'kode' => 'MNU-003',
                    'nama' => 'Ayam Bakar Madu',
                    'harga' => 30000,
                    'aktif' => true,
                    'tersedia' => true,
                ],
            ]);

            $this->info("Successfully provisioned Warung ID {$warung->id} ('{$warung->nama}') with 3 menus.");
        });

        return self::SUCCESS;
    }
}
