<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SesionBot extends Model
{
    protected $table = 'bot_sesiones';

    protected $fillable = [
        'canal',
        'external_id',
        'flujo',
        'paso',
        'datos',
        'expira_en',
    ];

    protected function casts(): array
    {
        return [
            'datos' => 'array',
            'expira_en' => 'datetime',
        ];
    }
}
