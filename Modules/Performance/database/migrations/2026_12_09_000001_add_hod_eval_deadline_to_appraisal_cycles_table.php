<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisal_cycles', function (Blueprint $table) {
            if (!Schema::hasColumn('appraisal_cycles', 'hod_eval_deadline')) {
                $table->date('hod_eval_deadline')->nullable()->after('manager_eval_deadline');
            }
        });
    }

    public function down(): void
    {
        Schema::table('appraisal_cycles', function (Blueprint $table) {
            if (Schema::hasColumn('appraisal_cycles', 'hod_eval_deadline')) {
                $table->dropColumn('hod_eval_deadline');
            }
        });
    }
};
