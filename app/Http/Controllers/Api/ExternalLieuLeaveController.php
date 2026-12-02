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

        $validated = $request->validate([
            'external_reference_id' => ['required', 'string', 'max:255'],
            'external_source' => ['nullable', 'string', 'max:100'],
            'employee_identifier' => ['required', 'string', 'max:255'],
            'worked_date' => ['required', 'date'],
            'check_in_time' => ['required', 'string'],
            'check_out_time' => ['required', 'string'],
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
