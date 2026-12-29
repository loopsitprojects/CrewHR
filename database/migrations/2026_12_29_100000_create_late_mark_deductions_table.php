<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per employee per month: the late marks counted under the Late Attendance
        // policy and the deduction worked out from them, reviewed by HR before it is applied.
        Schema::create('late_mark_deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('late_marks')->default(0);       // late arrivals 9:31–10:30
            $table->unsignedSmallInteger('missed_clockins')->default(0);  // §6: no clock-in, not reported
            $table->unsignedSmallInteger('half_days')->default(0);        // arrived after 10:30
            $table->unsignedSmallInteger('short_leaves')->default(0);
            $table->decimal('casual_days', 6, 2)->default(0);
            $table->decimal('no_pay_days', 6, 2)->default(0);
            $table->json('details')->nullable();                          // the dates behind each count
            $table->boolean('record_only')->default(false);               // §8 first month: no deduction
            $table->boolean('adjusted')->default(false);                  // HR changed the deduction
            $table->text('note')->nullable();
            $table->string('status', 16)->default('draft');               // draft | applied
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'year', 'month']);
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('leave_requests', 'late_mark_deduction_id')) {
                // set on leave the system recorded to apply a late-mark deduction
                $table->foreignId('late_mark_deduction_id')->nullable()->constrained('late_mark_deductions')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            if (Schema::hasColumn('leave_requests', 'late_mark_deduction_id')) {
                $table->dropConstrainedForeignId('late_mark_deduction_id');
            }
        });
        Schema::dropIfExists('late_mark_deductions');
    }
};
