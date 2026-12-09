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

**Elección tecnológica:** PHP y MySQL permiten validar y guardar cada movimiento
en el servidor dentro de una transacción, manteniendo sincronizados el Kardex y
las existencias. HTML, CSS/SCSS y JavaScript permiten una interfaz adaptable a
móvil sin dependencias de JavaScript en tiempo de ejecución.

**Caso de ejemplo:** la salida de 30 cubetas de `T-102` se rechaza porque solo
hay 24. Los registros válidos terminan con 24 cubetas de `FC12N` en Congelado
externo y 20 cubetas de `FREN` de `T-090` en Congelado interno.

**Presentación:** la demostración se realizará en vivo; no se entregará una
grabación. El repositorio está publicado en
<https://github.com/zarezstudio/GBA>. La salida de Excel es CSV UTF-8 compatible
con Excel, no un libro `.xlsx`.

**Mejoras posteriores:** hacer el diseño más intuitivo y simplificar el flujo de
trabajo; agregar dos perfiles: **Recursos**, para dar de alta usuarios, y
**Almacén**, para recibir y tramitar órdenes vinculadas con los movimientos,
reemplazando las notas manuales. También quedan como mejoras las pruebas de
integración concurrentes, la bitácora de intentos rechazados, la recuperación
de sesión persistente, el despliegue con HTTPS, la política de contraseñas y la
exportación `.xlsx` nativa.

**Tiempo invertido:** aproximadamente 30 horas según el horario reportado:
7 de diciembre, 12:00–8 de diciembre, 03:00; y 8 de diciembre, 09:00–00:00.
Es una estimación bruta que no descuenta pausas.

**Uso de IA:** se utilizó como apoyo para acelerar el desarrollo. Yo definí la
estructura del sistema y los lenguajes a utilizar; supervisé las propuestas de
la IA, revisé y corregí errores, y validé los flujos para ajustarlos a los
requisitos definidos. La IA fue una herramienta de apoyo, no quien determinó el
alcance ni las decisiones principales del proyecto.

**Rutas:** `index.html` en la raíz es el único archivo index y corresponde al
login. Las páginas internas se sirven con identificadores opacos `/app/<token>`;
no son cifrado ni reemplazan la autorización por rol.
