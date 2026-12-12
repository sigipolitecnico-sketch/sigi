<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Models\BaseModel;

class Grado extends BaseModel
{
    protected $table = 'grados';

    protected $fillable = ['numero', 'nombre', 'activo'];

    protected $casts = ['activo' => 'boolean'];
}
