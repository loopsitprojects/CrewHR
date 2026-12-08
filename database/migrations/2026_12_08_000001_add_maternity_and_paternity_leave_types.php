<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('leave_types')) {
            return;
        }

        $leaveTypes = [
            [
                'name' => 'Maternity Leave',
                'code' => 'MATERNITY',
                'days' => 84,
                'is_active' => true,
                'is_paid' => true,
                'description' => 'Paid leave for expectant and new mothers.',
            ],
            [
                'name' => 'Paternity Leave',
                'code' => 'PATERNITY',
                'days' => 7,
                'is_active' => true,
                'is_paid' => true,
                'description' => 'Paid leave for new fathers.',
            ],
        ];

        foreach ($leaveTypes as $type) {
            $existing = DB::table('leave_types')->where('code', $type['code'])->first();
            if (!$existing) {
                DB::table('leave_types')->insert(array_merge($type, [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('leave_types')) {
            DB::table('leave_types')->whereIn('code', ['MATERNITY', 'PATERNITY'])->delete();
        }
    }
};
