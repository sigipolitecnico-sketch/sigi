@extends('shared::pdf.layout')

@php
    $anioNumero = $nomina['anio']['anio'] ?? '';
    $tituloOficial = $nomina['titulo'] ?? ('Estudiantes por grado, sección y especialidad ocupacional - ' . $anioNumero);
    $emitidoEn = $nomina['emitido_en'] ?? now()->format('d/m/Y H:i');
    $inst = $nomina['institucion'] ?? [];
    $filtros = $nomina['filtros_etiqueta'] ?? [];
    $grupos = $nomina['grupos'] ?? [];
@endphp

@section('titulo', $tituloOficial)
@section('encabezado_reporte', $tituloOficial)
@section('subtitulo_reporte', 'Fecha y hora de emisión: ' . $emitidoEn)

@section('estilos')
<style>
    .ficha-siagie {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #E6E3DC;
        background-color: #FAF9F6;
        margin-bottom: 10px;
    }
    .ficha-siagie td {
        border: 1px solid #E6E3DC;
        padding: 4px 7px;
        font-size: 8.5px;
        vertical-align: middle;
    }
    .ficha-siagie .etq {
        color: #6B675F;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.02em;
    }
    .ficha-siagie .val {
        color: #1C1B19;
        font-weight: bold;
    }
    table.nomina-siagie {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
    }
    table.nomina-siagie thead th {
        background-color: #F3F1EC;
        border: 1px solid #E6E3DC;
        padding: 5px 4px;
        text-align: left;
        font-size: 8px;
        font-weight: bold;
        color: #1C1B19;
        text-transform: uppercase;
    }
    table.nomina-siagie tbody td {
        border: 1px solid #E6E3DC;
        padding: 4px 4px;
        font-size: 8.5px;
        color: #1C1B19;
        vertical-align: top;
    }
    .mono-celda {
        font-family: DejaVu Sans Mono, monospace;
        font-size: 8px;
    }
</style>
@endsection

@section('contenido')
    @if(empty($grupos))
        <table class="ficha-siagie">
            <tr>
                <td style="width: 22%;"><span class="etq">CÓDIGO MODULAR:</span> <span class="val">{{ $inst['codigo_modular'] ?? '0636019-0' }}</span></td>
                <td style="width: 48%;" colspan="2"><span class="etq">INSTITUCIÓN EDUCATIVA:</span> <span class="val">{{ $inst['nombre'] ?? 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA' }}</span></td>
                <td style="width: 30%;"><span class="etq">MODALIDAD:</span> <span class="val">{{ $inst['modalidad'] ?? 'Educación Básica Regular' }}</span></td>
            </tr>
            <tr>
                <td><span class="etq">NIVEL:</span> <span class="val">{{ $inst['nivel'] ?? 'Secundaria' }}</span></td>
                <td style="width: 18%;"><span class="etq">TURNO:</span> <span class="val">{{ $inst['turno'] ?? 'MAÑANA' }}</span></td>
                <td style="width: 30%;"><span class="etq">GRADO:</span> <span class="val">{{ $filtros['grado'] ?? 'TODOS' }}</span></td>
                <td><span class="etq">SECCIÓN:</span> <span class="val">{{ $filtros['seccion'] ?? 'TODAS' }}</span></td>
            </tr>
            @if(!empty($filtros['taller']))
                <tr>
                    <td colspan="4"><span class="etq">ESPECIALIDAD / TALLER:</span> <span class="val">{{ $filtros['taller'] }}</span></td>
                </tr>
            @endif
        </table>

        <p style="padding: 16px 0; text-align: center; color: #6B675F;">
            No se registran estudiantes matriculados para los filtros seleccionados en el año escolar {{ $anioNumero }}.
        </p>
    @else
        @foreach($grupos as $grupo)
            <div class="{{ !$loop->last ? 'seccion-corte' : '' }}">
                <table class="ficha-siagie">
                    <tr>
                        <td style="width: 22%;"><span class="etq">CÓDIGO MODULAR:</span> <span class="val">{{ $inst['codigo_modular'] ?? '0636019-0' }}</span></td>
                        <td style="width: 48%;" colspan="2"><span class="etq">INSTITUCIÓN EDUCATIVA:</span> <span class="val">{{ $inst['nombre'] ?? 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA' }}</span></td>
                        <td style="width: 30%;"><span class="etq">MODALIDAD:</span> <span class="val">{{ $inst['modalidad'] ?? 'Educación Básica Regular' }}</span></td>
                    </tr>
                    <tr>
                        <td><span class="etq">NIVEL:</span> <span class="val">{{ $inst['nivel'] ?? 'Secundaria' }}</span></td>
                        <td style="width: 18%;"><span class="etq">TURNO:</span> <span class="val">{{ $inst['turno'] ?? 'MAÑANA' }}</span></td>
                        <td style="width: 30%;"><span class="etq">GRADO:</span> <span class="val">{{ $grupo['grado'] }}</span></td>
                        <td>
                            <span class="etq">SECCIÓN:</span> <span class="val">{{ $grupo['letra'] }}</span>
                            <span class="texto-secundario" style="margin-left: 8px;">(Total: {{ count($grupo['estudiantes']) }})</span>
                        </td>
                    </tr>
                    @if(!empty($filtros['taller']))
                        <tr>
                            <td colspan="4"><span class="etq">ESPECIALIDAD / TALLER:</span> <span class="val">{{ $filtros['taller'] }}</span></td>
                        </tr>
                    @endif
                </table>

                <table class="nomina-siagie">
                    <thead>
                        <tr>
                            <th style="width: 4%; text-align: center;">ÍTEM</th>
                            <th style="width: 7%;">TIPO DE DOCUMENTO</th>
                            <th style="width: 9%;">NÚMERO DE DOCUMENTO</th>
                            <th style="width: 12%;">CÓDIGO DEL ESTUDIANTE</th>
                            <th style="width: 12%;">APELLIDO PATERNO</th>
                            <th style="width: 12%;">APELLIDO MATERNO</th>
                            <th style="width: 14%;">NOMBRES</th>
                            <th style="width: 9%;">ESTADO DE MATRÍCULA</th>
                            <th style="width: 11%;">ESPECIALIDAD OCUPACIONAL</th>
                            <th style="width: 10%;">MÓDULO FORMATIVO</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($grupo['estudiantes'] as $est)
                            <tr>
                                <td style="text-align: center;" class="mono-celda">{{ $est['item'] }}</td>
                                <td class="mono-celda">{{ $est['tipo_documento'] }}</td>
                                <td class="mono-celda">{{ $est['numero_documento'] }}</td>
                                <td class="mono-celda">{{ $est['codigo_siagie'] }}</td>
                                <td>{{ $est['apellido_paterno'] }}</td>
                                <td>{{ $est['apellido_materno'] }}</td>
                                <td>{{ $est['nombres'] }}</td>
                                <td>
                                    @if($est['estado_matricula'] === 'DEFINITIVA')
                                        <span>DEFINITIVA</span>
                                    @else
                                        <span class="estado-pendiente">{{ $est['estado_matricula'] }}</span>
                                    @endif
                                </td>
                                <td>{{ $est['especialidad_ocupacional'] }}</td>
                                <td>{{ $est['modulo_formativo'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif
@endsection
