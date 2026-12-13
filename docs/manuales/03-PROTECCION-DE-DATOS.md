# Protección de datos

**Reglas para cuidar la información de alumnos, apoderados y personal**
I.E. Politécnico "Rafael Santiago Loayza Guevara" · Diciembre de 2026

## 1. Por qué importa

SIGI guarda **datos personales de menores de edad** y de sus familias. En el Perú, su tratamiento está regulado por la **Ley N.° 29733, Ley de Protección de Datos Personales**, y su reglamento. El colegio es responsable de que esos datos se usen solo para la gestión escolar y de que no se filtren.

## 2. Qué datos maneja cada sistema

| Sistema | Datos personales |
|---|---|
| **SIGI** | Alumnos: nombres, documento (DNI, CE o pasaporte), código SIAGIE, grado, sección, taller. Apoderados: nombres, documento, teléfono. Pagos, vouchers y devoluciones. Personal: nombres, DNI, celular, cargo, condición laboral. Usuarios del sistema |
| **Bienes Patrimoniales** | No guarda datos de alumnos. Solo bienes y ambientes del colegio |

## 3. Dónde están y quién puede verlos

- **Datos de SIGI:** en la base de datos del servidor. Los vouchers, en el Google Drive institucional `sigi.respaldos@…`.
- **Cada cargo ve solo lo que necesita** (por ejemplo, el Jefe de Taller solo ve sus talleres).
- **Solo el Administrador** crea cuentas y cambia contraseñas. Nadie más.
- **GitHub tiene solo el programa**, nunca datos.

## 4. Reglas para todos

1. **Una cuenta por persona.** No se comparten usuarios ni contraseñas.
2. **Cuando alguien deja el colegio o cambia de cargo**, el Administrador bloquea su cuenta o le retira el cargo el mismo día.
3. **No se envían datos por WhatsApp o correo** salvo lo necesario (por ejemplo, el recordatorio de pago al apoderado que genera el sistema).
4. **Los reportes impresos o en Excel** con datos de alumnos se guardan en lugar seguro y no se dejan en computadoras de uso común.
5. **La cuenta de Google `sigi.respaldos@…` es institucional:** no se borra, no se suspende y su contraseña la custodia la Dirección o el área administrativa.

## 5. Reglas para técnicos y practicantes

1. **Nunca usar datos reales para programar o probar.** Usar los datos de demostración (`php artisan sigi:demo`) o datos inventados.
2. **Nunca subir a GitHub:** el archivo `.env`, contraseñas, credenciales de Google, copias de la base (`.dump`, `.sql`), ni Excel o PDF con datos. Revisar `git status` antes de cada commit.
3. **Los instaladores con datos** (`SIGI-Servidor.tar.gz`, `SIGI-Windows.zip`) son **confidenciales**: no se comparten, no se suben a internet y se borran del servidor después de instalar.
4. **Las copias de la base** que crea el actualizador quedan en el servidor con acceso solo del administrador (`/var/backups/sigi`). No se descargan a computadoras personales.
5. **No se accede a la base real** salvo para instalar o actualizar, y siempre con autorización.
6. **Al terminar las prácticas**, se borran de la computadora personal cualquier copia, Excel o PDF con datos del colegio, y se entregan o desactivan los accesos.
7. Se recomienda que cada practicante firme un **compromiso de confidencialidad** antes de recibir acceso.

## 6. Si hay un problema

Si se sospecha que se filtraron datos, que alguien entró con una cuenta ajena o que se perdió un instalador con datos:

1. Avisar de inmediato a la Dirección.
2. El Administrador bloquea las cuentas involucradas y cambia contraseñas.
3. Si fue la cuenta de Google, cambiar su contraseña y revisar los accesos en la configuración de seguridad de Google.
4. Dejar constancia de qué pasó, cuándo y qué se hizo.
