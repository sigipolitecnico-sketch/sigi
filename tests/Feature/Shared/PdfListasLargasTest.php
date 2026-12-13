<?php

use App\Modules\GestionTalleres\Reports\DeudoresTalleresReport;
use App\Modules\OficinaMatricula\Reports\DerivacionesReport;
use App\Modules\OficinaMatricula\Reports\NominaMatriculaReport;

/**
 * Los PDF de listas largas deben generarse con miles de registros en pocos segundos.
 * Con dompdf: 650 deudores pasaban de 30 s, la nómina de 2 900 alumnos tardaba casi un minuto
 * y el libro de 3 000 derivaciones superaba 4 GB de memoria. Ahora usan PdfTablaRapida (FPDF).
 */
function paginasPdf(string $contenido): int
{
    preg_match('/\/Count (\d+)/', $contenido, $m);

    return (int) ($m[1] ?? 0);
}

function medirPdf(callable $generar): array
{
    $inicio = microtime(true);
    $respuesta = $generar();

    return [$respuesta, microtime(true) - $inicio];
}

it('genera el PDF de 3000 deudores en segundos', function () {
    $deudores = [];
    for ($i = 1; $i <= 3000; $i++) {
        $deudores[] = [
            'taller_codigo' => 'CARP', 'taller_nombre' => 'Carpintería y Ebanistería', 'grado' => '3.°', 'seccion' => 'A',
            'tipo_documento' => 'dni', 'numero_documento' => sprintf('7%07d', $i), 'codigo_siagie' => sprintf('%014d', $i),
            'nombre_completo' => "Ñahui Quispe, Alumno de prueba {$i}",
            'conceptos_adeudados' => [
                ['nombre' => 'Cuota Comité de Taller 2026', 'estado' => 'parcial', 'monto_pagado' => 50, 'saldo_pendiente' => 80],
                ['nombre' => 'Cuota 2025', 'estado' => 'deuda', 'saldo_pendiente' => 130],
            ],
            'conceptos_resumen' => '', 'monto_pendiente' => 210, 'apoderado_telefono' => '958000000',
        ];
    }
    $reporte = ['anio' => ['anio' => 2026, 'estado' => 'activo'], 'filtro_etiqueta' => 'General', 'totales' => ['deudores' => 3000, 'monto_pendiente' => 630000], 'deudores' => $deudores];

    [$respuesta, $segundos] = medirPdf(fn () => app(DeudoresTalleresReport::class)->descargar($reporte, 'deudores.pdf'));

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($respuesta->headers->get('content-type'))->toBe('application/pdf')
        ->and(paginasPdf((string) $respuesta->getContent()))->toBeGreaterThan(100)
        ->and($segundos)->toBeLessThan(25);
});

it('genera la nómina PDF de 3000 alumnos (una hoja por sección) en segundos', function () {
    $grupos = [];
    for ($s = 1; $s <= 60; $s++) {
        $estudiantes = [];
        for ($i = 1; $i <= 50; $i++) {
            $estudiantes[] = [
                'nro_orden' => $i, 'tipo_documento' => 'dni', 'numero_documento' => sprintf('7%07d', $s * 100 + $i), 'codigo_siagie' => null,
                'nombre_completo' => "Peña Ruíz, Alumno {$s}-{$i}", 'estado_matricula' => $i === 1 ? 'retirado' : 'matriculado',
                'tipo_matricula' => 'ratificacion', 'apoderado_nombre' => 'Apoderado de prueba', 'apoderado_telefono' => '958111222',
            ];
        }
        $grupos[] = ['grado' => (($s % 5) + 1).'.° grado', 'letra' => chr(65 + ($s % 12)), 'estudiantes' => $estudiantes];
    }
    $nomina = ['anio' => ['anio' => 2026, 'estado' => 'activo'], 'total_estudiantes' => 3000, 'grupos' => $grupos];

    [$respuesta, $segundos] = medirPdf(fn () => app(NominaMatriculaReport::class)->descargar($nomina, 'nomina.pdf'));

    expect($respuesta->getStatusCode())->toBe(200)
        ->and(paginasPdf((string) $respuesta->getContent()))->toBeGreaterThanOrEqual(60)
        ->and($segundos)->toBeLessThan(25);
});

it('genera el libro de 3000 derivaciones en PDF en segundos', function () {
    $items = [];
    for ($i = 1; $i <= 3000; $i++) {
        $items[] = [
            'correlativo' => sprintf('%04d', $i), 'fecha_ingreso' => '10/05/2026', 'documento' => "OFICIO N.° {$i}-2026", 'tipo_documento' => 'Oficio',
            'interesado_nombre' => 'Interesado de prueba', 'interesado_detalle' => 'Padre de familia', 'asunto' => 'Solicitud de constancia de estudios con un texto de largo normal',
            'observacion' => $i % 3 === 0 ? 'Observación' : null, 'anulada' => $i % 50 === 0, 'motivo_anulacion' => 'Duplicado',
            'destino' => 'Dirección', 'fecha_derivacion' => '11/05/2026',
        ];
    }
    $reporte = ['anio' => ['anio' => 2026, 'estado' => 'activo'], 'total_registros' => 3000, 'items' => $items];

    [$respuesta, $segundos] = medirPdf(fn () => app(DerivacionesReport::class)->descargar($reporte, 'derivaciones.pdf'));

    expect($respuesta->getStatusCode())->toBe(200)
        ->and(paginasPdf((string) $respuesta->getContent()))->toBeGreaterThan(100)
        ->and($segundos)->toBeLessThan(25);
});
