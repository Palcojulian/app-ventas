<?php

namespace App\Http\Requests\Categorias;

use App\Models\Categoria;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateCategoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->prefijo)) {
            $this->merge(['prefijo' => mb_strtoupper(trim($this->prefijo))]);
        }
    }

    /**
     * El prefijo solo se comprueba si cambia, para poder editar categorías antiguas con prefijos repetidos.
     */
    public function rules(): array
    {
        $prefijoActual = Categoria::query()->whereKey($this->route('id'))->value('prefijo');
        $cambiaPrefijo = mb_strtoupper(trim((string) $prefijoActual)) !== $this->prefijo;

        return [
            'nombre' => 'sometimes|string|max:255',
            'descripcion' => 'nullable|string',
            'estado' => 'nullable|string|in:activo,inactivo',
            'prefijo' => 'nullable|string|max:10'.($cambiaPrefijo ? '|unique:categorias,prefijo' : ''),
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.string' => 'El nombre debe ser una cadena de texto.',
            'nombre.max' => 'El nombre no puede exceder los 255 caracteres.',
            'descripcion.string' => 'La descripción debe ser una cadena de texto.',
            'estado.string' => 'El estado debe ser una cadena de texto.',
            'estado.in' => 'El estado debe ser: activo o inactivo.',
            'prefijo.unique' => 'Ya existe una categoría con ese prefijo.',
            'prefijo.string' => 'El prefijo debe ser una cadena de texto.',
            'prefijo.max' => 'El prefijo no puede exceder los 10 caracteres.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $mensajes = implode(' | ', $validator->errors()->all());
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Campos requeridos pendientes',
            'errores' => $mensajes,
        ], 422));
    }
}
