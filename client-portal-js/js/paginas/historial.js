// js/paginas/historial.js
import { api } from "../api.js";
import { sesion } from "../auth.js";
import { CONFIG } from "../config.js";
import {
  calcularDiasAlquiler,
  calcularResumenCostos,
} from "../utils/funcional.js";

if (!sesion.requerirAutenticacion("login.html")) {
  throw new Error("Redirigiendo a login...");
}

const tablaHistorial = document.getElementById("tabla-historial");
const subtituloCliente = document.getElementById("subtitulo-cliente");
const btnSalir = document.getElementById("btn-salir");

// Función pura que transforma la lista de alquileres en filas HTML usando .map()
const renderizarFilasHistorial = (alquileres) =>
  alquileres
    .map(
      ({ alquiler: a, totalResuelto, metodoPagoResuelto }) => `
      <tr>
        <td class="fw-bold">#${a.id}</td>

        <td>
          ${a.vehiculo || `Vehículo #${a.vehiculo_id}`}
        </td>

        <td>${a.fecha_inicio}</td>

        <td>${a.fecha_fin}</td>
        <td>${a.metodo_pago || "Simulado"}</td>
        <td class="text-end fw-semibold">${CONFIG.SIMBOLO_MONEDA}${Number(a.total).toFixed(2)}</td>
        <td class="text-center">
          <span class="badge ${
            a.estado === "cancelado" || a.estado === "Cancelado"
              ? "bg-danger"
              : "bg-success"
          }">
            ${a.estado || "Confirmado"}
          </span>
        </td>
      </tr>
    `,
    )
    .join("");

async function cargarHistorial() {
  const usuario = sesion.obtenerUsuario();
  const clienteId = usuario.cliente_id || usuario.id;

  subtituloCliente.textContent = `Cliente: ${usuario.nombre || usuario.email}`;

  try {
    const respuesta = await api.obtenerAlquileresCliente(clienteId);
    const alquileres = Array.isArray(respuesta)
      ? respuesta
      : respuesta?.alquileres || respuesta?.reservas || respuesta?.data || [];

    const listaOrdenada = [...alquileres].sort((a, b) => b.id - a.id);

    if (listaOrdenada.length === 0) {
      tablaHistorial.innerHTML = `
        <tr>
          <td colspan="7" class="text-center py-4 text-muted">
            Aún no tienes alquileres registrados.
            <a href="index.html">Explora el catálogo</a>
            para hacer tu primera reserva.
          </td>
        </tr>
      `;

      return;
    }

    const facturaGuardada = obtenerFacturaGuardada();
    const filasEnriquecidas = await Promise.all(
      listaOrdenada.map(async (alquiler) => ({
        alquiler,
        metodoPagoResuelto: resolverMetodoPago(alquiler, facturaGuardada),
        totalResuelto: await resolverTotal(alquiler, facturaGuardada),
      })),
    );

    tablaHistorial.innerHTML = renderizarFilasHistorial(filasEnriquecidas);
  } catch (error) {
    tablaHistorial.innerHTML = `
      <tr>
        <td colspan="7" class="text-center py-4 text-danger">
          Error al cargar el historial: ${error.message}
        </td>
      </tr>
    `;
  }
}

btnSalir.addEventListener("click", () => {
  sesion.cerrar();
});

document.addEventListener("DOMContentLoaded", cargarHistorial);
