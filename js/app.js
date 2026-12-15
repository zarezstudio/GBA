const estadoAplicacion = {
  usuario: null,
  rutas: {},
  catalogos: { productos: [], almacenes: [], ordenes: [], usuarios: [] },
  existencias: [],
  movimientos: [],
  ordenes: [],
};

let flujoAutomatizacion = null;
let lineasAutomatizacion = [];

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

function etapaProducto(clave) {
  if (clave === "FRESCA") return "materia_prima";
  if (clave === "FDES") return "semi_pt";
  return "terminado";
}

function unidadRequierePeso(unidad) {
  return ["cubetas", "barriles"].includes(String(unidad || "").toLowerCase());
}

function etapasPermitidasMovimiento(tipo, almacen) {
  if (tipo === "recepcion") return ["materia_prima"];
  if (["maquila_iqf", "detector_metales", "embarque"].includes(tipo)) return ["terminado"];
  if (tipo === "entrada_produccion") {
    if (almacen === "Semi PT") return ["semi_pt"];
    if (almacen === "Congelado interno") return ["terminado"];
    return [];
  }
  if (["salida_produccion", "traspaso"].includes(tipo)) {
    if (almacen === "Fresa fresca") return ["materia_prima"];
    if (almacen === "Semi PT") return ["semi_pt"];
    if (["Congelado interno", "Congelado externo"].includes(almacen)) return ["terminado"];
    return [];
  }
  return null;
}

const REGISTROS_POR_PAGINA = 5;
const CLAVE_PREFERENCIA_AYUDA = "gba-ocultar-textos-ayuda";
const COLUMNAS_IMPORTACION = {
  productos: {
    encabezados: "clave, descripcion, corte, medida, azucar, presentacion, unidad",
    obligatorias: "clave, descripcion, presentacion, unidad",
  },
  almacenes: { encabezados: "nombre, descripcion", obligatorias: "nombre" },
  ordenes_compra: { encabezados: "cliente, producto_clave, cantidad", obligatorias: "cliente, producto_clave, cantidad" },
  movimientos: {
    encabezados: "tipo_movimiento, tarima, producto_clave, cantidad, unidad, almacen_origen, almacen_destino, referencia, po_folio, motivo, proceso_produccion_id, produccion_con_diferencia",
    obligatorias: "tipo_movimiento, producto_clave, cantidad",
  },
};

