# Kardex GBA Alimentos

Sistema para registrar y consultar el movimiento de fresas por tarima y
almacén, desde la recepción hasta el embarque.

## Cómo funciona

Cada vez que se recibe, procesa, traslada o embarca producto, se registra un
movimiento con su tarima, cantidad y responsable. El sistema actualiza las
existencias y conserva el historial para poder consultar qué pasó con cada
producto.

### Recorrido del producto

1. **Fresa fresca:** se registra la fruta recibida del campo.
2. **Producción:** se registra la salida de producto a proceso y, al terminar,
   se pueden capturar uno o varios productos resultantes, cada uno con su
   cantidad y tarima. Para productos en cubetas también se registran los kilos
   totales ocupados; ese peso permite comparar la salida con la materia prima
   recibida. Si el rendimiento no coincide, se explica la merma o equivalencia.
3. **Congelado interno:** se guarda el producto terminado dentro de la planta.
4. **Congelado externo:** después del registro de revisión por detector de
   metales, se puede trasladar producto a una bodega externa.
5. **Embarque:** al surtir un pedido, la salida se relaciona con su orden de
   compra (PO).

La maquila IQF tiene un flujo especial: se recibe como producto congelado y la
hora de proceso se registra cuando sale a producción. El producto Semi PT
también puede regresar a producción. El detector de metales es un registro de
calidad: **no descuenta producto de la tarima**.

## Qué hacer en el sistema

- **Capturar:** registrar recepciones, movimientos a producción, regresos de
  producción, traspasos, revisiones de metales, embarques y ajustes autorizados.
- **Seguir un proceso:** usar **Automatizar** para avanzar paso a paso por los
  flujos frecuentes de recepción, producción y calidad.
- **Consultar:** buscar un producto o tarima en el Kardex y revisar sus
  movimientos anteriores.
- **Revisar existencias:** consultar cuánto producto hay por almacén, producto
  y tarima.
- **Preparar pedidos:** crear órdenes de compra y asociar cada embarque con la
  PO correspondiente.
- **Administrar catálogos:** mantener productos, almacenes y usuarios.
- **Exportar:** abrir la vista previa de Kardex o Existencias, elegir `.xlsx` o
  `.csv` y descargar el reporte filtrado.
- **Cargar información:** importar archivos CSV/XLSX o una hoja de Google Sheets
  pública desde la sección Carga de datos.

## Perfiles de usuario

| Perfil | Qué puede hacer |
|---|---|
| Operador | Capturar movimientos y seguir procesos guiados. |
| Supervisor | Capturar, corregir mediante ajustes con motivo y administrar catálogos y órdenes. |
| Gerencia | Consultar existencias, órdenes y Kardex, y exportar reportes. |

## Reglas importantes

- No se permite retirar más producto del que existe.
- Los movimientos registrados no se borran ni se editan. Si hay un error, el
  supervisor registra un ajuste con su motivo.
- Un embarque debe corresponder a una PO abierta; las órdenes canceladas se
  conservan y no pueden surtirse.
- El detector de metales no cambia las existencias.
- El producto no puede pasar a congelado externo sin el registro previo de
  revisión de metales.
- Si se reintenta guardar el mismo movimiento por una conexión inestable, no
  debe duplicarse.

### Ejemplo

Si la tarima `T-102` tiene 24 cubetas, el sistema rechaza una salida de 30. La
existencia permanece en 24 y el movimiento rechazado no se agrega al Kardex.

## Datos de demostración

El proyecto incluye productos, almacenes, órdenes y movimientos de ejemplo en
`database/kardex_gba_completo.sql`. Los datos son para demostración; no los
uses como inventario real. Las cuentas de prueba solo funcionan con
`ENTORNO_APLICACION=local` y no deben habilitarse en un sitio público.

## Instalar desde cero en macOS

Necesitas PHP 8.1 o superior, MySQL 8.0.16 o superior y Git. PHP debe tener
habilitadas las extensiones `pdo_mysql`, `session` y `zip`. Para importar XLSX
o Google Sheets también se necesitan `dom` y `curl`.

1. Clona el repositorio y entra a la carpeta:

   ```bash
   git clone https://github.com/zarezstudio/GBA.git
   cd GBA
   ```

