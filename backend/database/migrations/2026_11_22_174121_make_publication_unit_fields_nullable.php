<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_pengaju_id')
                ->nullable()
                ->change();

            $table->unsignedBigInteger('cakupan_unit_id')
                ->nullable()
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_pengaju_id')
                ->nullable(false)
                ->change();

            $table->unsignedBigInteger('cakupan_unit_id')
                ->nullable(false)
                ->change();
        });
    }
};
