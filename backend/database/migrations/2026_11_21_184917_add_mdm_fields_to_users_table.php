<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('mdm_karyawan_id')
                ->nullable()
                ->unique()
                ->after('id');

            $table->unsignedBigInteger('unit_id')
                ->nullable()
                ->after('mdm_karyawan_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['mdm_karyawan_id']);
            $table->dropColumn(['mdm_karyawan_id', 'unit_id']);
        });
    }
};
