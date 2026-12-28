<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('absensi', 'terlambat')) {
            Schema::table('absensi', function (Blueprint $table) {
                $table->integer('terlambat')->nullable()->after('alpa');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('absensi', 'terlambat')) {
            Schema::table('absensi', function (Blueprint $table) {
                $table->dropColumn('terlambat');
            });
        }
    }
};
