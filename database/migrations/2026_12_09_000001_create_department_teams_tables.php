<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('department_teams')) {
            Schema::create('department_teams', function (Blueprint $table) {
                $table->id();
                $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
                $table->string('name');
                $table->foreignId('manager_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('department_team_members')) {
            Schema::create('department_team_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('department_team_id')->constrained('department_teams')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['department_team_id', 'employee_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('department_team_members');
        Schema::dropIfExists('department_teams');
    }
};
