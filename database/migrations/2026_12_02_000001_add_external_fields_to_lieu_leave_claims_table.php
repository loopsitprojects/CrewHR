<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lieu_leave_claims')) {
            Schema::table('lieu_leave_claims', function (Blueprint $table) {
                if (!Schema::hasColumn('lieu_leave_claims', 'external_reference_id')) {
                    $table->string('external_reference_id')->nullable()->unique()->after('claim_number');
                }
                if (!Schema::hasColumn('lieu_leave_claims', 'external_source')) {
                    $table->string('external_source')->nullable()->after('external_reference_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lieu_leave_claims')) {
            Schema::table('lieu_leave_claims', function (Blueprint $table) {
                if (Schema::hasColumn('lieu_leave_claims', 'external_reference_id')) {
                    $table->dropUnique(['external_reference_id']);
                    $table->dropColumn('external_reference_id');
                }
                if (Schema::hasColumn('lieu_leave_claims', 'external_source')) {
                    $table->dropColumn('external_source');
                }
            });
        }
    }
};
