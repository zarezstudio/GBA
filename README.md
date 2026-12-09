<<<<<<< HEAD
# Kardex GBA Alimentos

Módulo web de inventario por tarima y almacén. Está construido con PHP, MySQL,
HTML, JavaScript y SCSS; no requiere Composer ni paquetes de JavaScript.

## Requisitos

- PHP 8.1 o superior con `pdo_mysql` y `session`. La carga Excel/CSV también
  requiere `zip` y `dom` para leer archivos `.xlsx`, y `curl` para hojas públicas.
- MySQL 8.0.16 o superior (para aplicar los `CHECK` del esquema).
- Apache con `mod_rewrite` y `AllowOverride All`, o el servidor local de PHP.
- Sass (solo para recompilar SCSS; el CSS listo para navegador está en `css/`).

## Instalación local

1. Crea la base de datos:

   ```sql
   CREATE DATABASE kardex_gba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   Este paso aplica cuando instalarás el esquema y los datos mediante el seed.
   Para la instalación integral del paso 3, el archivo SQL crea y selecciona la
   base de datos automáticamente.
2. Copia `.env.example` a `.env` y configura ahí el host, puerto, base de datos,
   usuario y contraseña MySQL. No pongas contraseñas reales en Git.
3. Crea el esquema, los usuarios demo y los movimientos:

   ```bash
   php api/scripts/seed.php
   ```

   El script se puede ejecutar otra vez: no duplica el catálogo, los usuarios ni
   los movimientos de ejemplo.
   Como alternativa, puedes instalar el esquema y los datos de demostración en
   una sola importación sobre una base nueva:

   ```bash
   mysql -u root -p < database/kardex_gba_completo.sql
   ```

   Ese archivo incluye tablas, `CHECK`, claves foráneas, datos y protección de
   movimientos inmutables. No lo ejecutes sobre una base con datos existentes
   ni junto con el seed normal.
4. Inicia el servidor de desarrollo desde la raíz del proyecto:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```
5. Abre <http://127.0.0.1:8000/>. La raíz contiene el inicio de sesión.

Las páginas internas usan rutas opacas del tipo `/app/<token>`. El servidor
genera automáticamente un token aleatorio de 64 caracteres hexadecimales
(256 bits) por sesión y lo regenera al iniciar sesión. El token solo disfraza
el nombre de la ruta: **no es cifrado ni sustituye la autenticación**. Los
permisos y los datos siguen protegidos por sesión y rol en la API.

Para Apache, configura el `DocumentRoot` en esta carpeta y permite `.htaccess`.
En producción, usa HTTPS, crea un usuario MySQL con permisos mínimos y define
una contraseña fuerte fuera del repositorio. Configura también
`ENTORNO_APLICACION=production`; el valor `local` del archivo de ejemplo habilita
las cuentas demo y no debe usarse en un despliegue público.

## Usuarios de prueba

| Rol | Usuario | Contraseña | Permisos |
|---|---|---|---|
| Operador | `operador` | `operador123` | Capturar movimientos y seguir procesos guiados; no consulta Kardex ni reportes |
| Supervisor | `supervisor` | `supervisor123` | Capturar, seguir procesos, hacer ajustes justificados y administrar catálogos y POs |
| Gerencia | `gerencia` | `gerencia123` | Consultar Kardex, órdenes no canceladas y existencias; exportar |

Las contraseñas se guardan usando `password_hash()`. Cambia o elimina las cuentas
de demostración antes de publicar una instancia real. Estas cuentas solo pueden
iniciar sesión cuando `ENTORNO_APLICACION=local`; en otros entornos se rechazan
aunque la contraseña sea correcta. Crea cuentas reales con `es_demo = 0` antes
de desplegar.
El inicio de sesión limita a cinco fallos por cuenta y veinte por dirección IP
dentro de una ventana de 15 minutos. Para una base existente, aplica la migración
`database/migrations/001_authentication_rate_limit.sql`.
Para hacer cumplir también a nivel de base que cada folio de tarima tenga una
sola ubicación y un solo producto, aplica
`database/migrations/002_unique_pallet_location.sql`. La migración limpia filas
de saldo cero (el Kardex conserva todo el historial); si hay tarimas con saldo
positivo en más de un registro, el índice único falla intencionalmente y primero
se debe corregir esa inconsistencia con ajustes de supervisor.
Para vincular cantidades de entrada y salida de producción, aplica también
`database/migrations/003_production_quantity_trace.sql`.
La migración no empareja retroactivamente movimientos históricos: solo las
salidas a producción nuevas quedan disponibles para asociar con una entrada.
Para guardar, pausar y retomar líneas de Automatizar por usuario, aplica
`database/migrations/004_automation_lines.sql` después de la migración 003.

## Datos de ejemplo y reglas implementadas

