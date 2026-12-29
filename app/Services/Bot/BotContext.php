<?php

namespace App\Services\Bot;

use App\Models\User;

class BotContext
{
    public function __construct(
        public readonly string $canal,
        public readonly string $chatId,
        public readonly string $externalId,
        public readonly User $usuario,
        public readonly ?string $username = null,
        public readonly ?int $messageId = null,
        public readonly ?string $callbackId = null,
    ) {}
}
