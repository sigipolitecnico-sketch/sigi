<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Support\ValidadorIdentificacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GuardarEstudianteService
{
    public function __construct(
        private readonly GuardarApoderadoService $guardarApoderado,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): Estudiante
    {
        return DB::transaction(fn () => $this->persistir($datos, null));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Estudiante $estudiante, array $datos): Estudiante
    {
        return DB::transaction(fn () => $this->persistir($datos, $estudiante));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function persistir(array $datos, ?Estudiante $actual): Estudiante
    {
        $apellidoPaterno = array_key_exists('apellido_paterno', $datos)
            ? ValidadorIdentificacion::limpiarTexto($datos['apellido_paterno'])
            : $actual?->apellido_paterno;

        $apellidoMaterno = array_key_exists('apellido_materno', $datos)
            ? ValidadorIdentificacion::limpiarTexto($datos['apellido_materno'])
            : $actual?->apellido_materno;

        $nombres = array_key_exists('nombres', $datos)
            ? ValidadorIdentificacion::limpiarTexto($datos['nombres'])
            : $actual?->nombres;

        $direccion = array_key_exists('direccion', $datos)
            ? ValidadorIdentificacion::limpiarTexto($datos['direccion'])
            : $actual?->direccion;

        if ($apellidoPaterno === null) {
            throw ValidationException::withMessages([
                'apellido_paterno' => 'El apellido paterno del estudiante es obligatorio.',
            ]);
        }

        if ($nombres === null) {
            throw ValidationException::withMessages([
                'nombres' => 'Los nombres del estudiante son obligatorios.',
            ]);
        }

        $tipoRaw = array_key_exists('tipo_documento', $datos) ? $datos['tipo_documento'] : $actual?->tipo_documento;
        $numRaw = array_key_exists('numero_documento', $datos) ? $datos['numero_documento'] : $actual?->numero_documento;

        $doc = ValidadorIdentificacion::normalizarDocumento($tipoRaw, $numRaw);
        if ($doc['errores'] !== []) {
            throw ValidationException::withMessages($doc['errores']);
        }

        // Prohibido autogenerar codigo SIAGIE: solo se persiste si el usuario lo proporciono explicitamente.
        $siagieRaw = array_key_exists('codigo_siagie', $datos) ? $datos['codigo_siagie'] : $actual?->codigo_siagie;
        $siagie = ValidadorIdentificacion::normalizarSiagie($siagieRaw);
        if ($siagie['error'] !== null) {
            throw ValidationException::withMessages([
                'codigo_siagie' => $siagie['error'],
            ]);
        }

        if ($doc['numero_documento'] !== null) {
            $existeDoc = Estudiante::query()
                ->where('numero_documento', $doc['numero_documento'])
                ->when($actual !== null, fn ($q) => $q->whereKeyNot($actual->id))
                ->exists();

            if ($existeDoc) {
                throw ValidationException::withMessages([
                    'numero_documento' => 'Ya existe otro estudiante registrado con este número de documento.',
                ]);
            }
        }

        if ($siagie['codigo_siagie'] !== null) {
            $existeSiagie = Estudiante::query()
                ->where('codigo_siagie', $siagie['codigo_siagie'])
                ->when($actual !== null, fn ($q) => $q->whereKeyNot($actual->id))
                ->exists();

            if ($existeSiagie) {
                throw ValidationException::withMessages([
                    'codigo_siagie' => 'Ya existe otro estudiante registrado con este código SIAGIE.',
                ]);
            }
        }

        $apoderadoPrevio = $actual?->apoderado;
        $apoderado = $this->guardarApoderado->resolverDesdeFormulario($datos, $apoderadoPrevio);

        $atributos = [
            'apellido_paterno' => $apellidoPaterno,
            'apellido_materno' => $apellidoMaterno,
            'nombres' => $nombres,
            'tipo_documento' => $doc['tipo_documento'],
            'numero_documento' => $doc['numero_documento'],
            'codigo_siagie' => $siagie['codigo_siagie'],
            'apoderado_id' => $apoderado?->id,
            'direccion' => $direccion,
        ];

        if ($actual === null) {
            $atributos['estado'] = 'activo';
            $estudiante = Estudiante::create($atributos);
        } else {
            $actual->fill($atributos);
            $actual->save();
            $estudiante = $actual;
        }

        return $estudiante->load('apoderado');
    }
}
