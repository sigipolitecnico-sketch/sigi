<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Seccion extends BaseModel
{
    protected $table = 'secciones';

    protected $fillable = ['anio_escolar_id', 'grado_id', 'letra', 'activo'];

    protected $casts = [
        'anio_escolar_id' => 'integer',
        'grado_id' => 'integer',
        'activo' => 'boolean',
    ];

    public function anioEscolar(): BelongsTo
    {
        return $this->belongsTo(AnioEscolar::class, 'anio_escolar_id');
    }

    public function grado(): BelongsTo
    {
        return $this->belongsTo(Grado::class, 'grado_id');
    }
}
