<?php

namespace App\Modules\Shared\Database\Support;

use Illuminate\Support\Facades\DB;

/**
 * Capa 4 del "cero borrado": triggers de PostgreSQL.
 * Llamar SIEMPRE despues de crear cada tabla de dominio.
 */
final class ProtegeBorrado
{
    /** Bloquea DELETE y TRUNCATE. */
    public static function en(string $tabla): void
    {
        DB::unprepared("CREATE TRIGGER trg_{$tabla}_sin_delete BEFORE DELETE ON \"{$tabla}\" FOR EACH ROW EXECUTE FUNCTION sigi_prohibir_borrado()");
        DB::unprepared("CREATE TRIGGER trg_{$tabla}_sin_truncate BEFORE TRUNCATE ON \"{$tabla}\" FOR EACH STATEMENT EXECUTE FUNCTION sigi_prohibir_borrado()");
    }

    /** Tablas de bitacora/historial: ademas bloquea UPDATE. */
    public static function soloAgregar(string $tabla): void
    {
        self::en($tabla);
        DB::unprepared("CREATE TRIGGER trg_{$tabla}_sin_update BEFORE UPDATE ON \"{$tabla}\" FOR EACH ROW EXECUTE FUNCTION sigi_prohibir_modificacion()");
    }
}
