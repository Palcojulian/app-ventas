<?php

namespace App\Services\Bot;

use App\Exceptions\Bot\ChatVinculadoException;
use App\Exceptions\Bot\CodigoVinculacionInvalidoException;
use App\Models\CodigoVinculacion;
use App\Models\LogSistema;
use App\Models\User;
use App\Models\VinculoBot;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class VinculoService
{
    public const CANAL_TELEGRAM = 'telegram';

    private const VIGENCIA_MINUTOS = 10;

    private const LONGITUD_CODIGO = 8;

    private const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * @return array{codigo: string, expira_en: CarbonInterface, bot_username: string|null, enlace: string|null}
     */
    public function generarCodigo(User $usuario): array
    {
        return DB::transaction(function () use ($usuario): array {
            CodigoVinculacion::query()
                ->where('id_usuario', $usuario->id)
                ->where('canal', self::CANAL_TELEGRAM)
                ->whereNull('usado_en')
                ->delete();

            $codigo = $this->generarCodigoAleatorio();
            $expiraEn = now()->addMinutes(self::VIGENCIA_MINUTOS);

            CodigoVinculacion::create([
                'id_usuario' => $usuario->id,
                'canal' => self::CANAL_TELEGRAM,
                'codigo_hash' => $this->hash($codigo),
                'expira_en' => $expiraEn,
            ]);

            $botUsername = config('services.telegram.bot_username');
            $botUsername = is_string($botUsername) && $botUsername !== '' ? $botUsername : null;

            return [
                'codigo' => $codigo,
                'expira_en' => $expiraEn,
                'bot_username' => $botUsername,
                'enlace' => $botUsername === null ? null : 'https://t.me/'.$botUsername.'?start='.$codigo,
            ];
        });
    }

    /**
     * @return Collection<int, VinculoBot>
     */
    public function listar(User $usuario): Collection
    {
        return VinculoBot::query()
            ->where('id_usuario', $usuario->id)
            ->orderByDesc('vinculado_en')
            ->get();
    }

    public function desvincular(User $usuario, int $idVinculo): bool
    {
        $vinculo = VinculoBot::query()
            ->where('id_usuario', $usuario->id)
            ->whereKey($idVinculo)
            ->first();

        if ($vinculo === null) {
            return false;
        }

        DB::transaction(function () use ($vinculo, $usuario): void {
            $vinculo->delete();

            LogSistema::create([
                'id_usuario' => $usuario->id,
                'accion' => 'bot_vinculo_eliminado',
                'descripcion' => 'Vínculo de '.$vinculo->canal.' eliminado desde el cliente web.',
            ]);
        });

        return true;
    }

    public function vincular(string $canal, string $externalId, ?string $username, string $codigo): VinculoBot
    {
        $codigoNormalizado = strtoupper(preg_replace('/\s+/', '', $codigo) ?? '');

        $registro = CodigoVinculacion::query()
            ->with('usuario')
            ->vigente()
            ->where('canal', $canal)
            ->where('codigo_hash', $this->hash($codigoNormalizado))
            ->first();

        if ($registro === null || ! Gate::forUser($registro->usuario)->allows('bot.vincular')) {
            throw new CodigoVinculacionInvalidoException;
        }

        return DB::transaction(function () use ($registro, $canal, $externalId, $username): VinculoBot {
            $existente = VinculoBot::query()
                ->where('canal', $canal)
                ->where('external_id', $externalId)
                ->lockForUpdate()
                ->first();

            if ($existente !== null && $existente->id_usuario !== $registro->id_usuario) {
                throw new ChatVinculadoException;
            }

            $registro->update(['usado_en' => now()]);

            $vinculo = $existente ?? new VinculoBot([
                'id_usuario' => $registro->id_usuario,
                'canal' => $canal,
                'external_id' => $externalId,
                'vinculado_en' => now(),
            ]);

            $vinculo->username = $username;
            $vinculo->ultimo_uso_en = now();
            $vinculo->save();

            LogSistema::create([
                'id_usuario' => $registro->id_usuario,
                'accion' => 'bot_vinculo_creado',
                'descripcion' => 'Cuenta vinculada a '.$canal.' (external_id '.$externalId.').',
            ]);

            return $vinculo;
        });
    }

    private function generarCodigoAleatorio(): string
    {
        $codigo = '';

        for ($i = 0; $i < self::LONGITUD_CODIGO; $i++) {
            $codigo .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        }

        return $codigo;
    }

    private function hash(string $codigo): string
    {
        return hash('sha256', $codigo);
    }
}