`api/scripts/seed.php` carga los seis productos del ejemplo (los cinco productos
terminados/semi PT y `FRESCA` para representar la materia prima recibida), los
cuatro almacenes, tres usuarios, tres POs y los movimientos válidos en orden.
El ejemplo devuelve a Semi PT los mismos 1,200 kg que salieron a producción;
el producto `FC12N` de `T-102` se recibe por Maquila IQF, no como producción.
En producción, la cantidad y unidad del resultado deben coincidir exactamente
con la salida vinculada; cualquier merma o conversión requiere declararla y
explicarla antes de guardar.
La salida de 30 cubetas de `T-102` hacia `PO-310` se omite deliberadamente:
había 24, por lo que la captura debe ser rechazada y no deja un movimiento ni
saldo negativo. El botón de captura permite probar ese rechazo en vivo.

Saldos finales esperados:

| Tarima | Producto | Almacén | Existencia |
|---|---|---|---:|
| T-001 | FRESCA | Fresa fresca | 0 kg |
| T-090 | FREN | Congelado interno | 20 cubetas |
| T-101 | FDES | Semi PT | 0 kg |
| T-102 | FC12N | Congelado interno | 0 cubetas |
| T-102 | FC12N | Congelado externo | 24 cubetas |

Las filas con saldo cero se conservan en inventario, pero se omiten de la vista
de existencias. Los movimientos guardan `fecha_movimiento` (fecha/hora operativa),
`fecha_captura` (hora efectiva de captura) y `fecha_proceso`, que se establece al
inicio o término de producción y queda vacío para la entrada de maquila IQF. El
detector registra cantidad revisada sin modificar el saldo. Las POs se conservan
al cancelarse; las canceladas no se ofrecen a operadores ni se muestran a gerencia.
Para entrar a Congelado externo, la cantidad traspasada debe estar cubierta por
un registro previo del detector en Congelado interno. Los embarques solo salen
de Congelado externo; el servidor deriva el saldo validado del historial de
movimientos inmutables.
Al elegir una PO para un embarque, producto, unidad y saldo pendiente se completan
automáticamente; la tarima se elige de las que tienen existencia en Congelado
externo y coinciden con el producto. En salidas a producción, traspasos, detector
de metales y ajustes de salida, la tarima se elige desde el almacén de origen:
producto y saldo disponible se cargan del inventario y no se capturan por separado.
La salida a producción toma y bloquea la cantidad total disponible de la tarima;
no se permite dejar un remanente en el almacén.
Una tarima solo puede tener una ubicación y un producto con saldo activo; el
servidor rechaza movimientos si detecta existencias positivas duplicadas o si la
ubicación/producto no coincide con el inventario actual. Se embarca el saldo
pendiente completo y el servidor lo valida bajo bloqueo de la PO. La fecha y hora
se generan en el servidor al guardar, no se capturan manualmente.
Las tarimas nuevas y las órdenes reciben automáticamente folios consecutivos
`T-###` y `PO-###`; una secuencia transaccional evita colisiones y reutilizar folios.
Las horas se guardan en la zona de Jacona (`America/Mexico_City`, UTC-6).

La página **Automatizar** guía cuatro secuencias frecuentes: Fresa fresca a
producción, Maquila IQF a producción, Camino A para terminar Semi PT y revisión
de metales con traspaso a congelado externo. En el paso de salida de producción
se elige un resultado: **Camino A** registra `FDES` en Semi PT; ese producto no
está listo para venta y se termina después con el flujo «Camino A · Terminar
Semi PT». **Camino B** registra el producto terminado elegido en Congelado
interno. La recepción de campo solo acepta `FRESCA` en Fresa fresca; un producto
ya congelado de maquila se recibe con Maquila IQF en Congelado interno, sin hora
de proceso hasta que salga a producción. Cada paso se confirma y registra
individualmente antes de habilitar el siguiente; un paso ya guardado no se
revierte al salir del proceso. Captura aplica las mismas restricciones para que
no se pueda registrar FRESCA como producto terminado ni usar recepción para
producto congelado. Automatizar conserva las líneas en proceso o pausa en la
base de datos por usuario solo después de confirmar el primer movimiento y
avanzar al paso 2. Así, iniciar o abandonar el paso 1 no crea líneas vacías.
Desde el paso 2 se conserva la tarima y el producto para retomarlos desde
cualquier dispositivo con la misma cuenta; cuando se registra la salida a
producción, la línea también indica que esa tarima está en producción. Pausar una
línea no borra los movimientos ya guardados.
En el menú de navegación se puede ocultar o mostrar el texto de ayuda opcional
en todas las pantallas; la preferencia se recuerda en el navegador. Las alertas
importantes de operación se mantienen visibles. En Automatizar, las etiquetas
destacadas de Camino A, Camino B y Recepción también permiten plegar o desplegar
su explicación con un clic.

## Carga de datos

La sección **Carga de datos** está disponible para el Supervisor. Acepta
archivos `.csv` y `.xlsx` (primera hoja), o un enlace HTTPS de Google Sheets
con acceso público. No requiere credenciales Google ni permite `.xls`. Cada
lote se limita a 5 MB y 500 filas; se muestra una previsualización antes de
confirmar y las previsualizaciones vencen después de 30 minutos.

