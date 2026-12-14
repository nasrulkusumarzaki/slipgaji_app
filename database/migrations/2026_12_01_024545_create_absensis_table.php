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
        Schema::create('absensis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pekerjaan_id')->constrained('pekerjaans')->cascadeOnDelete();
            $table->date('tanggal');
            $table->enum('status', ['masuk', 'sakit', 'izin', 'libur', 'alpa']);
            $table->foreignId('shift_id')->nullable()->nullOnDelete();
            $table->decimal('jam_lembur', 4, 1)->default(0);
            $table->text('alasan')->nullable();
            $table->boolean('dibayar')->default(false);
            $table->timestamps();
            $table->unique(['pekerjaan_id', 'tanggal']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('absensis');
    }
};
