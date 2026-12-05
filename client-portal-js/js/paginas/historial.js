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

function obtenerFacturaGuardada() {
  try {
    const raw = sessionStorage.getItem("ultima_factura");
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

function resolverMetodoPago(alquiler, facturaGuardada) {
  const candidato =
    alquiler.metodo_pago ||
    alquiler.metodoPago ||
    alquiler.pago?.metodo ||
    alquiler.pago?.metodo_pago ||
    alquiler.factura?.metodo_pago ||
    (facturaGuardada &&
    (facturaGuardada.alquiler_id === alquiler.id ||
      facturaGuardada.reserva_id === alquiler.id ||
      facturaGuardada.id === alquiler.factura_id)
      ? facturaGuardada.metodo_pago
      : null);

  if (!candidato || !String(candidato).trim()) {
    return "Sin pagos registrados";
  }

  return candidato;
}

async function resolverTotal(alquiler, facturaGuardada) {
  const directos = [
    alquiler.total,
    alquiler.monto_total,
    alquiler.total_a_pagar,
    alquiler.total_pagar,
    alquiler.factura?.total,
  ];

  const encontrado = directos.find(
    (valor) =>
      valor !== undefined &&
      valor !== null &&
      valor !== "" &&
      Number.isFinite(Number(valor)),
  );

  if (encontrado !== undefined) {
    return Number(encontrado);
  }

  if (
    facturaGuardada &&
    (facturaGuardada.alquiler_id === alquiler.id ||
      facturaGuardada.reserva_id === alquiler.id ||
      facturaGuardada.id === alquiler.factura_id) &&
    Number.isFinite(Number(facturaGuardada.total))
  ) {
    return Number(facturaGuardada.total);
  }

  if (
    alquiler.vehiculo_id &&
    alquiler.fecha_inicio &&
    alquiler.fecha_fin
  ) {
    try {
      const vehiculoData = await api.obtenerVehiculoPorId(
        alquiler.vehiculo_id,
      );

      const precioDia = Number(
        vehiculoData.precio_por_dia ??
          vehiculoData.precioPorDia ??
          vehiculoData.tarifa_diaria ??
          vehiculoData.precio_dia ??
          0,
      );

      const dias = calcularDiasAlquiler(
        alquiler.fecha_inicio,
        alquiler.fecha_fin,
      );

      const detalles = [
        {
          descripcion: "Alquiler",
          cantidad: dias,
          precio_unitario: precioDia,
        },
      ];

      if (alquiler.seguro) {
        detalles.push({
          descripcion: "Seguro",
          cantidad: dias,
          precio_unitario: 10,
        });
      }

      const resumen = calcularResumenCostos(
        detalles,
        CONFIG.IMPUESTO_TASA,
      );

      if (Number.isFinite(Number(resumen?.total))) {
        return Number(resumen.total);
      }
    } catch {
      return null;
    }
  }

  return null;
}

const formatearTotal = (total) => {
  const valor = Number(total);

  if (
    total === null ||
    total === undefined ||
    !Number.isFinite(valor)
  ) {
    return "Pendiente";
  }

  return `${CONFIG.SIMBOLO_MONEDA}${valor.toFixed(2)}`;
};

const renderizarFilasHistorial = (filasEnriquecidas) =>
  filasEnriquecidas
    .map(
      ({ alquiler: a, totalResuelto, metodoPagoResuelto }) => `
      <tr>
        <td class="fw-bold">#${a.id}</td>

        <td>
          ${a.vehiculo || `Vehículo #${a.vehiculo_id}`}
        </td>

        <td>${a.fecha_inicio}</td>

        <td>${a.fecha_fin}</td>

        <td>${metodoPagoResuelto}</td>

        <td class="text-end fw-semibold">
          ${formatearTotal(totalResuelto)}
        </td>

        <td class="text-center">
          <span class="badge ${
            a.estado === "cancelado" ||
            a.estado === "Cancelado"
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

  subtituloCliente.textContent =
    `Cliente: ${usuario.nombre || usuario.email}`;

  try {
    const respuesta = await api.obtenerAlquileresCliente(clienteId);

    const alquileres = Array.isArray(respuesta)
      ? respuesta
      : respuesta?.alquileres ||
        respuesta?.reservas ||
        respuesta?.data ||
        [];

    const listaOrdenada = [...alquileres].sort(
      (a, b) => b.id - a.id,
    );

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
        metodoPagoResuelto: resolverMetodoPago(
          alquiler,
          facturaGuardada,
        ),
        totalResuelto: await resolverTotal(
          alquiler,
          facturaGuardada,
        ),
      })),
    );

    tablaHistorial.innerHTML =
      renderizarFilasHistorial(filasEnriquecidas);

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