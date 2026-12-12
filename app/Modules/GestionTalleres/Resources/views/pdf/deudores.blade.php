@extends('shared::pdf.layout')

@section('titulo', 'Lista Global de Deudores de Talleres · ' . ($reporte['anio']['anio'] ?? ''))
@section('encabezado_reporte', 'Relación Oficial de Deudores de Talleres Técnicos')
@section('subtitulo_reporte', 'Año Escolar ' . ($reporte['anio']['anio'] ?? '') . ' · ' . ($reporte['filtro_etiqueta'] ?? ''))

@section('contenido')
    <div class="resumen-bloque">
        <table class="resumen-tabla">
            <tr>
                <td style="width: 28%;">
                    <div class="resumen-etiqueta">Año Escolar</div>
                    <div class="resumen-valor">{{ $reporte['anio']['anio'] ?? '—' }} ({{ ucfirst($reporte['anio']['estado'] ?? '') }})</div>
                </td>
                <td style="width: 32%;">
                    <div class="resumen-etiqueta">Criterio Aplicado</div>
                    <div class="resumen-valor">{{ $reporte['filtro_etiqueta'] ?? 'General' }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="resumen-etiqueta">Estudiantes con Deuda</div>
                    <div class="resumen-valor">{{ $reporte['totales']['deudores'] ?? 0 }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="resumen-etiqueta">Monto Total Pendiente</div>
                    <div class="resumen-valor estado-alerta">S/ {{ number_format((float) ($reporte['totales']['monto_pendiente'] ?? 0), 2) }}</div>
                </td>
            </tr>
        </table>
    </div>

    @if(empty($reporte['deudores']))
        <p class="texto-secundario">No se registran estudiantes con deudas pendientes para los filtros seleccionados.</p>
    @else
        <table class="datos">
            <thead>
                <tr>
                    <th style="width: 4%;">#</th>
                    <th style="width: 16%;">Taller Técnico</th>
                    <th style="width: 8%;">Grado/Sec.</th>
                    <th style="width: 13%;">Identificación</th>
                    <th style="width: 22%;">Estudiante</th>
                    <th style="width: 19%;">Conceptos Adeudados</th>
                    <th style="width: 10%; text-align: right;">Pendiente</th>
                    <th style="width: 8%;">Apoderado / Tel.</th>
                </tr>
            </thead>
            <tbody>
                @foreach($reporte['deudores'] as $idx => $d)
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>
                            <span class="codigo">{{ $d['taller_codigo'] }}</span><br>
                            <span>{{ $d['taller_nombre'] }}</span>
                        </td>
                        <td>{{ $d['grado'] }} {{ $d['seccion'] }}</td>
                        <td>
                            @if(!empty($d['numero_documento']))
                                <span class="codigo">{{ strtoupper((string) $d['tipo_documento']) }} {{ $d['numero_documento'] }}</span>
                            @else
                                <span class="texto-secundario">Sin doc.</span>
                            @endif
                            @if(!empty($d['codigo_siagie']))
                                <br><span class="texto-secundario">SIAGIE: {{ $d['codigo_siagie'] }}</span>
                            @endif
                        </td>
                        <td><strong>{{ $d['nombre_completo'] }}</strong></td>
                        <td>
                            @if(!empty($d['conceptos_adeudados']))
                                @foreach($d['conceptos_adeudados'] as $ca)
                                    <div>
                                        {{ $ca['nombre'] }}
                                        @if(($ca['estado'] ?? 'deuda') === 'parcial')
                                            <span class="estado-pendiente">Parcial</span>
                                            <span class="texto-secundario">(Abonó: S/ {{ number_format((float) ($ca['monto_pagado'] ?? 0), 2) }} · Falta: S/ {{ number_format((float) ($ca['saldo_pendiente'] ?? 0), 2) }})</span>
                                        @else
                                            <span class="texto-secundario">(S/ {{ number_format((float) ($ca['saldo_pendiente'] ?? $ca['monto'] ?? 0), 2) }})</span>
                                        @endif
                                    </div>
                                @endforeach
                            @else
                                {{ $d['conceptos_resumen'] }}
                            @endif
                        </td>
                        <td style="text-align: right;" class="estado-alerta">
                            S/ {{ number_format((float) $d['monto_pendiente'], 2) }}
                        </td>
                        <td>
                            @if(!empty($d['apoderado_telefono']))
                                <span class="codigo">{{ $d['apoderado_telefono'] }}</span>
                            @else
                                <span class="texto-secundario">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
