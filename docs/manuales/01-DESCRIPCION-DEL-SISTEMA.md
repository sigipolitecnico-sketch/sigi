# SIGI — Descripción del sistema

**Sistema Integrado de Gestión Institucional**
I.E. Politécnico "Rafael Santiago Loayza Guevara" · Versión 1.2 · Diciembre de 2026

## 1. Qué es SIGI

SIGI es el sistema web del colegio para llevar en un solo lugar la información administrativa: el personal, las matrículas y los alumnos, los talleres técnicos y los pagos de los talleres.

Funciona en un **servidor** del colegio y se usa desde cualquier computadora, laptop o celular con navegador (Chrome, Edge o Firefox), entrando con usuario y contraseña. No se instala nada en las computadoras de los usuarios.

## 2. Módulos

| Módulo | Para qué sirve | Quién lo usa |
|---|---|---|
| **Administración** | Cuentas de usuario y sus cargos, años escolares, grados y secciones, catálogo de talleres y qué Jefe de Taller está a cargo de cada taller | Administrador del sistema |
| **Gestión de Personal** | Directorio del personal del colegio (docentes, directivos, auxiliares, administrativos), sus áreas o cursos y horas | Oficinista |
| **Oficina y Matrícula** | Ficha única del alumno y su apoderado, matrícula de cada año, traslados y retiros, nóminas en Excel y PDF, derivación de documentos | Oficinista |
| **Gestión de Talleres** | Alumnos por taller, módulos formativos, conceptos de pago, registro de pagos con su voucher, deudores, devoluciones, historial de cada alumno, recordatorios por WhatsApp | Subdirectora de Talleres y Jefes de Taller |

## 3. Cargos (roles)

- **Administrador:** crea las cuentas, entrega y cambia contraseñas, asigna cargos y bloquea cuentas. Nadie más puede crear cuentas ni cambiar contraseñas.
- **Oficinista:** opera Personal y Oficina y Matrícula.
- **Subdirectora de Talleres:** ve todos los talleres; es la única que crea conceptos y montos de pago, asigna y cambia de taller, anula cuotas, registra devoluciones y regulariza deudas de años cerrados.
- **Jefe de Taller:** ve solo los talleres que tiene a cargo ese año y registra los pagos de sus alumnos.

Una persona puede tener varios cargos; elige con cuál trabajar desde el menú lateral, sin cerrar sesión.

## 4. El año escolar

- Cada año se **planifica**, se **activa** y al final se **cierra**. Solo hay un año activo a la vez.
- Un año cerrado queda **solo para consulta**. La única excepción: la Subdirectora puede registrar el pago tardío de una deuda pendiente.
- Lo que se registra cada año: **módulos formativos** y **conceptos de pago**. Los talleres y grados son fijos y las secciones (A–G) se crean solas al planificar el año.
- Los alumnos antiguos **conservan su taller** al matricularse en el año nuevo.

## 5. Cómo protege la información

- **Nada se borra.** Lo que ya no sirve se desactiva, se anula o se da de baja, y queda en el historial.
- **Todo queda registrado:** quién creó o cambió cada dato y cuándo. Los cambios delicados (revertir un pago, anular una cuota, cambiar de taller) piden un motivo.
- **Cada cargo ve solo lo suyo.** Un Jefe de Taller no ve otros talleres; la Oficinista no ve pagos.
- **Los vouchers** se guardan en Google Drive (cuenta institucional `sigi.respaldos@…`, carpeta `SIGI_Evidencias`), ordenados por año, taller, grado y sección. Si Drive o internet fallan, quedan en el servidor y se suben solos después.

## 6. Dónde están los datos

| Qué | Dónde |
|---|---|
| Alumnos, matrículas, pagos, usuarios, personal | Base de datos PostgreSQL en el servidor |
| Vouchers y constancias | Google Drive institucional (`SIGI_Evidencias`) |
| Programa (código, sin datos) | GitHub: https://github.com/sigipolitecnico-sketch/sigi |

> **Importante:** SIGI no hace copias de seguridad automáticas. Solo guarda una copia de la base cada vez que se instala una versión nueva. Se recomienda que el proveedor del servidor active copias (snapshots).

## 7. Tecnología (resumen)

| Parte | Tecnología |
|---|---|
| Servidor | Ubuntu Server 24.04, Nginx |
| Lógica del sistema | PHP 8.4 con Laravel 12 |
| Pantallas | React 19 con TypeScript, Inertia.js y Tailwind CSS |
| Base de datos | PostgreSQL 16 |
| Archivos | Google Drive (API oficial de Google) |
| Pruebas automáticas | Pest (más de 140 pruebas) |

Puede convivir en el mismo servidor con Moodle u otros sistemas sin modificarlos.

## 8. Documentos relacionados

- **Manual de instalación de SIGI** — requisitos del servidor e instalación paso a paso.
- **Guía para practicantes** — cómo modificar o ampliar el sistema sin dañar los datos.
- **Protección de datos** — reglas para cuidar la información de alumnos y personal.
