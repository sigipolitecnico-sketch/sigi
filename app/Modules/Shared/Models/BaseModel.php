<?php

namespace App\Modules\Shared\Models;

use App\Modules\Shared\Concerns\RegistroProtegido;
use Illuminate\Database\Eloquent\Model;

/** Todo modelo de dominio extiende esta clase. Prohibido usar SoftDeletes. */
abstract class BaseModel extends Model
{
    use RegistroProtegido;
}
