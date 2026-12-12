@extends('shared::pdf.layout')

@section('titulo', 'Ficha Histórica de Talleres y Deudas · ' . ($ficha['estudiante']['nombre_completo'] ?? ''))
@section('encabezado_reporte', 'Ficha Individual Histórica de Talleres y Deudas')
@section('subtitulo_reporte', 'Emitida el ' . now()->format('d/m/Y H:i'))

@section('contenido')
    <div class="resumen-bloque">
        <table class="resumen-tabla">
            <tr>
                <td style="width: 44%;">
                    <div class="resumen-etiqueta">Estudiante</div>
                    <div class="resumen-valor">{{ $ficha['estudiante']['nombre_completo'] ?? '—' }}</div>
                    <div class="texto-secundario" style="margin-top: 2px;">
                        @if(!empty($ficha['estudiante']['numero_documento']))
                            Documento: <span class="codigo">{{ strtoupper((string) $ficha['estudiante']['tipo_documento']) }} {{ $ficha['estudiante']['numero_documento'] }}</span>
                        @else
                            Documento pendiente de regularización
                        @endif
                        @if(!empty($ficha['estudiante']['codigo_siagie']))
                            · SIAGIE: <span class="codigo">{{ $ficha['estudiante']['codigo_siagie'] }}</span>
                        @endif
                    </div>
                </td>
                <td style="width: 30%;">
                    <div class="resumen-etiqueta">Apoderado Registrado</div>
                    <div class="resumen-valor">{{ $ficha['apoderado']['apoderado'] ?? 'Sin apoderado registrado' }}</div>
                    @if(!empty($ficha['apoderado']['telefono']))
                        <div class="texto-secundario" style="margin-top: 2px;">
                            Teléfono: <span class="codigo">{{ $ficha['apoderado']['telefono'] }}</span>
                        </div>
                    @endif
                </td>
                <td style="width: 13%;">
                    <div class="resumen-etiqueta">Total Pagado</div>
                    <div class="resumen-valor">S/ {{ number_format((float) ($ficha['totales']['total_pagado'] ?? 0), 2) }}</div>
                </td>
                <td style="width: 13%;">
                    <div class="resumen-etiqueta">Deuda Acumulada</div>
                    <div class="resumen-valor {{ ($ficha['totales']['total_deuda'] ?? 0) > 0 ? 'estado-alerta' : '' }}">
                        S/ {{ number_format((float) ($ficha['totales']['total_deuda'] ?? 0), 2) }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    @if(empty($ficha['periodos']))
        <p class="texto-secundario">El estudiante aún no registra inscripciones históricas en talleres técnicos.</p>
    @else
        @foreach($ficha['periodos'] as $p)
            <div style="margin-bottom: 14px;">
                <div style="border-bottom: 1px solid #E6E3DC; padding-bottom: 4px; margin-bottom: 6px;">
                    <strong>Año Escolar {{ $p['anio'] }}</strong>
                    <span class="texto-secundario">
                        ({{ ucfirst($p['estado_anio']) }}) · {{ $p['grado'] }} {{ $p['seccion'] }} · Taller:
                    </span>
                    <span class="codigo">{{ $p['taller_codigo'] }}</span>
                    <strong>{{ $p['taller_nombre'] }}</strong>
                </div>

                @if(!empty($p['cambios']))
                    <p class="texto-secundario" style="margin: 0 0 6px 0;">
                        <strong>Cambios de taller en el periodo:</strong>
                        @foreach($p['cambios'] as $cb)
                            {{ $cb['fecha_cambio'] }}: {{ $cb['origen'] }} → {{ $cb['destino'] }} ({{ $cb['motivo'] }})@if(!$loop->last); @endif
                        @endforeach
                    </p>
                @endif

                @if(empty($p['pagos']))
                    <p class="texto-secundario">Sin conceptos de pago generados en este año escolar.</p>
                @else
                    <table class="datos">
                        <thead>
                            <tr>
                                <th style="width: 34%;">Concepto</th>
                                <th style="width: 14%; text-align: right;">Monto</th>
                                <th style="width: 16%;">Estado</th>
                                <th style="width: 20%;">Comprobante / Voucher</th>
                                <th style="width: 16%;">Fecha Pago</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($p['pagos'] as $pago)
                                <tr>
                                    <td>
                                        {{ $pago['concepto'] }}
                                        @if(!empty($pago['es_pago_anio_anterior']) && !empty($pago['anio_recaudacion']))
                                            <br><span class="texto-secundario">Pago de año anterior regularizado en {{ $pago['anio_recaudacion'] }}</span>
                                        @elseif($pago['regularizado_en_anio_cerrado'])
                                            <br><span class="texto-secundario">Regularizado en año cerrado</span>
                                        @endif
                                    </td>
                                    <td style="text-align: right;">
                                        S/ {{ number_format((float) $pago['monto'], 2) }}
                                        @if($pago['estado'] === 'parcial')
                                            <br><span class="texto-secundario">Abonó: S/ {{ number_format((float) ($pago['monto_pagado'] ?? 0), 2) }}</span>
                                            <br><span class="estado-alerta">Falta: S/ {{ number_format((float) ($pago['saldo_pendiente'] ?? 0), 2) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($pago['estado'] === 'pagado')
                                            <span>Pagado</span>
                                        @elseif($pago['estado'] === 'parcial')
                                            <span class="estado-pendiente">Parcial</span>
                                        @elseif($pago['estado'] === 'deuda')
                                            <span class="estado-alerta">Con deuda</span>
                                        @else
                                            <span class="estado-pendiente">Transferido</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!empty($pago['voucher_numero']))
                                            <span class="codigo">{{ $pago['voucher_numero'] }}</span>
                                        @else
                                            <span class="texto-secundario">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $pago['voucher_fecha'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach
    @endif

    @if(!empty($ficha['comunicaciones']))
        <div style="margin-top: 10px;">
            <p style="font-weight: bold; margin-bottom: 4px;">Registro Histórico de Comunicaciones al Apoderado ({{ count($ficha['comunicaciones']) }})</p>
            <table class="datos">
                <thead>
                    <tr>
                        <th style="width: 18%;">Fecha / Hora</th>
                        <th style="width: 12%;">Año</th>
                        <th style="width: 18%;">Teléfono</th>
                        <th style="width: 52%;">Asunto</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($ficha['comunicaciones'] as $com)
                        <tr>
                            <td>{{ $com['enviada_en'] }}</td>
                            <td>{{ $com['anio'] ?? '—' }}</td>
                            <td><span class="codigo">{{ $com['telefono_destino'] }}</span></td>
                            <td>{{ $com['asunto'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
