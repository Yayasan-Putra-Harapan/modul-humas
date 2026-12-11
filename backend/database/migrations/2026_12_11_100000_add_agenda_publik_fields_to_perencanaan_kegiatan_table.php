<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('perencanaan_kegiatan', function (Blueprint $table) {
            $table->string('waktu_kegiatan', 50)->nullable()->after('tanggal_selesai');
            $table->boolean('tampil_di_publik')->default(false)->index()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('perencanaan_kegiatan', function (Blueprint $table) {
            $table->dropIndex(['tampil_di_publik']);
            $table->dropColumn(['waktu_kegiatan', 'tampil_di_publik']);
        });
    }
};
