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
        Schema::table('menus', function (Blueprint $table) {
            $table->boolean('tersedia')->default(true)->after('aktif');
            $table->index(['warung_id', 'aktif', 'tersedia'], 'menus_warung_aktif_tersedia_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->dropIndex('menus_warung_aktif_tersedia_idx');
            $table->dropColumn('tersedia');
        });
    }
};
