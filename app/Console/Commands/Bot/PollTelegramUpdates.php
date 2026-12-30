<?php

namespace App\Console\Commands\Bot;

use App\Jobs\Bot\ProcessTelegramUpdate;
use App\Services\Bot\ActualizacionService;
use App\Services\Bot\TelegramClient;
use App\Services\Bot\VinculoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PollTelegramUpdates extends Command
{
    protected $signature = 'bot:polling
                            {--once : Procesar solo las actualizaciones pendientes y salir}
                            {--timeout=25 : Segundos de espera por cada consulta}';

    protected $description = 'Obtiene las actualizaciones del bot de Telegram mediante long polling';

    private const CACHE_OFFSET = 'bot:telegram:offset';

    public function handle(TelegramClient $telegram, ActualizacionService $actualizaciones): int
    {
        if (! $telegram->tokenConfigurado()) {
            $this->components->error('Configura TELEGRAM_BOT_TOKEN antes de iniciar el polling.');

            return self::FAILURE;
        }

        $unaVez = (bool) $this->option('once');
        $timeout = $unaVez ? 0 : max(0, (int) $this->option('timeout'));
        $offset = $this->offsetInicial($actualizaciones);

        if (! $unaVez && ! $telegram->publicarComandos()) {
            $this->components->warn('No se pudieron publicar los comandos del bot. El polling continúa.');
        }

        do {
            $updates = $telegram->getUpdates($offset, $timeout);

            foreach ($updates as $update) {
                $updateId = (int) ($update['update_id'] ?? 0);

                if ($updateId === 0) {
                    continue;
                }

                $offset = $updateId + 1;
                Cache::forever(self::CACHE_OFFSET, $offset);

                if ($actualizaciones->registrar(VinculoService::CANAL_TELEGRAM, $updateId)) {
                    ProcessTelegramUpdate::dispatch($update);
                }
            }

            if ($updates === [] && ! $unaVez) {
                sleep(1);
            }
        } while (! $unaVez);

        return self::SUCCESS;
    }

    private function offsetInicial(ActualizacionService $actualizaciones): int
    {
        $offset = Cache::get(self::CACHE_OFFSET);

        if (is_int($offset)) {
            return $offset;
        }

        $ultimo = $actualizaciones->ultimoUpdateId(VinculoService::CANAL_TELEGRAM);

        return $ultimo === null ? 0 : $ultimo + 1;
    }
}
