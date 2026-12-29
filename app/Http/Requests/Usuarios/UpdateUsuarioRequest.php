<?php

namespace App\Http\Requests\Usuarios;

use Closure;
use Illuminate\Validation\Rule;

class UpdateUsuarioRequest extends StoreUsuarioRequest
{
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            ...parent::rules(),
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            'roles' => [
                'required',
                'array',
                'min:1',
                function (string $atributo, mixed $roles, Closure $fallar) use ($id): void {
                    if ($id === $this->user()->id && is_array($roles) && ! in_array('admin', $roles, true)) {
                        $fallar('No puedes quitarte a ti mismo el rol de administrador.');
                    }
                },
            ],
        ];
    }
}
