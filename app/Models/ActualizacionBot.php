<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActualizacionBot extends Model
{
    protected $table = 'bot_actualizaciones';

    public $timestamps = false;

    protected $fillable = [
        'canal',
        'update_id',
        'recibido_en',
    ];

    protected function casts(): array
    {
        return [
            'recibido_en' => 'datetime',
        ];
    }
}
