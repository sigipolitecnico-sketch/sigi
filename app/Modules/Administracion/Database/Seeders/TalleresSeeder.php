<?php

namespace App\Modules\Administracion\Database\Seeders;

use App\Modules\Administracion\Models\Taller;
use Illuminate\Database\Seeder;

/**
 * Catálogo de talleres (especialidades ocupacionales).
 *
 * Fuera de las pruebas se usan las 10 especialidades reales del colegio con los nombres que usa
 * el colegio (cuadro de cuotas del Comité de Taller). El SIAGIE las llama distinto; la importación
 * las reconoce por su código (ver GestionTalleres\Support\EspecialidadesSiagie).
 */
class TalleresSeeder extends Seeder
{
    public const CATALOGO_INSTITUCIONAL = [
        'CMET' => 'Soldadura y Const. Metálicas',
        'CUCA' => 'Industria del Calzado',
        'DARQ' => 'Diseño Arquitectónico',
        'EBAN' => 'Carpintería y Ebanistería',
        'ELEC' => 'Electricidad',
        'EBIN' => 'Electrónica',
        'IVES' => 'Confecciones Industriales - Vestido',
        'JOYE' => 'Joyería',
        'MAUT' => 'Mecánica Automotriz',
        'MPRO' => 'Mecánica Producción',
    ];

    /** Catálogo fijo que usan las pruebas automáticas (no cambiar: los tests dependen de estos códigos). */
    private const CATALOGO_PRUEBAS = [
        'CARP' => 'Carpintería y Ebanistería',
        'COMP' => 'Computación e Informática',
        'CMET' => 'Construcciones Metálicas',
        'DIBT' => 'Dibujo Técnico',
        'ELEC' => 'Electricidad',
        'ELTR' => 'Electrónica',
        'IALI' => 'Industria Alimentaria',
        'IVES' => 'Industria del Vestido',
        'MAUT' => 'Mecánica Automotriz',
        'MPRO' => 'Mecánica de Producción',
    ];

    public function run(): void
    {
        $catalogo = app()->environment('testing') ? self::CATALOGO_PRUEBAS : self::CATALOGO_INSTITUCIONAL;

        foreach ($catalogo as $codigo => $nombre) {
            Taller::firstOrCreate(
                ['codigo' => $codigo],
                ['nombre' => $nombre, 'activo' => true],
            );
        }
    }
}
