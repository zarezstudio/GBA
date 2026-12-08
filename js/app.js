const estadoAplicacion = {
  usuario: null,
  catalogos: { productos: [], almacenes: [], ordenes: [], usuarios: [] },
  existencias: [],
  movimientos: [],
  ordenes: [],
};

const rutasPaginas = {
  movimiento: "/app/6551941d943562b51e9b78c2c7d5ed9a",
  kardex: "/app/bf0881e6371756482a53129d67c44bf0",
  existencias: "/app/994a9dc9d43433153fb6cfab9cc452de",
  ordenes: "/app/bb7e9c485827654233470f0f7af954d4",
  catalogos: "/app/decc25d702fdd38935be0f9b1412e581",
};

const nombresPaginas = {
  movimiento: "Captura",
  kardex: "Kardex",
  existencias: "Existencias",
  ordenes: "Órdenes de compra",
  catalogos: "Catálogos",
};

const etiquetasTipos = {
  recepcion: "Entrada por recepción",
  maquila_iqf: "Entrada maquila IQF",
  salida_produccion: "Salida a producción",
  entrada_produccion: "Entrada de producción",
  traspaso: "Traspaso",
  embarque: "Salida por embarque",
  detector_metales: "Paso por detector",
  ajuste_entrada: "Ajuste de entrada",
  ajuste_salida: "Ajuste de salida",
};

const definicionesMovimientos = {
  recepcion: {
    descripcion: "Recibir fruta del productor con nota de recepción.",
    destino: "Fresa fresca",
    folioTarimaAutomatico: true,
    referencia: "Nota de recepción",
  },
  maquila_iqf: {
    descripcion: "Registrar producto congelado recibido de maquila IQF.",
    destino: "Congelado interno",
    folioTarimaAutomatico: true,
    referencia: "Referencia de maquila",
  },
  salida_produccion: {
    descripcion: "Enviar una tarima a proceso; esta hora registra el inicio.",
    origen: true,
  },
  entrada_produccion: {
    descripcion: "Registrar el producto al terminar proceso; se asigna tarima nueva.",
    destino: "",
    folioTarimaAutomatico: true,
  },
  traspaso: {
    descripcion: "Mover existencia de una tarima entre dos almacenes.",
    origen: true,
    destino: "",
  },
  embarque: {
    descripcion: "Registrar una venta ligada a una orden de compra abierta.",
    origen: true,
    po: true,
  },
  detector_metales: {
    descripcion: "Registrar cubetas revisadas sin descontarlas de la tarima.",
    origen: true,
    mismoAlmacen: true,
  },
  ajuste_entrada: {
    descripcion: "Corregir un saldo agregando producto; requiere motivo.",
    destino: "",
    motivo: true,
  },
  ajuste_salida: {
    descripcion: "Corregir un saldo descontando producto; requiere motivo.",
    origen: true,
    motivo: true,
  },
};

const $ = (selector, raiz = document) => raiz.querySelector(selector);
const escaparHtml = (valor) => String(valor ?? "").replace(/[&<>"']/g, (caracter) => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
})[caracter]);

function nombreRol(rol) {
  return { operador: "Operador", supervisor: "Supervisor", gerencia: "Gerencia" }[rol] || rol;
}

async function solicitudApi(direccion, opciones = {}) {
  const respuesta = await fetch(direccion, {
    credentials: "same-origin",
    ...opciones,
    headers: {
      ...(opciones.body ? { "Content-Type": "application/json" } : {}),
      ...opciones.headers,
    },
  });
  const tipo = respuesta.headers.get("content-type") || "";
  const datos = tipo.includes("application/json") ? await respuesta.json() : null;
  if (!respuesta.ok) throw new Error(datos?.error || `Error ${respuesta.status}`);
  return datos;
}

function notificar(mensaje, tipo = "success") {
  const aviso = $("#toast");
  if (!aviso) return;
  aviso.textContent = mensaje;
  aviso.className = `toast ${tipo}`;
  clearTimeout(notificar.timeout);
  notificar.timeout = setTimeout(() => aviso.classList.add("hidden"), 4500);
}

