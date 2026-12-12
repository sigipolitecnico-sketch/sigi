@extends('shared::pdf.layout')

@section('titulo', 'Ficha de Padrón · ' . ($ficha['nombre_completo'] ?? ''))
@section('encabezado_reporte', 'Ficha de Padrón del Estudiante')
@section('subtitulo_reporte', 'ID Padrón #' . ($ficha['id'] ?? '') . ' · Emitido el ' . ($emitidoEn ?? now()->format('d/m/Y H:i')))

@section('estilos')
    <style>
        .seccion-titulo {
            font-family: DejaVu Serif, serif;
            font-size: 12px;
            font-weight: bold;
            color: #1C1B19;
            margin: 12px 0 5px 0;
            padding-bottom: 3px;
            border-bottom: 1px solid #E6E3DC;
        }
        table.ficha-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.ficha-tabla td {
            border: 1px solid #E6E3DC;
            padding: 6px 8px;
            vertical-align: top;
            font-size: 9.5px;
        }
        .etiqueta-campo {
            background-color: #FAF9F6;
            color: #6B675F;
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            width: 22%;
        }
        .valor-campo {
            background-color: #FFFFFF;
            color: #1C1B19;
            width: 28%;
        }
        .firmas-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
        }
        .firmas-tabla td {
            width: 50%;
            text-align: center;
            vertical-align: bottom;
            padding: 0 24px;
        }
        .firma-linea {
            border-top: 1px solid #6B675F;
            padding-top: 4px;
            font-size: 8.5px;
            color: #6B675F;
        }
    </style>
@endsection

