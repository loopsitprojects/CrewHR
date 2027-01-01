<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (!Schema::hasColumn('employees', 'employment_status')) {
                // active | resigned. A resigned employee keeps all their records but can't sign in.
                $table->string('employment_status', 16)->default('active')->index();
                $table->date('resigned_on')->nullable();            // last working day
                $table->text('resignation_reason')->nullable();
                $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'employment_status')) {
                $table->dropConstrainedForeignId('deactivated_by');
                $table->dropColumn(['employment_status', 'resigned_on', 'resignation_reason']);
            }
        });
    }
};
