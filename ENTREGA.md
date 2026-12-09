# Entrega técnica — GBA Alimentos

**Estado:** MVP implementado en PHP, MySQL, JavaScript, HTML y SCSS. Esquema,
datos demo y flujos principales validados en el servidor local.

**Pendiente de entrega:** elaborar y adjuntar el diagrama visual de la base de
datos. El README incluye un resumen de tablas, relaciones, normalización y
restricciones `CHECK`.

**Terminado:** inicio de sesión con roles; catálogos y POs; captura móvil de los
movimientos solicitados; historial de Kardex; existencias por tarima y almacén;
exportación CSV/XLSX; procesos guiados de recepción, maquila,
Semi PT y calidad; datos de ejemplo; README y esquema de base de datos. El
servidor bloquea salidas sin stock, POs canceladas, ajustes sin
supervisor/motivo y peticiones repetidas con la misma llave. Los movimientos no
se editan ni eliminan. En embarques, producto, unidad y saldo pendiente se
obtienen de la PO; fecha y hora se asignan al guardar en el servidor.

**Elección tecnológica:** PHP y MySQL permiten validar y guardar cada movimiento
en el servidor dentro de una transacción, manteniendo sincronizados el Kardex y
las existencias. HTML, CSS/SCSS y JavaScript permiten una interfaz adaptable a
móvil sin dependencias de JavaScript en tiempo de ejecución.

**Caso de ejemplo:** la salida de 30 cubetas de `T-102` se rechaza porque solo
hay 24. Los registros válidos terminan con 24 cubetas de `FC12N` en Congelado
externo y 20 cubetas de `FREN` de `T-090` en Congelado interno.

**Demo:** el despliegue al servidor de GoDaddy está en preparación. La URL
pública se anunciará en el repositorio cuando termine la carga, prevista para
el 10 de diciembre de 2026. Al momento de esta entrega todavía no hay una URL
pública disponible. El repositorio está en
<https://github.com/zarezstudio/GBA>. Kardex y Existencias permiten descargar
los reportes filtrados en formato CSV o XLSX.

**Mejoras posteriores:** hacer el diseño más intuitivo y simplificar el flujo de
trabajo; agregar dos perfiles: **Recursos**, para dar de alta usuarios, y
**Almacén**, para recibir y tramitar órdenes vinculadas con los movimientos,
reemplazando las notas manuales. También quedan como mejoras las pruebas de
integración concurrentes, la bitácora de intentos rechazados, la recuperación
de sesión persistente, el despliegue con HTTPS y la política de contraseñas.

**Tiempo invertido:** aproximadamente 30 horas según el horario reportado:
7 de diciembre, 12:00–8 de diciembre, 03:00; y 8 de diciembre, 09:00–00:00.
Es una estimación bruta que no descuenta pausas.

**Uso de IA:** se utilizó como apoyo durante todo el desarrollo, incluyendo la
estructura y organización del sistema, el diseño de la interfaz, los flujos de
trabajo, la implementación de funcionalidades, las validaciones y la
documentación. Yo definí los requisitos y los lenguajes a utilizar; supervisé
las propuestas, revisé y corregí errores, y validé el resultado. La IA aceleró
el desarrollo, mientras que las decisiones y la revisión final estuvieron a mi
cargo.

**Rutas:** `index.html` en la raíz es el único archivo index y corresponde al
login. Las páginas internas se sirven con identificadores opacos `/app/<token>`;
no son cifrado ni reemplazan la autorización por rol.
