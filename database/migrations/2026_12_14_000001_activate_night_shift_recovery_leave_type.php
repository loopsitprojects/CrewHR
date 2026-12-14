<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leave_types')) {
            DB::table('leave_types')
                ->where('code', 'NIGHT_SHIFT_RECOVERY')
                ->update(['is_active' => true, 'updated_at' => now()]);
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
