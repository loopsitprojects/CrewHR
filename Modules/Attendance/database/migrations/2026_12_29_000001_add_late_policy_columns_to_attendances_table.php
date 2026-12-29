<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (!Schema::hasColumn('attendances', 'status_manual')) {
                // true when HR picked the status by hand: syncs and the late rules leave it alone
                $table->boolean('status_manual')->default(false);
            }
            if (!Schema::hasColumn('attendances', 'late_policy_result')) {
                // why the late-attendance rules gave this status: on_time, late_mark, half_day,
                // exempt_short, exempt_duty or exempt_concession (null when the rules were off)
                $table->string('late_policy_result', 32)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $cols = array_filter(['status_manual', 'late_policy_result'], fn ($c) => Schema::hasColumn('attendances', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
