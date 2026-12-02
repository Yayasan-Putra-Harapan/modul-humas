<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->string('cakupan_boarding', 30)->nullable()->after('cakupan_unit_id');
            $table->json('cakupan_unit_ids')->nullable()->after('cakupan_boarding');
        });
    }

    public function down(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->dropColumn(['cakupan_boarding', 'cakupan_unit_ids']);
        });
    }
};
