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
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notif_push')->default(true);
            $table->boolean('notif_gajian')->default(true);
            $table->boolean('notif_absen')->default(true);
            $table->time('jam_notif_gajian')->default('08:00:00');
            $table->time('jam_notif_absen')->default('20:00:00');
        });

        Schema::table('pengingats', function (Blueprint $table) {
            $table->string('judul')->nullable();
            $table->string('url', 2048)->nullable();
            $table->timestamp('dikirim_at')->nullable();
            $table->enum('tipe', ['gajian_h1', 'gajian_hari_ini', 'lupa_absen', 'cek_gaji'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('pengingats')
            ->where('tipe', 'gajian_hari_ini')
            ->delete();

        Schema::table('pengingats', function (Blueprint $table) {
            $table->enum('tipe', ['gajian_h1', 'lupa_absen', 'cek_gaji'])->change();
            $table->dropColumn(['judul', 'url', 'dikirim_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'notif_push', 'notif_gajian', 'notif_absen', 'jam_notif_gajian', 'jam_notif_absen',
            ]);
        });
    }
};
