# Kardex GBA Alimentos

Módulo web de inventario por tarima y almacén. Está construido con PHP, MySQL,
HTML, JavaScript y SCSS; no requiere Composer ni paquetes de JavaScript.

## Requisitos

- PHP 8.1 o superior con las extensiones `pdo_mysql` y `session`.
- MySQL 8.0.16 o superior (para aplicar los `CHECK` del esquema).
- Apache con `mod_rewrite` y `AllowOverride All`, o el servidor local de PHP.
- Sass (solo para recompilar SCSS; el CSS listo para navegador está en `css/`).

## Instalación local

1. Crea la base de datos:

   ```sql
   CREATE DATABASE kardex_gba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   Por ejemplo, guarda el SQL como `create-db.sql` y ejecútalo con
   `mysql -u root -p < create-db.sql`.
   Si ejecutas `database/schema.sql` manualmente, ejecuta el archivo completo
   desde el inicio: selecciona explícitamente `kardex_gba` antes de crear tablas.
2. Copia `.env.example` a `.env` y configura ahí el host, puerto, base de datos,
   usuario y contraseña MySQL. No pongas contraseñas reales en Git.
3. Crea el esquema, los usuarios demo y los movimientos:

   ```bash
   php api/scripts/seed.php
   ```

   El script se puede ejecutar otra vez: no duplica el catálogo, los usuarios ni
   los movimientos de ejemplo.
4. Inicia el servidor de desarrollo desde la raíz del proyecto:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```
5. Abre <http://127.0.0.1:8000/>. La raíz contiene el inicio de sesión.

Las páginas internas usan rutas opacas del tipo `/app/<token>`; el router las
resuelve sin mostrar el nombre de la carpeta o de la página. El token solo
disfraza el nombre de la ruta: **no es cifrado ni sustituye la autenticación**.
Los permisos y los datos siguen protegidos por sesión y rol en la API.

Para Apache, configura el `DocumentRoot` en esta carpeta y permite `.htaccess`.
En producción, usa HTTPS, crea un usuario MySQL con permisos mínimos y define
una contraseña fuerte fuera del repositorio.

## Usuarios de prueba

| Rol | Usuario | Contraseña | Permisos |
|---|---|---|---|
| Operador | `operador` | `operador123` | Capturar movimientos; no consulta Kardex ni reportes |
| Supervisor | `supervisor` | `supervisor123` | Capturar, hacer ajustes justificados, administrar catálogos y POs |
| Gerencia | `gerencia` | `gerencia123` | Consultar Kardex, órdenes no canceladas y existencias; exportar |

Las contraseñas se guardan usando `password_hash()`. Cambia o elimina las cuentas
de demostración antes de publicar una instancia real.

## Datos de ejemplo y reglas implementadas

`api/scripts/seed.php` carga los seis productos del ejemplo (los cinco productos
terminados/semi PT y `FRESCA` para representar la materia prima recibida), los
cuatro almacenes, tres usuarios, tres POs y los movimientos válidos en orden.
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
Las tarimas nuevas y las órdenes reciben automáticamente folios consecutivos
`T-###` y `PO-###`; una secuencia transaccional evita colisiones y reutilizar folios.
Las horas se guardan en la zona de Jacona (`America/Mexico_City`, UTC-6).

## Base de datos

- `usuarios`: credenciales con hash y rol.
- `productos`: clave, corte, medida, azúcar, presentación y unidad.
- `almacenes`: los almacenes y sus descripciones.
- `secuencias_folios`: consecutivos bloqueados durante la transacción para asignar tarimas y POs.
- `ordenes_compra`: cliente, producto, cantidad y estado.
- `existencias`: saldo actual por tarima, producto y almacén.
- `movimientos`: historial inmutable, clave de idempotencia, fechas, responsable y
  saldos antes/después.

Las existencias se modifican y el movimiento se registra en una misma
transacción InnoDB. Los `CHECK` en [schema.sql](./database/schema.sql) validan
cantidades, almacenes de origen/destino, saldos, PO, referencia y horas de
producción. Unicidad de la idempotency key y los triggers que instala el seed
protegen el historial contra duplicados, cambios y borrados.

## Organización del código

```text
api/                 Endpoints PHP, configuración y scripts de datos
api/config/          PDO, sesión y utilidades compartidas
api/scripts/         Datos iniciales y demo
database/schema.sql  Esquema MySQL
index.html           Login; único archivo index del proyecto
captura/panel.html    Captura optimizada para móvil
kardex/historial.html Historial y filtros
existencias/reporte.html Saldos y exportación para Excel (CSV UTF-8)
ordenes/ordenes.html  POs
catalogos/catalogos.html Productos, almacenes y usuarios
js/app.js            Interacciones y consumo de API
scss/                Variables, mixins y fuente de estilos
css/main.css         CSS listo para navegador
```

`router.php` atiende localmente las rutas opacas y `.htaccess` configura la
misma reescritura para Apache. No se debe acceder directamente a las carpetas
de páginas, configuración ni scripts.

Para regenerar el CSS desde la raíz, con Sass instalado:

```bash
sass scss/main.scss css/main.css
```

El botón “Exportar a Excel” entrega un CSV UTF-8 con BOM y separador `;`, que se
abre directamente en Excel sin dependencias externas.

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
