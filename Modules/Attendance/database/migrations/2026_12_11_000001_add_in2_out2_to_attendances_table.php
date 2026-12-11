<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (!Schema::hasColumn('attendances', 'clock_in_2')) {
                $table->dateTime('clock_in_2')->nullable()->after('clock_out');
            }
            if (!Schema::hasColumn('attendances', 'clock_out_2')) {
                $table->dateTime('clock_out_2')->nullable()->after('clock_in_2');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $cols = array_filter(['clock_in_2', 'clock_out_2'], fn ($c) => Schema::hasColumn('attendances', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
