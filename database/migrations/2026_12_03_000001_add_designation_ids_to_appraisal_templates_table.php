<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisal_templates', function (Blueprint $table) {
            if (!Schema::hasColumn('appraisal_templates', 'designation_ids')) {
                $table->json('designation_ids')->nullable()->after('designation_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('appraisal_templates', function (Blueprint $table) {
            if (Schema::hasColumn('appraisal_templates', 'designation_ids')) {
                $table->dropColumn('designation_ids');
            }
        });
    }
};
