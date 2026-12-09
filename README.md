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
2. **Producción:** se registra la salida de producto a proceso y luego su
   regreso al almacén. El producto puede regresar como semiterminado o como
   producto terminado.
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
- **Exportar:** abrir la vista previa de Kardex o Existencias y descargar el
  reporte en CSV, que puede abrirse con Excel.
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

## Publicar en la web

El sistema requiere **PHP y MySQL**; no funciona en un servicio estático como
GitHub Pages.

1. Usa un hosting con PHP 8.1 o superior (extensiones `pdo_mysql` y `session`),
   MySQL 8.0.16 o superior, HTTPS y Apache con `mod_rewrite` habilitado.
   Para importar archivos XLSX o Google Sheets también se requieren `zip`,
   `dom` y `curl`.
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
