// js/paginas/factura.js

import { api } from "../api.js";
import { sesion } from "../auth.js";
import { CONFIG } from "../config.js";
import { Factura } from "../modelos/Factura.js";
import { renderizarFilasFactura } from "../utils/funcional.js";

if (!sesion.requerirAutenticacion("login.html")) {
  throw new Error("Redirigiendo a login...");
}

const alertaFactura = document.getElementById("alerta-factura");
const tarjetaFactura = document.getElementById("tarjeta-factura");
const btnImprimir = document.getElementById("btn-imprimir");

function mostrarEstadoFactura(estado) {
  const elemento = document.getElementById("fac-estado");

  if (!elemento) return;

  const pagada = String(estado || "").toLowerCase() === "pagada";

  elemento.textContent = pagada ? "PAGADA" : "PENDIENTE DE PAGO";

  elemento.className = pagada
    ? "badge bg-success mb-2"
    : "badge bg-warning text-dark mb-2";
}

function mostrarFacturaEnDOM(
  facturaObj,
  nombreCliente,
  estadoFactura = "pendiente",
) {
  document.getElementById("fac-numero").textContent =
    `#${String(facturaObj.id).padStart(5, "0")}`;

  document.getElementById("fac-fecha").textContent = facturaObj.fecha;

  document.getElementById("fac-cliente").textContent = nombreCliente;

  document.getElementById("fac-cliente-id").textContent = facturaObj.clienteId;

  document.getElementById("fac-alquiler-id").textContent =
    facturaObj.alquilerId;

  document.getElementById("fac-detalles").innerHTML = renderizarFilasFactura(
    facturaObj.detalles,
  );

  document.getElementById("fac-subtotal").textContent =
    `${CONFIG.SIMBOLO_MONEDA}${facturaObj.subtotal.toFixed(2)}`;

  document.getElementById("fac-impuesto").textContent =
    `${CONFIG.SIMBOLO_MONEDA}${facturaObj.impuesto.toFixed(2)}`;

  document.getElementById("fac-total").textContent =
    `${CONFIG.SIMBOLO_MONEDA}${facturaObj.total.toFixed(2)}`;

  mostrarEstadoFactura(estadoFactura);
}

async function cargarFactura() {
  const id = new URLSearchParams(window.location.search).get("id");

  const usuario = sesion.obtenerUsuario();

  const nombreCliente = usuario?.nombre || usuario?.email || "Cliente";

  if (!id) {
    window.location.href = "historial.html";
    return;
  }

  try {
    const data = await api.obtenerFacturaPorId(id);

    const factura = new Factura(data);

    mostrarFacturaEnDOM(
      factura,
      data.cliente_nombre || nombreCliente,
      data.estado || "pendiente",
    );
  } catch (error) {
    try {
      const guardada = sessionStorage.getItem("ultima_factura");

      if (guardada) {
        const raw = JSON.parse(guardada);
        const factura = new Factura(raw);

        mostrarFacturaEnDOM(
          factura,
          raw.cliente_nombre || nombreCliente,
          raw.estado || "pendiente",
        );

        return;
      }
    } catch {
      // La factura guardada no pudo recuperarse.
    }

    tarjetaFactura.style.display = "none";

    alertaFactura.innerHTML = `
      <div class="alert alert-danger">
        No se pudo cargar la factura solicitada:
        ${error.message}
      </div>
    `;
  }
}

btnImprimir.addEventListener("click", () => {
  window.print();
});

document.addEventListener("DOMContentLoaded", cargarFactura);
