<?php

namespace App\Modules\GestionPersonal\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalAreaCurso extends BaseModel
{
    protected $table = 'personal_areas_cursos';

    protected $fillable = [
        'personal_id',
        'nombre',
        'horas',
        'activo',
    ];

    protected $casts = [
        'personal_id' => 'integer',
        'horas' => 'integer',
        'activo' => 'boolean',
    ];

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }
}
