<?php

namespace App\Jobs;

use App\Services\PasswordResetService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessPasswordResetRequestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Automatic retries on transient SMTP/network failures.
     */
    public int $tries = 3;

    /**
     * Exponential retry backoff in seconds.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public int $timeout = 30;

    public function __construct(
        public readonly string $normalizedEmail,
        public readonly ?string $ip = null
    ) {
        $this->onQueue('emails');
    }

    public function handle(): void
    {
        PasswordResetService::issueAndDeliver(
            $this->normalizedEmail,
            $this->ip,
            throwOnMailFailure: !app()->environment('testing')
        );
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessPasswordResetRequestJob permanently failed after retries', [
            'email_hash' => hash('sha256', $this->normalizedEmail),
            'error' => mb_substr($exception->getMessage(), 0, 300),
        ]);
    }
}
