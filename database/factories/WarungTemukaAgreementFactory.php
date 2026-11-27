<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Warung;
use App\Models\WarungTemukaAgreement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarungTemukaAgreement>
 */
class WarungTemukaAgreementFactory extends Factory
{
    protected $model = WarungTemukaAgreement::class;

    public function definition(): array
    {
        return [
            'warung_id' => Warung::factory(),
            'user_id' => User::factory(),
            'tipe' => 'persetujuan',
            'versi_kebijakan' => 'v1.0',
            'metadata' => ['ip' => '127.0.0.1', 'user_agent' => 'PHPUnit'],
            'created_at' => now(),
        ];
    }
}
