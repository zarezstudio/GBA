const estadoAplicacion = {
  usuario: null,
  catalogos: { productos: [], almacenes: [], ordenes: [], usuarios: [] },
  existencias: [],
  movimientos: [],
  ordenes: [],
};

let flujoAutomatizacion = null;

const rutasPaginas = {
  movimiento: "/app/6551941d943562b51e9b78c2c7d5ed9a",
  automatizar: "/app/4bd4a8f0566d4cb699c5681b89a740d2",
  kardex: "/app/bf0881e6371756482a53129d67c44bf0",
  existencias: "/app/994a9dc9d43433153fb6cfab9cc452de",
  ordenes: "/app/bb7e9c485827654233470f0f7af954d4",
  catalogos: "/app/decc25d702fdd38935be0f9b1412e581",
  carga: "/app/c6de3ec324aa4186b249e9679f195fe0",
};

const nombresPaginas = {
  movimiento: "Captura",
  automatizar: "Automatizar",
  kardex: "Kardex",
  existencias: "Existencias",
  ordenes: "Órdenes de compra",
  catalogos: "Catálogos",
  carga: "Carga de datos",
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

const REGISTROS_POR_PAGINA = 5;
const COLUMNAS_IMPORTACION = {
  productos: {
    encabezados: "clave, descripcion, corte, medida, azucar, presentacion, unidad",
    obligatorias: "clave, descripcion, presentacion, unidad",
  },
  almacenes: { encabezados: "nombre, descripcion", obligatorias: "nombre" },
  ordenes_compra: { encabezados: "cliente, producto_clave, cantidad", obligatorias: "cliente, producto_clave, cantidad" },
  movimientos: {
    encabezados: "tipo_movimiento, tarima, producto_clave, cantidad, unidad, almacen_origen, almacen_destino, referencia, po_folio, motivo",
    obligatorias: "tipo_movimiento, producto_clave, cantidad",
  },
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

const definicionesFlujos = {
  recepcion_produccion: {
    titulo: "Recepción a producción",
    descripcion: "Registra la fruta recibida, envíala a proceso y captura el producto terminado.",
    pasos: [
      {
        tipo: "recepcion",
        titulo: "Recibir fruta",
        descripcion: "Registra la nota de recepción y asigna una tarima automáticamente.",
        valoresIniciales: { almacen_destino: "Fresa fresca" },
      },
      {
        tipo: "salida_produccion",
        titulo: "Enviar a producción",
        descripcion: "Continúa con la tarima y el producto registrados en el paso anterior.",
        usarTarimaAnterior: true,
        usarProductoAnterior: true,
        valoresIniciales: { almacen_origen: "Fresa fresca" },
      },
      {
        tipo: "entrada_produccion",
        titulo: "Registrar producto terminado",
        descripcion: "Indica el producto resultante y el almacén; el sistema asigna una tarima.",
        valoresIniciales: { almacen_destino: "Congelado interno" },
      },
    ],
  },
  maquila_produccion: {
    titulo: "Maquila IQF a producción",
    descripcion: "Registra el IQF recibido, envíalo a proceso y captura el producto resultante.",
    pasos: [
      {
        tipo: "maquila_iqf",
        titulo: "Recibir producto de maquila IQF",
        descripcion: "Registra la referencia de maquila; esta entrada no establece hora de proceso.",
        valoresIniciales: { almacen_destino: "Congelado interno" },
      },
      {
        tipo: "salida_produccion",
        titulo: "Enviar maquila a producción",
        descripcion: "Continúa con la tarima recibida y registra el inicio del proceso.",
        usarTarimaAnterior: true,
        usarProductoAnterior: true,
        valoresIniciales: { almacen_origen: "Congelado interno" },
      },
      {
        tipo: "entrada_produccion",
        titulo: "Registrar producto resultante",
        descripcion: "Indica el producto terminado y almacén de destino; se asigna tarima nueva.",
        valoresIniciales: { almacen_destino: "Congelado interno" },
      },
    ],
  },
  semi_pt_producto: {
    titulo: "Semi PT a producto terminado",
    descripcion: "Envía una tarima semiterminada a proceso y registra el producto resultante.",
    pasos: [
      {
        tipo: "salida_produccion",
        titulo: "Enviar Semi PT a producción",
        descripcion: "Selecciona la tarima existente en Semi PT.",
        valoresIniciales: { almacen_origen: "Semi PT" },
      },
      {
        tipo: "entrada_produccion",
        titulo: "Registrar producto resultante",
        descripcion: "Selecciona producto y almacén de destino; se asignará una tarima nueva.",
        valoresIniciales: { almacen_destino: "Congelado interno" },
      },
    ],
  },
  calidad_almacen_externo: {
    titulo: "Calidad y almacén externo",
    descripcion: "Registra la inspección de metales sin descontar y luego traspasa la tarima.",
    pasos: [
      {
        tipo: "detector_metales",
        titulo: "Registrar detector de metales",
        descripcion: "La cantidad inspeccionada no se resta del saldo.",
        valoresIniciales: { almacen_origen: "Congelado interno" },
      },
      {
        tipo: "traspaso",
        titulo: "Traspasar a congelado externo",
        descripcion: "Continúa con la misma tarima y producto del paso anterior.",
        usarTarimaAnterior: true,
        usarProductoAnterior: true,
        valoresIniciales: {
          almacen_origen: "Congelado interno",
          almacen_destino: "Congelado externo",
        },
      },
    ],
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
      ...(opciones.body && !(opciones.body instanceof FormData) ? { "Content-Type": "application/json" } : {}),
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
  if (estadoAplicacion.usuario.rol === "operador") return ["movimiento", "automatizar"];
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
    `<a class="menu-link ${pagina === paginaActiva ? "activo" : ""}" href="${rutasPaginas[pagina]}"
      ${pagina === paginaActiva ? 'aria-current="page"' : ""}>${nombresPaginas[pagina]}</a>`,
  ).join("");
  $("#app-header").innerHTML = `
    <a class="brand" href="${rutasPaginas[paginaInicial()]}" aria-label="GBA Alimentos, ir al inicio">
      <img class="brand-logo" src="/img/gba-alimentos-logo.png" alt="GBA Alimentos"></a>
    <div class="header-tools">
      <div class="account">
      <div class="usuario-badge" title="${escaparHtml(estadoAplicacion.usuario.nombre_visible)} - ${nombreRol(estadoAplicacion.usuario.rol)}">
        <span class="avatar">${escaparHtml(estadoAplicacion.usuario.nombre_visible.slice(0, 1).toUpperCase())}</span>
        <span class="usuario-detalle"><strong>${escaparHtml(estadoAplicacion.usuario.nombre_visible)}</strong>
          <small>${nombreRol(estadoAplicacion.usuario.rol)}</small></span>
      </div>
      </div>
      <button id="menu-toggle" class="menu-toggle" type="button" aria-expanded="false"
        aria-controls="menu-panel" aria-label="Abrir menú de navegación">
        <span class="material-symbols-outlined" aria-hidden="true">menu</span>
      </button>
    </div>
    <div id="menu-panel" class="menu-panel" aria-hidden="true" inert>
      <nav class="menu-navigation" aria-label="Navegación principal">${enlaces}</nav>
      <div class="menu-divider"></div>
      <button id="logout-boton" class="menu-logout" type="button">
        <span class="material-symbols-outlined" aria-hidden="true">logout</span><span>Salir</span>
      </button>
    </div>`;
  const menuToggle = $("#menu-toggle");
  const menuPanel = $("#menu-panel");
  const cerrarMenu = () => {
    $("#app-header").dataset.menuAbierto = "false";
    menuToggle.setAttribute("aria-expanded", "false");
    menuToggle.setAttribute("aria-label", "Abrir menú de navegación");
    menuToggle.querySelector(".material-symbols-outlined").textContent = "menu";
    menuPanel.setAttribute("aria-hidden", "true");
    menuPanel.inert = true;
  };
  menuToggle.addEventListener("click", () => {
    const abrir = menuToggle.getAttribute("aria-expanded") !== "true";
    $("#app-header").dataset.menuAbierto = String(abrir);
    menuToggle.setAttribute("aria-expanded", String(abrir));
    menuToggle.setAttribute("aria-label", abrir ? "Cerrar menú de navegación" : "Abrir menú de navegación");
    menuToggle.querySelector(".material-symbols-outlined").textContent = abrir ? "close" : "menu";
    menuPanel.setAttribute("aria-hidden", String(!abrir));
    menuPanel.inert = !abrir;
    if (abrir) requestAnimationFrame(() => menuPanel.querySelector(".menu-link")?.focus());
  });
  $("#app-header").addEventListener("keydown", (evento) => {
    if (evento.key === "Escape" && menuToggle.getAttribute("aria-expanded") === "true") {
      cerrarMenu();
      menuToggle.focus();
    }
  });
  menuPanel.querySelectorAll(".menu-link").forEach((enlace) => enlace.addEventListener("click", cerrarMenu));
  $("#logout-boton").addEventListener("click", async () => {
    cerrarMenu();
    try {
      await solicitudApi("/api/autenticacion.php", { method: "POST", body: JSON.stringify({ accion: "logout" }) });
      location.href = "/";
    } catch (error) {
      notificar(error.message, "error");
    }
  });
}

document.addEventListener("click", (evento) => {
  const encabezado = $("#app-header");
  const menuToggle = $("#menu-toggle");
  const menuPanel = $("#menu-panel");
  if (!encabezado || !menuToggle || !menuPanel || encabezado.contains(evento.target) || menuPanel.inert) return;
  encabezado.dataset.menuAbierto = "false";
  menuToggle.setAttribute("aria-expanded", "false");
  menuToggle.setAttribute("aria-label", "Abrir menú de navegación");
  menuToggle.querySelector(".material-symbols-outlined").textContent = "menu";
  menuPanel.setAttribute("aria-hidden", "true");
  menuPanel.inert = true;
});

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

function filaVacia(cantidadColumnas, mensaje) {
  return `<tr><td class="empty-cell" colspan="${cantidadColumnas}">${escaparHtml(mensaje)}</td></tr>`;
}

function opcionesProductos(claveSeleccionada = "") {
  return estadoAplicacion.catalogos.productos.map((elemento) =>
    `<option value="${escaparHtml(elemento.clave)}" ${elemento.clave === claveSeleccionada ? "selected" : ""}>${escaparHtml(elemento.clave)} · ${escaparHtml(elemento.descripcion)} (${escaparHtml(elemento.unidad)})</option>`,
  ).join("");
}

function opcionesAlmacenes(nombreSeleccionado = "", mostrarPlaceholder = true, permitidos = null) {
  const almacenes = permitidos
    ? estadoAplicacion.catalogos.almacenes.filter((elemento) => permitidos.includes(elemento.nombre))
    : estadoAplicacion.catalogos.almacenes;
  return `${mostrarPlaceholder ? '<option value="">Selecciona almacén</option>' : ""}${almacenes.map((elemento) =>
    `<option value="${escaparHtml(elemento.nombre)}" ${elemento.nombre === nombreSeleccionado ? "selected" : ""}>${escaparHtml(elemento.nombre)}</option>`,
  ).join("")}`;
}

function registrosDePagina(registros, pagina) {
  const inicio = (pagina - 1) * REGISTROS_POR_PAGINA;
  return registros.slice(inicio, inicio + REGISTROS_POR_PAGINA);
}

function renderizarPaginacion(selector, totalRegistros, pagina, cambiarPagina) {
  const contenedor = $(selector);
  const totalPaginas = Math.max(1, Math.ceil(totalRegistros / REGISTROS_POR_PAGINA));
  const primeraPagina = Math.max(1, Math.min(pagina - 2, totalPaginas - 4));
  const ultimaPagina = Math.min(totalPaginas, primeraPagina + 4);
  const desde = totalRegistros ? (pagina - 1) * REGISTROS_POR_PAGINA + 1 : 0;
  const hasta = Math.min(pagina * REGISTROS_POR_PAGINA, totalRegistros);
  const botonesPagina = Array.from({ length: ultimaPagina - primeraPagina + 1 }, (_, indice) => {
    const numero = primeraPagina + indice;
    return `<button class="pagination-button ${numero === pagina ? "active" : ""}" type="button"
      data-pagina="${numero}" ${numero === pagina ? 'aria-current="page"' : ""} aria-label="Página ${numero}">${numero}</button>`;
  }).join("");

  contenedor.innerHTML = `
    <span class="pagination-summary">Mostrando ${desde}–${hasta} de ${totalRegistros} registros</span>
    <nav class="pagination-controls" aria-label="Paginación">
      <button class="pagination-button pagination-direction" type="button" data-pagina="${pagina - 1}"
        aria-label="Página anterior" ${pagina <= 1 ? "disabled" : ""}>Anterior</button>
      ${botonesPagina}
      <button class="pagination-button pagination-direction" type="button" data-pagina="${pagina + 1}"
        aria-label="Página siguiente" ${pagina >= totalPaginas ? "disabled" : ""}>Siguiente</button>
    </nav>`;
  contenedor.onclick = (evento) => {
    const boton = evento.target.closest("[data-pagina]");
    if (!boton || boton.disabled) return;
    const numero = Number(boton.dataset.pagina);
    if (Number.isInteger(numero) && numero >= 1 && numero <= totalPaginas && numero !== pagina) cambiarPagina(numero);
  };
}

function saldoPendienteOrden(orden) {
  return Math.max(0, Math.round((Number(orden.cantidad) - Number(orden.surtido)) * 1000) / 1000);
}

function renderizarMovimiento() {
  const soloOperador = ["recepcion", "maquila_iqf", "salida_produccion", "entrada_produccion", "traspaso", "embarque", "detector_metales"];
  const tipos = estadoAplicacion.usuario.rol === "supervisor"
    ? Object.keys(definicionesMovimientos)
    : soloOperador;
  const listaTipos = $("#tipos-movimiento");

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
  enlazarModalMovimiento();
}

function enlazarModalMovimiento() {
  const dialogo = $("#modal-movimiento");
  $("#cerrar-modal-movimiento").onclick = () => dialogo.close();
  $("#cancelar-modal-movimiento").onclick = () => dialogo.close();
  dialogo.onclick = (evento) => {
    if (evento.target === dialogo) dialogo.close();
  };
  $("#movimiento-form").onsubmit = enviarMovimiento;
}

function campoAlmacen(nombre, etiqueta, predeterminado = "", permitidos = null) {
  return `<label>${etiqueta}<select name="${nombre}" required>${opcionesAlmacenes(predeterminado, !predeterminado, permitidos)}</select></label>`;
}

function camposDelMovimiento(tipo) {
  const definicion = definicionesMovimientos[tipo];
  const esEmbarque = tipo === "embarque";
  const folioTarima = definicion.folioTarimaAutomatico
    ? '<input type="hidden" name="tarima" value="">'
    : '<label>Tarima<input name="tarima" placeholder="Ej. T-001" autocomplete="off" maxlength="40" required></label>';
  const producto = esEmbarque
    ? '<label>Producto de la PO<input id="embarque-producto" type="text" readonly></label><input type="hidden" name="producto_clave">'
    : `<label>Producto<select name="producto_clave" required>
        <option value="">Selecciona producto</option>${opcionesProductos()}</select></label>`;
  const cantidad = esEmbarque
    ? '<label>Cantidad pendiente<input name="cantidad" type="number" min="0.001" step="0.001" readonly required></label>'
    : '<label>Cantidad<input name="cantidad" type="number" min="0.001" step="any" inputmode="decimal" required></label>';
  const unidad = '<label>Unidad<input name="unidad" readonly aria-label="Unidad del producto"></label>';
  const almacenesOrigenPermitidos = esEmbarque
    ? ["Congelado externo"]
    : tipo === "detector_metales"
      ? ["Congelado interno"]
      : null;
  const origen = definicion.origen
    ? campoAlmacen(
      "almacen_origen",
      esEmbarque ? "Almacén origen · Congelado externo" : tipo === "detector_metales" ? "Almacén · Congelado interno" : "Almacén origen",
      esEmbarque ? "Congelado externo" : tipo === "detector_metales" ? "Congelado interno" : "",
      almacenesOrigenPermitidos,
    )
    : "";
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
          .filter((orden) => orden.estado === "Abierta" && saldoPendienteOrden(orden) > 0)
          .map((orden) => `<option value="${escaparHtml(orden.clave)}"
              data-cliente="${escaparHtml(orden.cliente)}"
              data-producto-clave="${escaparHtml(orden.producto_clave)}"
              data-producto="${escaparHtml(orden.producto)}"
              data-cantidad="${saldoPendienteOrden(orden)}"
              data-unidad="${escaparHtml(orden.unidad)}">
              ${escaparHtml(orden.clave)} · ${escaparHtml(orden.cliente)} · Pendiente ${formatearCantidad(saldoPendienteOrden(orden))} ${escaparHtml(orden.unidad)}
            </option>`)
          .join("")}</select></label>`
    : "";
  const clienteEmbarque = esEmbarque
    ? '<label>Cliente<input id="embarque-cliente" type="text" readonly></label>'
    : "";
  const motivo = definicion.motivo
    ? '<label class="span-2">Motivo del ajuste<textarea name="motivo" rows="3" placeholder="Describe qué se corrige y por qué" required></textarea></label>'
    : "";
  return `${folioTarima}${po}${clienteEmbarque}${producto}${cantidad}${unidad}${origen}${destino}${detectorDestino}${referencia}${motivo}`;
}

function etiquetaBotonGuardarMovimiento() {
  if (document.body.dataset.page !== "automatizar" || !flujoAutomatizacion) {
    return "Guardar movimiento";
  }
  const pasos = definicionesFlujos[flujoAutomatizacion.id].pasos;
  return flujoAutomatizacion.indice >= pasos.length - 1
    ? "Guardar y finalizar"
    : "Guardar y continuar";
}

function abrirModalMovimiento(tipo, valoresIniciales = {}, descripcionFlujo = "") {
  const definicion = definicionesMovimientos[tipo];
  const formulario = $("#movimiento-form");
  formulario.reset();
  delete formulario.dataset.claveIdempotencia;
  formulario.elements.tipo_movimiento.value = tipo;
  formulario.querySelector('button[type="submit"]').textContent = etiquetaBotonGuardarMovimiento();
  $("#modal-movimiento-titulo").textContent = etiquetasTipos[tipo];
  $("#modal-movimiento-descripcion").textContent = descripcionFlujo || definicion.descripcion;
  $("#campos-movimiento").innerHTML = camposDelMovimiento(tipo);
  $("#folio-tarima-ayuda").textContent = definicion.folioTarimaAutomatico
    ? "El folio de tarima se generará automáticamente al guardar."
    : "";
  $("#folio-tarima-ayuda").classList.toggle("hidden", !definicion.folioTarimaAutomatico);
  $("#error-movimiento").classList.add("hidden");
  $("#error-movimiento").textContent = "";
  formulario.elements.unidad.value = "";
  Object.entries(valoresIniciales).forEach(([nombre, valor]) => {
    const campo = formulario.elements.namedItem(nombre);
    if (campo && valor) campo.value = valor;
  });
  if (tipo === "embarque") {
    formulario.elements.po_folio.onchange = (evento) => {
      const opcion = evento.currentTarget.selectedOptions[0];
      formulario.elements.producto_clave.value = opcion.dataset.productoClave || "";
      $("#embarque-cliente").value = opcion.dataset.cliente || "";
      $("#embarque-producto").value = opcion.dataset.productoClave
        ? `${opcion.dataset.productoClave} · ${opcion.dataset.producto}`
        : "";
      formulario.elements.cantidad.value = opcion.dataset.cantidad || "";
      formulario.elements.unidad.value = opcion.dataset.unidad || "";
    };
    formulario.elements.po_folio.dispatchEvent(new Event("change"));
  } else {
    formulario.elements.producto_clave.onchange = (evento) => {
      const producto = estadoAplicacion.catalogos.productos.find(
        (elemento) => elemento.clave === evento.currentTarget.value,
      );
      formulario.elements.unidad.value = producto?.unidad || "";
    };
    formulario.elements.producto_clave.dispatchEvent(new Event("change"));
  }
  $("#modal-movimiento").showModal();
}

function iniciarFlujo(id) {
  const definicion = definicionesFlujos[id];
  if (!definicion) return;
  flujoAutomatizacion = {
    id,
    indice: 0,
    tarimaActual: "",
    productoActual: "",
    ejecuciones: [],
    completado: false,
  };
  renderizarAutomatizar();
}

function valoresInicialesPaso(paso) {
  const valores = { ...paso.valoresIniciales };
  if (paso.usarTarimaAnterior && flujoAutomatizacion.tarimaActual) {
    valores.tarima = flujoAutomatizacion.tarimaActual;
  }
  if (paso.usarProductoAnterior && flujoAutomatizacion.productoActual) {
    valores.producto_clave = flujoAutomatizacion.productoActual;
  }
  return valores;
}

function registrarPasoFlujo(datos, resultado) {
  if (document.body.dataset.page !== "automatizar" || !flujoAutomatizacion) return;
  const definicion = definicionesFlujos[flujoAutomatizacion.id];
  flujoAutomatizacion.ejecuciones[flujoAutomatizacion.indice] = {
    tipo: datos.tipo_movimiento,
    tarima: resultado.tarima,
    producto: datos.producto_clave,
  };
  flujoAutomatizacion.tarimaActual = resultado.tarima;
  flujoAutomatizacion.productoActual = datos.producto_clave;
  flujoAutomatizacion.indice += 1;
  flujoAutomatizacion.completado = flujoAutomatizacion.indice >= definicion.pasos.length;
}

function renderizarAutomatizar() {
  const contenedor = $("#automatizar-contenido");
  if (!flujoAutomatizacion) {
    contenedor.innerHTML = `
      <section class="workflow-intro">
        <p>Selecciona un proceso para registrar sus movimientos en orden.</p>
        <p class="muted">Cada paso se valida y guarda por separado. Los movimientos ya confirmados permanecen en el Kardex aunque decidas salir del flujo.</p>
      </section>
      <div class="workflow-options">
        ${Object.entries(definicionesFlujos).map(([id, flujo]) => `
          <article class="card workflow-card">
            <span class="workflow-mark" aria-hidden="true"><span class="material-symbols-outlined">north_east</span></span>
            <h2>${escaparHtml(flujo.titulo)}</h2>
            <p>${escaparHtml(flujo.descripcion)}</p>
            <div class="workflow-preview">${flujo.pasos.map((paso, indice) => `
              <span>${indice ? '<span aria-hidden="true">→</span>' : ""}${escaparHtml(etiquetasTipos[paso.tipo])}</span>`).join("")}</div>
            <button class="button primary" type="button" data-iniciar-flujo="${id}">Iniciar proceso</button>
          </article>`).join("")}
      </div>
      <div class="notice"><strong>¿Un movimiento aislado o un ajuste?</strong> Usa la pantalla Captura para registrar movimientos fuera de estos procesos guiados.</div>`;
  } else {
    const definicion = definicionesFlujos[flujoAutomatizacion.id];
    const porcentaje = Math.round((flujoAutomatizacion.indice / definicion.pasos.length) * 100);
    const pasos = definicion.pasos.map((paso, indice) => {
      const estado = indice < flujoAutomatizacion.indice
        ? "completed"
        : indice === flujoAutomatizacion.indice && !flujoAutomatizacion.completado
          ? "current"
          : "pending";
      const ejecucion = flujoAutomatizacion.ejecuciones[indice];
      return `<li class="workflow-step ${estado}">
        <span class="workflow-step-number">${estado === "completed" ? "✓" : indice + 1}</span>
        <div class="workflow-step-content">
          <strong>${escaparHtml(paso.titulo)}</strong>
          <p>${escaparHtml(paso.descripcion)}</p>
          ${ejecucion ? `<small>Guardado: ${escaparHtml(ejecucion.tarima)} · ${escaparHtml(ejecucion.producto)}</small>` : ""}
        </div>
        ${estado === "current" ? `<button class="button primary" type="button" data-abrir-paso="${indice}">Capturar paso</button>` : ""}
      </li>`;
    }).join("");
    contenedor.innerHTML = `
      <section class="card workflow-active">
        <div class="workflow-active-heading">
          <div><p class="eyebrow">PROCESO GUIADO</p><h2>${escaparHtml(definicion.titulo)}</h2>
            <p class="muted">${flujoAutomatizacion.completado
              ? "Todos los pasos del proceso fueron registrados."
              : `Paso ${flujoAutomatizacion.indice + 1} de ${definicion.pasos.length}. El siguiente se habilita al guardar este movimiento.`}</p></div>
          <button class="button secondary" type="button" data-elegir-flujo>Elegir otro proceso</button>
        </div>
        <div class="workflow-progress" role="progressbar" aria-label="Progreso del proceso" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${porcentaje}">
          <span style="width: ${porcentaje}%"></span>
        </div>
        <ol class="workflow-steps">${pasos}</ol>
        ${flujoAutomatizacion.completado ? '<p class="workflow-success" role="status">Proceso completado. Los movimientos quedaron registrados en el Kardex.</p>' : ""}
      </section>`;
  }

  enlazarModalMovimiento();
  contenedor.onclick = (evento) => {
    const iniciar = evento.target.closest("[data-iniciar-flujo]");
    if (iniciar) {
      iniciarFlujo(iniciar.dataset.iniciarFlujo);
      return;
    }
    if (evento.target.closest("[data-elegir-flujo]")) {
      const pasosGuardados = flujoAutomatizacion.ejecuciones.length > 0;
      if (pasosGuardados && !confirm("Los movimientos ya guardados no se borrarán. ¿Quieres salir de este proceso?")) return;
      flujoAutomatizacion = null;
      renderizarAutomatizar();
      return;
    }
    const botonPaso = evento.target.closest("[data-abrir-paso]");
    if (botonPaso && flujoAutomatizacion && !flujoAutomatizacion.completado) {
      const definicion = definicionesFlujos[flujoAutomatizacion.id];
      const paso = definicion.pasos[flujoAutomatizacion.indice];
      abrirModalMovimiento(paso.tipo, valoresInicialesPaso(paso), paso.descripcion);
    }
  };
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
    registrarPasoFlujo(datos, resultado);
    formulario.reset();
    delete formulario.dataset.claveIdempotencia;
    $("#modal-movimiento").close();
    if (document.body.dataset.page === "automatizar") renderizarAutomatizar();
    try {
      await actualizarEstado();
    } catch (error) {
      notificar(`El movimiento quedó guardado en ${resultado.tarima}, pero no se pudo actualizar la pantalla: ${error.message}`, "error");
      return;
    }
    notificar(resultado.duplicado
      ? `El movimiento de la tarima ${resultado.tarima} ya se había guardado.`
      : `Movimiento guardado en la tarima ${resultado.tarima}.`);
  } catch (error) {
    $("#error-movimiento").textContent = error.message;
    $("#error-movimiento").classList.remove("hidden");
    notificar(error.message, "error");
  } finally {
    boton.disabled = false;
    boton.textContent = etiquetaBotonGuardarMovimiento();
  }
}

function renderizarKardex() {
  $("#filter-producto").innerHTML = `<option value="">Todos los productos</option>${opcionesProductos()}`;
  $("#filter-tipo").innerHTML = `<option value="">Todos los movimientos</option>${Object.entries(etiquetasTipos)
    .map(([tipo, etiqueta]) => `<option value="${tipo}">${escaparHtml(etiqueta)}</option>`).join("")}`;
  $("#filter-almacen").innerHTML = `<option value="">Todos los almacenes</option>${opcionesAlmacenes("", false)}`;
  let pagina = 1;
  const actualizarTabla = () => {
    const tarima = $("#filter-tarima").value.trim().toLowerCase();
    const claveProducto = $("#filter-producto").value;
    const tipo = $("#filter-tipo").value;
    const almacen = $("#filter-almacen").value;
    const desde = $("#filter-desde").value;
    const hasta = $("#filter-hasta").value;
    const filas = estadoAplicacion.movimientos.filter((elemento) => {
      const fecha = String(elemento.fecha_movimiento).slice(0, 10);
      return String(elemento.tarima).toLowerCase().includes(tarima)
        && (!claveProducto || elemento.producto_clave === claveProducto)
        && (!tipo || elemento.tipo_movimiento === tipo)
        && (!almacen || elemento.almacen_origen === almacen || elemento.almacen_destino === almacen)
        && (!desde || fecha >= desde)
        && (!hasta || fecha <= hasta);
    });
    const totalPaginas = Math.max(1, Math.ceil(filas.length / REGISTROS_POR_PAGINA));
    pagina = Math.min(pagina, totalPaginas);
    $("#movimiento-rows").innerHTML = registrosDePagina(filas, pagina).map((elemento) => {
      let saldo;
      if (elemento.tipo_movimiento === "traspaso") {
        saldo = `<div>${escaparHtml(elemento.almacen_origen)}: ${formatearCantidad(elemento.saldo_origen_despues)}</div>
          <div>${escaparHtml(elemento.almacen_destino)}: ${formatearCantidad(elemento.saldo_destino_despues)}</div>`;
      } else if (elemento.saldo_origen_despues !== null) {
        saldo = `${formatearCantidad(elemento.saldo_origen_despues)} ${escaparHtml(elemento.unidad)}`;
      } else {
        saldo = `${formatearCantidad(elemento.saldo_destino_despues)} ${escaparHtml(elemento.unidad)}`;
      }
      return `<tr class="kardex-row">
        <td class="kardex-date">${formatearFecha(elemento.fecha_movimiento)}<small>Capturado ${formatearFecha(elemento.fecha_captura)}</small></td>
        <td><span class="tipo_movimiento-tag tipo-${escaparHtml(elemento.tipo_movimiento)}">${escaparHtml(etiquetasTipos[elemento.tipo_movimiento] || elemento.tipo_movimiento)}</span>
          ${elemento.referencia ? `<small>Ref. ${escaparHtml(elemento.referencia)}</small>` : ""}
          ${elemento.motivo ? `<small>${escaparHtml(elemento.motivo)}</small>` : ""}</td>
        <td><strong class="kardex-tarima">${escaparHtml(elemento.tarima)}</strong><small>${escaparHtml(elemento.producto_clave)} · ${escaparHtml(elemento.producto)}</small></td>
        <td>${escaparHtml(elemento.almacen_origen || "—")} <span class="arrow">→</span> ${escaparHtml(elemento.almacen_destino || "—")}</td>
        <td class="kardex-quantity">${formatearCantidad(elemento.cantidad)} ${escaparHtml(elemento.unidad)}${elemento.tipo_movimiento === "detector_metales" ? "<small>Sin descuento</small>" : ""}</td>
        <td class="kardex-balance">${saldo}</td><td>${escaparHtml(elemento.usuario_nombre)}</td></tr>`;
    }).join("");
    $("#kardex-empty").classList.toggle("hidden", filas.length > 0);
    renderizarPaginacion("#kardex-pagination", filas.length, pagina, (nuevaPagina) => {
      pagina = nuevaPagina;
      actualizarTabla();
    });
  };
  const cambiarFiltro = () => {
    pagina = 1;
    actualizarTabla();
  };
  $("#filter-tarima").oninput = cambiarFiltro;
  ["#filter-producto", "#filter-tipo", "#filter-almacen", "#filter-desde", "#filter-hasta"]
    .forEach((selector) => { $(selector).onchange = cambiarFiltro; });
  $("#clear-filters").onclick = () => {
    $("#filter-tarima").value = "";
    $("#filter-producto").value = "";
    $("#filter-tipo").value = "";
    $("#filter-almacen").value = "";
    $("#filter-desde").value = "";
    $("#filter-hasta").value = "";
    cambiarFiltro();
  };
  actualizarTabla();
}

function renderizarExistencias() {
  $("#existencias-almacen").innerHTML = `<option value="">Todos los almacenes</option>${opcionesAlmacenes("", false)}`;
  $("#existencias-producto").innerHTML = `<option value="">Todos los productos</option>${opcionesProductos()}`;
  const resumen = [
    ["Tarimas con existencia", new Set(estadoAplicacion.existencias.map((fila) => fila.tarima)).size, "pallet"],
    ["Productos en inventario", new Set(estadoAplicacion.existencias.map((fila) => fila.producto_clave)).size, "inventory_2"],
    ["Almacenes ocupados", new Set(estadoAplicacion.existencias.map((fila) => fila.almacen)).size, "warehouse"],
  ];
  $("#existencias-summary").innerHTML = resumen.map(([etiqueta, cantidad, icono], indice) => `
    <div class="card stat-card animate-fade-up animate-delay-${indice + 1}">
      <div class="stat-card-heading"><span>${etiqueta}</span>
        <span class="material-symbols-outlined stat-icon" aria-hidden="true">${icono}</span></div>
      <strong>${cantidad}</strong>
    </div>`).join("");
  let pagina = 1;
  const actualizarTabla = () => {
    const busqueda = $("#existencias-busqueda").value.trim().toLowerCase();
    const almacen = $("#existencias-almacen").value;
    const producto = $("#existencias-producto").value;
    const filas = estadoAplicacion.existencias.filter((elemento) => {
      const texto = [elemento.tarima, elemento.producto_clave, elemento.producto]
        .map((valor) => String(valor || "").toLowerCase()).join(" ");
      return texto.includes(busqueda)
        && (!almacen || elemento.almacen === almacen)
        && (!producto || elemento.producto_clave === producto);
    });
    const totalPaginas = Math.max(1, Math.ceil(filas.length / REGISTROS_POR_PAGINA));
    pagina = Math.min(pagina, totalPaginas);
    const paginaActual = registrosDePagina(filas, pagina);
    $("#existencias-rows").innerHTML = paginaActual.length ? paginaActual.map((elemento) => `<tr>
      <td><span class="almacen-tag">${escaparHtml(elemento.almacen)}</span></td>
      <td><strong>${escaparHtml(elemento.tarima)}</strong></td><td>${escaparHtml(elemento.producto_clave)}</td>
      <td>${escaparHtml(elemento.producto)}</td><td class="text-right"><strong>${formatearCantidad(elemento.cantidad)} ${escaparHtml(elemento.unidad)}</strong></td></tr>`).join("")
      : filaVacia(5, filas.length ? "No se encontraron existencias en esta página." : "No se encontraron existencias con los filtros seleccionados.");
    renderizarPaginacion("#existencias-pagination", filas.length, pagina, (nuevaPagina) => {
      pagina = nuevaPagina;
      actualizarTabla();
    });
  };
  const cambiarFiltro = () => {
    pagina = 1;
    actualizarTabla();
  };
  $("#existencias-busqueda").oninput = cambiarFiltro;
  ["#existencias-almacen", "#existencias-producto"].forEach((selector) => {
    $(selector).onchange = cambiarFiltro;
  });
  $("#existencias-limpiar").onclick = () => {
    $("#existencias-busqueda").value = "";
    $("#existencias-almacen").value = "";
    $("#existencias-producto").value = "";
    cambiarFiltro();
  };
  actualizarTabla();
}

function claseEstadoOrden(estado) {
  return { Abierta: "open", Surtida: "complete", Cancelada: "cancelled" }[estado] || "";
}

function renderizarOrdenes() {
  const esSupervisor = estadoAplicacion.usuario.rol === "supervisor";
  $("#orden-producto").innerHTML = `<option value="">Todos los productos</option>${opcionesProductos()}`;
  $("#order-actions-heading").textContent = esSupervisor ? "Acciones" : "";
  $("#order-crear").innerHTML = esSupervisor ? `
    <section class="card order-create">
      <div class="order-create-heading"><div><h2>Nueva PO</h2>
        <p><span class="material-symbols-outlined" aria-hidden="true">info</span>El folio PO se asignará automáticamente al guardar.</p>
      </div></div>
      <form id="orden-formulario" class="order-form">
        <label class="order-field order-field-client">Cliente<input name="cliente" placeholder="Nombre del cliente" required></label>
        <label class="order-field order-field-product">Producto<select name="producto_clave" required>
          <option value="">Selecciona producto</option>${opcionesProductos()}</select></label>
        <label class="order-field order-field-quantity">Cantidad<input name="cantidad" type="number" min="0.001" step="any" placeholder="0" required></label>
        <button class="button primary order-submit" type="submit">Crear PO</button>
      </form>
    </section>` : "";
  let pagina = 1;
  const actualizarTabla = () => {
    const busqueda = $("#orden-busqueda").value.trim().toLowerCase();
    const producto = $("#orden-producto").value;
    const estado = $("#orden-estado").value;
    const filas = estadoAplicacion.ordenes.filter((orden) =>
      `${orden.clave} ${orden.cliente}`.toLowerCase().includes(busqueda)
      && (!producto || orden.producto_clave === producto)
      && (!estado || orden.estado === estado));
    const totalPaginas = Math.max(1, Math.ceil(filas.length / REGISTROS_POR_PAGINA));
    pagina = Math.min(pagina, totalPaginas);
    const paginaActual = registrosDePagina(filas, pagina);
    $("#order-rows").innerHTML = paginaActual.length ? paginaActual.map((orden) => `<tr class="order-row">
      <td><strong>${escaparHtml(orden.clave)}</strong></td><td>${escaparHtml(orden.cliente)}</td>
      <td>${escaparHtml(orden.producto_clave)} · ${escaparHtml(orden.producto)}</td>
      <td>${formatearCantidad(orden.cantidad)} ${escaparHtml(orden.unidad)}</td>
      <td>${formatearCantidad(orden.surtido)} ${escaparHtml(orden.unidad)}</td>
      <td><span class="estado ${claseEstadoOrden(orden.estado)}">${escaparHtml(orden.estado)}</span></td>
      <td class="text-right">${esSupervisor && orden.estado === "Abierta" ? `<button class="button small danger" data-po-accion="cancel" data-po="${escaparHtml(orden.clave)}">Cancelar</button>` : "—"}</td></tr>`).join("")
      : filaVacia(7, "No se encontraron órdenes con los filtros seleccionados.");
    renderizarPaginacion("#order-pagination", filas.length, pagina, (nuevaPagina) => {
      pagina = nuevaPagina;
      actualizarTabla();
    });
  };
  const cambiarFiltro = () => {
    pagina = 1;
    actualizarTabla();
  };
  $("#orden-busqueda").oninput = cambiarFiltro;
  ["#orden-producto", "#orden-estado"].forEach((selector) => {
    $(selector).onchange = cambiarFiltro;
  });
  $("#orden-limpiar").onclick = () => {
    $("#orden-busqueda").value = "";
    $("#orden-producto").value = "";
    $("#orden-estado").value = "";
    cambiarFiltro();
  };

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
  actualizarTabla();
}

function renderizarCatalogos() {
  const esSupervisor = estadoAplicacion.usuario.rol === "supervisor";
  $("#catalogo-forms").innerHTML = esSupervisor ? `
    <form id="producto-formulario" class="card catalog-form product-form">
      <h2>Agregar producto</h2>
      <label>Clave<input name="clave" placeholder="FC12N" required></label>
      <label>Descripción<input name="descripcion" placeholder="Ej. Fresa cubo 1/2 natural" required></label>
      <div class="catalog-product-details">
        <label>Corte<input name="corte" placeholder="Cubo 1/2"></label>
        <label>Medida<input name="medida" placeholder="30 lbs"></label>
        <label>Azúcar<input name="azucar" placeholder="Sin azúcar"></label>
        <label>Presentación<input name="presentacion" placeholder="Cubeta" required></label>
        <label>Unidad<input name="unidad" placeholder="cubetas" required></label>
      </div>
      <button class="button primary" type="submit">Guardar producto</button>
    </form>
    <form id="almacen-formulario" class="card catalog-form">
      <h2>Agregar almacén</h2>
      <label>Nombre<input name="nombre" placeholder="Ej. Congelado externo" required></label>
      <label>Descripción<input name="descripcion" placeholder="Describe el uso del almacén"></label>
      <button class="button primary" type="submit">Guardar almacén</button>
    </form>
    <form id="usuario-formulario" class="card catalog-form">
      <h2>Agregar usuario</h2>
      <label>Nombre visible<input name="nombre_visible" placeholder="Ej. Operador de planta" required></label>
      <label>Usuario<input name="nombre_usuario" placeholder="Ej. operador" required></label>
      <label>Contraseña (mín. 8 caracteres)<input name="contrasena" type="password" minlength="8" placeholder="••••••••" required></label>
      <label>Rol<select name="rol"><option value="operador">Operador</option><option value="supervisor">Supervisor</option><option value="gerencia">Gerencia</option></select></label>
      <button class="button primary" type="submit">Crear usuario</button>
    </form>` : "";
  const tarjeta = (titulo, elementos, renderizarFila, vacio) => `
    <section class="card catalogo-card">
      <header class="catalogo-card-heading"><h2>${titulo}</h2><span>${elementos.length}</span></header>
      <ul class="catalogo-list">${elementos.length ? elementos.map(renderizarFila).join("") : `<li class="catalogo-empty">${vacio}</li>`}</ul>
    </section>`;
  const tarjetaProducto = tarjeta("Productos", estadoAplicacion.catalogos.productos, (elemento) => `
    <li class="catalogo-row"><strong>${escaparHtml(elemento.clave)}</strong>
      <span>${escaparHtml(elemento.descripcion)}<small>${escaparHtml(elemento.corte)} · ${escaparHtml(elemento.azucar)} · ${escaparHtml(elemento.presentacion)}</small></span></li>`, "No hay productos registrados.");
  const tarjetaAlmacen = tarjeta("Almacenes", estadoAplicacion.catalogos.almacenes, (elemento) => `
    <li class="catalogo-row catalogo-row-warehouse"><strong>${escaparHtml(elemento.nombre)}</strong>
      <span>${escaparHtml(elemento.descripcion)}</span></li>`, "No hay almacenes registrados.");
  const tarjetaUsuario = esSupervisor ? tarjeta("Usuarios", estadoAplicacion.catalogos.usuarios, (elemento) => `
    <li class="catalogo-row catalogo-row-user"><strong>${escaparHtml(elemento.nombre_visible)}</strong>
      <span>${escaparHtml(elemento.nombre_usuario)}<small>${nombreRol(elemento.rol)}</small></span></li>`, "No hay usuarios registrados.") : "";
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

function renderizarCargaDatos() {
  const formulario = $("#importacion-formulario");
  const vistaPrevia = $("#importacion-vista-previa");
  const selectorTipo = $("#importacion-tipo");
  const radioArchivo = $("#fuente-archivo");
  const campoArchivo = $("#importacion-archivo");
  const campoUrl = $("#importacion-url");
  const botonPrevisualizar = $("#importacion-previsualizar");
  const botonImportar = $("#importacion-confirmar");
  const botonDescartar = $("#importacion-descartar");
  const areaResultado = $("#importacion-resultado");

  const limpiarVistaPrevia = () => {
    delete formulario.dataset.loteId;
    vistaPrevia.classList.add("hidden");
    areaResultado.classList.add("hidden");
    areaResultado.classList.remove("error");
  };
  const actualizarFuente = () => {
    const usaArchivo = radioArchivo.checked;
    $("#archivo-campo").classList.toggle("hidden", !usaArchivo);
    $("#google-campo").classList.toggle("hidden", usaArchivo);
    campoArchivo.disabled = !usaArchivo;
    campoArchivo.required = usaArchivo;
    campoUrl.disabled = usaArchivo;
    campoUrl.required = !usaArchivo;
  };
  const actualizarColumnas = () => {
    const columnas = COLUMNAS_IMPORTACION[selectorTipo.value];
    $("#importacion-columnas").innerHTML = `<span>Encabezados de la fila 1: <code>${escaparHtml(columnas.encabezados)}</code></span><span>Obligatorias: <code>${escaparHtml(columnas.obligatorias)}</code></span>`;
  };
  const renderizarMuestra = (datos) => {
    const filas = datos.muestra || [];
    const columnas = filas.length ? Object.keys(filas[0]).filter((columna) => columna !== "_fila") : [];
    $("#importacion-cabeceras").innerHTML = `<tr><th>Fila</th>${columnas.map((columna) => `<th>${escaparHtml(columna)}</th>`).join("")}</tr>`;
    $("#importacion-filas").innerHTML = filas.map((fila) => `<tr>
      <td>${escaparHtml(fila._fila)}</td>${columnas.map((columna) => `<td>${escaparHtml(fila[columna] ?? "")}</td>`).join("")}
    </tr>`).join("");
  };

  actualizarFuente();
  actualizarColumnas();
  radioArchivo.addEventListener("change", () => {
    actualizarFuente();
    limpiarVistaPrevia();
  });
  $("#fuente-google").addEventListener("change", () => {
    actualizarFuente();
    limpiarVistaPrevia();
  });
  selectorTipo.addEventListener("change", () => {
    actualizarColumnas();
    limpiarVistaPrevia();
  });
  campoArchivo.addEventListener("change", limpiarVistaPrevia);
  campoUrl.addEventListener("input", limpiarVistaPrevia);

  botonDescartar.addEventListener("click", async () => {
    const loteId = formulario.dataset.loteId;
    if (!loteId) {
      limpiarVistaPrevia();
      return;
    }
    botonDescartar.disabled = true;
    try {
      await solicitudApi("/api/importar.php", {
        method: "POST",
        body: JSON.stringify({ accion: "descartar", lote_id: loteId }),
      });
      limpiarVistaPrevia();
      notificar("Vista previa descartada.");
    } catch (error) {
      areaResultado.textContent = error.message;
      areaResultado.classList.add("error");
      areaResultado.classList.remove("hidden");
      notificar(error.message, "error");
    } finally {
      botonDescartar.disabled = false;
    }
  });

  formulario.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    $("#importacion-error").classList.add("hidden");
    botonPrevisualizar.disabled = true;
    botonPrevisualizar.textContent = "Validando archivo…";
    limpiarVistaPrevia();
    try {
      const datosFormulario = new FormData(formulario);
      datosFormulario.set("accion", "previsualizar");
      const datos = await solicitudApi("/api/importar.php", { method: "POST", body: datosFormulario });
      formulario.dataset.loteId = datos.lote_id;
      const errores = datos.errores || [];
      $("#importacion-resumen").textContent = `${datos.nombre_archivo}: ${datos.total_filas} filas; ${datos.filas_validas} válidas.`;
      if (errores.length) {
        const listaErrores = errores.slice(0, 10).map((error) =>
          `<li>Fila ${escaparHtml(error.fila)}: ${escaparHtml(String(error.mensaje).replace(/^Fila \d+:\s*/, ""))}</li>`,
        ).join("");
        const restantes = errores.length > 10 ? `<li>Y ${errores.length - 10} errores más.</li>` : "";
        $("#importacion-errores").innerHTML = `<strong>Corrige los errores antes de importar:</strong><ul>${listaErrores}${restantes}</ul>`;
        $("#importacion-errores").classList.remove("hidden");
      } else {
        $("#importacion-errores").classList.add("hidden");
      }
      renderizarMuestra(datos);
      botonImportar.disabled = errores.length > 0;
      vistaPrevia.classList.remove("hidden");
    } catch (error) {
      $("#importacion-error").textContent = error.message;
      $("#importacion-error").classList.remove("hidden");
    } finally {
      botonPrevisualizar.disabled = false;
      botonPrevisualizar.textContent = "Validar y previsualizar";
    }
  });

  botonImportar.addEventListener("click", async () => {
    const loteId = formulario.dataset.loteId;
    if (!loteId) return;
    botonImportar.disabled = true;
    botonImportar.textContent = "Importando…";
    areaResultado.classList.add("hidden");
    try {
      const resultado = await solicitudApi("/api/importar.php", {
        method: "POST",
        body: JSON.stringify({ accion: "importar", lote_id: loteId }),
      });
      const detalle = `Registros nuevos: ${resultado.importados}; duplicados omitidos: ${resultado.duplicados}.`;
      if (resultado.completado) {
        areaResultado.textContent = `Importación completada. ${detalle}`;
        delete formulario.dataset.loteId;
        notificar("La carga de datos terminó correctamente.");
      } else {
        areaResultado.textContent = `Importación parcial. ${detalle} Se detuvo en la fila ${resultado.fila_error}: ${resultado.error}. Corrige esa fila y vuelve a cargar el archivo; las filas ya procesadas no se duplicarán.`;
        areaResultado.classList.add("error");
        notificar(`Importación detenida en la fila ${resultado.fila_error}.`, "error");
      }
      areaResultado.classList.remove("hidden");
    } catch (error) {
      areaResultado.textContent = error.message;
      areaResultado.classList.add("error");
      areaResultado.classList.remove("hidden");
      notificar(error.message, "error");
    } finally {
      botonImportar.textContent = "Importar registros";
      botonImportar.disabled = !formulario.dataset.loteId;
    }
  });
}

function renderizarPagina() {
  renderizarEncabezado();
  const pagina = document.body.dataset.page;
  if (pagina === "movimiento") renderizarMovimiento();
  if (pagina === "automatizar") renderizarAutomatizar();
  if (pagina === "kardex") renderizarKardex();
  if (pagina === "existencias") renderizarExistencias();
  if (pagina === "ordenes") renderizarOrdenes();
  if (pagina === "catalogos") renderizarCatalogos();
  if (pagina === "carga") renderizarCargaDatos();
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
