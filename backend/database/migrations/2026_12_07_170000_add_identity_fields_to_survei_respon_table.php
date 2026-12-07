<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survei_respon', function (Blueprint $table) {
            $table->string('peran_responden', 60)->nullable()->after('nama_responden');
            $table->string('kontak_responden', 120)->nullable()->after('peran_responden');
        });
    }

    public function down(): void
    {
        Schema::table('survei_respon', function (Blueprint $table) {
            $table->dropColumn(['peran_responden', 'kontak_responden']);
        });
    }
};