function paginasPermitidas() {
  if (estadoAplicacion.usuario.rol === "operador") return ["movimiento"];
  if (estadoAplicacion.usuario.rol === "gerencia") return ["kardex", "existencias", "ordenes"];
  return Object.keys(rutasPaginas);
}

function paginaInicial() {
  if (estadoAplicacion.usuario.rol === "gerencia") return "existencias";
  return "movimiento";
}

function renderizarEncabezado() {
  const paginaActiva = document.body.dataset.page;
  const enlaces = paginasPermitidas().map((pagina) =>
    `<a class="nav-link ${pagina === paginaActiva ? "activo" : ""}" href="${rutasPaginas[pagina]}">${nombresPaginas[pagina]}</a>`,
  ).join("");
  $("#app-header").innerHTML = `
    <a class="brand" href="${rutasPaginas[paginaInicial()]}"><span class="brand-mark small">GBA</span>
      <span><strong>GBA Alimentos</strong><small>Control de almacén</small></span></a>
    <nav class="navigation" aria-label="Navegación">${enlaces}</nav>
    <div class="account"><span class="usuario-badge"><span class="avatar">${escaparHtml(estadoAplicacion.usuario.nombre_visible.slice(0, 1).toUpperCase())}</span>
      <span><strong>${escaparHtml(estadoAplicacion.usuario.nombre_visible)}</strong><small>${nombreRol(estadoAplicacion.usuario.rol)}</small></span></span>
      <button id="logout-boton" class="button text-button" type="button">Salir</button></div>`;
  $("#logout-boton").addEventListener("click", async () => {
    try {
      await solicitudApi("/api/autenticacion.php", { method: "POST", body: JSON.stringify({ accion: "logout" }) });
      location.href = "/";
    } catch (error) {
      notificar(error.message, "error");
    }
  });
}

function formatearCantidad(valor) {
  return new Intl.NumberFormat("es-MX", { maximumFractionDigits: 3 }).format(Number(valor));
}

function formatearFecha(valor) {
  const fechaInterpretada = String(valor).includes(" ") && !String(valor).includes("T")
    ? String(valor).replace(" ", "T")
    : valor;
  const fecha = new Date(fechaInterpretada);
  if (Number.isNaN(fecha.getTime())) return escaparHtml(valor);
  return new Intl.DateTimeFormat("es-MX", { dateStyle: "medium", timeStyle: "short" }).format(fecha);
}

