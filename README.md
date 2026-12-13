# SIGI — Sistema Integrado de Gestión Institucional

I.E. Politécnico Rafael Santiago Loayza Guevara · Laravel 12 + PostgreSQL 16 + React 19 / Inertia v2 (monolito modular).

Módulos: **Administración**, **Gestión de Personal**, **Oficina y Matrícula** y **Gestión de Talleres**, sobre el núcleo compartido `Shared`.

Bienes Patrimoniales **ya no es parte de SIGI**: desde diciembre de 2026 es un sistema aparte, local (una PC con Windows), sin login, con su propio proyecto (`../bienes-patrimoniales`), base de datos e instalador.

---

## Instalar (colegio, presentación o servidor)

Ver **`docs/INSTALACION.md`**: instalador de un comando para un servidor Ubuntu nuevo (restaura los
datos del colegio y Google Drive), instalador de Windows de doble clic (plan B) y cómo actualizar.
Los paquetes con datos se arman con `bash scripts/empaquetar.sh` y **no** van en GitHub.

¿Quieres mejorar SIGI? Lee **`docs/manuales/02-GUIA-PARA-PRACTICANTES.md`**.

## Entorno de desarrollo en Windows (primera vez)

Requisito: tener **Node.js 22 o superior** instalado. PHP y PostgreSQL se descargan solos, en versión portable (no requieren administrador ni tocan el sistema).

```powershell
powershell -ExecutionPolicy Bypass -File scripts\windows\instalar-entorno.ps1
```

El script deja todo en `..\sigi-runtime` (PHP 8.4, PostgreSQL 16 en el puerto **5433**, Composer), crea las bases `sigi` y `sigi_testing`, instala dependencias, compila la interfaz y carga datos de demostración. Se puede volver a ejecutar sin riesgo.

## Uso diario

| Acción | Cómo |
|---|---|
| Iniciar SIGI | doble clic en `scripts\windows\iniciar-sigi.bat` → abre http://127.0.0.1:8000 |
| Detener SIGI | doble clic en `scripts\windows\detener-sigi.bat` |
| Usuario de prueba | `admin` / `admin` (solo en local; tiene los 4 roles) |

`iniciar-sigi.bat` levanta PostgreSQL, aplica migraciones pendientes y abre tres ventanas minimizadas: servidor web, cola de trabajos (subida de vouchers a Drive) y tareas programadas (reintento de vouchers y limpiezas).

## Comandos útiles

| Comando | Para qué |
|---|---|
| `php artisan sigi:diagnostico` | Revisa BD, migraciones, cola, conexión real con Drive y disco. Solo lectura. |
| `php artisan sigi:demo` | Carga datos de demostración en los 4 módulos (solo local). `--fresh` reconstruye la base. |
| `php artisan sigi:reintentar-evidencias` | Reencola los vouchers que no llegaron a Drive. También corre solo cada hora. |
| `php artisan sigi:crear-administrador` | Crea la cuenta real del administrador en producción. |
| `php artisan sigi:carga-inicial CARPETA` | Año escolar, secciones, talleres, módulos y matrícula desde los .xlsx del SIAGIE. |
| `composer verificar` | Estilo PHP (Pint) + todas las pruebas. |
| `npm run verificar` | Tipos, ESLint, Prettier y compilación de la interfaz. |

**SIGI no hace respaldos de la base de datos:** si falla el disco, se pierden los datos.

## Tareas automáticas (scheduler)

| Hora | Tarea |
|---|---|
| Cada hora | Reintento de evidencias de pago con error o atascadas |
| 03:00 | Limpieza de trabajos fallidos de más de 7 días |

En el servidor se activan con el cron `* * * * * php artisan schedule:run` (lo deja configurado el instalador).

## Documentación

- `AGENTS.md` — reglas obligatorias de arquitectura para quien desarrolle.
- `docs/GUIA_MAESTRA_SIGI.md` — explicación del sistema en lenguaje sencillo.
- `docs/ESPECIFICACION_FUNCIONAL.md`, `docs/ESQUEMA_BD.md`, `docs/CONEXIONES.md`, `docs/SISTEMA_DISENO.md` — especificación, base de datos, integración entre módulos y diseño.
- `docs/INSTALACION.md` — instalar en un servidor Ubuntu o en Windows, actualizar y Google Drive.
- `docs/manuales/` — descripción del sistema, guía para practicantes y protección de datos (también en Word/PDF en la entrega).
- `docs/CONTRIBUIR.md` — resumen rápido para practicantes.
