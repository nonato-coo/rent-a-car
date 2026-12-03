// js/paginas/index.js
import { api } from "../api.js";
import { sesion } from "../auth.js";
import { Vehiculo } from "../modelos/vehiculo.js";
import {
  aplicarFiltrosCatalogo,
  obtenerMarcasUnicas,
  obtenerAniosUnicos,
  renderizarTarjetasVehiculos,
} from "../utils/funcional.js";

// Estado de referencia en memoria
let inventarioVehiculos = [];

// Referencias al DOM
const contenedorVehiculos = document.getElementById("contenedor-vehiculos");
const alertaEstado = document.getElementById("alerta-estado");
const zonaUsuario = document.getElementById("zona-usuario");
const selectMarca = document.getElementById("filtro-marca");
const selectAnio = document.getElementById("filtro-anio");
const selectCategoria = document.getElementById("filtro-categoria");
const checkDisponibles = document.getElementById("filtro-disponibles");
const btnLimpiar = document.getElementById("btn-limpiar");

// 1. Renderizar barra de sesión del cliente
function inicializarNavbar() {
  const usuario = sesion.obtenerUsuario();
  const navHistorial = document.getElementById("nav-historial");

  if (usuario) {
    navHistorial.style.display = "block";
    zonaUsuario.innerHTML = `
      <span class="text-light small me-2">Hola, <strong>${usuario.nombre || usuario.email}</strong></span>
      <button id="btn-cerrar-sesion" class="btn btn-outline-light btn-sm">Cerrar sesión</button>
    `;
    document
      .getElementById("btn-cerrar-sesion")
      .addEventListener("click", () => sesion.cerrar());
  } else {
    navHistorial.style.display = "none";
    zonaUsuario.innerHTML = `
      <a href="login.html" class="btn btn-outline-light btn-sm">Iniciar Sesión / Registro</a>
    `;
  }
}

// 2. Poblar dinámicamente los <select> de Marca y Año usando funciones puras
function poblarOpcionesFiltros(vehiculos) {
  const marcas = obtenerMarcasUnicas(vehiculos);
  const anios = obtenerAniosUnicos(vehiculos);

  selectMarca.innerHTML =
    `<option value="">Todas las marcas</option>` +
    marcas.map((m) => `<option value="${m}">${m}</option>`).join("");

  selectAnio.innerHTML =
    `<option value="">Todos los años</option>` +
    anios.map((a) => `<option value="${a}">${a}</option>`).join("");
}

// 3. Filtrar y renderizar tarjetas usando Programación Funcional
function actualizarVistaCatalogo() {
  const criterios = {
    marca: selectMarca.value,
    anio: selectAnio.value,
    categoria: selectCategoria.value,
    soloDisponibles: checkDisponibles.checked,
  };

  const filtrados = aplicarFiltrosCatalogo(inventarioVehiculos, criterios);

  if (filtrados.length === 0) {
    contenedorVehiculos.innerHTML = `
      <div class="col-12">
        <div class="alert alert-warning text-center">
          No se encontraron vehículos que coincidan con los filtros seleccionados.
        </div>
      </div>`;
    return;
  }

  contenedorVehiculos.innerHTML = renderizarTarjetasVehiculos(filtrados);
}

// 4. Cargar vehículos directamente desde FastAPI (GET /vehiculos)
async function cargarCatalogo() {
  try {
    const datosCrudos = await api.obtenerVehiculos();
    inventarioVehiculos = datosCrudos.map((item) => new Vehiculo(item));

    alertaEstado.innerHTML = "";
    poblarOpcionesFiltros(inventarioVehiculos);
    actualizarVistaCatalogo();
  } catch (error) {
    alertaEstado.innerHTML = `
      <div class="alert alert-danger">
        No se pudo conectar con el servidor (${error.message}). Asegúrate de que el backend esté ejecutándose.
      </div>`;
  }
}

// 5. Eventos de filtros
[selectMarca, selectAnio, selectCategoria, checkDisponibles].forEach(
  (control) => control.addEventListener("change", actualizarVistaCatalogo),
);

btnLimpiar.addEventListener("click", () => {
  selectMarca.value = "";
  selectAnio.value = "";
  selectCategoria.value = "";
  checkDisponibles.checked = true;
  actualizarVistaCatalogo();
});

// Inicialización al cargar la página
document.addEventListener("DOMContentLoaded", () => {
  inicializarNavbar();
  cargarCatalogo();
});
