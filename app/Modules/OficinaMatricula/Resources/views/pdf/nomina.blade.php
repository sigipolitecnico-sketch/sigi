@extends('shared::pdf.layout')

@section('titulo', 'Nómina de Matrícula ' . ($nomina['anio']['anio'] ?? ''))
@section('encabezado_reporte', 'Nómina Oficial de Matrícula · ' . ($nomina['anio']['anio'] ?? ''))
@section('subtitulo_reporte', ($nomina['filtro_etiqueta'] ?? 'Todas las secciones') . ' · Emitido ' . now()->format('d/m/Y H:i'))

@section('contenido')
    @php
        $etiquetasCondicion = [
            'nuevo' => 'Nuevo ingresante',
            'ratificacion' => 'Continuador',
            'traslado' => 'Traslado externo',
        ];
    @endphp

    <div class="resumen-bloque">
        <table class="resumen-tabla">
            <tr>
                <td style="width: 18%;">
                    <span class="resumen-etiqueta">Año Escolar</span><br>
                    <span class="resumen-valor">{{ $nomina['anio']['anio'] ?? '—' }} ({{ ucfirst($nomina['anio']['estado'] ?? '') }})</span>
                </td>
                <td style="width: 26%;">
                    <span class="resumen-etiqueta">Grado / Sección</span><br>
                    <span class="resumen-valor">{{ $nomina['alcance_etiqueta'] ?? $nomina['filtro_etiqueta'] ?? 'Todas las secciones' }}</span>
                </td>
                <td style="width: 40%;">
                    <span class="resumen-etiqueta">Situación y Condición Aplicadas</span><br>
                    <span class="resumen-valor">
                        {{ $nomina['situacion_etiqueta'] ?? 'Matriculados activos (en aula)' }} · {{ $nomina['condicion_etiqueta'] ?? 'Todos los ingresos' }}
                    </span>
                </td>
                <td style="width: 16%; text-align: right;">
                    <span class="resumen-etiqueta">Total Estudiantes</span><br>
                    <span class="resumen-valor">{{ $nomina['total_estudiantes'] ?? 0 }}</span>
                </td>
            </tr>
        </table>
    </div>

    @if(empty($nomina['grupos']))
        <p style="padding: 18px 0; text-align: center; color: #6B675F;">
            No se encontraron estudiantes matriculados con los filtros seleccionados.
        </p>
    @else
        @foreach($nomina['grupos'] as $grupo)
            <div class="{{ !$loop->last ? 'seccion-corte' : '' }}">
                <table style="width: 100%; border-collapse: collapse; margin-bottom: 6px;">
                    <tr>
                        <td style="font-family: DejaVu Serif, serif; font-size: 13px; color: #1C1B19;">
                            <strong>{{ $grupo['grado'] }} — Sección «{{ $grupo['letra'] }}»</strong>
                        </td>
                        <td style="text-align: right; font-size: 9.5px; color: #6B675F;">
                            Registros en sección: <strong>{{ count($grupo['estudiantes']) }}</strong>
                        </td>
                    </tr>
                </table>

                <table class="datos">
                    <thead>
                        <tr>
                            <th style="width: 5%;">N.º</th>
                            <th style="width: 15%;">Documento</th>
                            <th style="width: 17%;">Código SIAGIE</th>
                            <th style="width: 30%;">Apellidos y Nombres</th>
                            <th style="width: 13%;">Condición</th>
                            <th style="width: 20%;">Apoderado / Teléfono</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($grupo['estudiantes'] as $est)
                            @php
                                $estadoMat = $est['estado_matricula'] ?? 'matriculado';
                                $tipoMat = $est['tipo_matricula'] ?? '';
                            @endphp
                            <tr>
                                <td>{{ $est['nro_orden'] }}</td>
                                <td>
                                    @if(!empty($est['numero_documento']))
                                        <span class="codigo">{{ strtoupper($est['tipo_documento'] ?? '') }} {{ $est['numero_documento'] }}</span>
                                    @else
                                        <span class="texto-secundario">Pendiente</span>
                                    @endif
                                </td>
                                <td>
                                    @if(!empty($est['codigo_siagie']))
                                        <span class="codigo">{{ $est['codigo_siagie'] }}</span>
                                    @else
                                        <span class="texto-secundario">—</span>
                                    @endif
                                </td>
                                <td>
                                    <strong>{{ $est['nombre_completo'] }}</strong>
                                    @if($estadoMat === 'anulada')
                                        <br><span class="estado-alerta">Anulada{{ !empty($est['motivo_anulacion']) ? ': ' . $est['motivo_anulacion'] : '' }}</span>
                                    @elseif($estadoMat !== 'matriculado')
                                        <br><span class="estado-pendiente">{{ ucfirst($estadoMat) }}</span>
                                    @endif
                                </td>
                                <td>{{ $etiquetasCondicion[$tipoMat] ?? ucfirst($tipoMat) }}</td>
                                <td>
                                    @if(!empty($est['apoderado_nombre']))
                                        {{ $est['apoderado_nombre'] }}
                                        @if(!empty($est['apoderado_telefono']))
                                            <br><span class="texto-secundario">Tel. {{ $est['apoderado_telefono'] }}</span>
                                        @endif
                                    @else
                                        <span class="texto-secundario">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif
@endsection
