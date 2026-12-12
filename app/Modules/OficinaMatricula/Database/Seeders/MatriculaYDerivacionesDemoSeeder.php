<?php

namespace App\Modules\OficinaMatricula\Database\Seeders;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Database\Seeder;

final class MatriculaYDerivacionesDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        /** @var AnioEscolarService $anioService */
        $anioService = app(AnioEscolarService::class);
        /** @var PersonalLookupService $personalLookup */
        $personalLookup = app(PersonalLookupService::class);

        $anios = collect($anioService->listarAnios())->keyBy('anio');
        $anio2024 = $anios->get(2024);
        $anio2025 = $anios->get(2025);
        $anio2026 = $anios->get(2026);

        if (! $anio2026) {
            return;
        }

        $mapaSecciones = [];
        foreach ([$anio2024, $anio2025, $anio2026] as $a) {
            if (! $a) {
                continue;
            }
            foreach ($anioService->seccionesDelAnio((int) $a['id']) as $sec) {
                $mapaSecciones[$a['anio']][$sec['grado_numero']][$sec['letra']] = (int) $sec['id'];
            }
        }

        $apellidos = [
            'Quispe', 'Mamani', 'Condori', 'Huanca', 'Zeballos', 'Paredes', 'Cáceres', 'Medina',
            'Flores', 'Choque', 'Apaza', 'Coaguila', 'Villanueva', 'Gutiérrez', 'Mendoza', 'Delgado',
            'Llerena', 'Talavera', 'Begazo', 'Velásquez', 'Pinto', 'Cornejo', 'Salas', 'Valdivia',
            'Ticona', 'Chávez', 'Bustamante', 'Polar', 'Linares', 'Benavides', 'Galdos', 'Meza',
        ];
        $nombresAlumnado = [
            'Camila Valentina', 'Mateo Sebastián', 'Luciana Sofía', 'Santiago Joaquín', 'Valeria Fernanda',
            'Diego Alejandro', 'Mariana Gabriela', 'Rodrigo Nicolás', 'Ariana Ximena', 'Leonardo Daniel',
            'Natalia Andrea', 'Sebastián Emilio', 'Antonella Milagros', 'Joaquín Matías', 'Renata Isabel',
            'Gabriel Alonso', 'Daniela Alejandra', 'Nicolás Adrián', 'Paula Victoria', 'Fabián Esteban',
        ];
        $nombresPadres = [
            'Rosa Elena', 'Juan Carlos', 'María Luisa', 'Pedro Pablo', 'Gladys Marisol',
            'Luis Alberto', 'Carmen Julia', 'Jorge Eduardo', 'Silvia Patricia', 'Miguel Ángel',
            'Norma Beatriz', 'César Raúl', 'Nelly Esperanza', 'Rubén Darío', 'Teresa Maribel',
        ];
        $distritos = [
            'Av. Independencia 412 - Cercado',
            'Urb. IV Centenario Mz. D Lt. 8 - Cercado',
            'Av. Ejército 890 - Yanahuara',
            'Calle Los Arces 215 - Cayma',
            'Av. Dolores 520 - José Luis Bustamante y Rivero',
            'Urb. Monterrey G-14 - Paucarpata',
            'Av. Mariscal Castilla 1120 - Mariano Melgar',
            'Calle San Martín 305 - Miraflores',
            'Av. Perú 618 - Alto Selva Alegre',
            'Av. Aviación Km 6 - Cerro Colorado',
        ];

        $apoderadosCreados = [];

        // Generamos 80 estudiantes variados:
        // - Indices 0..15: 1ro en 2026 (nuevos; varios quedaran pendientes de asignar taller)
        // - Indices 16..31: 2do en 2026 (cursaron 1ro en 2025)
        // - Indices 32..47: 3ro en 2026 (cursaron 1ro en 2024 y 2do en 2025)
        // - Indices 48..59: 4to en 2026 (cursaron 2do en 2024 y 3ro en 2025)
        // - Indices 60..71: 5to en 2026 (cursaron 3ro en 2024 y 4to en 2025)
        // - Indices 72..79: Cursaron en 2025 pero AUN NO ratifican en 2026 (listos para probar el autollenado de Nueva matrícula)
        $letras = ['A', 'B', 'C', 'D', 'E'];

        for ($i = 0; $i < 80; $i++) {
            $apPat = $apellidos[$i % count($apellidos)];
            $apMat = $apellidos[($i * 3 + 5) % count($apellidos)];
            if ($apPat === $apMat) {
                $apMat = 'Ríos';
            }

            $nomApo = $nombresPadres[$i % count($nombresPadres)];
            $dniApo = sprintf('4180%04d', $i + 1);
            $telApo = sprintf('958%06d', 410000 + $i * 13);

            $apoderado = Apoderado::updateOrCreate(
                ['tipo_documento' => 'dni', 'numero_documento' => $dniApo],
                [
                    'apellidos' => "{$apPat} {$apMat}",
                    'nombres' => $nomApo,
                    'telefono' => $telApo,
                    'activo' => true,
                ],
            );
            $apoderadosCreados[] = $apoderado;

            $nomEst = $nombresAlumnado[$i % count($nombresAlumnado)];

            // Variedad de documentos: mayoria DNI 8 digitos, algunos CE y Pasaporte
            if ($i === 6 || $i === 25) {
                $tipoDoc = 'ce';
                $numDoc = sprintf('001980%03d', $i);
                $siagie = null;
            } elseif ($i === 14) {
                $tipoDoc = 'pasaporte';
                $numDoc = sprintf('PA8840%02d', $i);
                $siagie = null;
            } else {
                $tipoDoc = 'dni';
                $numDoc = sprintf('7490%04d', $i + 1);
                $siagie = ($i % 9 === 0) ? null : sprintf('26049100%06d', $i + 1);
            }

            $estadoFicha = 'activo';
            $fechaSalida = null;
            $motivoSalida = null;
            if ($i === 58) {
                $estadoFicha = 'trasladado';
                $fechaSalida = '2026-07-15';
                $motivoSalida = 'Traslado familiar a la ciudad de Lima (R.D. N.° 148-2026).';
            } elseif ($i === 69) {
                $estadoFicha = 'retirado';
                $fechaSalida = '2026-08-10';
                $motivoSalida = 'Retiro temporal solicitado por el apoderado por motivos de salud.';
            }

            $estudiante = Estudiante::updateOrCreate(
                ['tipo_documento' => $tipoDoc, 'numero_documento' => $numDoc],
                [
                    'apellido_paterno' => $apPat,
                    'apellido_materno' => $apMat,
                    'nombres' => $nomEst,
                    'codigo_siagie' => $siagie,
                    'apoderado_id' => $apoderado->id,
                    'direccion' => $distritos[$i % count($distritos)],
                    'estado' => $estadoFicha,
                    'fecha_salida' => $fechaSalida,
                    'motivo_salida' => $motivoSalida,
                ],
            );

            $letra = $letras[$i % 5];

            if ($i < 16) {
                // 1ro de secundaria en 2026
                $this->asegurarMatricula(
                    $estudiante->id,
                    (int) $anio2026['id'],
                    $mapaSecciones[2026][1][$letra] ?? null,
                    $i % 6 === 0 ? 'traslado' : 'nuevo',
                    'matriculado',
                    '2026-02-20',
                );
            } elseif ($i < 32) {
                // 1ro en 2025 -> 2do en 2026
                if ($anio2025) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2025['id'],
                        $mapaSecciones[2025][1][$letra] ?? null,
                        'nuevo',
                        'matriculado',
                        '2025-02-18',
                    );
                }
                $this->asegurarMatricula(
                    $estudiante->id,
                    (int) $anio2026['id'],
                    $mapaSecciones[2026][2][$letra] ?? null,
                    'ratificacion',
                    'matriculado',
                    '2026-02-16',
                );
            } elseif ($i < 48) {
                // 1ro en 2024 -> 2do en 2025 -> 3ro en 2026
                if ($anio2024) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2024['id'],
                        $mapaSecciones[2024][1][$letra] ?? null,
                        'nuevo',
                        'matriculado',
                        '2024-02-22',
                    );
                }
                if ($anio2025) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2025['id'],
                        $mapaSecciones[2025][2][$letra] ?? null,
                        'ratificacion',
                        'matriculado',
                        '2025-02-19',
                    );
                }
                $this->asegurarMatricula(
                    $estudiante->id,
                    (int) $anio2026['id'],
                    $mapaSecciones[2026][3][$letra] ?? null,
                    'ratificacion',
                    'matriculado',
                    '2026-02-17',
                );
            } elseif ($i < 60) {
                // 2do en 2024 -> 3ro en 2025 -> 4to en 2026
                if ($anio2024) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2024['id'],
                        $mapaSecciones[2024][2][$letra] ?? null,
                        'ratificacion',
                        'matriculado',
                        '2024-02-21',
                    );
                }
                if ($anio2025) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2025['id'],
                        $mapaSecciones[2025][3][$letra] ?? null,
                        'ratificacion',
                        'matriculado',
                        '2025-02-20',
                    );
                }
                $this->asegurarMatricula(
                    $estudiante->id,
                    (int) $anio2026['id'],
                    $mapaSecciones[2026][4][$letra] ?? null,
                    'ratificacion',
                    $i === 58 ? 'trasladado' : 'matriculado',
                    '2026-02-18',
                );
            } elseif ($i < 72) {
                // 3ro en 2024 -> 4to en 2025 -> 5to en 2026
                if ($anio2024) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2024['id'],
                        $mapaSecciones[2024][3][$letra] ?? null,
                        'ratificacion',
                        'matriculado',
                        '2024-02-20',
                    );
                }
                if ($anio2025) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2025['id'],
                        $mapaSecciones[2025][4][$letra] ?? null,
                        'ratificacion',
                        'matriculado',
                        '2025-02-21',
                    );
                }
                $this->asegurarMatricula(
                    $estudiante->id,
                    (int) $anio2026['id'],
                    $mapaSecciones[2026][5][$letra] ?? null,
                    'ratificacion',
                    $i === 69 ? 'retirado' : 'matriculado',
                    '2026-02-19',
                );
            } else {
                // Alumnos que cursaron en 2025 y estan listos para probar el autollenado de Nueva matrícula 2026
                $grado2025 = ($i % 4) + 1;
                if ($anio2025) {
                    $this->asegurarMatricula(
                        $estudiante->id,
                        (int) $anio2025['id'],
                        $mapaSecciones[2025][$grado2025][$letra] ?? null,
                        'ratificacion',
                        'matriculado',
                        '2025-02-24',
                    );
                }
            }
        }

        // Derivacion de documentos (2025 y 2026) con los 3 tipos de interesado
        $personalLista = $personalLookup->buscar('', true);
        $primerPersonalId = $personalLista[0]['id'] ?? null;
        $segundoPersonalId = $personalLista[1]['id'] ?? $primerPersonalId;

        $derivaciones2026 = [
            [
                'numero' => 1,
                'fecha_ingreso' => '2026-03-05',
                'documento' => 'FUT N.° 00142-2026',
                'interesado_apoderado_id' => $apoderadosCreados[0]->id ?? null,
                'tipo_documento' => 'Solicitud FUT',
                'asunto' => 'Emisión de Constancia de Estudios de 1ro de Secundaria',
                'destino' => 'Secretaría Académica',
                'fecha_derivacion' => '2026-03-05',
                'observacion' => 'Entregado con copia de DNI del estudiante.',
            ],
            [
                'numero' => 2,
                'fecha_ingreso' => '2026-03-08',
                'documento' => 'Oficio N.° 089-2026-UGEL-AN',
                'interesado_texto' => 'UGEL Arequipa Norte - Área de Gestión Pedagógica',
                'tipo_documento' => 'Oficio Externo',
                'asunto' => 'Remisión de Nóminas Oficiales de Matrícula SIAGIE 2026',
                'destino' => 'Dirección Institucional',
                'fecha_derivacion' => '2026-03-09',
                'observacion' => 'Prioridad urgente.',
            ],
            [
                'numero' => 3,
                'fecha_ingreso' => '2026-03-12',
                'documento' => 'Informe N.° 004-2026-JEF-CARP',
                'interesado_personal_id' => $primerPersonalId,
                'tipo_documento' => 'Informe Técnico',
                'asunto' => 'Requerimiento de insumos y mantenimiento preventivo de sierras de cinta',
                'destino' => 'Subdirección de Talleres',
                'fecha_derivacion' => '2026-03-12',
                'observacion' => null,
            ],
            [
                'numero' => 4,
                'fecha_ingreso' => '2026-03-18',
                'documento' => 'FUT N.° 00198-2026',
                'interesado_apoderado_id' => $apoderadosCreados[18]->id ?? null,
                'tipo_documento' => 'Solicitud FUT',
                'asunto' => 'Autorización excepcional de cambio de especialidad técnica a Computación',
                'destino' => 'Subdirección de Talleres',
                'fecha_derivacion' => '2026-03-19',
                'observacion' => 'Adjunta sustento médico alergológico.',
            ],
            [
                'numero' => 5,
                'fecha_ingreso' => '2026-04-02',
                'documento' => 'Carta S/N - Municipalidad Provincial',
                'interesado_texto' => 'Subgerencia de Educación y Cultura MPA',
                'tipo_documento' => 'Carta',
                'asunto' => 'Invitación a Feria Escolar de Innovación Tecnológica Politécnica',
                'destino' => 'Subdirección de Talleres',
                'fecha_derivacion' => '2026-04-03',
                'observacion' => null,
            ],
            [
                'numero' => 6,
                'fecha_ingreso' => '2026-04-10',
                'documento' => 'Memorándum N.° 021-2026-DIR',
                'interesado_personal_id' => $segundoPersonalId,
                'tipo_documento' => 'Memorándum',
                'asunto' => 'Cronograma de verificación física de bienes en laboratorios y talleres',
                'destino' => 'Oficina de Bienes Patrimoniales',
                'fecha_derivacion' => '2026-04-10',
                'observacion' => null,
            ],
            [
                'numero' => 7,
                'fecha_ingreso' => '2026-04-15',
                'documento' => 'FUT N.° 00245-2026',
                'interesado_apoderado_id' => $apoderadosCreados[33]->id ?? null,
                'tipo_documento' => 'Solicitud FUT',
                'asunto' => 'Certificado oficial de estudios de 1ro y 2do grado',
                'destino' => 'Oficina de Certificados y Actas',
                'fecha_derivacion' => '2026-04-16',
                'observacion' => 'Derecho de trámite pagado en tesorería.',
            ],
            [
                'numero' => 8,
                'fecha_ingreso' => '2026-04-22',
                'documento' => 'Solicitud Duplicada N.° 00250',
                'interesado_texto' => 'Ciudadano externo - Trámite duplicado',
                'tipo_documento' => 'Solicitud FUT',
                'asunto' => 'Registro ingresado por duplicado en mesa de partes',
                'destino' => 'Archivo',
                'fecha_derivacion' => '2026-04-22',
                'observacion' => 'Anulado por duplicidad.',
                'anulado_en' => now()->subDays(10),
                'motivo_anulacion' => 'El expediente ya fue registrado con el correlativo N.° 007.',
            ],
        ];

        foreach ($derivaciones2026 as $der) {
            // Garantizar exactamente 1 interesado no nulo (CHECK num_nonnulls = 1)
            $tienePersonal = ! empty($der['interesado_personal_id']);
            $tieneApoderado = ! empty($der['interesado_apoderado_id']);
            if (! $tienePersonal && ! $tieneApoderado && empty($der['interesado_texto'])) {
                $der['interesado_texto'] = 'Mesa de Partes Institucional';
            }

            DerivacionDocumento::firstOrCreate(
                [
                    'anio_escolar_id' => (int) $anio2026['id'],
                    'numero' => $der['numero'],
                ],
                array_merge([
                    'interesado_personal_id' => null,
                    'interesado_apoderado_id' => null,
                    'interesado_texto' => null,
                ], $der),
            );
        }
    }

    private function asegurarMatricula(
        int $estudianteId,
        int $anioEscolarId,
        ?int $seccionId,
        string $tipo,
        string $estado,
        string $fecha,
    ): void {
        if ($seccionId === null) {
            return;
        }

        $existente = Matricula::query()
            ->where('estudiante_id', $estudianteId)
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('estado', '<>', 'anulada')
            ->first();

        if ($existente) {
            return;
        }

        Matricula::create([
            'estudiante_id' => $estudianteId,
            'anio_escolar_id' => $anioEscolarId,
            'seccion_id' => $seccionId,
            'tipo' => $tipo,
            'estado' => $estado,
            'fecha_matricula' => $fecha,
        ]);
    }
}
