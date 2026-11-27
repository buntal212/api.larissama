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
        Schema::table('warungs', function (Blueprint $table) {
            $table->boolean('publikasi_temuka')->default(false);
            $table->string('temuka_policy_version', 20)->nullable();
            $table->timestamp('persetujuan_temuka_pada')->nullable();
            $table->timestamp('pencabutan_temuka_pada')->nullable();

            $table->index(['publikasi_temuka', 'pencabutan_temuka_pada', 'aktif'], 'warungs_temuka_eligibility_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('warungs', function (Blueprint $table) {
            $table->dropIndex('warungs_temuka_eligibility_idx');
            $table->dropColumn([
                'publikasi_temuka',
                'temuka_policy_version',
                'persetujuan_temuka_pada',
                'pencabutan_temuka_pada',
            ]);
        });
    }
};