2. Con MySQL iniciado, importa el esquema y los datos de demostración en una
   base nueva:

   ```bash
   mysql -u root -p < database/kardex_gba_completo.sql
   ```

   El archivo crea la base `kardex_gba`. No lo ejecutes sobre una base existente:
   incluye usuarios, órdenes y movimientos de ejemplo.
   Para una base existente que ya tiene las migraciones anteriores, aplica las
   migraciones siguientes, en orden, antes de usar este cambio:

   ```bash
   mysql -u root -p kardex_gba < database/migrations/005_multi_product_production.sql
   mysql -u root -p kardex_gba < database/migrations/006_production_result_kilograms.sql
   mysql -u root -p kardex_gba < database/migrations/007_production_kilogram_difference.sql
   ```
3. Crea tu configuración local y abre `.env` para ajustar los datos de MySQL:

   ```bash
   cp .env.example .env
   ```

   Comprueba que `ENTORNO_APLICACION=local`, `BD_NOMBRE=kardex_gba` y que
   `BD_USUARIO` y `BD_CONTRASENA` correspondan a tu instalación de MySQL. No
   compartas ni subas `.env`.
4. Desde la raíz del proyecto, inicia el servidor local:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```

5. Abre <http://127.0.0.1:8000/> e inicia sesión con una de estas cuentas:

   | Perfil | Usuario | Contraseña |
   |---|---|---|
   | Operador | `operador` | `operador123` |
   | Supervisor | `supervisor` | `supervisor123` |
   | Gerencia | `gerencia` | `gerencia123` |

Para comprobar el ejemplo, intenta embarcar 30 cubetas de `T-102`: debe
rechazarse porque solo existen 24. Detén el servidor con `Ctrl+C` al terminar.

## Publicar en la web

El sistema requiere **PHP y MySQL**; no funciona en un servicio estático como
GitHub Pages.

La demo se está preparando para desplegarse en GoDaddy. La URL pública se
publicará en este repositorio cuando termine la carga, prevista para el 10 de
diciembre de 2026.

1. Usa un hosting con PHP 8.1 o superior (extensiones `pdo_mysql`, `session` y
   `zip`), MySQL 8.0.16 o superior, HTTPS y Apache con `mod_rewrite` habilitado.
   Para importar archivos XLSX o Google Sheets también se requieren `dom` y
   `curl`.
2. Sube los archivos del proyecto a la raíz del dominio, donde queden
   `index.html`, `router.php` y `.htaccess`.
3. Crea una base de datos y configura las credenciales en `.env`, a partir de
   `.env.example`. Cambia `ENTORNO_APLICACION` a `production` y no subas `.env`
   al repositorio.
4. Para una demo, importa `database/kardex_gba_completo.sql` en una base nueva.
   El archivo incluye datos de ejemplo; no lo uses para iniciar inventario real.
   Algunos hostings requieren ajustar el nombre de la base en las sentencias
   iniciales del SQL.
5. En producción, crea un usuario supervisor propio con `es_demo = 0` y una
   contraseña protegida con `password_hash()`. Después podrás crear los demás
   usuarios desde Catálogos.
6. Verifica que el dominio use HTTPS y prueba los permisos, la captura, las
   existencias, el Kardex y la exportación.

Los detalles de configuración dependen del proveedor de hosting. `.htaccess`
protege carpetas internas y configura las rutas de las páginas; el archivo
`.env` debe permanecer privado.

## Modelo de datos y normalización

La base de datos es relacional. El esquema y sus restricciones ejecutables
están en `database/kardex_gba_completo.sql`; el diagrama visual de entidades y
relaciones queda pendiente de elaborar. El modelo tiene **8 tablas del núcleo
del Kardex** y **3 tablas auxiliares**.

#### Tablas del núcleo del Kardex (8)

| Tabla | Propósito y relaciones principales |
|---|---|
| `usuarios` | Guarda nombre de acceso, nombre visible, rol y hash de contraseña. |
| `productos` | Catálogo de clave, descripción, corte, medida, azúcar, presentación y unidad. |
| `almacenes` | Catálogo de los cuatro almacenes. |
| `ordenes_compra` | Pedidos de clientes; cada orden apunta a un producto y conserva su estado. |
| `existencias` | Saldo actual por tarima. La restricción única de `tarima` limita cada tarima a un solo registro y almacén. |
| `movimientos` | Kardex inmutable con producto, usuario, almacenes, PO, fechas, cantidades y saldos antes/después. |
| `procesos_produccion` | Une el movimiento de salida con el primer movimiento de entrada al terminar la producción y conserva la diferencia de peso del proceso en kg. |
| `resultados_produccion` | Relaciona un proceso con todos sus productos resultantes; guarda también los kilos ocupados por cada resultado en cubetas o barriles. |

#### Tablas auxiliares (3)

| Tabla | Propósito |
|---|---|
| `secuencias_folios` | Conserva los últimos consecutivos para generar folios de tarimas y órdenes de compra. |
| `autenticacion_intentos` | Registra intentos y bloqueos temporales de acceso. |
| `lineas_automatizacion` | Guarda el avance de los flujos guiados por usuario; el detalle de ejecuciones se conserva como JSON. |

Las relaciones se protegen con claves foráneas: productos se vinculan con
órdenes, existencias y movimientos; usuarios con movimientos y líneas
automatizadas; almacenes con saldos y rutas de movimientos; y las órdenes con
sus embarques. Los procesos de producción enlazan movimientos de salida y
entrada.

El núcleo de catálogos y operación separa entidades y evita repetir sus datos
descriptivos, con una organización conceptual cercana a tercera forma normal
(3FN). No se afirma que cada dato esté estrictamente normalizado: `movimientos`
conserva unidad y saldos históricos como evidencia de auditoría, mientras
`lineas_automatizacion` mantiene el detalle variable de ejecución en JSON.
Estas decisiones son deliberadas para conservar trazabilidad y el estado del
flujo.

### Restricciones `CHECK`

MySQL aplica estas restricciones además de las validaciones del servidor:

| Tabla | Restricciones | Qué comprueban |
|---|---|---|
| `secuencias_folios` | `chk_secuencia_folio_no_negativa` | El consecutivo no es negativo. |
| `usuarios` | `chk_usuario_nombre`, `chk_usuario_nombre_visible` | Los nombres obligatorios no están vacíos. |
| `autenticacion_intentos` | `chk_autenticacion_fallos` | El contador de fallos no es negativo. |
| `productos` | `chk_producto_descripcion`, `chk_producto_presentacion`, `chk_producto_unidad` | Los datos requeridos del producto no están vacíos. |
| `almacenes` | `chk_almacen_nombre` | El nombre del almacén no está vacío. |
| `ordenes_compra` | `chk_orden_cantidad`, `chk_orden_cliente` | La cantidad es positiva y el cliente no está vacío. |
| `existencias` | `chk_existencia_no_negativa`, `chk_existencia_tarima` | El saldo no es negativo y la tarima no está vacía. |
| `movimientos` | `chk_movimiento_cantidad`, `chk_movimiento_idempotencia`, `chk_movimiento_tarima`, `chk_movimiento_rutas`, `chk_movimiento_orden`, `chk_movimiento_referencia`, `chk_movimiento_motivo_ajuste`, `chk_movimiento_hora_proceso`, `chk_movimiento_saldos_no_negativos`, `chk_movimiento_saldo_origen`, `chk_movimiento_saldo_destino` | Cantidad positiva; clave y tarima presentes; ruta válida para el tipo; PO solo en embarques; referencia en recepción/maquila; motivo en ajustes; horas y saldos coherentes. |
| `procesos_produccion` | `chk_proceso_movimientos`, `chk_proceso_estado` | La salida no es la misma que la entrada y el estado coincide con que exista una entrada. |
| `lineas_automatizacion` | `chk_linea_automatizacion_paso` | El paso actual no es negativo. |

El SQL también usa claves foráneas y restricciones `UNIQUE` para impedir
duplicados, y triggers que bloquean la edición o eliminación de movimientos y
la eliminación de órdenes de compra. En los movimientos, los checks de ruta y
saldos también garantizan que el detector de metales no reste producto y que
las entradas, salidas y traspasos reflejen correctamente sus cantidades. Se
requiere MySQL 8.0.16 o superior para que se apliquen las restricciones `CHECK`.
