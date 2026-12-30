<?php

namespace App\Console\Commands\Bot;

use App\Services\Bot\TelegramClient;
use Illuminate\Console\Command;

class SetTelegramWebhook extends Command
{
    protected $signature = 'bot:webhook:set
                            {url? : URL pública HTTPS del webhook}
                            {--drop-pending : Descartar las actualizaciones pendientes}';

    protected $description = 'Registra el webhook del bot de Telegram';

    public function handle(TelegramClient $telegram): int
    {
        if (! $telegram->tokenConfigurado()) {
            $this->components->error('Configura TELEGRAM_BOT_TOKEN antes de registrar el webhook.');

            return self::FAILURE;
        }

        $secreto = config('services.telegram.webhook_secret');

        if (! is_string($secreto) || $secreto === '') {
            $this->components->error('Configura TELEGRAM_WEBHOOK_SECRET antes de registrar el webhook.');

            return self::FAILURE;
        }

        $url = (string) ($this->argument('url') ?: route('webhooks.telegram'));

        if (! str_starts_with($url, 'https://')) {
            $this->components->error('Telegram exige una URL HTTPS para el webhook. Indícala como argumento.');

            return self::FAILURE;
        }

        if (! $telegram->setWebhook($url, $secreto, (bool) $this->option('drop-pending'))) {
            $this->components->error('No se pudo registrar el webhook. Revisa el log de la aplicación.');

            return self::FAILURE;
        }

        $this->components->info('Webhook registrado en '.$url);

        if (! $telegram->publicarComandos()) {
            $this->components->warn('No se pudieron publicar los comandos del bot. Revisa el log de la aplicación.');
        }

        return self::SUCCESS;
    }
}