function fechaHoraLocal() {
  const ahora = new Date();
  return new Date(ahora.getTime() - ahora.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}

function filaVacia(cantidadColumnas, mensaje) {
  return `<tr><td class="empty-cell" colspan="${cantidadColumnas}">${escaparHtml(mensaje)}</td></tr>`;
}

function opcionesProductos(claveSeleccionada = "") {
  return estadoAplicacion.catalogos.productos.map((elemento) =>
    `<option value="${escaparHtml(elemento.clave)}" ${elemento.clave === claveSeleccionada ? "selected" : ""}>${escaparHtml(elemento.clave)} · ${escaparHtml(elemento.descripcion)} (${escaparHtml(elemento.unidad)})</option>`,
  ).join("");
}

function opcionesAlmacenes(nombreSeleccionado = "", mostrarPlaceholder = true) {
  return `${mostrarPlaceholder ? '<option value="">Selecciona almacén</option>' : ""}${estadoAplicacion.catalogos.almacenes.map((elemento) =>
    `<option value="${escaparHtml(elemento.nombre)}" ${elemento.nombre === nombreSeleccionado ? "selected" : ""}>${escaparHtml(elemento.nombre)}</option>`,
  ).join("")}`;
}

function renderizarMovimiento() {
  const soloOperador = ["recepcion", "maquila_iqf", "salida_produccion", "entrada_produccion", "traspaso", "embarque", "detector_metales"];
  const tipos = estadoAplicacion.usuario.rol === "supervisor"
    ? Object.keys(definicionesMovimientos)
    : soloOperador;
  const listaTipos = $("#tipos-movimiento");
  const dialogo = $("#modal-movimiento");
  const formulario = $("#movimiento-form");

  listaTipos.innerHTML = tipos.map((tipo, indice) => `
    <button class="movement-option" type="button" data-tipo-movimiento="${tipo}">
      <span class="movement-option-mark" aria-hidden="true">${indice + 1}</span>
      <strong>${etiquetasTipos[tipo]}</strong>
      <span>${definicionesMovimientos[tipo].descripcion}</span>
      <span class="movement-option-action">Abrir formulario <span aria-hidden="true">→</span></span>
    </button>`).join("");
  listaTipos.querySelectorAll("[data-tipo-movimiento]").forEach((boton) => {
    boton.addEventListener("click", () => abrirModalMovimiento(boton.dataset.tipoMovimiento));
  });
  $("#cerrar-modal-movimiento").onclick = () => dialogo.close();
  $("#cancelar-modal-movimiento").onclick = () => dialogo.close();
  dialogo.onclick = (evento) => {
    if (evento.target === dialogo) dialogo.close();
  };
  formulario.onsubmit = enviarMovimiento;
}

function campoAlmacen(nombre, etiqueta, predeterminado = "") {
  return `<label>${etiqueta}<select name="${nombre}" required>${opcionesAlmacenes(predeterminado, !predeterminado)}</select></label>`;
}

function camposDelMovimiento(tipo) {
  const definicion = definicionesMovimientos[tipo];
  const folioTarima = definicion.folioTarimaAutomatico
    ? '<input type="hidden" name="tarima" value="">'
    : '<label>Tarima<input name="tarima" placeholder="Ej. T-001" autocomplete="off" maxlength="40" required></label>';
  const producto = `<label>Producto<select name="producto_clave" required>
    <option value="">Selecciona producto</option>${opcionesProductos()}</select></label>`;
  const cantidad = '<label>Cantidad<input name="cantidad" type="number" min="0.001" step="any" inputmode="decimal" required></label>';
  const unidad = '<label>Unidad<input name="unidad" readonly aria-label="Unidad del producto"></label>';
  const origen = definicion.origen ? campoAlmacen("almacen_origen", "Almacén origen") : "";
  const destino = definicion.destino !== undefined
    ? campoAlmacen("almacen_destino", "Almacén destino", definicion.destino)
    : "";
  const detectorDestino = definicion.mismoAlmacen
    ? '<input type="hidden" name="almacen_destino" value="">'
    : "";
  const referencia = definicion.referencia
    ? `<label>${definicion.referencia}<input name="referencia" placeholder="${tipo === "recepcion" ? "Ej. NR-1450" : "Ej. MAQ-22"}" required></label>`
    : "";
  const po = definicion.po
    ? `<label>Orden de compra (PO)<select name="po_folio" required>
        <option value="">Selecciona PO abierta</option>${estadoAplicacion.ordenes
          .filter((orden) => orden.estado === "Abierta")
          .map((orden) => `<option value="${escaparHtml(orden.clave)}">${escaparHtml(orden.clave)} · ${escaparHtml(orden.cliente)} (${escaparHtml(orden.producto_clave)})</option>`)
          .join("")}</select></label>`
    : "";
  const motivo = definicion.motivo
    ? '<label class="span-2">Motivo del ajuste<textarea name="motivo" rows="3" placeholder="Describe qué se corrige y por qué" required></textarea></label>'
    : "";
  return `${folioTarima}${producto}${cantidad}${unidad}${origen}${destino}${detectorDestino}${referencia}${po}${motivo}
    <label class="span-2">Fecha y hora del movimiento<input name="fecha_movimiento" type="datetime-local" required></label>`;
}

function abrirModalMovimiento(tipo) {
  const definicion = definicionesMovimientos[tipo];
  const formulario = $("#movimiento-form");
  formulario.reset();
  delete formulario.dataset.claveIdempotencia;
  formulario.elements.tipo_movimiento.value = tipo;
  $("#modal-movimiento-titulo").textContent = etiquetasTipos[tipo];
  $("#modal-movimiento-descripcion").textContent = definicion.descripcion;
  $("#campos-movimiento").innerHTML = camposDelMovimiento(tipo);
  $("#folio-tarima-ayuda").textContent = definicion.folioTarimaAutomatico
    ? "El folio de tarima se generará automáticamente al guardar."
    : "";
  $("#folio-tarima-ayuda").classList.toggle("hidden", !definicion.folioTarimaAutomatico);
  $("#error-movimiento").classList.add("hidden");
  $("#error-movimiento").textContent = "";
  formulario.elements.unidad.value = "";
  formulario.elements.fecha_movimiento.value = fechaHoraLocal();
  formulario.elements.producto_clave.onchange = (evento) => {
    const producto = estadoAplicacion.catalogos.productos.find(
      (elemento) => elemento.clave === evento.currentTarget.value,
    );
    formulario.elements.unidad.value = producto?.unidad || "";
  };
  formulario.elements.producto_clave.dispatchEvent(new Event("change"));
  $("#modal-movimiento").showModal();
}

async function enviarMovimiento(evento) {
  evento.preventDefault();
  const formulario = evento.currentTarget;
  const boton = formulario.querySelector('button[type="submit"]');
  if (boton.disabled) return;
  boton.disabled = true;
  boton.textContent = "Guardando…";
  $("#error-movimiento").classList.add("hidden");
  formulario.dataset.claveIdempotencia ||= crypto.randomUUID();
  const datos = Object.fromEntries(new FormData(formulario).entries());
  datos.clave_idempotencia = formulario.dataset.claveIdempotencia;
  if (datos.tipo_movimiento === "detector_metales") datos.almacen_destino = datos.almacen_origen;
  try {
    const resultado = await solicitudApi("/api/movimientos.php", { method: "POST", body: JSON.stringify(datos) });
    formulario.reset();
    delete formulario.dataset.claveIdempotencia;
    await actualizarEstado();
    $("#modal-movimiento").close();
    notificar(resultado.duplicado
      ? `El movimiento de la tarima ${resultado.tarima} ya se había guardado.`
      : `Movimiento guardado en la tarima ${resultado.tarima}.`);
  } catch (error) {
    $("#error-movimiento").textContent = error.message;
    $("#error-movimiento").classList.remove("hidden");
    notificar(error.message, "error");
  } finally {
    boton.disabled = false;
    boton.textContent = "Guardar movimiento";
  }
}

function renderizarKardex() {
  $("#filter-producto").innerHTML = `<option value="">Todos los productos</option>${opcionesProductos()}`;
  const actualizarTabla = () => {
    const tarima = $("#filter-tarima").value.trim().toLowerCase();
    const claveProducto = $("#filter-producto").value;
    const filas = estadoAplicacion.movimientos.filter((elemento) =>
      elemento.tarima.toLowerCase().includes(tarima) && (!claveProducto || elemento.producto_clave === claveProducto));
    $("#movimiento-rows").innerHTML = filas.length ? filas.map((elemento) => {
      let saldo;
      if (elemento.tipo_movimiento === "traspaso") {
        saldo = `${escaparHtml(elemento.almacen_origen)}: ${formatearCantidad(elemento.saldo_origen_despues)} → ${escaparHtml(elemento.almacen_destino)}: ${formatearCantidad(elemento.saldo_destino_despues)}`;
      } else if (elemento.saldo_origen_despues !== null) {
        saldo = `${formatearCantidad(elemento.saldo_origen_despues)} ${escaparHtml(elemento.unidad)}`;
      } else {
        saldo = `${formatearCantidad(elemento.saldo_destino_despues)} ${escaparHtml(elemento.unidad)}`;
      }
      return `<tr>
        <td>${formatearFecha(elemento.fecha_movimiento)}<small>Capturado ${formatearFecha(elemento.fecha_captura)}</small></td>
        <td><span class="tipo_movimiento-tag">${escaparHtml(etiquetasTipos[elemento.tipo_movimiento] || elemento.tipo_movimiento)}</span>
          ${elemento.referencia ? `<small>Ref. ${escaparHtml(elemento.referencia)}</small>` : ""}
          ${elemento.motivo ? `<small>${escaparHtml(elemento.motivo)}</small>` : ""}</td>
        <td><strong>${escaparHtml(elemento.tarima)}</strong><small>${escaparHtml(elemento.producto_clave)} · ${escaparHtml(elemento.producto)}</small></td>
        <td>${escaparHtml(elemento.almacen_origen || "—")} <span class="arrow">→</span> ${escaparHtml(elemento.almacen_destino || "—")}</td>
        <td>${formatearCantidad(elemento.cantidad)} ${escaparHtml(elemento.unidad)}${elemento.tipo_movimiento === "detector_metales" ? "<small>Sin descuento</small>" : ""}</td>
        <td>${saldo}</td><td>${escaparHtml(elemento.usuario_nombre)}</td></tr>`;
    }).join("") : filaVacia(7, "No hay movimientos que coincidan.");
  };
  $("#filter-tarima").oninput = actualizarTabla;
  $("#filter-producto").onchange = actualizarTabla;
  $("#clear-filters").onclick = () => {
    $("#filter-tarima").value = "";
    $("#filter-producto").value = "";
    actualizarTabla();
  };
  actualizarTabla();
}

function renderizarExistencias() {
  $("#existencias-summary").innerHTML = [
    ["Tarimas con existencia", new Set(estadoAplicacion.existencias.map((fila) => fila.tarima)).size],
    ["Productos en inventario", new Set(estadoAplicacion.existencias.map((fila) => fila.producto_clave)).size],
    ["Almacenes ocupados", new Set(estadoAplicacion.existencias.map((fila) => fila.almacen)).size],
  ].map(([etiqueta, cantidad]) => `<div class="card stat-card"><span>${etiqueta}</span><strong>${cantidad}</strong></div>`).join("");
  $("#existencias-rows").innerHTML = estadoAplicacion.existencias.length ? estadoAplicacion.existencias.map((elemento) => `<tr>
    <td><span class="almacen-tag">${escaparHtml(elemento.almacen)}</span></td>
    <td><strong>${escaparHtml(elemento.tarima)}</strong></td><td>${escaparHtml(elemento.producto_clave)}</td>
    <td>${escaparHtml(elemento.producto)}</td><td><strong>${formatearCantidad(elemento.cantidad)} ${escaparHtml(elemento.unidad)}</strong></td></tr>`).join("")
    : filaVacia(5, "No hay existencias.");
}

function claseEstadoOrden(estado) {
  return { Abierta: "open", Surtida: "complete", Cancelada: "cancelled" }[estado] || "";
}

function renderizarOrdenes() {
  const esSupervisor = estadoAplicacion.usuario.rol === "supervisor";
  $("#order-actions-heading").textContent = esSupervisor ? "Acciones" : "";
  $("#order-crear").innerHTML = esSupervisor ? `
    <form id="orden-formulario" class="card compact-form">
      <h2>Nueva PO</h2>
      <p class="folio-note">El folio PO se asignará automáticamente al guardar.</p>
      <div class="inline-fields">
      <label>Cliente<input name="cliente" required></label>
      <label>Producto<select name="producto_clave" required><option value="">Selecciona producto</option>${opcionesProductos()}</select></label>
      <label>Cantidad<input name="cantidad" type="number" min="0.001" step="any" required></label>
      <button class="button primary" type="submit">Crear PO</button></div></form>` : "";
  $("#order-rows").innerHTML = estadoAplicacion.ordenes.length ? estadoAplicacion.ordenes.map((orden) => `<tr>
    <td><strong>${escaparHtml(orden.clave)}</strong></td><td>${escaparHtml(orden.cliente)}</td>
    <td>${escaparHtml(orden.producto_clave)} · ${escaparHtml(orden.producto)}</td>
    <td>${formatearCantidad(orden.cantidad)} ${escaparHtml(orden.unidad)}</td>
    <td>${formatearCantidad(orden.surtido)} ${escaparHtml(orden.unidad)}</td>
    <td><span class="estado ${claseEstadoOrden(orden.estado)}">${escaparHtml(orden.estado)}</span></td>
    <td>${esSupervisor && orden.estado === "Abierta" ? `<button class="button small danger" data-po-accion="cancel" data-po="${escaparHtml(orden.clave)}">Cancelar</button>` : "—"}</td></tr>`).join("")
    : filaVacia(7, "No hay órdenes de compra.");

  $("#orden-formulario")?.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    const datos = Object.fromEntries(new FormData(evento.currentTarget).entries());
    try {
      const resultado = await solicitudApi("/api/ordenes.php", {
        method: "POST",
        body: JSON.stringify({ ...datos, accion: "crear" }),
      });
      await actualizarEstado();
      notificar(`PO ${resultado.folio} creada.`);
    } catch (error) { notificar(error.message, "error"); }
  });
  $("#order-rows").onclick = async (evento) => {
    const boton = evento.target.closest("[data-po-accion]");
    if (!boton) return;
    try {
      await solicitudApi("/api/ordenes.php", {
        method: "POST",
        body: JSON.stringify({ accion: "estado", clave: boton.dataset.po, estado: "Cancelada" }),
      });
      await actualizarEstado();
      notificar("Estado de la PO actualizado.");
    } catch (error) { notificar(error.message, "error"); }
  };
}

