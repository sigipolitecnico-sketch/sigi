<?php

namespace App\Modules\GestionPersonal\Database\Seeders;

use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Models\PersonalAreaCurso;
use Illuminate\Database\Seeder;

final class PersonalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $fichas = [
            [
                'dni' => '29410011',
                'apellido_paterno' => 'Paredes',
                'apellido_materno' => 'Valdivia',
                'nombres' => 'Carmen Rosa',
                'celular' => '959110011',
                'especialidad' => 'Gestión Educativa y Educación para el Trabajo',
                'cargo' => 'Subdirectora de Formación Técnica y Talleres',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2014-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Supervisión Pedagógica de Talleres', 'horas' => 40],
                ],
            ],
            [
                'dni' => '29410012',
                'apellido_paterno' => 'Villanueva',
                'apellido_materno' => 'Carpio',
                'nombres' => 'Lucía Fernanda',
                'celular' => '959110012',
                'especialidad' => 'Secretariado Ejecutivo y Archivo',
                'cargo' => 'Oficinista de Matrícula y Actas',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2017-03-01',
                'activo' => true,
                'cursos' => [],
            ],
            [
                'dni' => '29410013',
                'apellido_paterno' => 'Quispe',
                'apellido_materno' => 'Mamani',
                'nombres' => 'Héctor Raúl',
                'celular' => '959110013',
                'especialidad' => 'Administración y Control Patrimonial',
                'cargo' => 'Auxiliar de Bienes Patrimoniales',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'contratado',
                'fecha_ingreso' => '2021-03-15',
                'activo' => true,
                'cursos' => [],
            ],
            [
                'dni' => '29410021',
                'apellido_paterno' => 'Cáceres',
                'apellido_materno' => 'Linares',
                'nombres' => 'Roberto Carlos',
                'celular' => '959220021',
                'especialidad' => 'Ebanistería y Diseño en Madera',
                'cargo' => 'Jefe de Taller Técnico',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2015-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Carpintería y Ebanistería (1ro a 3ro)', 'horas' => 18],
                    ['nombre' => 'Dibujo Técnico Aplicado (4to y 5to)', 'horas' => 12],
                ],
            ],
            [
                'dni' => '29410022',
                'apellido_paterno' => 'Medina',
                'apellido_materno' => 'Salas',
                'nombres' => 'Patricia Elena',
                'celular' => '959220022',
                'especialidad' => 'Computación, Redes y Robótica',
                'cargo' => 'Jefe de Taller Técnico',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2016-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Computación e Informática (1ro a 5to)', 'horas' => 20],
                    ['nombre' => 'Electrónica Digital Básica', 'horas' => 10],
                ],
            ],
            [
                'dni' => '29410023',
                'apellido_paterno' => 'Gutiérrez',
                'apellido_materno' => 'Chávez',
                'nombres' => 'Jorge Luis',
                'celular' => '959220023',
                'especialidad' => 'Electrotecnia Industrial y Automotriz',
                'cargo' => 'Jefe de Taller Técnico',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2013-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Instalaciones Eléctricas (2do a 5to)', 'horas' => 18],
                    ['nombre' => 'Sistemas Eléctricos Automotrices', 'horas' => 12],
                ],
            ],
            [
                'dni' => '29410024',
                'apellido_paterno' => 'Flores',
                'apellido_materno' => 'Condori',
                'nombres' => 'Miriam Gladys',
                'celular' => '959220024',
                'especialidad' => 'Industria Alimentaria y Confección Textil',
                'cargo' => 'Jefe de Taller Técnico',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2018-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Panadería y Procesos Alimentarios', 'horas' => 16],
                    ['nombre' => 'Patronaje e Industria del Vestido', 'horas' => 14],
                ],
            ],
            [
                'dni' => '29410025',
                'apellido_paterno' => 'Huamán',
                'apellido_materno' => 'Ticona',
                'nombres' => 'Víctor Hugo',
                'celular' => '959220025',
                'especialidad' => 'Mecánica de Producción y Soldadura',
                'cargo' => 'Jefe de Taller Técnico',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'contratado',
                'fecha_ingreso' => '2020-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Construcciones Metálicas y Soldadura', 'horas' => 16],
                    ['nombre' => 'Torno y Mecánica de Producción', 'horas' => 14],
                ],
            ],
            [
                'dni' => '29410026',
                'apellido_paterno' => 'Zúñiga',
                'apellido_materno' => 'Benavides',
                'nombres' => 'Marco Antonio',
                'celular' => '959220026',
                'especialidad' => 'Educación para el Trabajo y Apoyo Académico',
                'cargo' => 'Coordinador Administrativo y Taller',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2019-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Gestión de Proyectos de Emprendimiento', 'horas' => 24],
                ],
            ],
            [
                'dni' => '29410031',
                'apellido_paterno' => 'Delgado',
                'apellido_materno' => 'Cornejo',
                'nombres' => 'Sonia Beatriz',
                'celular' => '958330031',
                'especialidad' => 'Matemática y Física',
                'cargo' => 'Docente de Aula',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2012-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Matemática (3ro A, B, C)', 'horas' => 18],
                    ['nombre' => 'Refuerzo Escolar Matemática', 'horas' => 6],
                    ['nombre' => 'Tutoría y Orientación Educativa 3ro A', 'horas' => 2],
                ],
            ],
            [
                'dni' => '29410032',
                'apellido_paterno' => 'Mendoza',
                'apellido_materno' => 'Polar',
                'nombres' => 'Álvaro Sebastián',
                'celular' => '958330032',
                'especialidad' => 'Comunicación y Literatura',
                'cargo' => 'Docente de Aula',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2016-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Comunicación (4to A, B, C, D)', 'horas' => 20],
                    ['nombre' => 'Plan Lector Institucional', 'horas' => 4],
                ],
            ],
            [
                'dni' => '29410033',
                'apellido_paterno' => 'Coaguila',
                'apellido_materno' => 'Apaza',
                'nombres' => 'Roxana Maribel',
                'celular' => '958330033',
                'especialidad' => 'Ciencia y Tecnología (Biología y Química)',
                'cargo' => 'Docente de Laboratorio',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2015-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Ciencia y Tecnología (2do y 3ro)', 'horas' => 20],
                    ['nombre' => 'Prácticas de Laboratorio de Química', 'horas' => 6],
                ],
            ],
            [
                'dni' => '29410034',
                'apellido_paterno' => 'Talavera',
                'apellido_materno' => 'Nuñez',
                'nombres' => 'Fernando Gabriel',
                'celular' => '958330034',
                'especialidad' => 'Ciencias Sociales e Historia',
                'cargo' => 'Docente de Aula',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'contratado',
                'fecha_ingreso' => '2023-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Ciencias Sociales (1ro A, B, C, D)', 'horas' => 16],
                    ['nombre' => 'Desarrollo Personal, Ciudadanía y Cívica', 'horas' => 8],
                ],
            ],
            [
                'dni' => '29410035',
                'apellido_paterno' => 'Llerena',
                'apellido_materno' => 'Bustamante',
                'nombres' => 'Verónica Andrea',
                'celular' => '958330035',
                'especialidad' => 'Idioma Extranjero - Inglés',
                'cargo' => 'Docente de Aula',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'contratado',
                'fecha_ingreso' => '2024-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Inglés Técnico (3ro, 4to y 5to)', 'horas' => 24],
                ],
            ],
            [
                'dni' => '29410036',
                'apellido_paterno' => 'Velásquez',
                'apellido_materno' => 'Pinto',
                'nombres' => 'César Augusto',
                'celular' => '958330036',
                'especialidad' => 'Educación Física y Deporte Escolar',
                'cargo' => 'Docente de Educación Física',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2011-03-01',
                'activo' => true,
                'cursos' => [
                    ['nombre' => 'Educación Física (1ro a 5to)', 'horas' => 24],
                ],
            ],
            [
                'dni' => '29410037',
                'apellido_paterno' => 'Choque',
                'apellido_materno' => 'Yana',
                'nombres' => 'Gladys Noemí',
                'celular' => '958330037',
                'especialidad' => 'Auxiliar de Educación Secundaria',
                'cargo' => 'Auxiliar de Educación',
                'aulas_a_cargo' => '1ro A, 1ro B, 1ro C, 2do A, 2do B',
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2018-03-01',
                'activo' => true,
                'cursos' => [],
            ],
            [
                'dni' => '29410038',
                'apellido_paterno' => 'Begazo',
                'apellido_materno' => ' Rodríguez',
                'nombres' => 'Martín Eduardo',
                'celular' => '958330038',
                'especialidad' => 'Auxiliar de Educación Secundaria',
                'cargo' => 'Auxiliar de Educación',
                'aulas_a_cargo' => '3ro A, 3ro B, 4to A, 5to A, 5to B',
                'condicion_laboral' => 'contratado',
                'fecha_ingreso' => '2022-03-01',
                'activo' => true,
                'cursos' => [],
            ],
            [
                'dni' => '29410039',
                'apellido_paterno' => 'Lozada',
                'apellido_materno' => 'Meza',
                'nombres' => 'Óscar Humberto',
                'celular' => '958330039',
                'especialidad' => 'Dirección Institucional',
                'cargo' => 'Director de la Institución Educativa',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'nombrado',
                'fecha_ingreso' => '2010-03-01',
                'activo' => true,
                'cursos' => [],
            ],
            [
                'dni' => '29410040',
                'apellido_paterno' => 'Ramos',
                'apellido_materno' => 'Galdos',
                'nombres' => 'Ernesto Adrián',
                'celular' => '958330040',
                'especialidad' => 'Mecánica Automotriz',
                'cargo' => 'Docente de Taller Técnico (Cesado)',
                'aulas_a_cargo' => null,
                'condicion_laboral' => 'contratado',
                'fecha_ingreso' => '2023-03-01',
                'activo' => false,
                'fecha_cese' => '2025-12-31',
                'motivo_inactivacion' => 'Término de contrato anual 2025.',
                'cursos' => [],
            ],
        ];

        foreach ($fichas as $item) {
            $cursos = $item['cursos'];
            unset($item['cursos']);

            $item['apellido_materno'] = isset($item['apellido_materno']) ? trim($item['apellido_materno']) : null;
            $totalHoras = array_sum(array_map(fn (array $c) => (int) $c['horas'], $cursos));
            $item['total_horas'] = $totalHoras;

            $personal = Personal::updateOrCreate(
                ['dni' => $item['dni']],
                $item,
            );

            foreach ($cursos as $curso) {
                PersonalAreaCurso::updateOrCreate(
                    [
                        'personal_id' => $personal->id,
                        'nombre' => $curso['nombre'],
                    ],
                    [
                        'horas' => (int) $curso['horas'],
                        'activo' => true,
                    ],
                );
            }
        }
    }
}
