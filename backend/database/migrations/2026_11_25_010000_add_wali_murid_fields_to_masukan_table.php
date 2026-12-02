<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('masukan', function (Blueprint $table) {
            $table->string('tiket_wali_murid_id', 100)->nullable()->unique()->after('interaksi_id');
            $table->string('nama_pengirim')->nullable()->after('sumber_masukan');
            $table->string('kontak_pengirim', 100)->nullable()->after('nama_pengirim');
        });
    }

    public function down(): void
    {
        Schema::table('masukan', function (Blueprint $table) {
            $table->dropUnique(['tiket_wali_murid_id']);
            $table->dropColumn(['tiket_wali_murid_id', 'nama_pengirim', 'kontak_pengirim']);
        });
    }
};
