<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('slips', function (Blueprint $table) {
            $table->unsignedBigInteger('gaji_diterima')->nullable();
            $table->string('catatan_selisih', 255)->nullable();
            $table->timestamp('dicek_at')->nullable();
        });

        Schema::table('pengingats', function (Blueprint $table) {
            $table->enum('tipe', ['gajian_h1', 'lupa_absen', 'cek_gaji'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('pengingats')->where('tipe', 'cek_gaji')->delete();

        Schema::table('pengingats', function (Blueprint $table) {
            $table->enum('tipe', ['gajian_h1', 'lupa_absen'])->change();
        });

        Schema::table('slips', function (Blueprint $table) {
            $table->dropColumn(['gaji_diterima', 'catatan_selisih', 'dicek_at']);
        });
    }
};
