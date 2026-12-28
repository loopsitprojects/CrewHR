<?php

namespace Modules\Leave\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LieuLeaveClaim extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'worked_date' => 'date',
        'approved_at' => 'datetime',
        'expires_at' => 'datetime',
        'hours_worked' => 'decimal:2',
        'credit_days' => 'decimal:2',
        'is_used' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(\Modules\Employee\Models\Employee::class);
    }

    public function managerEmployee()
    {
        return $this->belongsTo(\Modules\Employee\Models\Employee::class, 'manager_employee_id');
    }

    public function leaveRequest()
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    /**
     * Days this claim is worth. Views read it as days_earned; it is stored as credit_days.
     */
    public function getDaysEarnedAttribute(): float
    {
        return (float) $this->credit_days;
    }

    /**
     * Night Shift Recovery claims (late work recoveries), as opposed to weekend/holiday lieu leave.
     */
    public function scopeNightRecovery($query)
    {
        return $query->where(fn ($q) => $q->where('reason', 'like', '%night%')
            ->orWhere('reason', 'like', '%recovery%')
            ->orWhere('claim_number', 'like', 'NSR-%'));
    }

    public function scopeLieuOnly($query)
    {
        return $query->where(fn ($q) => $q->whereNull('reason')->orWhere(fn ($sq) => $sq
            ->where('reason', 'not like', '%night%')
            ->where('reason', 'not like', '%recovery%')))
            ->where('claim_number', 'not like', 'NSR-%');
    }

    /**
     * Card figures for one employee. Available: approved and not yet used (expired and cancelled
     * claims are not available). Used: taken through a leave request.
     * Lieu leave is counted in days; Night Shift Recovery in claims ("slots").
     *
     * @return array{available: float|int, used: float|int, pct: int}
     */
    public static function summaryFor(int $employeeId, bool $nightRecovery): array
    {
        $claims = static::where('employee_id', $employeeId)
            ->whereNotIn('status', ['Cancelled', 'Canceled'])
            ->when($nightRecovery, fn ($q) => $q->nightRecovery(), fn ($q) => $q->lieuOnly())
            ->get();

        $isUsed = fn (self $c) => $c->leave_request_id !== null || $c->is_used;
        $availableClaims = $claims->filter(fn (self $c) => $c->status === 'Approved' && !$isUsed($c));
        $usedClaims = $claims->filter($isUsed);

        $available = $nightRecovery ? $availableClaims->count() : round($availableClaims->sum(fn (self $c) => $c->days_earned), 2);
        $used = $nightRecovery ? $usedClaims->count() : round($usedClaims->sum(fn (self $c) => $c->days_earned), 2);
        $total = $available + $used;

        return ['available' => $available, 'used' => $used, 'pct' => $total > 0 ? (int) round(($available / $total) * 100) : 0];
    }
}
