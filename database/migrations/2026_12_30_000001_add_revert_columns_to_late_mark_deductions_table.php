<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('late_mark_deductions', function (Blueprint $table) {
            if (!Schema::hasColumn('late_mark_deductions', 'reverted_at')) {
                // set when a Super Admin takes an applied deduction back (status "reverted")
                $table->timestamp('reverted_at')->nullable();
                $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('late_mark_deductions', function (Blueprint $table) {
            if (Schema::hasColumn('late_mark_deductions', 'reverted_by')) {
                $table->dropConstrainedForeignId('reverted_by');
                $table->dropColumn('reverted_at');
            }
        });
    }
};
