<?php

namespace App\Jobs;

use App\Services\ConfiguredEmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendConfiguredEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $deliveryId,
        public readonly ?int $submissionId = null
    ) {
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(ConfiguredEmailService $emails): void
    {
        $emails->deliver($this->deliveryId, $this->submissionId);
    }

    public function failed(Throwable $exception): void
    {
        app(ConfiguredEmailService::class)->markFailed($this->deliveryId, $exception);
    }
}