Encabezados admitidos (los campos entre paréntesis son opcionales):

- Productos: `clave, descripcion, corte, medida, azucar, presentacion, unidad`;
  obligatorios: `clave, descripcion, presentacion, unidad`.
- Almacenes: `nombre, descripcion`; obligatorio: `nombre`.
- Órdenes de compra: `cliente, producto_clave, cantidad`.
- Movimientos: `tipo_movimiento, producto_clave, cantidad` y los campos que
  requiera cada tipo, como `tarima`, `unidad`, `almacen_origen`,
  `almacen_destino`, `referencia`, `po_folio` y `motivo`.

Los encabezados no distinguen mayúsculas de minúsculas; se pueden dejar notas
como `(obligatoria: nombre)` al final de un encabezado y el importador las
retira. Los nombres de las columnas deben ser los indicados, no incluyas las
notas de obligatoriedad como parte del nombre. Los registros estáticos se
importan dentro de una transacción y se revierten si alguna fila falla. Los
movimientos pasan por las mismas validaciones de saldo, orden de compra y
trazabilidad de una captura normal; se procesan en orden y se detienen ante el
primer error de negocio, informando cuántos ya se aplicaron para permitir un
reintento seguro. `tipo_movimiento` debe ser uno de estos valores exactos:
`recepcion`, `maquila_iqf`, `salida_produccion`, `entrada_produccion`,
`traspaso`, `embarque`, `detector_metales`, `ajuste_entrada` o `ajuste_salida`.
Los nombres de almacén deben coincidir con el catálogo; los ajustes requieren
`motivo`, y los embarques necesitan una PO abierta en `po_folio`.
Las entradas de producción requieren un `proceso_produccion_id` pendiente. Si la
unidad y cantidad no coinciden con la salida vinculada, se debe indicar
`produccion_con_diferencia=1` y explicar la merma o equivalencia en `motivo`.

## Base de datos

- `usuarios`: credenciales con hash y rol.
- `productos`: clave, corte, medida, azúcar, presentación y unidad.
- `almacenes`: los almacenes y sus descripciones.
- `secuencias_folios`: consecutivos bloqueados durante la transacción para asignar tarimas y POs.
- `ordenes_compra`: cliente, producto, cantidad y estado.
- `existencias`: saldo actual por tarima, producto y almacén.
- `procesos_produccion`: vínculo entre cada salida y entrada de producción.
- `lineas_automatizacion`: avance de procesos guiados, privado por usuario y
  retomable desde otro dispositivo.
- `movimientos`: historial inmutable, clave de idempotencia, fechas, responsable y
  saldos antes/después.

Las existencias se modifican y el movimiento se registra en una misma
transacción InnoDB. Los `CHECK` en
[kardex_gba_completo.sql](./database/kardex_gba_completo.sql) validan
cantidades, almacenes de origen/destino, saldos, PO, referencia y horas de
producción. Unicidad de la idempotency key y los triggers que instala el seed
protegen el historial contra duplicados, cambios y borrados.

## Organización del código

```text
api/                 Endpoints PHP, configuración y scripts de datos
api/config/          PDO, sesión y utilidades compartidas
api/scripts/         Datos iniciales y demo
database/kardex_gba_completo.sql Esquema y datos demo MySQL
index.html           Login; único archivo index del proyecto
captura/panel.html    Captura optimizada para móvil
automatizar/automatizar.html Procesos guiados de movimientos encadenados
kardex/historial.html Historial y filtros
existencias/reporte.html Saldos y exportación para Excel (CSV UTF-8)
ordenes/ordenes.html  POs
catalogos/catalogos.html Productos, almacenes y usuarios
js/app.js            Interacciones y consumo de API
scss/                Variables, mixins y fuente de estilos
css/main.css         CSS listo para navegador
img/                 Logo oficial y recursos gráficos
```

`router.php` atiende localmente las rutas opacas y `.htaccess` configura la
misma reescritura para Apache. No se debe acceder directamente a las carpetas
de páginas, configuración ni scripts.

Para regenerar el CSS desde la raíz, con Sass instalado:

```bash
sass scss/main.scss css/main.css
```

En Existencias y Kardex, “Ver reporte” abre una vista previa con los filtros
actuales. Desde ahí, “Exportar a Excel” descarga un CSV UTF-8 con BOM y
separador `;`, que se abre en Excel sin dependencias externas.

`CREATE TABLE IF NOT EXISTS` no migra tablas antiguas. Si ya existe una tabla
con el mismo nombre pero con columnas diferentes, respalda sus datos y revisa
su estructura antes de aplicar una migración; no elimines tablas con datos sin
confirmar primero qué contienen.

## Uso de IA

Se usó asistencia de IA para desarrollar el esqueleto, las validaciones,
documentación y revisión de casos de prueba. El candidato debe revisar el
código, probarlo en su propia base local y poder explicar el flujo de
autorización, la transacción de inventario y los saldos del Kardex durante la
presentación.
=======
# GBA
Sistema de prueba para GBA Alimentos
>>>>>>> origin/main
