@extends('shared::pdf.layout')

@section('titulo', 'Libro y Cargo de Derivación de Documentos ' . ($reporte['anio']['anio'] ?? ''))
@section('encabezado_reporte', 'Nómina y Cargo de Derivación de Documentos · ' . ($reporte['anio']['anio'] ?? ''))
@section('subtitulo_reporte', ($reporte['filtro_etiqueta'] ?? 'Todos los vigentes') . ' · Emitido ' . now()->format('d/m/Y H:i'))

@section('estilos')
    <style>
        .celda-cargo {
            height: 36px;
            vertical-align: bottom !important;
        }
        .linea-firma {
            border-top: 1px dashed #9C978B;
            padding-top: 2px;
            margin-top: 18px;
            font-size: 8px;
            color: #6B675F;
        }
    </style>
@endsection

@section('contenido')
    <div class="resumen-bloque">
        <table class="resumen-tabla">
            <tr>
                <td style="width: 18%;">
                    <span class="resumen-etiqueta">Libro Anual</span><br>
                    <span class="resumen-valor">{{ $reporte['anio']['anio'] ?? '—' }} ({{ ucfirst($reporte['anio']['estado'] ?? '') }})</span>
                </td>
                <td style="width: 30%;">
                    <span class="resumen-etiqueta">Estado Filtrado</span><br>
                    <span class="resumen-valor">{{ $reporte['estado_etiqueta'] ?? 'Todos los vigentes' }}</span>
                </td>
                <td style="width: 36%;">
                    <span class="resumen-etiqueta">Rango de Ingreso / Búsqueda</span><br>
                    <span class="resumen-valor">
                        {{ $reporte['rango_fechas_etiqueta'] ?? 'Todo el año escolar' }}
                        @if(!empty($reporte['buscar']))
                            · «{{ $reporte['buscar'] }}»
                        @endif
                    </span>
                </td>
                <td style="width: 16%; text-align: right;">
                    <span class="resumen-etiqueta">Total Documentos</span><br>
                    <span class="resumen-valor">{{ $reporte['total_registros'] ?? 0 }}</span>
                </td>
            </tr>
        </table>
    </div>

    @if(empty($reporte['items']))
        <p style="padding: 18px 0; text-align: center; color: #6B675F;">
            No se encontraron documentos registrados con los filtros seleccionados.
        </p>
    @else
        <table class="datos">
            <thead>
                <tr>
                    <th style="width: 6%;">N.º</th>
                    <th style="width: 9%;">F. Ingreso</th>
                    <th style="width: 16%;">Documento / Tipo</th>
                    <th style="width: 18%;">Interesado / Remitente</th>
                    <th style="width: 20%;">Asunto / Observación</th>
                    <th style="width: 13%;">Destino / Derivación</th>
                    <th style="width: 18%;">Recepción / Firma y Sello (Cargo)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($reporte['items'] as $d)
                    <tr>
                        <td><span class="codigo">{{ $d['correlativo'] }}</span></td>
                        <td>{{ $d['fecha_ingreso'] ?? '—' }}</td>
                        <td>
                            <strong>{{ $d['documento'] }}</strong><br>
                            <span class="texto-secundario">{{ $d['tipo_documento'] }}</span>
                        </td>
                        <td>
                            <strong>{{ $d['interesado_nombre'] }}</strong><br>
                            <span class="texto-secundario">{{ $d['interesado_detalle'] }}</span>
                        </td>
                        <td>
                            {{ $d['asunto'] }}
                            @if(!empty($d['observacion']))
                                <br><span class="texto-secundario">Obs.: {{ $d['observacion'] }}</span>
                            @endif
                            @if(!empty($d['anulada']) && !empty($d['motivo_anulacion']))
                                <br><span class="estado-alerta">Anulado: {{ $d['motivo_anulacion'] }}</span>
                            @endif
                        </td>
                        <td>
                            @if(!empty($d['anulada']))
                                <span class="estado-alerta">Anulado</span>
                            @elseif(!empty($d['destino']) && !empty($d['fecha_derivacion']))
                                <strong>{{ $d['destino'] }}</strong><br>
                                <span class="texto-secundario">Derivado: {{ $d['fecha_derivacion'] }}</span>
                            @elseif(!empty($d['destino']))
                                <strong>{{ $d['destino'] }}</strong><br>
                                <span class="estado-pendiente">Sin fecha de derivación</span>
                            @else
                                <span class="estado-pendiente">Pendiente de derivar</span>
                            @endif
                        </td>
                        <td class="celda-cargo">
                            @if(!empty($d['anulada']))
                                <span class="texto-secundario">Sin efecto (registro anulado)</span>
                            @else
                                <div class="linea-firma">Firma / Sello · Fecha: ____/____/______</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
