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
        Schema::table('pekerjaans', function (Blueprint $table) {
            $table->enum('cair_mode', ['tanggal_tetap', 'jeda_hari', 'akhir_bulan'])
                ->default('tanggal_tetap')
                ->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('pekerjaans')->where('cair_mode', 'akhir_bulan')->exists()) {
            throw new RuntimeException('Ubah semua pengaturan cair akhir bulan sebelum membatalkan migrasi ini.');
        }

        Schema::table('pekerjaans', function (Blueprint $table) {
            $table->enum('cair_mode', ['tanggal_tetap', 'jeda_hari'])
                ->default('tanggal_tetap')
                ->change();
        });
    }
};
