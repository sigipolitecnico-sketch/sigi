<?php

namespace App\Modules\GestionPersonal\Services;

use App\Modules\GestionPersonal\Imports\PersonalExcelImport;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\Shared\Services\AuditoriaService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

final class ImportarPersonalExcelService
{
    private const SESSION_KEY = 'personal.importaciones';

    public function __construct(
        private readonly GuardarPersonalService $guardarPersonal,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function previsualizar(UploadedFile $archivo): array
    {
        $lector = new PersonalExcelImport;
        Excel::import($lector, $archivo);

        $filasCrudas = $lector->filas();
        $dnisVistos = [];
        $filasEvaluadas = [];

        $existentesPorDni = Personal::query()
            ->whereNotNull('dni')
            ->get(['id', 'dni', 'nombres', 'apellido_paterno', 'apellido_materno'])
            ->keyBy('dni');

        $nuevos = 0;
        $actualizaciones = 0;
        $validas = 0;
        $conErrores = 0;

        foreach ($filasCrudas as $entrada) {
            $numFila = $entrada['fila'];
            $valores = $entrada['valores'];
            $errores = [];

            $dni = $this->limpiarDni($this->extraerValor($valores, ['dni', 'nro_dni', 'numero_dni', 'documento']));
            $apellidoPaterno = $this->limpiarTexto($this->extraerValor($valores, ['apellido_paterno', 'paterno', 'ap_paterno']));
            $apellidoMaterno = $this->limpiarTexto($this->extraerValor($valores, ['apellido_materno', 'materno', 'ap_materno']));
            $nombres = $this->limpiarTexto($this->extraerValor($valores, ['nombres', 'nombre']));
            $cargo = $this->limpiarTexto($this->extraerValor($valores, ['cargo', 'puesto']));
            $especialidad = $this->limpiarTexto($this->extraerValor($valores, ['especialidad']));
            $condicionRaw = $this->limpiarTexto($this->extraerValor($valores, ['condicion_laboral', 'condicion']));
            $celular = $this->limpiarTexto($this->extraerValor($valores, ['celular', 'telefono']));
            $aulasACargo = $this->limpiarTexto($this->extraerValor($valores, ['aulas_a_cargo', 'aulas']));
            $fechaIngresoRaw = $this->extraerValor($valores, ['fecha_ingreso', 'ingreso']);
            $areasCursosRaw = $this->limpiarTexto($this->extraerValor($valores, ['areas_cursos', 'areas_o_cursos', 'carga_horaria', 'cursos']));

            if ($apellidoPaterno === null) {
                $errores[] = 'El apellido paterno es obligatorio.';
            } elseif (mb_strlen($apellidoPaterno) > 60) {
                $errores[] = 'El apellido paterno supera los 60 caracteres.';
            }

            if ($nombres === null) {
                $errores[] = 'Los nombres son obligatorios.';
            } elseif (mb_strlen($nombres) > 100) {
                $errores[] = 'Los nombres superan los 100 caracteres.';
            }

            if ($apellidoMaterno !== null && mb_strlen($apellidoMaterno) > 60) {
                $errores[] = 'El apellido materno supera los 60 caracteres.';
            }

            if ($dni !== null) {
                if (! preg_match('/^[0-9]{8}$/', $dni)) {
                    $errores[] = 'El DNI debe tener exactamente 8 dígitos numéricos.';
                } elseif (isset($dnisVistos[$dni])) {
                    $errores[] = "DNI duplicado dentro del archivo (repetido con fila {$dnisVistos[$dni]}).";
                } else {
                    $dnisVistos[$dni] = $numFila;
                }
            }

            $condicionLaboral = null;
            if ($condicionRaw !== null) {
                $normalizada = mb_strtolower($condicionRaw);
                if (in_array($normalizada, ['nombrado', 'nombrada'], true)) {
                    $condicionLaboral = 'nombrado';
                } elseif (in_array($normalizada, ['contratado', 'contratada'], true)) {
                    $condicionLaboral = 'contratado';
                } else {
                    $errores[] = "Condición laboral inválida ('{$condicionRaw}'). Use nombrado o contratado.";
                }
            }

            if ($celular !== null && mb_strlen($celular) > 20) {
                $errores[] = 'El celular supera los 20 caracteres.';
            }

            if ($cargo !== null && mb_strlen($cargo) > 120) {
                $errores[] = 'El cargo supera los 120 caracteres.';
            }

            if ($especialidad !== null && mb_strlen($especialidad) > 120) {
                $errores[] = 'La especialidad supera los 120 caracteres.';
            }

            [$fechaIngreso, $errorFecha] = $this->parsearFecha($fechaIngresoRaw);
            if ($errorFecha !== null) {
                $errores[] = $errorFecha;
            }

            [$areasCursos, $incluyeAreasCursos, $horasCalculadas, $erroresAreas] = $this->parsearAreasCursos($areasCursosRaw);
            foreach ($erroresAreas as $errArea) {
                $errores[] = $errArea;
            }

            /** @var Personal|null $coincidencia */
            $coincidencia = ($dni !== null && $existentesPorDni->has($dni))
                ? $existentesPorDni->get($dni)
                : null;

            $accion = $coincidencia !== null ? 'actualizar' : 'crear';
            $valido = $errores === [];

            if ($valido) {
                $validas++;
                if ($accion === 'actualizar') {
                    $actualizaciones++;
                } else {
                    $nuevos++;
                }
            } else {
                $conErrores++;
            }

            $filasEvaluadas[] = [
                'fila' => $numFila,
                'accion' => $accion,
                'personal_id' => $coincidencia?->id,
                'valido' => $valido,
                'errores' => $errores,
                'incluye_areas_cursos' => $incluyeAreasCursos,
                'horas_calculadas' => $horasCalculadas,
                'datos' => [
                    'dni' => $dni,
                    'apellido_paterno' => $apellidoPaterno ?? '',
                    'apellido_materno' => $apellidoMaterno,
                    'nombres' => $nombres ?? '',
                    'cargo' => $cargo,
                    'especialidad' => $especialidad,
                    'condicion_laboral' => $condicionLaboral,
                    'celular' => $celular,
                    'aulas_a_cargo' => $aulasACargo,
                    'fecha_ingreso' => $fechaIngreso,
                    'areas_cursos' => $areasCursos,
                ],
            ];
        }

        $loteId = (string) Str::uuid();
        $resumen = [
            'lote_id' => $loteId,
            'nombre_archivo' => $archivo->getClientOriginalName(),
            'generado_en' => now()->toIso8601String(),
            'total_filas' => count($filasEvaluadas),
            'validas' => $validas,
            'con_errores' => $conErrores,
            'nuevos' => $nuevos,
            'actualizaciones' => $actualizaciones,
            'filas' => $filasEvaluadas,
        ];

        $almacenados = session()->get(self::SESSION_KEY, []);
        if (! is_array($almacenados)) {
            $almacenados = [];
        }
        $almacenados[$loteId] = $resumen;
        if (count($almacenados) > 3) {
            $almacenados = array_slice($almacenados, -3, 3, true);
        }
        session()->put(self::SESSION_KEY, $almacenados);

        return $resumen;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerPrevisualizacion(?string $loteId): ?array
    {
        if ($loteId === null || trim($loteId) === '') {
            return null;
        }

        $almacenados = session()->get(self::SESSION_KEY, []);

        return is_array($almacenados) && isset($almacenados[$loteId])
            ? $almacenados[$loteId]
            : null;
    }

    /**
     * @return array{creados: int, actualizados: int, omitidos: int}
     */
    public function confirmar(string $loteId, bool $omitirErrores = false): array
    {
        $lote = $this->obtenerPrevisualizacion($loteId);

        if ($lote === null) {
            throw ValidationException::withMessages([
                'lote_id' => 'La vista previa expiró o no existe. Suba nuevamente el archivo Excel.',
            ]);
        }

        if (($lote['total_filas'] ?? 0) === 0) {
            throw ValidationException::withMessages([
                'lote_id' => 'El archivo seleccionado no contiene filas con datos.',
            ]);
        }

        if (($lote['con_errores'] ?? 0) > 0 && ! $omitirErrores) {
            throw ValidationException::withMessages([
                'lote_id' => 'Existen filas con errores de validación. Corrija el Excel o marque la opción para importar únicamente las filas válidas.',
            ]);
        }

        if (($lote['validas'] ?? 0) === 0) {
            throw ValidationException::withMessages([
                'lote_id' => 'No hay filas válidas para procesar.',
            ]);
        }

        $resultado = DB::transaction(function () use ($lote) {
            $creados = 0;
            $actualizados = 0;
            $omitidos = 0;

            foreach ($lote['filas'] as $fila) {
                if (! ($fila['valido'] ?? false)) {
                    $omitidos++;

                    continue;
                }

                $datos = $fila['datos'];
                if (! ($fila['incluye_areas_cursos'] ?? false)) {
                    unset($datos['areas_cursos']);
                }

                $dni = $datos['dni'] ?? null;
                $existente = $dni !== null
                    ? Personal::query()->where('dni', $dni)->first()
                    : null;

                if ($existente !== null) {
                    $this->guardarPersonal->actualizar($existente, $datos);
                    $actualizados++;
                } else {
                    $this->guardarPersonal->crear($datos);
                    $creados++;
                }
            }

            AuditoriaService::registrar(
                'importar_personal_excel',
                'personal',
                null,
                [
                    'archivo' => $lote['nombre_archivo'] ?? null,
                    'creados' => $creados,
                    'actualizados' => $actualizados,
                    'omitidos' => $omitidos,
                ],
            );

            return [
                'creados' => $creados,
                'actualizados' => $actualizados,
                'omitidos' => $omitidos,
            ];
        });

        $almacenados = session()->get(self::SESSION_KEY, []);
        if (is_array($almacenados)) {
            unset($almacenados[$loteId]);
            session()->put(self::SESSION_KEY, $almacenados);
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $valores
     * @param  list<string>  $claves
     */
    private function extraerValor(array $valores, array $claves): mixed
    {
        foreach ($claves as $clave) {
            if (array_key_exists($clave, $valores) && $valores[$clave] !== null && $valores[$clave] !== '') {
                return $valores[$clave];
            }
        }

        return null;
    }

    private function limpiarTexto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    private function limpiarDni(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (string) (int) $valor;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function parsearFecha(mixed $valor): array
    {
        if ($valor === null || trim((string) $valor) === '') {
            return [null, null];
        }

        if (is_int($valor) || (is_float($valor) && $valor > 1000)) {
            try {
                return [ExcelDate::excelToDateTimeObject((float) $valor)->format('Y-m-d'), null];
            } catch (Throwable) {
                return [null, 'La fecha de ingreso numérica no es válida.'];
            }
        }

        $texto = trim((string) $valor);

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat($formato, $texto);
                if ($fecha !== false && $fecha->format($formato) === $texto) {
                    return [$fecha->format('Y-m-d'), null];
                }
            } catch (Throwable) {
                // Prueba el siguiente formato admitido
            }
        }

        return [null, "Formato de fecha de ingreso inválido ('{$texto}'). Use AAAA-MM-DD o DD/MM/AAAA."];
    }

    /**
     * Parsea cadenas como "Matemática:12; Tutoría:2".
     *
     * @return array{0: list<array{nombre: string, horas: int}>, 1: bool, 2: ?int, 3: list<string>}
     */
    private function parsearAreasCursos(?string $texto): array
    {
        if ($texto === null || trim($texto) === '') {
            return [[], false, null, []];
        }

        $bloques = preg_split('/[;\n|]+/', $texto) ?: [];
        $items = [];
        $errores = [];
        $sumaHoras = 0;

        foreach ($bloques as $bloque) {
            $segmento = trim($bloque);
            if ($segmento === '') {
                continue;
            }

            if (str_contains($segmento, ':')) {
                [$nombreRaw, $horasRaw] = array_pad(explode(':', $segmento, 2), 2, '0');
            } elseif (str_contains($segmento, '=')) {
                [$nombreRaw, $horasRaw] = array_pad(explode('=', $segmento, 2), 2, '0');
            } else {
                $nombreRaw = $segmento;
                $horasRaw = '0';
            }

            $nombre = trim($nombreRaw);
            $horasTexto = trim($horasRaw);

            if ($nombre === '' || mb_strlen($nombre) > 120) {
                $errores[] = "Área o curso inválido en '{$segmento}'.";

                continue;
            }

            if (! preg_match('/^[0-9]{1,2}$/', $horasTexto) || (int) $horasTexto > 60) {
                $errores[] = "Horas inválidas para '{$nombre}' ('{$horasTexto}'). Use un entero entre 0 y 60.";

                continue;
            }

            $horas = (int) $horasTexto;
            $sumaHoras += $horas;
            $items[] = [
                'nombre' => $nombre,
                'horas' => $horas,
            ];
        }

        return [$items, true, $sumaHoras, $errores];
    }
}
