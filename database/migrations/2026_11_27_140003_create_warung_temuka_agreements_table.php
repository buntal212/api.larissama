<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('warung_temuka_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warung_id')->constrained('warungs')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('tipe', 20);
            $table->string('versi_kebijakan', 20);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at', 0);

            $table->index(['warung_id', 'created_at'], 'warung_temuka_agreements_warung_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('warung_temuka_agreements');
    }
};