@section('contenido')
    @php
        $etiquetasCondicion = [
            'nuevo' => 'Nuevo ingresante',
            'ratificacion' => 'Continuador',
            'traslado' => 'Traslado externo',
        ];
        $apo = $ficha['apoderado'] ?? null;
        $matActual = $ficha['matricula_anio_actual'] ?? null;
        $historial = $ficha['historial_matriculas'] ?? [];
        $estadoGeneral = (string) ($ficha['estado'] ?? 'activo');
    @endphp

    <div class="seccion-titulo">1. Datos de Identificación del Estudiante</div>
    <table class="ficha-tabla">
        <tr>
            <td class="etiqueta-campo">Apellidos y Nombres</td>
            <td class="valor-campo" colspan="3">
                <strong style="font-size: 11px;">{{ $ficha['nombre_completo'] }}</strong>
            </td>
        </tr>
        <tr>
            <td class="etiqueta-campo">Apellido Paterno</td>
            <td class="valor-campo">{{ $ficha['apellido_paterno'] }}</td>
            <td class="etiqueta-campo">Apellido Materno</td>
            <td class="valor-campo">{{ !empty($ficha['apellido_materno']) ? $ficha['apellido_materno'] : '—' }}</td>
        </tr>
        <tr>
            <td class="etiqueta-campo">Nombres</td>
            <td class="valor-campo">{{ $ficha['nombres'] }}</td>
            <td class="etiqueta-campo">ID Interno Padrón</td>
            <td class="valor-campo"><span class="codigo">#{{ $ficha['id'] }}</span></td>
        </tr>
        <tr>
            <td class="etiqueta-campo">Documento de Identidad</td>
            <td class="valor-campo">
                @if(!empty($ficha['numero_documento']))
                    <span class="codigo">{{ strtoupper((string) ($ficha['tipo_documento'] ?? '')) }} {{ $ficha['numero_documento'] }}</span>
                @else
                    <span class="texto-secundario">En trámite / Sin documento registrado</span>
                @endif
            </td>
            <td class="etiqueta-campo">Código SIAGIE</td>
            <td class="valor-campo">
                @if(!empty($ficha['codigo_siagie']))
                    <span class="codigo">{{ $ficha['codigo_siagie'] }}</span>
                @else
                    <span class="texto-secundario">No registrado</span>
                @endif
            </td>
        </tr>
        <tr>
            <td class="etiqueta-campo">Estado en Padrón</td>
            <td class="valor-campo">
                @if($estadoGeneral === 'activo')
                    <strong>Activo</strong>
                @else
                    <span class="estado-pendiente">{{ ucfirst($estadoGeneral) }}</span>
                    @if(!empty($ficha['fecha_salida']))
                        <span class="texto-secundario"> ({{ $ficha['fecha_salida'] }})</span>
                    @endif
                @endif
                @if(!empty($ficha['motivo_salida']))
                    <br><span class="texto-secundario">{{ $ficha['motivo_salida'] }}</span>
                @endif
            </td>
            <td class="etiqueta-campo">Grado / Sección Vigente</td>
            <td class="valor-campo">
                @if($matActual)
                    <strong>{{ $matActual['grado'] }} — Sección «{{ $matActual['letra'] }}»</strong>
                    @if(!empty($matActual['anio']))
                        <span class="texto-secundario">({{ $matActual['anio'] }})</span>
                    @endif
                @else
                    <span class="texto-secundario">Sin matrícula vigente en el año consultado</span>
                @endif
            </td>
        </tr>
        <tr>
            <td class="etiqueta-campo">Dirección Domiciliaria</td>
            <td class="valor-campo" colspan="3">
                {{ !empty($ficha['direccion']) ? $ficha['direccion'] : 'No registrada' }}
            </td>
        </tr>
    </table>

    <div class="seccion-titulo">2. Datos del Padre, Madre o Apoderado</div>
    @if($apo)
        <table class="ficha-tabla">
            <tr>
                <td class="etiqueta-campo">Apellidos y Nombres</td>
                <td class="valor-campo" colspan="3"><strong>{{ $apo['nombre_completo'] }}</strong></td>
            </tr>
            <tr>
                <td class="etiqueta-campo">Documento Apoderado</td>
                <td class="valor-campo">
                    @if(!empty($apo['numero_documento']))
                        <span class="codigo">{{ strtoupper((string) ($apo['tipo_documento'] ?? '')) }} {{ $apo['numero_documento'] }}</span>
                    @else
                        <span class="texto-secundario">No registrado</span>
                    @endif
                </td>
                <td class="etiqueta-campo">Teléfono de Contacto</td>
                <td class="valor-campo">
                    @if(!empty($apo['telefono']))
                        <span class="codigo">{{ $apo['telefono'] }}</span>
                    @else
                        <span class="texto-secundario">No registrado</span>
                    @endif
                </td>
            </tr>
        </table>
    @else
        <p style="padding: 8px 10px; border: 1px solid #E6E3DC; background-color: #FAF9F6; color: #6B675F; margin-bottom: 10px;">
            Sin datos de apoderado vinculados en la ficha actual.
        </p>
    @endif

    <div class="seccion-titulo">3. Historial Anual de Matrículas en la Institución</div>
    @if(empty($historial))
        <p style="padding: 10px; border: 1px solid #E6E3DC; text-align: center; color: #6B675F;">
            El estudiante aún no registra matrículas históricas en el sistema.
        </p>
    @else
        <table class="datos">
            <thead>
                <tr>
                    <th style="width: 12%;">Año Escolar</th>
                    <th style="width: 22%;">Grado y Sección</th>
                    <th style="width: 18%;">Condición Ingreso</th>
                    <th style="width: 14%;">F. Matrícula</th>
                    <th style="width: 14%;">Situación</th>
                    <th style="width: 20%;">Observación / Detalle</th>
                </tr>
            </thead>
            <tbody>
                @foreach($historial as $m)
                    @php
                        $estMat = (string) ($m['estado'] ?? '');
                        $tipoMat = (string) ($m['tipo'] ?? '');
                    @endphp
                    <tr>
                        <td><span class="codigo">{{ $m['anio'] ?? $m['anio_escolar_id'] }}</span></td>
                        <td><strong>{{ $m['grado'] }} «{{ $m['letra'] }}»</strong></td>
                        <td>{{ $etiquetasCondicion[$tipoMat] ?? ucfirst($tipoMat) }}</td>
                        <td>{{ $m['fecha_matricula'] ?? '—' }}</td>
                        <td>
                            @if($estMat === 'anulada')
                                <span class="estado-alerta">Anulada</span>
                            @elseif($estMat === 'matriculado')
                                Matriculado
                            @else
                                <span class="estado-pendiente">{{ ucfirst($estMat) }}</span>
                            @endif
                        </td>
                        <td>
                            @if(!empty($m['motivo_anulacion']))
                                <span class="estado-alerta">Anulada: {{ $m['motivo_anulacion'] }}</span>
                            @elseif(!empty($m['observacion']))
                                {{ $m['observacion'] }}
                            @else
                                <span class="texto-secundario">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="firmas-tabla">
        <tr>
            <td>
                <div class="firma-linea">Oficina y Matrícula · Sello y Firma</div>
            </td>
            <td>
                <div class="firma-linea">Padre, Madre o Apoderado · Conformidad</div>
            </td>
        </tr>
    </table>
@endsection
