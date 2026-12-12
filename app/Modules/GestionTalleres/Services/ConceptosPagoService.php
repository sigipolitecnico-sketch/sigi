<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConceptosPagoService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly GenerarPagosTallerService $generarPagos,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): ConceptoPago
    {
        $anioId = (int) ($datos['anio_escolar_id'] ?? 0);
        $tallerId = (int) ($datos['taller_id'] ?? 0);
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $monto = isset($datos['monto']) && $datos['monto'] !== '' ? round((float) $datos['monto'], 2) : -1;
        $orden = isset($datos['orden']) && (int) $datos['orden'] > 0 ? (int) $datos['orden'] : 1;
        $activo = array_key_exists('activo', $datos) ? (bool) $datos['activo'] : true;
        $gradoIds = $this->normalizarIds($datos['grado_ids'] ?? null);

        if ($nombre === '') {
            $nombre = $this->generarNombrePorDefecto($anioId, $tallerId);
        }

        $this->validarAnioYTaller($anioId, $tallerId);
        $this->validarNombreYMonto($anioId, $tallerId, $nombre, $monto, $gradoIds);

        return DB::transaction(function () use ($anioId, $tallerId, $nombre, $monto, $orden, $activo, $gradoIds) {
            $concepto = ConceptoPago::create([
                'anio_escolar_id' => $anioId,
                'taller_id' => $tallerId,
                'grado_ids' => $gradoIds !== [] ? $gradoIds : null,
                'seccion_ids' => null,
                'nombre' => $nombre,
                'monto' => number_format($monto, 2, '.', ''),
                'orden' => $orden,
                'activo' => $activo,
            ]);

            if ($concepto->activo) {
                $this->generarPagos->sincronizarParaConcepto($concepto);
            }

            return $concepto;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(ConceptoPago $concepto, array $datos): ConceptoPago
    {
        $anioId = (int) $concepto->anio_escolar_id;
        $tallerId = (int) $concepto->taller_id;

        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden editar conceptos de pago en un año escolar cerrado.',
            ]);
        }

        $nombreRaw = array_key_exists('nombre', $datos) ? trim((string) ($datos['nombre'] ?? '')) : (string) $concepto->nombre;
        $nombre = $nombreRaw !== '' ? $nombreRaw : (string) $concepto->nombre;
        $monto = array_key_exists('monto', $datos) && $datos['monto'] !== '' && $datos['monto'] !== null
            ? round((float) $datos['monto'], 2)
            : (float) $concepto->monto;
        $orden = isset($datos['orden']) && (int) $datos['orden'] > 0 ? (int) $datos['orden'] : (int) $concepto->orden;
        $activo = array_key_exists('activo', $datos) ? (bool) $datos['activo'] : (bool) $concepto->activo;
        $gradoIds = array_key_exists('grado_ids', $datos)
            ? $this->normalizarIds($datos['grado_ids'])
            : $this->normalizarIds($concepto->grado_ids);

        $this->validarNombreYMonto($anioId, $tallerId, $nombre, $monto, $gradoIds, (int) $concepto->id);

        return DB::transaction(function () use ($concepto, $nombre, $monto, $orden, $activo, $gradoIds) {
            $concepto->fill([
                'nombre' => $nombre,
                'monto' => number_format($monto, 2, '.', ''),
                'orden' => $orden,
                'activo' => $activo,
                'grado_ids' => $gradoIds !== [] ? $gradoIds : null,
                'seccion_ids' => null,
            ]);
            $concepto->save();

            if ($concepto->activo) {
                $this->generarPagos->sincronizarParaConcepto($concepto);
            }

            return $concepto->fresh();
        });
    }

    /**
     * @return list<int>
     */
    private function normalizarIds(mixed $valor): array
    {
        if (! is_array($valor)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $valor),
            fn (int $id) => $id > 0,
        )));
        sort($ids);

        return $ids;
    }

    private function generarNombrePorDefecto(int $anioEscolarId, int $tallerId): string
    {
        $cantidad = ConceptoPago::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->count();

        return $cantidad === 0 ? 'Cuota de Taller' : 'Cuota de Taller #'.($cantidad + 1);
    }

    private function validarAnioYTaller(int $anioEscolarId, int $tallerId): void
    {
        if ($this->anioEscolarService->obtener($anioEscolarId) === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden crear conceptos de pago en un año escolar cerrado.',
            ]);
        }

        $talleresActivos = collect($this->talleresCatalogo->talleresActivos())->keyBy('id');
        if (! $talleresActivos->has($tallerId)) {
            throw ValidationException::withMessages([
                'taller_id' => 'Seleccione un taller técnico activo válido.',
            ]);
        }
    }

    /**
     * @param  list<int>  $gradoIds
     */
    private function validarNombreYMonto(
        int $anioEscolarId,
        int $tallerId,
        string $nombre,
        float $monto,
        array $gradoIds,
        ?int $ignorarId = null,
    ): void {
        if ($monto < 0) {
            throw ValidationException::withMessages([
                'monto' => 'El monto del concepto es obligatorio y no puede ser negativo.',
            ]);
        }

        $similares = ConceptoPago::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->when($ignorarId !== null, fn ($q) => $q->whereKeyNot($ignorarId))
            ->get();

        foreach ($similares as $existente) {
            $gExist = $this->normalizarIds($existente->grado_ids);

            if ($gExist === $gradoIds) {
                throw ValidationException::withMessages([
                    'nombre' => 'Ya existe un concepto de pago con ese nombre y el mismo alcance de grados en este taller.',
                ]);
            }
        }
    }
}
