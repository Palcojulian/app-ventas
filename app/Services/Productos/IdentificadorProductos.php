<?php

namespace App\Services\Productos;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class IdentificadorProductos
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    private const TIMEOUT = 15;

    private const MAXIMO_RESULTADOS = 5;

    public function configurado(): bool
    {
        $clave = config('services.gemini.key');

        return is_string($clave) && $clave !== '';
    }

    /**
     * Compara la foto con los productos activos usando Gemini.
     *
     * @param  string  $imagen  Contenido binario de una imagen JPEG.
     * @return Collection<int, Producto>|null Del más al menos probable. Null si el servicio falló.
     */
    public function identificar(string $imagen): ?Collection
    {
        $catalogo = Producto::query()
            ->select('productos.*', 'c.nombre as categoria')
            ->join('categorias as c', 'c.id', '=', 'productos.id_categoria')
            ->where('productos.estado', 'activo')
            ->orderBy('productos.id')
            ->get();

        if ($catalogo->isEmpty()) {
            return $catalogo;
        }

        $ids = $this->consultar($imagen, $this->instrucciones($catalogo));

        if ($ids === null) {
            return null;
        }

        $productos = $catalogo->keyBy('id');

        return new Collection(
            collect($ids)
                ->filter(fn (mixed $id): bool => is_int($id))
                ->unique()
                ->map(fn (int $id): ?Producto => $productos->get($id))
                ->filter()
                ->take(self::MAXIMO_RESULTADOS)
                ->values()
                ->all()
        );
    }

    /**
     * @return array<mixed>|null
     */
    private function consultar(string $imagen, string $instrucciones): ?array
    {
        try {
            $respuesta = Http::withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->timeout(self::TIMEOUT)
                ->asJson()
                ->post(self::URL, [
                    'model' => config('services.gemini.model'),
                    'store' => false,
                    'input' => [
                        ['type' => 'text', 'text' => $instrucciones],
                        ['type' => 'image', 'data' => base64_encode($imagen), 'mime_type' => 'image/jpeg'],
                    ],
                    'response_format' => [
                        'type' => 'text',
                        'mime_type' => 'application/json',
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'ids' => [
                                    'type' => 'array',
                                    'items' => ['type' => 'integer'],
                                    'description' => 'Ids de los productos del catálogo, del más al menos probable.',
                                ],
                            ],
                            'required' => ['ids'],
                        ],
                    ],
                    'generation_config' => ['thinking_level' => 'low'],
                ]);
        } catch (ConnectionException) {
            Log::error('No se pudo conectar con la API de Gemini.');

            return null;
        }

        if ($respuesta->failed()) {
            Log::error('La API de Gemini devolvió un error.', [
                'status' => $respuesta->status(),
                'descripcion' => $respuesta->json('error.message'),
            ]);

            return null;
        }

        $ids = json_decode($this->textoDeRespuesta($respuesta), true)['ids'] ?? null;

        if (! is_array($ids)) {
            Log::error('La API de Gemini devolvió una respuesta inesperada.', [
                'estado' => $respuesta->json('status'),
            ]);

            return null;
        }

        return $ids;
    }

    private function textoDeRespuesta(Response $respuesta): string
    {
        return collect($respuesta->json('steps') ?? [])
            ->where('type', 'model_output')
            ->flatMap(fn (array $paso): array => $paso['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');
    }

    /**
     * @param  Collection<int, Producto>  $catalogo
     */
    private function instrucciones(Collection $catalogo): string
    {
        $lineas = $catalogo
            ->map(fn (Producto $producto): string => implode(' | ', array_map(
                fn (string $valor): string => Str::squish($valor),
                [
                    (string) $producto->id,
                    (string) $producto->nombre,
                    (string) $producto->categoria,
                    Str::limit((string) $producto->descripcion, 80),
                ]
            )))
            ->implode("\n");

        return 'Identifica qué producto de este catálogo de una tienda aparece en la foto. '
            .'Fíjate en la marca, el tipo de producto y la presentación. '
            .'Si no puedes distinguir entre varios parecidos, por ejemplo por su tamaño, devuélvelos todos, hasta '
            .self::MAXIMO_RESULTADOS.'. Si ninguno corresponde, devuelve una lista vacía: no elijas uno solo por '
            ."ser de la misma categoría.\n\nCatálogo (id | nombre | categoría | descripción):\n".$lineas;
    }
}
