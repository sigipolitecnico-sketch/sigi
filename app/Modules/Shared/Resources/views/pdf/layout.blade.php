<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>@yield('titulo', 'Reporte Institucional SIGI')</title>
    <style>
        @page {
            margin: 22mm 16mm 18mm 16mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #1C1B19;
            margin: 0;
            padding: 0;
            line-height: 1.38;
        }
        .encabezado {
            border-bottom: 1.5px solid #8B1E1E;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .encabezado-tabla {
            width: 100%;
            border-collapse: collapse;
        }
        .institucion-sigla {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #6B675F;
            margin: 0;
        }
        .institucion-nombre {
            font-family: DejaVu Serif, serif;
            font-size: 15px;
            font-weight: normal;
            color: #1C1B19;
            margin: 2px 0 0 0;
        }
        .reporte-titulo {
            font-family: DejaVu Serif, serif;
            font-size: 14px;
            color: #8B1E1E;
            margin: 0;
            text-align: right;
        }
        .reporte-meta {
            font-size: 9px;
            color: #6B675F;
            margin: 2px 0 0 0;
            text-align: right;
        }
        .resumen-bloque {
            border: 1px solid #E6E3DC;
            background-color: #FAF9F6;
            padding: 8px 10px;
            margin-bottom: 12px;
        }
        .resumen-tabla {
            width: 100%;
            border-collapse: collapse;
        }
        .resumen-etiqueta {
            font-size: 8.5px;
            text-transform: uppercase;
            color: #6B675F;
        }
        .resumen-valor {
            font-size: 11px;
            font-weight: bold;
            color: #1C1B19;
        }
        table.datos {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        table.datos thead th {
            background-color: #F3F1EC;
            border-top: 1px solid #E6E3DC;
            border-bottom: 1px solid #E6E3DC;
            padding: 6px 6px;
            text-align: left;
            font-size: 9px;
            font-weight: bold;
            color: #6B675F;
            text-transform: uppercase;
        }
        table.datos tbody td {
            border-bottom: 1px solid #E6E3DC;
            padding: 5px 6px;
            vertical-align: top;
            font-size: 9.5px;
            color: #1C1B19;
        }
        .codigo {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 8.5px;
            border: 1px solid #E6E3DC;
            padding: 1px 4px;
            background-color: #FFFFFF;
        }
        .texto-secundario {
            color: #6B675F;
            font-size: 8.5px;
        }
        .estado-alerta {
            color: #9B2226;
            font-weight: bold;
        }
        .estado-pendiente {
            color: #A67C2E;
            font-weight: bold;
        }
        .pie {
            position: fixed;
            bottom: -10mm;
            left: 0;
            right: 0;
            border-top: 1px solid #E6E3DC;
            padding-top: 4px;
            font-size: 8px;
            color: #6B675F;
        }
        .seccion-corte {
            page-break-after: always;
        }
        .seccion-corte:last-child {
            page-break-after: auto;
        }
    </style>
    @yield('estilos')
</head>
<body>
    <header class="encabezado">
        <table class="encabezado-tabla">
            <tr>
                <td style="width: 58%; vertical-align: bottom;">
                    <p class="institucion-sigla">SIGI · Sistema Integrado de Gestión Institucional</p>
                    <p class="institucion-nombre">I.E. Politécnico Rafael Santiago Loayza Guevara</p>
                </td>
                <td style="width: 42%; vertical-align: bottom;">
                    <p class="reporte-titulo">@yield('encabezado_reporte', 'Reporte Oficial')</p>
                    <p class="reporte-meta">@yield('subtitulo_reporte', 'Emitido el ' . now()->format('d/m/Y H:i'))</p>
                </td>
            </tr>
        </table>
    </header>

    <main>
        @yield('contenido')
    </main>

    <footer class="pie">
        SIGI · I.E. Politécnico Rafael Santiago Loayza Guevara — Documento institucional generado el {{ now()->format('d/m/Y H:i') }}
    </footer>
</body>
</html>
