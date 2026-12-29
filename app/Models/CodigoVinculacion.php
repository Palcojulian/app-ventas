<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodigoVinculacion extends Model
{
    protected $table = 'bot_codigos_vinculacion';

    protected $fillable = [
        'id_usuario',
        'canal',
        'codigo_hash',
        'expira_en',
        'usado_en',
    ];

    protected function casts(): array
    {
        return [
            'expira_en' => 'datetime',
            'usado_en' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function scopeVigente(Builder $query): Builder
    {
        return $query->whereNull('usado_en')->where('expira_en', '>', now());
    }
}
