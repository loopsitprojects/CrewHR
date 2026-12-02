<?php

namespace App\Observers;

use Modules\Leave\Models\Holiday;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HolidayObserver
{
    public function created(Holiday $holiday): void
    {
        $this->dispatch('holiday.created', $holiday);
    }

    public function updated(Holiday $holiday): void
    {
        $this->dispatch('holiday.updated', $holiday);
    }

    public function deleted(Holiday $holiday): void
    {
        $this->dispatch('holiday.deleted', $holiday);
    }

    protected function dispatch(string $event, Holiday $holiday): void
    {
        $url = config('services.holiday_webhook.url');
        if (empty($url)) {
            return;
        }

        $payload = [
            'event' => $event,
            'timestamp' => now()->toIso8601String(),
            'holiday' => [
                'id' => $holiday->id,
                'name' => $holiday->name,
                'date' => $holiday->date instanceof \Carbon\CarbonInterface
                    ? $holiday->date->format('Y-m-d')
                    : (string) $holiday->date,
                'type' => $holiday->type,
                'category' => $holiday->category ?? null,
            ],
        ];

        $json = json_encode($payload);
        $secret = (string) config('services.holiday_webhook.secret', '');
        $signature = $secret !== '' ? hash_hmac('sha256', $json, $secret) : '';

        try {
            Http::withHeaders(array_filter([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Webhook-Event' => $event,
                'X-Webhook-Signature' => $signature ?: null,
            ]))->timeout(10)->withBody($json, 'application/json')->post($url);
        } catch (\Throwable $e) {
            Log::warning('Holiday webhook delivery failed: ' . $e->getMessage(), [
                'event' => $event,
                'holiday_id' => $holiday->id,
            ]);
        }
    }
}
