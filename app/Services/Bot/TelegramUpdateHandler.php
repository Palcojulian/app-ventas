<?php

namespace App\Services\Bot;

use App\Exceptions\Bot\ChatVinculadoException;
use App\Exceptions\Bot\CodigoVinculacionInvalidoException;
use App\Models\User;
use App\Services\Bot\Flows\ConsultarStockFlow;
use App\Services\Bot\Flows\ListarVentasFlow;
use App\Services\Bot\Flows\MenuFlow;
use App\Services\Bot\Flows\RegistrarVentaFlow;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class TelegramUpdateHandler
{
    private const CANAL = VinculoService::CANAL_TELEGRAM;

    private const INTENTOS_VINCULACION = 5;

    private const BLOQUEO_VINCULACION_SEGUNDOS = 900;

    private const SALUDOS = ['hola', 'buenas', 'buenos dias', 'buenas tardes', 'buenas noches', 'menu', 'inicio'];

    private const CONTENIDOS_NO_SOPORTADOS = [
        'animation', 'audio', 'contact', 'document', 'location', 'sticker', 'video', 'video_note', 'voice',
    ];

    private const MENSAJE_SIN_PERMISOS = 'Tu usuario no tiene permisos para usar este bot.';

    public function __construct(
        private TelegramClient $telegram,
        private IdentityResolver $identidades,
        private VinculoService $vinculos,
        private ConversationManager $conversaciones,
        private FlowRegistry $flujos,
        private MenuFlow $menu,
        private ConsultarStockFlow $consultarStock,
        private RegistrarVentaFlow $registrarVenta,
    ) {}

    /**
     * @param  array<string, mixed>  $update
     */
    public function handle(array $update): void
    {
        if (isset($update['message']) && is_array($update['message'])) {
            $this->manejarMensaje($update['message']);

            return;
        }

        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            $this->manejarCallback($update['callback_query']);
        }
    }

    /**
     * @param  array<string, mixed>  $mensaje
     */
    private function manejarMensaje(array $mensaje): void
    {
        $chat = $mensaje['chat'] ?? [];
        $chatId = (string) ($chat['id'] ?? '');
        $from = $mensaje['from'] ?? [];
        $externalId = (string) ($from['id'] ?? '');
        $texto = trim((string) ($mensaje['text'] ?? ''));
        $foto = $this->idFoto($mensaje);

        if ($chatId === '' || $externalId === '') {
            return;
        }

        if (($chat['type'] ?? '') !== 'private') {
            $this->telegram->sendMessage($chatId, 'Este bot solo funciona en un chat privado.');

            return;
        }

        if ($texto === '' && $foto === null) {
            if (array_intersect(self::CONTENIDOS_NO_SOPORTADOS, array_keys($mensaje)) !== []) {
                $this->telegram->sendMessage($chatId, 'Por ahora solo entiendo mensajes de texto y fotos de productos. Usa /menu para ver las opciones.');
            }

            return;
        }

        $username = isset($from['username']) ? (string) $from['username'] : null;
        $comando = Str::lower(Str::before(Str::before($texto, ' '), '@'));
        $argumentos = preg_split('/\s+/', $texto, 2);

        if ($comando === '/start' || $comando === '/vincular') {
            $this->manejarVinculacion($chatId, $externalId, $username, isset($argumentos[1]) ? trim($argumentos[1]) : '');

            return;
        }

        $vinculo = $this->identidades->resolver(self::CANAL, $externalId);

        if ($vinculo === null) {
            $this->telegram->sendMessage($chatId, $this->mensajeNoVinculado());

            return;
        }

        $usuario = $vinculo->usuario;

        if (! $this->puedeUsarBot($usuario)) {
            $this->telegram->sendMessage($chatId, self::MENSAJE_SIN_PERMISOS);

            return;
        }

        $this->identidades->registrarUso($vinculo, $username);
        $contexto = new BotContext(self::CANAL, $chatId, $externalId, $usuario, $username);

        if ($foto !== null) {
            $this->manejarFoto($contexto, $foto);

            return;
        }

        if (str_starts_with($texto, '/')) {
            $this->manejarComando($contexto, $comando);

            return;
        }

        $flujo = $this->flujoEnCurso($contexto);

        if ($flujo === null) {
            $this->manejarTextoLibre($contexto, $texto);

            return;
        }

        $flujo->alRecibirTexto($contexto, $texto);
    }

    /**
     * Operación que espera una respuesta. El listado de ventas solo usa botones, así que no cuenta.
     */
    private function flujoEnCurso(BotContext $contexto): ?BotFlow
    {
        $sesion = $this->conversaciones->obtener($contexto->canal, $contexto->externalId);
        $flujo = $sesion === null ? null : $this->flujos->porPrefijo((string) $sesion->flujo);

        return $flujo instanceof ListarVentasFlow ? null : $flujo;
    }

    /**
     * Telegram envía la foto en varios tamaños, del menor al mayor.
     *
     * @param  array<string, mixed>  $mensaje
     */
    private function idFoto(array $mensaje): ?string
    {
        $tamanos = $mensaje['photo'] ?? null;
        $id = is_array($tamanos) && $tamanos !== [] ? ($tamanos[array_key_last($tamanos)]['file_id'] ?? null) : null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Sin una operación en curso, la foto comienza una venta.
     */
    private function manejarFoto(BotContext $contexto, string $fileId): void
    {
        ($this->flujoEnCurso($contexto) ?? $this->registrarVenta)->alRecibirFoto($contexto, $fileId);
    }

    /**
     * Sin una operación que espere texto, lo interpreta como la búsqueda de un producto.
     */
    private function manejarTextoLibre(BotContext $contexto, string $texto): void
    {
        $esBusqueda = mb_strlen($texto) >= 2
            && preg_match('/\p{L}/u', $texto) === 1
            && ! in_array(trim(Str::lower(Str::ascii($texto)), ' .,!?'), self::SALUDOS, true);

        if (! $esBusqueda) {
            $this->menu->mostrar($contexto);

            return;
        }

        if (! $this->consultarStock->buscarDirecto($contexto, $texto)) {
            $this->menu->mostrar($contexto, $this->consultarStock->mensajeSinResultados($texto));
        }
    }

    /**
     * @param  array<string, mixed>  $callback
     */
    private function manejarCallback(array $callback): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $chat = $callback['message']['chat'] ?? [];
        $chatId = (string) ($chat['id'] ?? '');
        $from = $callback['from'] ?? [];
        $externalId = (string) ($from['id'] ?? '');
        $messageId = (int) ($callback['message']['message_id'] ?? 0);
        $data = (string) ($callback['data'] ?? '');

        if ($callbackId === '' || $chatId === '' || $externalId === '') {
            return;
        }

        $this->telegram->answerCallbackQuery($callbackId);

        if (($chat['type'] ?? '') !== 'private') {
            return;
        }

        $vinculo = $this->identidades->resolver(self::CANAL, $externalId);

        if ($vinculo === null) {
            $this->telegram->sendMessage($chatId, $this->mensajeNoVinculado());

            return;
        }

        $usuario = $vinculo->usuario;

        if (! $this->puedeUsarBot($usuario)) {
            $this->telegram->sendMessage($chatId, self::MENSAJE_SIN_PERMISOS);

            return;
        }

        $username = isset($from['username']) ? (string) $from['username'] : null;
        $this->identidades->registrarUso($vinculo, $username);

        $contexto = new BotContext(self::CANAL, $chatId, $externalId, $usuario, $username, $messageId, $callbackId);
        [$prefijo, $accion] = array_pad(explode(':', $data, 2), 2, '');

        if ($prefijo === 'menu') {
            $this->manejarMenu($contexto, $accion);

            return;
        }

        $flujo = $this->flujos->porPrefijo($prefijo);

        if ($flujo === null) {
            $this->menu->mostrar($contexto);

            return;
        }

        $flujo->alRecibirCallback($contexto, $accion);
    }

    private function manejarVinculacion(string $chatId, string $externalId, ?string $username, string $codigo): void
    {
        if ($codigo === '') {
            $vinculo = $this->identidades->resolver(self::CANAL, $externalId);

            if ($vinculo === null) {
                $this->telegram->sendMessage($chatId, $this->mensajeNoVinculado());

                return;
            }

            if (! $this->puedeUsarBot($vinculo->usuario)) {
                $this->telegram->sendMessage($chatId, self::MENSAJE_SIN_PERMISOS);

                return;
            }

            $this->menu->mostrar(new BotContext(self::CANAL, $chatId, $externalId, $vinculo->usuario, $username));

            return;
        }

        $claveIntentos = 'bot:vinculacion:'.$externalId;

        if (RateLimiter::tooManyAttempts($claveIntentos, self::INTENTOS_VINCULACION)) {
            $this->telegram->sendMessage($chatId, 'Demasiados intentos fallidos. Espera unos minutos e inténtalo de nuevo.');

            return;
        }

        try {
            $vinculo = $this->vinculos->vincular(self::CANAL, $externalId, $username, $codigo);
        } catch (CodigoVinculacionInvalidoException) {
            RateLimiter::hit($claveIntentos, self::BLOQUEO_VINCULACION_SEGUNDOS);
            $this->telegram->sendMessage($chatId, 'El código no es válido o ya expiró. Genera uno nuevo desde el cliente web.');

            return;
        } catch (ChatVinculadoException $e) {
            $this->telegram->sendMessage($chatId, e($e->getMessage()));

            return;
        }

        RateLimiter::clear($claveIntentos);
        $this->telegram->sendMessage($chatId, '✅ Cuenta vinculada correctamente.');
        $this->menu->mostrar(new BotContext(self::CANAL, $chatId, $externalId, $vinculo->usuario, $username));
    }

    private function manejarComando(BotContext $contexto, string $comando): void
    {
        match ($comando) {
            '/menu' => $this->volverAlMenu($contexto),
            '/stock', '/venta', '/ventas' => $this->manejarMenu($contexto, Str::after($comando, '/')),
            '/cancelar' => $this->cancelar($contexto),
            '/ayuda' => $this->telegram->sendMessage($contexto->chatId, $this->ayuda(), MenuFlow::teclado()),
            default => $this->telegram->sendMessage(
                $contexto->chatId,
                'Comando no reconocido. Usa /ayuda para ver los comandos disponibles.',
                MenuFlow::teclado()
            ),
        };
    }

    private function manejarMenu(BotContext $contexto, string $accion): void
    {
        match ($accion) {
            'stock', 'ventas', 'venta' => $this->flujos->iniciar($accion === 'venta' ? 'rv' : $accion, $contexto),
            'ayuda' => $this->telegram->sendMessage($contexto->chatId, $this->ayuda(), MenuFlow::teclado()),
            default => $this->volverAlMenu($contexto),
        };
    }

    private function volverAlMenu(BotContext $contexto): void
    {
        $this->conversaciones->finalizar($contexto->canal, $contexto->externalId);
        $this->menu->mostrar($contexto);
    }

    private function puedeUsarBot(User $usuario): bool
    {
        return Gate::forUser($usuario)->allows('bot.vincular');
    }

    private function cancelar(BotContext $contexto): void
    {
        $this->conversaciones->finalizar($contexto->canal, $contexto->externalId);
        $this->telegram->sendMessage($contexto->chatId, 'Operación cancelada.', MenuFlow::teclado());
    }

    private function mensajeNoVinculado(): string
    {
        return "🔒 <b>Cuenta no vinculada</b>\n\n"
            ."Para usar este bot:\n"
            ."1. Ingresa al cliente web.\n"
            ."2. Genera un código de vinculación desde tu perfil.\n"
            .'3. Envíame el código con el comando <code>/vincular CODIGO</code>';
    }

    private function ayuda(): string
    {
        $comandos = collect(TelegramClient::COMANDOS)
            ->map(fn (string $descripcion, string $comando): string => "/{$comando} — ".Str::lcfirst($descripcion))
            ->implode("\n");

        return "❓ <b>Ayuda</b>\n\n{$comandos}\n\n"
            .'También puedes escribir directamente el nombre o código de un producto para ver su cantidad disponible, o enviar una foto del producto para venderlo. '
            .'Las ventas se registran con los precios de catálogo.';
    }
}