function renderizarCatalogos() {
  const esSupervisor = estadoAplicacion.usuario.rol === "supervisor";
  $("#catalogo-forms").innerHTML = esSupervisor ? `
    <form id="producto-formulario" class="card compact-form"><h2>Agregar producto</h2>
      <label>Clave<input name="clave" placeholder="FC12N" required></label>
      <label>Descripción<input name="descripcion" required></label>
      <div class="inline-fields"><label>Corte<input name="corte"></label><label>Medida<input name="medida"></label>
        <label>Azúcar<input name="azucar"></label><label>Presentación<input name="presentacion" required></label>
        <label>Unidad<input name="unidad" placeholder="cubetas" required></label></div>
      <button class="button primary" type="submit">Guardar producto</button></form>
    <form id="almacen-formulario" class="card compact-form"><h2>Agregar almacén</h2>
      <label>Nombre<input name="nombre" required></label><label>Descripción<input name="descripcion"></label>
      <button class="button primary" type="submit">Guardar almacén</button></form>
    <form id="usuario-formulario" class="card compact-form"><h2>Agregar usuario</h2>
      <label>Nombre visible<input name="nombre_visible" required></label><label>Usuario<input name="nombre_usuario" required></label>
      <label>Contraseña (mín. 8 caracteres)<input name="contrasena" type="password" minlength="8" required></label>
      <label>Rol<select name="rol"><option value="operador">Operador</option><option value="supervisor">Supervisor</option><option value="gerencia">Gerencia</option></select></label>
      <button class="button primary" type="submit">Crear usuario</button></form>` : "";
  const tarjeta = (titulo, elementos, renderizarFila) => `<section class="card catalogo-card"><h2>${titulo}<span>${elementos.length}</span></h2>${elementos.map(renderizarFila).join("")}</section>`;
  const tarjetaProducto = tarjeta("Productos", estadoAplicacion.catalogos.productos, (elemento) => `<div class="catalogo-row"><strong>${escaparHtml(elemento.clave)}</strong>
    <span>${escaparHtml(elemento.descripcion)}<small>${escaparHtml(elemento.corte)} · ${escaparHtml(elemento.azucar)} · ${escaparHtml(elemento.presentacion)}</small></span></div>`);
  const tarjetaAlmacen = tarjeta("Almacenes", estadoAplicacion.catalogos.almacenes, (elemento) => `<div class="catalogo-row"><strong>${escaparHtml(elemento.nombre)}</strong><span>${escaparHtml(elemento.descripcion)}</span></div>`);
  const tarjetaUsuario = esSupervisor ? tarjeta("Usuarios", estadoAplicacion.catalogos.usuarios, (elemento) => `<div class="catalogo-row"><strong>${escaparHtml(elemento.nombre_visible)}</strong>
    <span>${escaparHtml(elemento.nombre_usuario)}<small>${nombreRol(elemento.rol)}</small></span></div>`) : "";
  $("#catalogo-lists").innerHTML = tarjetaProducto + tarjetaAlmacen + tarjetaUsuario;

  enlazarFormularioCatalogo("#producto-formulario", "producto", "Producto agregado.");
  enlazarFormularioCatalogo("#almacen-formulario", "almacen", "Almacén agregado.");
  enlazarFormularioCatalogo("#usuario-formulario", "usuario", "Usuario creado.");
}

