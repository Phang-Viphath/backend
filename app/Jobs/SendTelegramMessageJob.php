<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendTelegramMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(
        public string $botToken,
        public string $chatId,
        public string $message,
        public string $parseMode = 'HTML',
        public array $context = []
    ) {
    }

    public function handle(): void
    {
        if ($this->botToken === '' || $this->chatId === '') {
            return;
        }

        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$this->botToken}/sendMessage", [
                'chat_id' => $this->chatId,
                'text' => $this->message,
                'parse_mode' => $this->parseMode,
                'disable_web_page_preview' => true,
            ]);

            if ($response->successful()) {
                Log::info('Telegram notification sent via queue', $this->context);
                return;
            }

            Log::warning('Telegram notification failed in queue job', array_merge($this->context, [
                'status' => $response->status(),
                'body' => $response->json(),
            ]));
        } catch (\Throwable $e) {
            Log::warning('Exception in SendTelegramMessageJob: ' . $e->getMessage(), $this->context);
            throw $e;
        }
    }
}
