# Entrega técnica — GBA Alimentos

**Estado:** MVP implementado en PHP, MySQL, JavaScript, HTML y SCSS. Esquema,
datos demo y flujos principales validados en el servidor local.

**Terminado:** inicio de sesión con roles; catálogos y POs; captura móvil de los
movimientos solicitados; historial de Kardex; existencias por tarima y almacén;
exportación CSV compatible con Excel; procesos guiados de recepción, maquila,
Semi PT y calidad; datos de ejemplo; README y esquema de base de datos. El
servidor bloquea salidas sin stock, POs canceladas, ajustes sin
supervisor/motivo y peticiones repetidas con la misma llave. Los movimientos no
se editan ni eliminan. En embarques, producto, unidad y saldo pendiente se
obtienen de la PO; fecha y hora se asignan al guardar en el servidor.

**Caso de ejemplo:** la salida de 30 cubetas de `T-102` se rechaza porque solo
hay 24. Los registros válidos terminan con 24 cubetas de `FC12N` en Congelado
externo y 20 cubetas de `FREN` de `T-090` en Congelado interno.

**Pendiente antes de presentar:** publicar el repositorio en GitHub y grabar el
video/demo. El repositorio local inicial ya está creado; falta agregar el remoto
cuando se tenga su URL. La salida de Excel es CSV UTF-8 compatible con Excel,
no un libro `.xlsx`.

**Mejoras posteriores:** pruebas de integración concurrentes, bitácora de
intentos rechazados, recuperación de sesión persistente, despliegue con HTTPS,
política de contraseñas y exportación `.xlsx` nativa.

**Tiempo invertido:** completar al terminar la sesión de trabajo; no estimar ni
declarar horas que no se hayan medido.

**Uso de IA:** asistencia para generar y revisar estructura, validaciones,
interfaz y documentación. El código debe revisarse y entenderse antes de la
presentación.

**Rutas:** `index.html` en la raíz es el único archivo index y corresponde al
login. Las páginas internas se sirven con identificadores opacos `/app/<token>`;
no son cifrado ni reemplazan la autorización por rol.
