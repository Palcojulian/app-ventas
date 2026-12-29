<?php

namespace App\Console\Commands\Usuarios;

use App\Actions\Usuarios\CreateUsuarioAction;
use App\Http\Requests\Usuarios\StoreUsuarioRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CrearAdmin extends Command
{
    protected $signature = 'usuarios:crear-admin {email : Correo del administrador}';

    protected $description = 'Crea el administrador inicial, o convierte en administrador a un usuario existente';

    public function handle(CreateUsuarioAction $crearUsuario): int
    {
        $email = (string) $this->argument('email');
        $usuario = User::query()->where('email', $email)->first();

        if ($usuario !== null) {
            $usuario->sincronizarRoles([...$usuario->roles()->pluck('nombre')->all(), 'admin']);
            $this->components->info("{$email} ya existía y ahora es administrador. Su contraseña no cambió.");

            return self::SUCCESS;
        }

        $datos = [
            'name' => $this->ask('Nombre'),
            'email' => $email,
            'password' => $this->secret('Contraseña (mínimo 8 caracteres)'),
            'roles' => ['admin'],
        ];

        $reglas = new StoreUsuarioRequest;
        $validador = Validator::make($datos, $reglas->rules(), $reglas->messages());

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        if ($this->secret('Repite la contraseña') !== $datos['password']) {
            $this->components->error('Las contraseñas no coinciden.');

            return self::FAILURE;
        }

        $crearUsuario->handle($datos);
        $this->components->info("Administrador {$email} creado.");

        return self::SUCCESS;
    }
}
