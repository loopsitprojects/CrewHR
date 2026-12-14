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
            $empData = (array) $request->input('employee', []);
            $workData = (array) $request->input('work', []);

            $normalized = [
                'external_reference_id' => $request->input('reference_number'),
                'external_source' => $request->input('external_source', 'external_app'),
                'employee_identifier' => $empData['employee_number'] ?? $empData['email'] ?? $empData['id'] ?? null,
                'worked_date' => $workData['date'] ?? null,
                'status' => 'approved',
            ];

            if ($event === 'lieu_leave.entitled') {
                $lieuData = (array) $request->input('lieu_leave', []);
                $days = (float) ($lieuData['days'] ?? $request->input('lieu_leave_count', 1));
                $code = strtolower((string) ($lieuData['code'] ?? ''));
                $normalized['leave_type'] = 'LIEU';
                $normalized['credit_days'] = $days <= 0.5 ? 0.5 : 1.0;
                $normalized['duration_type'] = ($code === 'half' || $normalized['credit_days'] === 0.5) ? 'half_day' : 'full_day';
                $normalized['check_in_time'] = $workData['start_time'] ?? null;
                $normalized['check_out_time'] = $workData['finish_time'] ?? null;
                $normalized['reason'] = $lieuData['entitled'] ?? $lieuData['label'] ?? 'Lieu leave entitled';
            } elseif ($event === 'late_work.recovery') {
                $nsrData = (array) $request->input('late_work_recovery', []);
                $code = strtolower((string) ($nsrData['code'] ?? ''));
                $normalized['leave_type'] = 'NIGHT_SHIFT_RECOVERY';
                if ($code === '10am') {
                    $normalized['duration_type'] = '10am';
                    $normalized['credit_days'] = 0.125;
                } elseif ($code === '11am') {
                    $normalized['duration_type'] = '11am';
                    $normalized['credit_days'] = 0.25;
                } elseif (str_contains($code, 'half')) {
                    $normalized['duration_type'] = 'half_day';
                    $normalized['credit_days'] = 0.5;
                } elseif (str_contains($code, 'full')) {
                    $normalized['duration_type'] = 'full_day';
                    $normalized['credit_days'] = 1.0;
                } else {
                    $normalized['duration_type'] = $code ?: '10am';
                    $normalized['credit_days'] = 0.125;
                }
                $normalized['check_in_time'] = $workData['actual_clock_in'] ?? null;
                $normalized['check_out_time'] = $workData['actual_clock_out'] ?? null;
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
            'duration_type' => ['nullable', 'string', 'in:10am,11am,half_day,full_day,Half Day,Full Day'],
            'credit_days' => ['nullable', 'numeric', 'in:0.125,0.25,0.5,1,1.0'],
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
