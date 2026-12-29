<?php

namespace App\Console\Commands\Bot;

use App\Models\CodigoVinculacion;
use App\Services\Bot\ActualizacionService;
use App\Services\Bot\ConversationManager;
use App\Services\Bot\VinculoService;
use Illuminate\Console\Command;

class CleanBotData extends Command
{
    protected $signature = 'bot:limpiar {--dias=7 : Días de retención de las actualizaciones procesadas}';

    protected $description = 'Elimina sesiones expiradas, códigos vencidos y actualizaciones antiguas del bot';

    public function handle(ActualizacionService $actualizaciones, ConversationManager $conversaciones): int
    {
        $actualizacionesEliminadas = $actualizaciones->limpiar(
            VinculoService::CANAL_TELEGRAM,
            max(1, (int) $this->option('dias'))
        );

        $sesionesEliminadas = $conversaciones->limpiarExpiradas();

        $codigosEliminados = CodigoVinculacion::query()
            ->where('expira_en', '<', now()->subDay())
            ->delete();

        $this->components->info(
            "Limpieza completada: {$actualizacionesEliminadas} actualizaciones, "
            ."{$sesionesEliminadas} sesiones y {$codigosEliminados} códigos eliminados."
        );

        return self::SUCCESS;
    }
}
