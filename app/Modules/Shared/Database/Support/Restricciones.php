<?php

namespace App\Modules\Shared\Database\Support;

use Illuminate\Support\Facades\DB;

final class Restricciones
{
    public static function check(string $tabla, string $nombre, string $expresion): void
    {
        DB::statement("ALTER TABLE \"{$tabla}\" ADD CONSTRAINT \"ck_{$tabla}_{$nombre}\" CHECK ({$expresion})");
    }

    /** Indice unico parcial, ej.: unicoParcial('anios_escolares','activo','(estado)',"estado = 'activo'"). */
    public static function unicoParcial(string $tabla, string $nombre, string $columnas, string $donde): void
    {
        DB::statement("CREATE UNIQUE INDEX \"uq_{$tabla}_{$nombre}\" ON \"{$tabla}\" {$columnas} WHERE {$donde}");
    }
}
