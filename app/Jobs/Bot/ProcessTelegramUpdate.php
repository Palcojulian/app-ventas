<?php

namespace App\Jobs\Bot;

use App\Services\Bot\TelegramUpdateHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class ProcessTelegramUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 55;

    /**
     * @param  array<string, mixed>  $update
     */
    public function __construct(public array $update) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        $externalId = $this->externalId();

        if ($externalId === null) {
            return [];
        }

        return [
            (new WithoutOverlapping('telegram:'.$externalId))->releaseAfter(1)->expireAfter(60),
        ];
    }

    public function handle(TelegramUpdateHandler $handler): void
    {
        $handler->handle($this->update);
    }

    private function externalId(): ?string
    {
        $from = $this->update['message']['from'] ?? $this->update['callback_query']['from'] ?? null;

        return is_array($from) && isset($from['id']) ? (string) $from['id'] : null;
    }
}