const definicionesMovimientos = {
  recepcion: {
    descripcion: "Solo materia prima FRESCA entra aquí y se guarda en Fresa fresca. El producto congelado de maquila usa Entrada maquila IQF.",
    destino: "Fresa fresca",
    folioTarimaAutomatico: true,
    referencia: "Nota de recepción",
  },
  maquila_iqf: {
    descripcion: "Recibir producto terminado ya congelado de maquila en Congelado interno; no registra fin de producción.",
    destino: "Congelado interno",
    folioTarimaAutomatico: true,
    referencia: "Referencia de maquila",
  },
  salida_produccion: {
    descripcion: "Envía a producción todo el saldo disponible de la tarima; no puede quedar producto pendiente en el almacén.",
    origen: true,
  },
  entrada_produccion: {
    descripcion: "Al terminar, agrega uno o varios productos resultantes y sus cantidades. FDES va a Semi PT; los productos terminados van a Congelado interno.",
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

const pasoResultadoProduccion = {
  titulo: "Paso 3 · Elegir el resultado de producción",
  descripcion: "Elige según cómo quedó el lote: Camino A si todavía requiere otro proceso; Camino B si ya es un producto terminado. FRESCA no se registra como resultado.",
  opciones: [
    {
      id: "A",
      titulo: "Camino A · Semi PT (continuar después)",
      descripcion: "Guarda FDES en Semi PT. No está terminado ni disponible para venta; cuando continúe el proceso, inicia «Camino A · Terminar Semi PT».",
      tipo: "entrada_produccion",
      valoresIniciales: { producto_clave: "FDES", almacen_destino: "Semi PT" },
    },
    {
      id: "B",
      titulo: "Camino B · Producto terminado",
      descripcion: "Registra uno o varios productos terminados en Congelado interno. Después, cada tarima debe pasar detector y traspaso antes del embarque.",
      tipo: "entrada_produccion",
      valoresIniciales: { almacen_destino: "Congelado interno" },
    },
  ],
};

const definicionesFlujos = {
  recepcion_produccion: {
    titulo: "Fresa fresca a producción",
    descripcion: "Para fruta recién recibida del campo: recibe FRESCA, inicia producción y al terminar elige el resultado A o B.",
    pasos: [
      {
        tipo: "recepcion",
        titulo: "Recibir materia prima fresca",
        descripcion: "Registra FRESCA en Fresa fresca con nota de recepción; la tarima se asigna automáticamente.",
        valoresIniciales: { almacen_destino: "Fresa fresca" },
      },
      {
        tipo: "salida_produccion",
        titulo: "Enviar a producción",
        descripcion: "Envía a producción todo el saldo recibido de la misma tarima FRESCA. La hora guardada marca el inicio.",
        usarTarimaAnterior: true,
        usarProductoAnterior: true,
        valoresIniciales: { almacen_origen: "Fresa fresca" },
      },
      pasoResultadoProduccion,
    ],
  },
  maquila_produccion: {
    titulo: "Maquila IQF a producción",
    descripcion: "Para producto congelado recibido de maquila: registra Maquila IQF en Congelado interno, inicia producción y elige A o B al terminar.",
    pasos: [
      {
        tipo: "maquila_iqf",
        titulo: "Recibir producto de maquila IQF",
        descripcion: "Recibe un producto terminado en Congelado interno. Esta entrada no establece hora de proceso.",
        valoresIniciales: { almacen_destino: "Congelado interno" },
      },
      {
        tipo: "salida_produccion",
        titulo: "Enviar maquila a producción",
        descripcion: "Envía a producción todo el saldo de la misma tarima y producto. La hora guardada marca el inicio.",
        usarTarimaAnterior: true,
        usarProductoAnterior: true,
        valoresIniciales: { almacen_origen: "Congelado interno" },
      },
      pasoResultadoProduccion,
    ],
  },
  semi_pt_producto: {
    titulo: "Camino A · Terminar Semi PT",
    descripcion: "Continúa un lote que quedó en Semi PT por el Camino A y registra el producto terminado.",
    pasos: [
      {
        tipo: "salida_produccion",
        titulo: "Enviar Semi PT a producción",
        descripcion: "Envía a producción todo el saldo disponible de la tarima FDES. La hora guardada marca el inicio del nuevo proceso.",
        valoresIniciales: { almacen_origen: "Semi PT" },
      },
      {
        tipo: "entrada_produccion",
        titulo: "Registrar producto resultante",
        descripcion: "Agrega uno o varios productos terminados para Congelado interno; al guardar se registran sus cantidades y finaliza el proceso.",
        valoresIniciales: { almacen_destino: "Congelado interno" },
      },
    ],
  },
  calidad_almacen_externo: {
    titulo: "Calidad y almacén externo",
    descripcion: "Revisa producto terminado en Congelado interno y traspasa solo la cantidad que pasó el detector.",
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
  return Object.keys(nombresPaginas);
}

function paginaInicial() {
  if (estadoAplicacion.usuario.rol === "gerencia") return "existencias";
  return "movimiento";
}

function renderizarEncabezado() {
  const paginaActiva = document.body.dataset.page;
  const ocultarAyudas = document.body.classList.contains("ocultar-ayudas");
  const enlaces = paginasPermitidas().map((pagina) =>
    `<a class="menu-link ${pagina === paginaActiva ? "activo" : ""}" href="${estadoAplicacion.rutas[pagina]}"
      ${pagina === paginaActiva ? 'aria-current="page"' : ""}>${nombresPaginas[pagina]}</a>`,
  ).join("");
  $("#app-header").innerHTML = `
    <a class="brand" href="${estadoAplicacion.rutas[paginaInicial()]}" aria-label="GBA Alimentos, ir al inicio">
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
      <button id="toggle-textos-ayuda" class="menu-preference" type="button" aria-pressed="${ocultarAyudas}">
        <span class="material-symbols-outlined" aria-hidden="true">${ocultarAyudas ? "visibility" : "visibility_off"}</span>
        <span>${ocultarAyudas ? "Mostrar textos de ayuda" : "Ocultar textos de ayuda"}</span>
      </button>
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
  $("#toggle-textos-ayuda").addEventListener("click", () => {
    const ocultar = !document.body.classList.contains("ocultar-ayudas");
    document.body.classList.toggle("ocultar-ayudas", ocultar);
    localStorage.setItem(CLAVE_PREFERENCIA_AYUDA, String(ocultar));
    const boton = $("#toggle-textos-ayuda");
    boton.setAttribute("aria-pressed", String(ocultar));
    boton.querySelector(".material-symbols-outlined").textContent = ocultar ? "visibility" : "visibility_off";
    boton.lastElementChild.textContent = ocultar ? "Mostrar textos de ayuda" : "Ocultar textos de ayuda";
  });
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

function opcionesProductos(claveSeleccionada = "", etapasPermitidas = null) {
  const productos = etapasPermitidas === null
    ? estadoAplicacion.catalogos.productos
    : estadoAplicacion.catalogos.productos.filter((elemento) =>
      etapasPermitidas.includes(etapaProducto(elemento.clave)),
    );
  return productos.map((elemento) =>
    `<option value="${escaparHtml(elemento.clave)}" ${elemento.clave === claveSeleccionada ? "selected" : ""}>${escaparHtml(elemento.clave)} · ${escaparHtml(elemento.descripcion)} (${escaparHtml(elemento.unidad)})</option>`,
  ).join("");
}

function almacenesPermitidosMovimiento(tipo, campo) {
  const origenes = {
    salida_produccion: ["Fresa fresca", "Semi PT", "Congelado interno"],
    detector_metales: ["Congelado interno"],
    embarque: ["Congelado externo"],
  };
  const destinos = {
    recepcion: ["Fresa fresca"],
    maquila_iqf: ["Congelado interno"],
    entrada_produccion: ["Semi PT", "Congelado interno"],
  };
  if (campo === "almacen_origen") return origenes[tipo] || null;
  return destinos[tipo] || null;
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
      <span class="texto-ayuda">${definicionesMovimientos[tipo].descripcion}</span>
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

function campoTarimaDisponible(valorInicial = "") {
  return `<label>Tarima en almacén<select name="tarima" required data-tarima-inicial="${escaparHtml(valorInicial)}">
      <option value="">Selecciona almacén para cargar tarimas</option>
    </select></label>
    <p id="tarima-existencia" class="movement-stock-hint texto-ayuda span-2" role="status">El producto y la existencia se cargarán desde el inventario.</p>`;
}

function campoProcesoProduccion() {
  return `<label class="span-2">Salida a producción que origina este resultado
      <select name="proceso_produccion_id" required>
        <option value="">Cargando salidas pendientes…</option>
      </select>
    </label>
    <p id="produccion-cantidad-ayuda" class="movement-stock-hint texto-ayuda span-2" role="status">El resultado debe corresponder a una salida a producción pendiente.</p>`;
}

function campoResultadosProduccion() {
  return `<section class="span-2 production-results">
      <div class="production-results-heading">
        <h3>Productos obtenidos</h3>
        <button class="button secondary small" id="agregar-resultado-produccion" type="button">Agregar producto</button>
      </div>
      <div id="produccion-resultados" class="production-result-list"></div>
    </section>`;
}

function filaResultadoProduccion(destino) {
  const etapas = etapasPermitidasMovimiento("entrada_produccion", destino);
  return `<div class="production-result-row">
      <label>Producto resultante<select class="resultado-producto" required>
        <option value="">Selecciona producto</option>${opcionesProductos("", etapas)}</select></label>
      <label>Cantidad obtenida<input class="resultado-cantidad" type="number" min="0.001" step="any" inputmode="decimal" required></label>
      <label class="resultado-kilos-wrap hidden">Kilos totales ocupados<input class="resultado-kilos" type="number" min="0.001" step="any" inputmode="decimal"></label>
      <p class="resultado-unidad texto-ayuda" aria-live="polite">Selecciona un producto para ver su unidad.</p>
      <button class="button text-button quitar-resultado-produccion" type="button">Quitar</button>
    </div>`;
}

function actualizarCampoKilosResultado(fila, producto) {
  const campo = fila.querySelector(".resultado-kilos");
  const requierePeso = unidadRequierePeso(producto?.unidad);
  fila.querySelector(".resultado-kilos-wrap").classList.toggle("hidden", !requierePeso);
  campo.required = requierePeso;
  if (!requierePeso) campo.value = "";
}

function agregarResultadoProduccion(formulario) {
  const lista = $("#produccion-resultados");
  if (lista.children.length >= 50) return;
  const destino = formulario.elements.almacen_destino.value;
  lista.insertAdjacentHTML("beforeend", filaResultadoProduccion(destino));
  [...lista.querySelectorAll(".quitar-resultado-produccion")].forEach((boton) => {
    boton.disabled = lista.children.length === 1;
  });
  $("#agregar-resultado-produccion").disabled = lista.children.length >= 50;
  actualizarValidacionProduccion(formulario);
}

function actualizarFilasResultadoProduccion(formulario) {
  const destino = formulario.elements.almacen_destino.value;
  $("#produccion-resultados").querySelectorAll(".production-result-row").forEach((fila) => {
    const selector = fila.querySelector(".resultado-producto");
    const claveActual = selector.value;
    selector.innerHTML = `<option value="">Selecciona producto</option>${opcionesProductos("", etapasPermitidasMovimiento("entrada_produccion", destino))}`;
    if ([...selector.options].some((opcion) => opcion.value === claveActual)) selector.value = claveActual;
    const producto = estadoAplicacion.catalogos.productos.find((elemento) => elemento.clave === selector.value);
    actualizarCampoKilosResultado(fila, producto);
    fila.querySelector(".resultado-unidad").textContent = producto
      ? `Unidad: ${producto.unidad}`
      : "Selecciona un producto para ver su unidad.";
  });
  actualizarValidacionProduccion(formulario);
}

function camposDiferenciaProduccion() {
  return `<div class="span-2 production-variance">
      <input type="hidden" name="produccion_con_diferencia" value="0">
      <button class="button secondary" id="produccion-diferencia-toggle" type="button" disabled>Registrar merma o equivalencia</button>
      <label class="span-2 hidden" id="produccion-motivo-wrap">Explicación requerida<textarea name="motivo" rows="2" maxlength="500" placeholder="Indica la merma o la conversión aplicada"></textarea></label>
    </div>`;
}

function camposDelMovimiento(tipo, valoresIniciales = {}) {
  const definicion = definicionesMovimientos[tipo];
  const esEmbarque = tipo === "embarque";
  const usaTarimaExistente = Boolean(definicion.origen);
  const destinoInicial = valoresIniciales.almacen_destino || definicion.destino || "";
  const origenInicial = valoresIniciales.almacen_origen
    || (tipo === "detector_metales" ? "Congelado interno" : "");
  const almacenParaProducto = tipo === "entrada_produccion"
    ? destinoInicial
    : ["salida_produccion", "traspaso", "detector_metales"].includes(tipo)
      ? origenInicial
      : destinoInicial || origenInicial;
  const etapasProducto = etapasPermitidasMovimiento(tipo, almacenParaProducto);
  const permitidosOrigen = document.body.dataset.page === "automatizar" && valoresIniciales.almacen_origen
    ? [valoresIniciales.almacen_origen]
    : almacenesPermitidosMovimiento(tipo, "almacen_origen");
  const permitidosDestino = document.body.dataset.page === "automatizar" && valoresIniciales.almacen_destino
    ? [valoresIniciales.almacen_destino]
    : almacenesPermitidosMovimiento(tipo, "almacen_destino");
  const folioTarima = definicion.folioTarimaAutomatico
    ? '<input type="hidden" name="tarima" value="">'
    : usaTarimaExistente
      ? ""
      : '<label>Tarima<input name="tarima" placeholder="Ej. T-001" autocomplete="off" maxlength="40" required></label>';
  const producto = usaTarimaExistente
    ? `<input type="hidden" name="producto_clave"><label>Producto en tarima<input id="movimiento-producto-resumen" type="text" readonly></label>`
    : `<label>Producto<select name="producto_clave" required>
        <option value="">Selecciona producto</option>${opcionesProductos(valoresIniciales.producto_clave || "", etapasProducto)}</select></label>`;
  const cantidad = esEmbarque || tipo === "salida_produccion"
    ? `<label>${tipo === "salida_produccion" ? "Cantidad total a producción" : "Cantidad pendiente"}<input name="cantidad" type="number" min="0.001" step="0.001" readonly required></label>`
    : '<label>Cantidad<input name="cantidad" type="number" min="0.001" step="any" inputmode="decimal" required></label>';
  const unidad = '<label>Unidad<input name="unidad" readonly aria-label="Unidad del producto"></label>';
  const origen = definicion.origen
    ? campoAlmacen(
      "almacen_origen",
      esEmbarque ? "Almacén origen · Congelado externo" : tipo === "detector_metales" ? "Almacén · Congelado interno" : "Almacén origen",
      esEmbarque ? "Congelado externo" : origenInicial,
      permitidosOrigen,
    )
    : "";
  const destino = definicion.destino !== undefined
    ? campoAlmacen(
      "almacen_destino",
      "Almacén destino",
      destinoInicial,
      permitidosDestino,
    )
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
  const procesoProduccion = tipo === "entrada_produccion" ? campoProcesoProduccion() : "";
  const resultadosProduccion = tipo === "entrada_produccion" ? campoResultadosProduccion() : "";
  const diferenciaProduccion = tipo === "entrada_produccion" ? camposDiferenciaProduccion() : "";
  const camposUbicacionProducto = usaTarimaExistente
    ? `${origen}${campoTarimaDisponible(valoresIniciales.tarima || "")}${producto}${cantidad}${unidad}${destino}`
    : tipo === "entrada_produccion"
    ? `${destino}${procesoProduccion}${resultadosProduccion}${diferenciaProduccion}`
      : `${producto}${cantidad}${unidad}${origen}${destino}`;
  return `${folioTarima}${po}${clienteEmbarque}${camposUbicacionProducto}${detectorDestino}${referencia}${motivo}`;
}

async function cargarTarimasDisponibles(formulario, tipo, tarimaDeseada = "") {
  const selector = formulario.elements.tarima;
  const almacen = formulario.elements.almacen_origen?.value;
  const resumen = $("#tarima-existencia");
  if (!selector || !almacen) {
    if (selector) selector.innerHTML = '<option value="">Selecciona almacén para cargar tarimas</option>';
    if (resumen) resumen.textContent = "Selecciona un almacén para consultar sus tarimas.";
    return;
  }
  const solicitud = String(Number(formulario.dataset.solicitudTarimas || 0) + 1);
  formulario.dataset.solicitudTarimas = solicitud;
  selector.disabled = true;
  selector.innerHTML = '<option value="">Cargando tarimas…</option>';
  if (resumen) resumen.textContent = "Consultando existencias actuales…";
  try {
    const tipoQuery = tipo === "ajuste_salida" ? "&tipo=ajuste_salida" : "";
    const tarimas = await solicitudApi(`/api/tarimas.php?almacen=${encodeURIComponent(almacen)}${tipoQuery}`);
    if (formulario.dataset.solicitudTarimas !== solicitud || formulario.elements.almacen_origen.value !== almacen) return;
    const productoPO = tipo === "embarque" ? formulario.elements.producto_clave.value : "";
    const disponibles = productoPO
      ? tarimas.filter((tarima) => tarima.producto_clave === productoPO)
      : tarimas;
    selector.innerHTML = `<option value="">${disponibles.length ? "Selecciona tarima" : "No hay tarimas disponibles"}</option>${disponibles.map((tarima) =>
      `<option value="${escaparHtml(tarima.tarima)}" data-producto="${escaparHtml(tarima.producto_clave)}"
        data-descripcion="${escaparHtml(tarima.producto)}" data-cantidad="${escaparHtml(tarima.cantidad)}"
        data-unidad="${escaparHtml(tarima.unidad)}" data-ubicaciones-activas="${escaparHtml(tarima.ubicaciones_activas)}">
        ${Number(tarima.ubicaciones_activas) > 1 ? "⚠ Duplicada · " : ""}${escaparHtml(tarima.tarima)} · ${escaparHtml(tarima.producto_clave)} · ${formatearCantidad(tarima.cantidad)} ${escaparHtml(tarima.unidad)}
      </option>`,
    ).join("")}`;
    selector.disabled = false;
    const deseada = tarimaDeseada || selector.dataset.tarimaInicial;
    if (deseada && disponibles.some((tarima) => tarima.tarima === deseada)) selector.value = deseada;
    selector.dispatchEvent(new Event("change"));
    delete selector.dataset.tarimaInicial;
    if (!disponibles.length && resumen) {
      resumen.textContent = productoPO
        ? `No hay tarimas con ${productoPO} en ${almacen}.`
        : `No hay tarimas con existencia en ${almacen}.`;
    }
  } catch (error) {
    if (formulario.dataset.solicitudTarimas !== solicitud) return;
    selector.disabled = false;
    selector.innerHTML = '<option value="">No se pudieron cargar las tarimas</option>';
    if (resumen) resumen.textContent = error.message;
  }
}

function actualizarTarimaSeleccionada(formulario, tipo) {
  const selector = formulario.elements.tarima;
  const opcion = selector?.selectedOptions[0];
  const seleccionada = opcion?.dataset.producto;
  const producto = formulario.elements.producto_clave;
  const unidad = formulario.elements.unidad;
  const cantidad = formulario.elements.cantidad;
  const resumenProducto = $("#movimiento-producto-resumen");
  const resumenStock = $("#tarima-existencia");
  if (!seleccionada) {
    if (tipo !== "embarque" && producto) producto.value = "";
    if (tipo !== "embarque" && unidad) unidad.value = "";
    if (resumenProducto) resumenProducto.value = "";
    if (cantidad && tipo !== "embarque") {
      cantidad.value = "";
      cantidad.removeAttribute("max");
      cantidad.readOnly = tipo === "salida_produccion";
    }
    if (resumenStock) resumenStock.textContent = "Selecciona una tarima para ver su producto y existencia.";
    return;
  }
  producto.value = seleccionada;
  unidad.value = opcion.dataset.unidad;
  if (resumenProducto) resumenProducto.value = `${seleccionada} · ${opcion.dataset.descripcion}`;
  const existencia = Number(opcion.dataset.cantidad);
  if (tipo === "salida_produccion") {
    cantidad.value = String(existencia);
    cantidad.readOnly = true;
    cantidad.max = String(existencia);
  } else if (tipo !== "embarque") {
    cantidad.value = "";
    cantidad.readOnly = false;
    cantidad.max = String(existencia);
  } else {
    cantidad.max = String(existencia);
  }
  if (resumenStock) {
    const pendiente = tipo === "embarque" ? Number(cantidad.value) : 0;
    const duplicada = Number(opcion.dataset.ubicacionesActivas) > 1;
    resumenStock.textContent = duplicada
      ? `Tarima duplicada en inventario. Ajusta este saldo en ${formulario.elements.almacen_origen.value}; los demás movimientos quedan bloqueados hasta corregirla.`
      : tipo === "embarque" && pendiente > existencia
      ? `Existencia insuficiente en ${formulario.elements.almacen_origen.value}: hay ${formatearCantidad(existencia)} ${opcion.dataset.unidad}, pero la PO requiere ${formatearCantidad(pendiente)}.`
      : `Existencia disponible en ${formulario.elements.almacen_origen.value}: ${formatearCantidad(existencia)} ${opcion.dataset.unidad}.`;
  }
}

function actualizarProductosPorAlmacen(formulario, tipo) {
  if (tipo === "entrada_produccion") {
    actualizarFilasResultadoProduccion(formulario);
    return;
  }
  const campoProducto = formulario.elements.producto_clave;
  const nombreAlmacen = formulario.elements.almacen_origen.value;
  const etapas = etapasPermitidasMovimiento(tipo, nombreAlmacen);
  const claveActual = campoProducto.value;
  campoProducto.innerHTML = `<option value="">Selecciona producto</option>${opcionesProductos("", etapas)}`;
  if (claveActual && (etapas === null || etapas.includes(etapaProducto(claveActual)))) {
    campoProducto.value = claveActual;
  }
  const productoSeleccionado = estadoAplicacion.catalogos.productos.find(
    (elemento) => elemento.clave === campoProducto.value,
  );
  formulario.elements.unidad.value = productoSeleccionado?.unidad || "";
}

async function cargarProcesosProduccion(formulario, procesoDeseado = "") {
  const selector = formulario.elements.proceso_produccion_id;
  const ayuda = $("#produccion-cantidad-ayuda");
  selector.disabled = true;
  try {
    const procesos = await solicitudApi("/api/producciones.php");
    selector.innerHTML = `<option value="">${procesos.length ? "Selecciona la salida a producción" : "No hay salidas pendientes"}</option>${procesos.map((proceso) =>
      `<option value="${escaparHtml(proceso.proceso_id)}"
        data-cantidad="${escaparHtml(proceso.cantidad_entrada)}"
        data-unidad="${escaparHtml(proceso.unidad_entrada)}"
        data-tarima="${escaparHtml(proceso.tarima)}"
        data-producto="${escaparHtml(proceso.producto_clave)}">
        Proceso ${escaparHtml(proceso.proceso_id)} · ${escaparHtml(proceso.tarima)} · ${escaparHtml(proceso.producto_clave)} · ${formatearCantidad(proceso.cantidad_entrada)} ${escaparHtml(proceso.unidad_entrada)}
      </option>`,
    ).join("")}`;
    selector.disabled = false;
    if (procesoDeseado && procesos.some((proceso) => String(proceso.proceso_id) === String(procesoDeseado))) {
      selector.value = String(procesoDeseado);
    }
    selector.dispatchEvent(new Event("change"));
    if (ayuda && !procesos.length) {
      ayuda.textContent = "No hay una salida a producción pendiente. Registra primero la salida o completa su resultado.";
    }
  } catch (error) {
    selector.innerHTML = '<option value="">No se pudieron cargar los procesos</option>';
    selector.disabled = false;
    if (ayuda) ayuda.textContent = error.message;
  }
}

function actualizarValidacionProduccion(formulario) {
  const proceso = formulario.elements.proceso_produccion_id?.selectedOptions[0];
  const flagDiferencia = formulario.elements.produccion_con_diferencia;
  const botonDiferencia = $("#produccion-diferencia-toggle");
  const campoMotivo = formulario.elements.motivo;
  const motivoWrap = $("#produccion-motivo-wrap");
  const ayuda = $("#produccion-cantidad-ayuda");
  if (!proceso?.dataset.cantidad) {
    botonDiferencia.disabled = true;
    flagDiferencia.value = "0";
    campoMotivo.required = false;
    campoMotivo.value = "";
    motivoWrap.classList.add("hidden");
    botonDiferencia.textContent = "Registrar merma o equivalencia";
    ayuda.textContent = "Selecciona una salida a producción pendiente.";
    return;
  }

  const unidadEntrada = proceso.dataset.unidad;
  const cantidadEntrada = Number(proceso.dataset.cantidad);
  const filas = [...$("#produccion-resultados").querySelectorAll(".production-result-row")];
  const productos = filas.map((fila) => estadoAplicacion.catalogos.productos.find(
    (producto) => producto.clave === fila.querySelector(".resultado-producto").value,
  ));
  const faltanKilosCubetas = filas.some((fila, indice) =>
    unidadRequierePeso(productos[indice]?.unidad)
      && !(Number(fila.querySelector(".resultado-kilos").value) > 0),
  );
  const completas = productos.every(Boolean) && filas.every(
    (fila, indice) => Number(fila.querySelector(".resultado-cantidad").value) > 0
      && (!unidadRequierePeso(productos[indice].unidad) || Number(fila.querySelector(".resultado-kilos").value) > 0),
  );
  const unidades = new Set(productos.filter(Boolean).map((producto) => producto.unidad));
  const convertibleAKg = productos.every(
    (producto) => Boolean(producto && ["kg", "cubetas", "barriles"].includes(producto.unidad.toLowerCase())),
  );
  const totalKg = convertibleAKg
    ? filas.reduce((suma, fila, indice) => suma + (
      unidadRequierePeso(productos[indice].unidad)
        ? Number(fila.querySelector(".resultado-kilos").value)
        : Number(fila.querySelector(".resultado-cantidad").value)
    ), 0)
    : null;
  const mismaUnidad = completas && unidades.size === 1 && unidades.has(unidadEntrada);
  const total = mismaUnidad
    ? filas.reduce((suma, fila) => suma + Number(fila.querySelector(".resultado-cantidad").value), 0)
    : null;
  const cantidadCoincide = completas && unidadEntrada === "kg" && convertibleAKg
    ? Math.abs(totalKg - cantidadEntrada) < 0.000001
    : (mismaUnidad && Math.abs(total - cantidadEntrada) < 0.000001);
  const diferenciaNecesaria = completas
    && !cantidadCoincide;
  if (completas && !diferenciaNecesaria && flagDiferencia.value === "1") {
    flagDiferencia.value = "0";
    campoMotivo.value = "";
  }
  const diferenciaActiva = flagDiferencia.value === "1";
  botonDiferencia.disabled = !diferenciaNecesaria && !diferenciaActiva;
  campoMotivo.required = diferenciaActiva;
  motivoWrap.classList.toggle("hidden", !diferenciaActiva);
  botonDiferencia.textContent = diferenciaActiva
    ? "Cancelar diferencia"
    : "Registrar merma o equivalencia";
  if (!completas && faltanKilosCubetas) {
    ayuda.textContent = "Para cada resultado en cubetas o barriles, captura la cantidad de envases y sus kilos totales ocupados.";
  } else if (diferenciaActiva) {
    ayuda.textContent = `Entrada: ${formatearCantidad(cantidadEntrada)} ${unidadEntrada}. Explica el rendimiento o equivalencia de los productos obtenidos.`;
  } else if (!completas) {
    ayuda.textContent = `Entrada: ${formatearCantidad(cantidadEntrada)} ${unidadEntrada}. Agrega uno o más productos y sus cantidades.`;
  } else if (!diferenciaNecesaria) {
    ayuda.textContent = unidadEntrada === "kg" && convertibleAKg
      ? `Los resultados suman ${formatearCantidad(totalKg)} kg ocupados y coinciden con la entrada.`
      : `El total coincide: ${formatearCantidad(total)} ${unidadEntrada}. Puedes finalizar el proceso.`;
  } else {
    ayuda.textContent = `Entrada: ${formatearCantidad(cantidadEntrada)} ${unidadEntrada}. Como el rendimiento total no coincide o hay unidades sin equivalencia, declara y explica la merma o equivalencia.`;
  }
}

function alternarDiferenciaProduccion(formulario) {
  const flag = formulario.elements.produccion_con_diferencia;
  const activar = flag.value !== "1";
  flag.value = activar ? "1" : "0";
  if (!activar) formulario.elements.motivo.value = "";
  actualizarValidacionProduccion(formulario);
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
  $("#campos-movimiento").innerHTML = camposDelMovimiento(tipo, valoresIniciales);
  $("#folio-tarima-ayuda").textContent = definicion.folioTarimaAutomatico
    ? tipo === "entrada_produccion"
      ? "Se generará un folio de tarima independiente por cada producto resultante."
      : "El folio de tarima se generará automáticamente al guardar."
    : "";
  $("#folio-tarima-ayuda").classList.toggle("hidden", !definicion.folioTarimaAutomatico);
  $("#error-movimiento").classList.add("hidden");
  $("#error-movimiento").textContent = "";
  if (formulario.elements.unidad) formulario.elements.unidad.value = "";
  Object.entries(valoresIniciales).forEach(([nombre, valor]) => {
    const campo = formulario.elements.namedItem(nombre);
    if (campo && valor) campo.value = valor;
  });
  if (tipo === "embarque") {
    formulario.elements.tarima.onchange = () => actualizarTarimaSeleccionada(formulario, tipo);
    formulario.elements.po_folio.onchange = (evento) => {
      const opcion = evento.currentTarget.selectedOptions[0];
      formulario.elements.producto_clave.value = opcion.dataset.productoClave || "";
      $("#embarque-cliente").value = opcion.dataset.cliente || "";
      formulario.elements.cantidad.value = opcion.dataset.cantidad || "";
      formulario.elements.unidad.value = opcion.dataset.unidad || "";
      const selectorTarima = formulario.elements.tarima;
      if (selectorTarima) {
        delete selectorTarima.dataset.tarimaInicial;
        selectorTarima.value = "";
        cargarTarimasDisponibles(formulario, tipo);
      }
    };
    formulario.elements.po_folio.dispatchEvent(new Event("change"));
  } else {
    if (definicion.origen) {
      formulario.elements.tarima.onchange = () => actualizarTarimaSeleccionada(formulario, tipo);
      formulario.elements.almacen_origen.onchange = () => cargarTarimasDisponibles(formulario, tipo);
    } else if (tipo !== "entrada_produccion") {
      formulario.elements.producto_clave.onchange = (evento) => {
        const producto = estadoAplicacion.catalogos.productos.find(
          (elemento) => elemento.clave === evento.currentTarget.value,
        );
        formulario.elements.unidad.value = producto?.unidad || "";
      };
    }
    if (tipo === "entrada_produccion") {
      const listaResultados = $("#produccion-resultados");
      $("#agregar-resultado-produccion").onclick = () => agregarResultadoProduccion(formulario);
      listaResultados.onchange = (evento) => {
        if (!evento.target.matches(".resultado-producto")) return;
        const producto = estadoAplicacion.catalogos.productos.find(
          (elemento) => elemento.clave === evento.target.value,
        );
        const fila = evento.target.closest(".production-result-row");
        actualizarCampoKilosResultado(fila, producto);
        fila.querySelector(".resultado-unidad").textContent = producto
          ? `Unidad: ${producto.unidad}`
          : "Selecciona un producto para ver su unidad.";
        actualizarValidacionProduccion(formulario);
      };
      listaResultados.oninput = () => actualizarValidacionProduccion(formulario);
      listaResultados.onclick = (evento) => {
        if (!evento.target.matches(".quitar-resultado-produccion")) return;
        if (listaResultados.children.length === 1) return;
        evento.target.closest(".production-result-row").remove();
        const filas = listaResultados.querySelectorAll(".production-result-row");
        filas.forEach((fila) => {
          fila.querySelector(".quitar-resultado-produccion").disabled = filas.length === 1;
        });
        $("#agregar-resultado-produccion").disabled = false;
        actualizarValidacionProduccion(formulario);
      };
      agregarResultadoProduccion(formulario);
    }
    const campoUbicacion = tipo === "entrada_produccion"
      ? formulario.elements.almacen_destino
      : !definicion.origen && ["salida_produccion", "traspaso"].includes(tipo)
        ? formulario.elements.almacen_origen
        : null;
    if (campoUbicacion) {
      campoUbicacion.onchange = () => actualizarProductosPorAlmacen(formulario, tipo);
      campoUbicacion.dispatchEvent(new Event("change"));
    }
    if (definicion.origen) {
      cargarTarimasDisponibles(formulario, tipo, valoresIniciales.tarima || "");
    } else if (tipo === "entrada_produccion") {
      formulario.elements.proceso_produccion_id.onchange = () => actualizarValidacionProduccion(formulario);
      $("#produccion-diferencia-toggle").onclick = () => alternarDiferenciaProduccion(formulario);
      cargarProcesosProduccion(formulario, valoresIniciales.proceso_produccion_id || "");
    } else {
      formulario.elements.producto_clave.dispatchEvent(new Event("change"));
    }
  }
  $("#modal-movimiento").showModal();
}

function flujoDesdeLinea(linea) {
  if (!definicionesFlujos[linea.flujo_id]) {
    throw new Error("La línea guardada hace referencia a un proceso desconocido.");
  }
  return {
    lineaId: Number(linea.id),
    id: linea.flujo_id,
    indice: Number(linea.paso_actual),
    tarimaActual: linea.tarima_actual || "",
    productoActual: linea.producto_actual || "",
    procesoProduccionId: linea.proceso_produccion_id ? String(linea.proceso_produccion_id) : "",
    caminoActual: "",
    ejecuciones: Array.isArray(linea.ejecuciones) ? linea.ejecuciones : [],
    completado: linea.estado === "Completada",
  };
}

async function cargarLineasAutomatizacion() {
  lineasAutomatizacion = await solicitudApi("/api/lineas.php");
}

async function iniciarFlujo(id) {
  if (!definicionesFlujos[id]) throw new Error("El proceso guiado no es válido.");
  flujoAutomatizacion = {
    lineaId: null,
    id,
    indice: 0,
    tarimaActual: "",
    productoActual: "",
    procesoProduccionId: "",
    caminoActual: "",
    ejecuciones: [],
    completado: false,
  };
  renderizarAutomatizar();
}

async function retomarLinea(lineaId) {
  const linea = await solicitudApi("/api/lineas.php", {
    method: "POST",
    body: JSON.stringify({ accion: "retomar", linea_id: lineaId }),
  });
  flujoAutomatizacion = flujoDesdeLinea(linea);
  lineasAutomatizacion = lineasAutomatizacion.filter((elemento) => Number(elemento.id) !== Number(lineaId));
  renderizarAutomatizar();
}

async function pausarFlujo() {
  if (!flujoAutomatizacion) return;
  if (!flujoAutomatizacion.lineaId) {
    flujoAutomatizacion = null;
    renderizarAutomatizar();
    return;
  }
  const linea = await solicitudApi("/api/lineas.php", {
    method: "POST",
    body: JSON.stringify({ accion: "pausar", linea_id: flujoAutomatizacion.lineaId }),
  });
  flujoAutomatizacion = null;
  lineasAutomatizacion = [
    linea,
    ...lineasAutomatizacion.filter((elemento) => Number(elemento.id) !== Number(linea.id)),
  ];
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
  if (paso.tipo === "entrada_produccion" && flujoAutomatizacion.procesoProduccionId) {
    valores.proceso_produccion_id = flujoAutomatizacion.procesoProduccionId;
  }
  return valores;
}

function registrarPasoFlujo(resultado) {
  if (document.body.dataset.page !== "automatizar" || !flujoAutomatizacion) return;
  if (!resultado.linea) {
    throw new Error("El movimiento quedó guardado, pero falta la confirmación del avance de la línea. Vuelve a enviarlo para sincronizarlo.");
  }
  flujoAutomatizacion = flujoDesdeLinea(resultado.linea);
}

function renderizarAutomatizar() {
  const contenedor = $("#automatizar-contenido");
  if (!flujoAutomatizacion) {
    contenedor.innerHTML = `
      <section class="workflow-intro">
        <p class="texto-ayuda">Selecciona un proceso para registrar sus movimientos en orden.</p>
        <p class="muted texto-ayuda">El proceso no se guarda como línea pendiente en el paso 1. Al guardar ese movimiento, se conserva desde el paso 2 con su tarima para que puedas cambiar de línea y retomarlo.</p>
        <details class="workflow-help-group texto-ayuda" open>
          <summary><strong>Paso 3, ¿qué camino elegir?</strong></summary>
          <div class="workflow-help-options">
            <details class="workflow-help-item" open>
              <summary><strong>Camino A</strong></summary>
              <p class="muted">El lote queda como FDES en Semi PT, todavía no está terminado ni se puede embarcar. Más adelante, inicia «Camino A · Terminar Semi PT» para procesarlo y registrar el producto final.</p>
            </details>
            <details class="workflow-help-item" open>
              <summary><strong>Camino B</strong></summary>
              <p class="muted">El lote ya queda como un producto terminado (por ejemplo FC12N o FREN) en Congelado interno. Luego debe pasar detector de metales y traspasarse a Congelado externo antes de embarcarse.</p>
            </details>
            <details class="workflow-help-item" open>
              <summary><strong>Recepción</strong></summary>
              <p class="muted">Es solo para FRESCA recién llegada del campo. Si llega fruta ya congelada de maquila, usa «Maquila IQF»; no uses Recepción ni registres FRESCA como producto terminado.</p>
            </details>
          </div>
        </details>
      </section>
      <section class="card workflow-lines" aria-labelledby="workflow-lines-title">
        <div class="workflow-lines-heading">
          <div><h2 id="workflow-lines-title">Líneas en proceso o en pausa</h2>
            <p class="muted texto-ayuda">Puedes retomar una línea pendiente o empezar otra. El avance es privado para tu usuario.</p></div>
        </div>
        ${lineasAutomatizacion.length
          ? `<ul class="workflow-line-list">${lineasAutomatizacion.map((linea) => {
            const definicion = definicionesFlujos[linea.flujo_id];
            const paso = definicion?.pasos[Number(linea.paso_actual)];
            const tituloPaso = paso
              ? (paso.opciones ? paso.titulo : etiquetasTipos[paso.tipo])
              : "Lista para iniciar";
            return `<li class="workflow-line">
              <div class="workflow-line-details">
                <div><strong>${escaparHtml(definicion?.titulo || linea.flujo_id)}</strong>
                  <span class="workflow-line-state ${linea.estado === "En pausa" ? "paused" : ""}">${escaparHtml(linea.estado)}</span></div>
                <small>Paso ${Number(linea.paso_actual) + 1} de ${definicion?.pasos.length || "—"} · ${escaparHtml(tituloPaso)}
                  ${linea.tarima_actual ? ` · ${escaparHtml(linea.tarima_actual)}${linea.producto_actual ? ` · ${escaparHtml(linea.producto_actual)}` : ""}${linea.proceso_produccion_id ? " · En producción" : ""}` : ""}</small>
              </div>
              <button class="button secondary" type="button" data-retomar-linea="${Number(linea.id)}">Retomar línea</button>
            </li>`;
          }).join("")}</ul>`
            : '<p class="workflow-lines-empty texto-ayuda">Aparecerá aquí después de guardar el primer movimiento, cuando el proceso avance al paso 2.</p>'}
      </section>
      <div class="workflow-options">
        ${Object.entries(definicionesFlujos).map(([id, flujo]) => `
          <article class="card workflow-card">
            <span class="workflow-mark" aria-hidden="true"><span class="material-symbols-outlined">north_east</span></span>
            <h2>${escaparHtml(flujo.titulo)}</h2>
            <p class="texto-ayuda">${escaparHtml(flujo.descripcion)}</p>
            <div class="workflow-preview">${flujo.pasos.map((paso, indice) => `
                  <span>${indice ? '<span aria-hidden="true">→</span>' : ""}${escaparHtml(paso.opciones ? paso.titulo : etiquetasTipos[paso.tipo])}</span>`).join("")}</div>
            <button class="button primary" type="button" data-iniciar-flujo="${id}">Iniciar proceso</button>
          </article>`).join("")}
      </div>
      <div class="notice texto-ayuda"><strong>¿Un movimiento aislado o un ajuste?</strong> Usa la pantalla Captura para registrar movimientos fuera de estos procesos guiados.</div>`;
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
      const accionesPaso = estado !== "current"
        ? ""
        : paso.opciones
          ? `<div class="workflow-path-options">${paso.opciones.map((opcion) => `
              <button class="workflow-path-option" type="button" data-elegir-camino="${opcion.id}">
                <strong>${escaparHtml(opcion.titulo)}</strong>
                <span class="texto-ayuda">${escaparHtml(opcion.descripcion)}</span>
              </button>`).join("")}</div>`
          : `<button class="button primary" type="button" data-abrir-paso="${indice}">Capturar paso</button>`;
      return `<li class="workflow-step ${estado}">
        <span class="workflow-step-number">${estado === "completed" ? "✓" : indice + 1}</span>
        <div class="workflow-step-content">
          <strong>${escaparHtml(paso.titulo)}</strong>
          <p class="texto-ayuda">${escaparHtml(paso.descripcion)}</p>
          ${ejecucion ? `<small>Guardado: ${escaparHtml(ejecucion.tarima)} · ${escaparHtml(ejecucion.producto)}${ejecucion.camino ? ` · ${escaparHtml(ejecucion.camino)}` : ""}</small>` : ""}
        </div>
        ${accionesPaso}
      </li>`;
    }).join("");
    contenedor.innerHTML = `
      <section class="card workflow-active">
        <div class="workflow-active-heading">
          <div><p class="eyebrow">PROCESO GUIADO</p><h2>${escaparHtml(definicion.titulo)}</h2>
            <p class="muted">${flujoAutomatizacion.completado
              ? "Todos los pasos del proceso fueron registrados."
            : flujoAutomatizacion.indice === 0 && !flujoAutomatizacion.lineaId
              ? "Paso 1. No se guarda como línea pendiente hasta confirmar este movimiento."
              : `Paso ${flujoAutomatizacion.indice + 1} de ${definicion.pasos.length}. El siguiente se habilita al guardar este movimiento.`}</p></div>
          <button class="button secondary" type="button" data-elegir-flujo>${flujoAutomatizacion.completado
          ? "Volver a líneas"
          : flujoAutomatizacion.lineaId ? "Pausar y elegir otra línea" : "Salir sin guardar"}</button>
        </div>
        <div class="workflow-progress" role="progressbar" aria-label="Progreso del proceso" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${porcentaje}">
          <span style="width: ${porcentaje}%"></span>
        </div>
        ${flujoAutomatizacion.tarimaActual
          ? `<p class="workflow-line-in-progress"><strong>${flujoAutomatizacion.procesoProduccionId ? "Tarima en producción" : "Tarima asociada"}:</strong>
              ${escaparHtml(flujoAutomatizacion.tarimaActual)} · ${escaparHtml(flujoAutomatizacion.productoActual)}
            </p>`
          : ""}
        <ol class="workflow-steps">${pasos}</ol>
        ${flujoAutomatizacion.completado ? '<p class="workflow-success" role="status">Proceso completado. Los movimientos quedaron registrados en el Kardex.</p>' : ""}
      </section>`;
  }

  enlazarModalMovimiento();
  contenedor.onclick = async (evento) => {
    const iniciar = evento.target.closest("[data-iniciar-flujo]");
    if (iniciar) {
      iniciar.disabled = true;
      try {
        await iniciarFlujo(iniciar.dataset.iniciarFlujo);
      } catch (error) {
        iniciar.disabled = false;
        notificar(error.message, "error");
      }
      return;
    }
    if (evento.target.closest("[data-elegir-flujo]")) {
      const boton = evento.target.closest("[data-elegir-flujo]");
      if (flujoAutomatizacion.completado) {
        flujoAutomatizacion = null;
        renderizarAutomatizar();
        return;
      }
      boton.disabled = true;
      pausarFlujo().catch((error) => {
        boton.disabled = false;
        notificar(error.message, "error");
      });
      return;
    }
    const botonRetomar = evento.target.closest("[data-retomar-linea]");
    if (botonRetomar) {
      botonRetomar.disabled = true;
      retomarLinea(botonRetomar.dataset.retomarLinea).catch((error) => {
        botonRetomar.disabled = false;
        notificar(error.message, "error");
      });
      return;
    }
    const botonPaso = evento.target.closest("[data-abrir-paso]");
    if (botonPaso && flujoAutomatizacion && !flujoAutomatizacion.completado) {
      const definicion = definicionesFlujos[flujoAutomatizacion.id];
      const paso = definicion.pasos[flujoAutomatizacion.indice];
      abrirModalMovimiento(paso.tipo, valoresInicialesPaso(paso), paso.descripcion);
      return;
    }
    const botonCamino = evento.target.closest("[data-elegir-camino]");
    if (botonCamino && flujoAutomatizacion && !flujoAutomatizacion.completado) {
      const definicion = definicionesFlujos[flujoAutomatizacion.id];
      const paso = definicion.pasos[flujoAutomatizacion.indice];
      const opcion = paso.opciones.find((elemento) => elemento.id === botonCamino.dataset.elegirCamino);
      if (!opcion) return;
      flujoAutomatizacion.caminoActual = `Camino ${opcion.id}`;
      abrirModalMovimiento(
        opcion.tipo,
        valoresInicialesPaso(opcion),
        opcion.descripcion,
      );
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
  if (datos.tipo_movimiento === "entrada_produccion") {
    datos.resultados = [...$("#produccion-resultados").querySelectorAll(".production-result-row")].map((fila) => ({
      producto_clave: fila.querySelector(".resultado-producto").value,
      cantidad: fila.querySelector(".resultado-cantidad").value,
      kilogramos_ocupados: fila.querySelector(".resultado-kilos").value || null,
    }));
  }
  if (datos.tipo_movimiento === "detector_metales") datos.almacen_destino = datos.almacen_origen;
  if (document.body.dataset.page === "automatizar" && flujoAutomatizacion) {
    if (flujoAutomatizacion.lineaId) {
      datos.linea_automatizacion_id = flujoAutomatizacion.lineaId;
    } else {
      datos.flujo_automatizacion_id = flujoAutomatizacion.id;
    }
    datos.paso_automatizacion = flujoAutomatizacion.indice;
    datos.camino_automatizacion = flujoAutomatizacion.caminoActual;
  }
  try {
    const resultado = await solicitudApi("/api/movimientos.php", { method: "POST", body: JSON.stringify(datos) });
    registrarPasoFlujo(resultado);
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
      : resultado.resultados?.length > 1
        ? `Proceso terminado: se registraron ${resultado.resultados.length} productos.`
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

function filaKardex(elemento) {
  let saldo;
  let almacenOrigen = elemento.almacen_origen || "—";
  if (elemento.tipo_movimiento === "recepcion") almacenOrigen = "Recepción";
  if (elemento.tipo_movimiento === "entrada_produccion") almacenOrigen = "Producción";
  if (elemento.tipo_movimiento === "maquila_iqf") almacenOrigen = "Maquila IQF";
  const almacenDestino = elemento.tipo_movimiento === "salida_produccion"
    ? "Producción"
    : elemento.almacen_destino || "—";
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
    <td>${escaparHtml(almacenOrigen)} <span class="arrow">→</span> ${escaparHtml(almacenDestino)}</td>
    <td class="kardex-quantity">${formatearCantidad(elemento.cantidad)} ${escaparHtml(elemento.unidad)}
      ${elemento.kilogramos_ocupados !== null && elemento.kilogramos_ocupados !== undefined
        ? `<small>${formatearCantidad(elemento.kilogramos_ocupados)} kg ocupados</small>`
        : ""}
      ${elemento.diferencia_kg !== null && elemento.diferencia_kg !== undefined
        ? `<small>Diferencia del proceso: ${formatearCantidad(elemento.diferencia_kg)} kg (entrada - salida)</small>`
        : ""}
      ${elemento.tipo_movimiento === "detector_metales" ? "<small>Sin descuento</small>" : ""}</td>
    <td class="kardex-balance">${saldo}</td><td>${escaparHtml(elemento.usuario_nombre)}</td></tr>`;
}

function configurarEnlaceExportacion(selectorFormato, selectorEnlace, endpoint, filtros) {
    const formato = $(selectorFormato);
    const enlace = $(selectorEnlace);
    const etiqueta = enlace.querySelector("[data-export-label]");
    const actualizar = () => {
      const parametros = new URLSearchParams({
        exportacion: "excel",
        formato: formato.value,
      });
      filtros.forEach(([nombre, selector]) => {
        const valor = $(selector).value.trim();
        if (valor) parametros.set(nombre, valor);
      });
      enlace.href = `${endpoint}?${parametros}`;
      etiqueta.textContent = `Descargar .${formato.value}`;
    };
    formato.addEventListener("change", actualizar);
    actualizar();
    return actualizar;
}

function renderizarKardex() {
  $("#filter-producto").innerHTML = `<option value="">Todos los productos</option>${opcionesProductos()}`;
  $("#filter-tipo").innerHTML = `<option value="">Todos los movimientos</option>${Object.entries(etiquetasTipos)
    .map(([tipo, etiqueta]) => `<option value="${tipo}">${escaparHtml(etiqueta)}</option>`).join("")}`;
  $("#filter-almacen").innerHTML = `<option value="">Todos los almacenes</option>${opcionesAlmacenes("", false)}`;
  let pagina = 1;
  let filasFiltradas = [];
  const actualizarTabla = () => {
    const tarima = $("#filter-tarima").value.trim().toLowerCase();
    const claveProducto = $("#filter-producto").value;
    const tipo = $("#filter-tipo").value;
    const almacen = $("#filter-almacen").value;
    const desde = $("#filter-desde").value;
    const hasta = $("#filter-hasta").value;
    filasFiltradas = estadoAplicacion.movimientos.filter((elemento) => {
      const fecha = String(elemento.fecha_movimiento).slice(0, 10);
      return String(elemento.tarima).toLowerCase().includes(tarima)
        && (!claveProducto || elemento.producto_clave === claveProducto)
        && (!tipo || elemento.tipo_movimiento === tipo)
        && (!almacen || elemento.almacen_origen === almacen || elemento.almacen_destino === almacen)
        && (!desde || fecha >= desde)
        && (!hasta || fecha <= hasta);
    });
    const totalPaginas = Math.max(1, Math.ceil(filasFiltradas.length / REGISTROS_POR_PAGINA));
    pagina = Math.min(pagina, totalPaginas);
    $("#movimiento-rows").innerHTML = registrosDePagina(filasFiltradas, pagina).map(filaKardex).join("");
    $("#kardex-empty").classList.toggle("hidden", filasFiltradas.length > 0);
    renderizarPaginacion("#kardex-pagination", filasFiltradas.length, pagina, (nuevaPagina) => {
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
  const dialogoReporte = $("#modal-reporte-kardex");
  const actualizarEnlaceExportacion = configurarEnlaceExportacion(
    "#formato-reporte-kardex",
    "#descargar-reporte-kardex",
    "/api/historial.php",
    [
      ["tarima", "#filter-tarima"],
      ["producto_clave", "#filter-producto"],
      ["tipo_movimiento", "#filter-tipo"],
      ["almacen", "#filter-almacen"],
      ["desde", "#filter-desde"],
      ["hasta", "#filter-hasta"],
    ],
  );
  $("#abrir-reporte-kardex").onclick = () => {
    const limiteVistaPrevia = 100;
    const filasVistaPrevia = filasFiltradas.slice(0, limiteVistaPrevia);
    $("#resumen-reporte-kardex").textContent = `${filasFiltradas.length} movimientos coinciden con los filtros actuales.`;
    $("#filas-reporte-kardex").innerHTML = filasVistaPrevia.length
      ? filasVistaPrevia.map(filaKardex).join("")
      : filaVacia(7, "No hay movimientos con los filtros seleccionados.");
    $("#nota-reporte-kardex").textContent = filasFiltradas.length > limiteVistaPrevia
      ? `Vista previa de ${limiteVistaPrevia} registros. La descarga incluye hasta 10,000 movimientos coincidentes.`
      : "La descarga incluye los movimientos que coinciden con los filtros actuales.";
    actualizarEnlaceExportacion();
    dialogoReporte.showModal();
  };
  $("#cerrar-reporte-kardex").onclick = () => dialogoReporte.close();
  dialogoReporte.onclick = (evento) => {
    if (evento.target === dialogoReporte) dialogoReporte.close();
  };
}

function filaExistencia(elemento) {
  return `<tr>
    <td><span class="almacen-tag">${escaparHtml(elemento.almacen)}</span></td>
    <td><strong>${escaparHtml(elemento.tarima)}</strong></td>
    <td>${escaparHtml(elemento.producto_clave)}</td>
    <td>${escaparHtml(elemento.producto)}</td>
    <td class="text-right"><strong>${formatearCantidad(elemento.cantidad)} ${escaparHtml(elemento.unidad)}</strong></td>
  </tr>`;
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
  let filasFiltradas = [];
  const actualizarTabla = () => {
    const busqueda = $("#existencias-busqueda").value.trim().toLowerCase();
    const almacen = $("#existencias-almacen").value;
    const producto = $("#existencias-producto").value;
    filasFiltradas = estadoAplicacion.existencias.filter((elemento) => {
      const texto = [elemento.tarima, elemento.producto_clave, elemento.producto]
        .map((valor) => String(valor || "").toLowerCase()).join(" ");
      return texto.includes(busqueda)
        && (!almacen || elemento.almacen === almacen)
        && (!producto || elemento.producto_clave === producto);
    });
    const totalPaginas = Math.max(1, Math.ceil(filasFiltradas.length / REGISTROS_POR_PAGINA));
    pagina = Math.min(pagina, totalPaginas);
    const paginaActual = registrosDePagina(filasFiltradas, pagina);
    $("#existencias-rows").innerHTML = paginaActual.length ? paginaActual.map(filaExistencia).join("")
      : filaVacia(5, filasFiltradas.length ? "No se encontraron existencias en esta página." : "No se encontraron existencias con los filtros seleccionados.");
    renderizarPaginacion("#existencias-pagination", filasFiltradas.length, pagina, (nuevaPagina) => {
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
  const dialogoReporte = $("#modal-reporte-existencias");
  const actualizarEnlaceExportacion = configurarEnlaceExportacion(
    "#formato-reporte-existencias",
    "#descargar-reporte-existencias",
    "/api/existencias.php",
    [
      ["busqueda", "#existencias-busqueda"],
      ["almacen", "#existencias-almacen"],
      ["producto_clave", "#existencias-producto"],
    ],
  );
  $("#abrir-reporte-existencias").onclick = () => {
    const limiteVistaPrevia = 100;
    const filasVistaPrevia = filasFiltradas.slice(0, limiteVistaPrevia);
    const cantidadRegistros = new Intl.NumberFormat("es-MX").format(filasFiltradas.length);
    const etiquetaRegistros = filasFiltradas.length === 1 ? "registro coincide" : "registros coinciden";
    $("#resumen-reporte-existencias").textContent =
      `${cantidadRegistros} ${etiquetaRegistros} con los filtros actuales.`;
    $("#filas-reporte-existencias").innerHTML = filasVistaPrevia.length
      ? filasVistaPrevia.map(filaExistencia).join("")
      : filaVacia(5, "No hay existencias con los filtros seleccionados.");
    $("#nota-reporte-existencias").textContent = filasFiltradas.length > limiteVistaPrevia
      ? `Vista previa de ${limiteVistaPrevia} tarimas. La descarga incluirá todos los resultados filtrados.`
      : "La descarga incluirá las existencias que coinciden con los filtros actuales.";
    actualizarEnlaceExportacion();
    dialogoReporte.showModal();
  };
  $("#cerrar-reporte-existencias").onclick = () => dialogoReporte.close();
  dialogoReporte.onclick = (evento) => {
    if (evento.target === dialogoReporte) dialogoReporte.close();
  };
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
    estadoAplicacion.rutas = sesion.rutas;
    if (sesion.usuario) {
      estadoAplicacion.usuario = sesion.usuario;
      location.href = estadoAplicacion.rutas[paginaInicial()];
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
        estadoAplicacion.rutas = resultado.rutas;
        location.href = estadoAplicacion.rutas[paginaInicial()];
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
  estadoAplicacion.rutas = sesion.rutas;
  if (!paginasPermitidas().includes(pagina)) {
    location.href = estadoAplicacion.rutas[paginaInicial()];
    return;
  }
  document.body.classList.toggle(
    "ocultar-ayudas",
    localStorage.getItem(CLAVE_PREFERENCIA_AYUDA) === "true",
  );
  Object.assign(estadoAplicacion, await solicitudApi("/api/inicializar.php"));
  if (pagina === "automatizar") await cargarLineasAutomatizacion();
  renderizarPagina();
}

inicializarPagina().catch((error) => {
  console.error(error);
  notificar(error.message, "error");
});
