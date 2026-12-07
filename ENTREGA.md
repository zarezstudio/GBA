# Entrega técnica — GBA Alimentos

**Estado:** MVP implementado en PHP, MySQL, JavaScript, HTML y SCSS; falta
validar la instalación completa con credenciales MySQL disponibles.

**Terminado:** inicio de sesión con roles; catálogos y POs; captura móvil de los
movimientos solicitados; historial de Kardex; existencias por tarima y almacén;
exportación CSV compatible con Excel; datos de ejemplo; README y esquema de
base de datos. El servidor bloquea salidas sin stock, POs canceladas, ajustes
sin supervisor/motivo y peticiones repetidas con la misma llave. Los movimientos
no se editan ni eliminan.

**Caso de ejemplo:** la salida de 30 cubetas de `T-102` se rechaza porque solo
hay 24. Los registros válidos terminan con 24 cubetas de `FC12N` en Congelado
externo y 20 cubetas de `FREN` de `T-090` en Congelado interno.

**Pendiente antes de presentar:** configurar `.env`, ejecutar la instalación y
demo en un servidor MySQL accesible; comprobar el flujo con los tres
roles; publicar el repositorio y grabar el video/demo. La salida de Excel es CSV
UTF-8 compatible con Excel, no un libro `.xlsx`. En esta sesión no se pudo
ejecutar la semilla porque MySQL rechazó las credenciales locales configuradas.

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
