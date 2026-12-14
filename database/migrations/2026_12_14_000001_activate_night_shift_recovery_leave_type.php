<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leave_types')) {
            DB::table('leave_types')->updateOrInsert(
                ['code' => 'NIGHT_SHIFT_RECOVERY'],
                [
                    'name' => 'Night Shift Recovery',
                    'days' => 0,
                    'is_active' => true,
                    'is_paid' => true,
                    'description' => 'Late stay concession for working late at night, subject to HOD approval.',
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_types')) {
            DB::table('leave_types')
                ->where('code', 'NIGHT_SHIFT_RECOVERY')
                ->update(['is_active' => false, 'updated_at' => now()]);
        }
    }
};
