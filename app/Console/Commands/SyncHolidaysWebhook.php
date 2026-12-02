<?php

namespace App\Console\Commands;

use Modules\Leave\Models\Holiday;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SyncHolidaysWebhook extends Command
{
    protected $signature = 'holidays:sync-webhook';
    protected $description = 'Push all existing holidays to the configured holiday webhook URL';

    public function handle(): int
    {
        $url = config('services.holiday_webhook.url');
        if (empty($url)) {
            $this->error('HOLIDAY_WEBHOOK_URL is not configured.');
            return self::FAILURE;
        }

        $holidays = Holiday::orderBy('date')->get()->map(fn ($h) => [
            'id' => $h->id,
            'name' => $h->name,
            'date' => $h->date instanceof \Carbon\CarbonInterface ? $h->date->format('Y-m-d') : (string) $h->date,
            'type' => $h->type,
            'category' => $h->category ?? null,
        ])->values()->all();

        $payload = [
            'event' => 'holiday.sync',
            'timestamp' => now()->toIso8601String(),
            'holidays' => $holidays,
        ];

        $json = json_encode($payload);
        $secret = (string) config('services.holiday_webhook.secret', '');
        $signature = $secret !== '' ? hash_hmac('sha256', $json, $secret) : '';

        $response = Http::withHeaders(array_filter([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Webhook-Event' => 'holiday.sync',
            'X-Webhook-Signature' => $signature ?: null,
        ]))->timeout(15)->withBody($json, 'application/json')->post($url);

        if ($response->successful()) {
            $this->info('Synced ' . count($holidays) . ' holidays to webhook.');
            return self::SUCCESS;
        }

        $this->error('Webhook returned status ' . $response->status());
        return self::FAILURE;
    }
}
