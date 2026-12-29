<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Employee\Models\Employee;
use Modules\Leave\Models\LeaveRequest;

class LateMarkDeduction extends Model
{
    protected $guarded = [];

    protected $casts = [
        'details' => 'array',
        'record_only' => 'boolean',
        'adjusted' => 'boolean',
        'casual_days' => 'float',
        'no_pay_days' => 'float',
        'applied_at' => 'datetime',
        'reverted_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function totalMarks(): int
    {
        return $this->late_marks + $this->missed_clockins;
    }

    public function isApplied(): bool
    {
        return $this->status === 'applied';
    }

    public function isReverted(): bool
    {
        return $this->status === 'reverted';
    }
}
