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
        Schema::create('pekerjaans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nama');
            $table->enum('jenis', ['utama', 'sampingan']);
            $table->enum('hitungan', ['per_hari', 'per_pertemuan', 'per_jam', 'per_bulan']);
            $table->unsignedBigInteger('gaji');
            $table->unsignedBigInteger('tarif_lembur')->default(0);
            $table->unsignedBigInteger('bonus')->default(0);
            $table->enum('sistem_gajian', ['mingguan', 'dua_mingguan', 'bulanan', 'langsung_cair']);
            $table->unsignedTinyInteger('cutoff_1')->nullable();
            $table->enum('cair_mode', ['tanggal_tetap', 'jeda_hari'])->default('tanggal_tetap');
            $table->unsignedTinyInteger('cair_tanggal_1')->nullable();
            $table->unsignedTinyInteger('cair_tanggal_2')->nullable();
            $table->unsignedSmallInteger('cair_jeda_hari')->default(0);
            $table->string('warna', 7)->default('#0f766e');
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pekerjaans');
    }
};
