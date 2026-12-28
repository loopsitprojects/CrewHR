<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Leave\Services\ExternalLieuLeaveService;

class ExternalLieuLeaveController extends Controller
{
    public function __construct(
        protected ExternalLieuLeaveService $externalLieuLeaveService
    ) {}

    public function allocate(Request $request): JsonResponse
    {
        $configuredToken = config('services.external_lieu.token');
        if ($configuredToken) {
            $providedToken = $request->bearerToken();
            if (!$providedToken || !hash_equals($configuredToken, $providedToken)) {
                return response()->json(['message' => 'Unauthorized.'], 401);
            }
        }

        if ($request->has('event')) {
            $event = (string) $request->input('event');

            // Test pings from the CRM settings page carry real references; never save them.
            if (str_ends_with($event, '.test') || $request->boolean('test')) {
                return response()->json(['message' => 'Test webhook received; nothing was saved.', 'event' => $event], 200);
            }

            $empData = (array) $request->input('employee', []);
            $workData = (array) $request->input('work', []);

            $normalized = [
                'external_reference_id' => $request->input('reference_number'),
                'external_source' => $request->input('external_source', 'external_app'),
                'employee_identifier' => $empData['employee_number'] ?? $empData['email'] ?? $empData['id'] ?? null,
                'worked_date' => $workData['date'] ?? null,
                'status' => 'approved',
                'is_update' => in_array($event, ['lieu_leave.updated', 'late_work.recovery_updated'], true),
                // Actual fingerprint times when the CRM has them, else the requested times.
                'check_in_time' => $workData['actual_clock_in'] ?? $workData['start_time'] ?? null,
                'check_out_time' => $workData['actual_clock_out'] ?? $workData['finish_time'] ?? null,
                'approved_at' => $request->input('approval.approved_at'),
            ];

            if (in_array($event, ['lieu_leave.entitled', 'lieu_leave.updated'], true)) {
                $lieuData = (array) $request->input('lieu_leave', []);
                $code = strtolower((string) ($lieuData['code'] ?? ''));
                $days = (float) ($lieuData['days'] ?? $request->input('lieu_leave_count', 0));
                [$normalized['credit_days'], $normalized['duration_type']] = match (true) {
                    $code === 'half' => [0.5, 'half_day'],
                    $code === 'full' => [1.0, 'full_day'],
                    $code === 'one_and_half' => [1.5, 'one_and_half_day'],
                    $days >= 1.5 => [1.5, 'one_and_half_day'],
                    $days >= 1.0 => [1.0, 'full_day'],
                    $days > 0 => [0.5, 'half_day'],
                    default => [0.0, 'ineligible'], // a correction down to nothing
                };
                $normalized['leave_type'] = 'LIEU';
                $normalized['hours_worked'] = $workData['duration_hours'] ?? null;
                $normalized['approved_by'] = $request->input('approval.approved_by');
                $normalized['reason'] = $lieuData['entitled'] ?? $lieuData['label'] ?? 'Lieu leave entitled';
            } elseif (in_array($event, ['late_work.recovery', 'late_work.recovery_updated'], true)) {
                $nsrData = (array) $request->input('late_work_recovery', []);
                $normalized['leave_type'] = 'NIGHT_SHIFT_RECOVERY';

                if (($nsrData['format'] ?? '') === 'hours' || isset($nsrData['recovery_hours'])) {
                    // Recovery sent as hours off: 8 hours make one day.
                    $hours = (float) ($nsrData['recovery_hours'] ?? 0);
                    $normalized['credit_days'] = $hours > 0 ? round($hours / 8, 4) : 0.0;
                    $normalized['duration_type'] = $hours > 0 ? 'hours_' . str_replace('.', '_', (string) $hours) : 'normal';
                } else {
                    $code = strtolower((string) ($nsrData['code'] ?? ''));
                    [$normalized['credit_days'], $normalized['duration_type']] = match (true) {
                        $code === '10am' => [0.125, '10am'],
                        $code === '11am' => [0.25, '11am'],
                        str_contains($code, 'half') => [0.5, 'half_day'],
                        str_contains($code, 'full') => [1.0, 'full_day'],
                        default => [0.0, 'normal'], // back to a normal start: nothing owed
                    };
                }

                $normalized['approved_by'] = $nsrData['approved_by'] ?? null;
                $normalized['reason'] = trim('Night Shift Recovery: ' . ($nsrData['label'] ?? $nsrData['time_to_report'] ?? ''));
            }

            $request->merge($normalized);
        }

        $validated = $request->validate([
            'external_reference_id' => ['required', 'string', 'max:255'],
            'external_source' => ['nullable', 'string', 'max:100'],
            'leave_type' => ['nullable', 'string', 'in:LIEU,NIGHT_SHIFT_RECOVERY'],
            'employee_identifier' => ['required', 'string', 'max:255'],
            'worked_date' => ['nullable', 'date'],
            'duration_type' => ['nullable', 'string', 'regex:/^(10am|11am|half_day|full_day|one_and_half_day|ineligible|normal|hours_[0-9_]+|Half Day|Full Day)$/'],
            'credit_days' => ['nullable', 'numeric', 'min:0', 'max:1.5'],
            'hours_worked' => ['nullable', 'numeric', 'min:0', 'max:48'],
            'is_update' => ['nullable', 'boolean'],
            'check_in_time' => ['nullable', 'string'],
            'check_out_time' => ['nullable', 'string'],
            'status' => ['required', 'string', 'in:approved,Approved,APPROVED'],
            'approved_by' => ['nullable', 'string', 'max:255'],
            'approved_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->externalLieuLeaveService->allocateFromExternal($validated);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (($result['type'] ?? null) === 'working_late_concession') {
            return response()->json([
                'message' => 'Working-day late concession applied (overrides organizational grace period).',
                'type' => 'working_late_concession',
                'data' => $result['concession'],
            ], 200);
        }

        if (($result['type'] ?? null) === 'skipped') {
            return response()->json(['message' => $result['message']], 200);
        }

        if (($result['type'] ?? null) === 'updated' || ($result['type'] ?? null) === 'cancelled') {
            return response()->json([
                'message' => $result['type'] === 'cancelled'
                    ? 'Claim cancelled: the corrected entitlement is zero.'
                    : 'Claim updated to the corrected entitlement.',
                'type' => $result['type'],
                'data' => [
                    'claim_number' => $result['claim']->claim_number,
                    'external_reference_id' => $result['claim']->external_reference_id,
                    'credit_days' => (float) $result['claim']->credit_days,
                    'hours_worked' => (float) $result['claim']->hours_worked,
                    'duration_type' => $result['claim']->duration_type,
                    'status' => $result['claim']->status,
                ],
            ], 200);
        }

        $statusCode = $result['already_processed'] ? 200 : 201;

        return response()->json([
            'message' => $result['already_processed']
                ? 'Lieu leave already allocated for this external reference.'
                : 'Lieu leave allocated successfully.',
            'data' => [
                'claim_number' => $result['claim']->claim_number,
                'external_reference_id' => $result['claim']->external_reference_id,
                'employee_id' => $result['claim']->employee_id,
                'worked_date' => $result['claim']->worked_date->toDateString(),
                'hours_worked' => (float) $result['claim']->hours_worked,
                'credit_days' => (float) $result['claim']->credit_days,
                'duration_type' => $result['claim']->duration_type,
                'status' => $result['claim']->status,
            ],
        ], $statusCode);
    }
}