function enlazarFormularioCatalogo(selectorFormulario, accion, mensajeExito) {
  $(selectorFormulario)?.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    const datos = Object.fromEntries(new FormData(evento.currentTarget).entries());
    try {
      await solicitudApi("/api/catalogos.php", {
        method: "POST",
        body: JSON.stringify({ ...datos, accion }),
      });
      await actualizarEstado();
      notificar(mensajeExito);
    } catch (error) { notificar(error.message, "error"); }
  });
}

async function actualizarEstado() {
  Object.assign(estadoAplicacion, await solicitudApi("/api/inicializar.php"));
  renderizarPagina();
}

function renderizarPagina() {
  renderizarEncabezado();
  const pagina = document.body.dataset.page;
  if (pagina === "movimiento") renderizarMovimiento();
  if (pagina === "kardex") renderizarKardex();
  if (pagina === "existencias") renderizarExistencias();
  if (pagina === "ordenes") renderizarOrdenes();
  if (pagina === "catalogos") renderizarCatalogos();
}

async function inicializarPagina() {
  const pagina = document.body.dataset.page;
  if (pagina === "login") {
    const campoContrasena = $("#contrasena");
    const botonMostrarContrasena = $("#toggle-password");
    botonMostrarContrasena.addEventListener("click", () => {
      const mostrar = campoContrasena.type === "password";
      campoContrasena.type = mostrar ? "text" : "password";
      botonMostrarContrasena.setAttribute("aria-label", mostrar ? "Ocultar contraseña" : "Mostrar contraseña");
      botonMostrarContrasena.setAttribute("aria-pressed", String(mostrar));
      $("#eye-slash").classList.toggle("hidden", mostrar);
    });
    const sesion = await solicitudApi("/api/autenticacion.php");
    if (sesion.usuario) {
      estadoAplicacion.usuario = sesion.usuario;
      location.href = rutasPaginas[paginaInicial()];
    }
    $("#login-form").addEventListener("submit", async (evento) => {
      evento.preventDefault();
      const datos = Object.fromEntries(new FormData(evento.currentTarget).entries());
      $("#login-error").classList.add("hidden");
      try {
        const resultado = await solicitudApi("/api/autenticacion.php", {
          method: "POST",
          body: JSON.stringify({ ...datos, accion: "login" }),
        });
        estadoAplicacion.usuario = resultado.usuario;
        location.href = rutasPaginas[paginaInicial()];
      } catch (error) {
        $("#login-error").textContent = error.message;
        $("#login-error").classList.remove("hidden");
      }
    });
    return;
  }
  const sesion = await solicitudApi("/api/autenticacion.php");
  if (!sesion.usuario) {
    location.href = "/";
    return;
  }
  estadoAplicacion.usuario = sesion.usuario;
  if (!paginasPermitidas().includes(pagina)) {
    location.href = rutasPaginas[paginaInicial()];
    return;
  }
  Object.assign(estadoAplicacion, await solicitudApi("/api/inicializar.php"));
  renderizarPagina();
}

inicializarPagina().catch((error) => {
  console.error(error);
  notificar(error.message, "error");
});
