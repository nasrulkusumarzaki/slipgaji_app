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
        Schema::create('slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pekerjaan_id')->constrained('pekerjaans')->cascadeOnDelete();
            $table->string('nomor')->unique();
            $table->date('periode_mulai');
            $table->date('periode_selesai');
            $table->date('tanggal_cair');
            $table->unsignedBigInteger('gaji_pokok');
            $table->unsignedBigInteger('lembur');
            $table->unsignedBigInteger('bonus');
            $table->unsignedBigInteger('total')->default(0);
            $table->enum('status', ['ngegantung', 'cair'])->default('ngegantung');
            $table->json('detail')->nullable();
            $table->timestamp('cair_at')->nullable();
            $table->timestamps();
            $table->unique(['pekerjaan_id', 'periode_mulai']);
            $table->index(['user_id', 'status', 'tanggal_cair']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('slips');
    }
};
