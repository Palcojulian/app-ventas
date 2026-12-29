<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VinculoBot extends Model
{
    protected $table = 'bot_vinculos';

    protected $fillable = [
        'id_usuario',
        'canal',
        'external_id',
        'username',
        'vinculado_en',
        'ultimo_uso_en',
    ];

    protected function casts(): array
    {
        return [
            'vinculado_en' => 'datetime',
            'ultimo_uso_en' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }
}
