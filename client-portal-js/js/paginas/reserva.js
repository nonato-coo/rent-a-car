// js/paginas/reserva.js
import { api } from "../api.js";
import { sesion } from "../auth.js";
import { CONFIG } from "../config.js";
import { Vehiculo } from "../modelos/vehiculo.js";
import {
  calcularDiasAlquiler,
  calcularResumenCostos,
} from "../utils/funcional.js";

if (!sesion.requerirAutenticacion("login.html")) {
  throw new Error("Redirigiendo a login...");
}

let vehiculoActual = null;

const infoVehiculo = document.getElementById("info-vehiculo");
const inputInicio = document.getElementById("fecha-inicio");
const inputFin = document.getElementById("fecha-fin");
const checkSeguro = document.getElementById("check-seguro");
const selectPago = document.getElementById("metodo-pago");
const desgloseCostos = document.getElementById("desglose-costos");
const txtSubtotal = document.getElementById("txt-subtotal");
const txtImpuesto = document.getElementById("txt-impuesto");
const txtTotal = document.getElementById("txt-total");
const formReserva = document.getElementById("form-reserva");
const alertaReserva = document.getElementById("alerta-reserva");

function configurarFechasIniciales() {
  const hoy = new Date();
  const manana = new Date(hoy);

  manana.setDate(hoy.getDate() + 1);

  const formatoISO = (d) => d.toISOString().split("T")[0];

  inputInicio.value = formatoISO(hoy);
  inputInicio.min = formatoISO(hoy);

  inputFin.value = formatoISO(manana);
  inputFin.min = formatoISO(manana);
}

function actualizarCalculadora() {
  if (!vehiculoActual) return;

  const dias = calcularDiasAlquiler(inputInicio.value, inputFin.value);

  const detalles = [
    {
      descripcion: `Alquiler ${vehiculoActual.nombreCompleto}`,
      cantidad: dias,
      precio_unitario: vehiculoActual.precioPorDia,
    },
  ];

  if (checkSeguro.checked) {
    detalles.push({
      descripcion: "Seguro contra daños",
      cantidad: dias,
      precio_unitario: 10,
    });
  }

  const resumen = calcularResumenCostos(detalles, CONFIG.IMPUESTO_TASA);

  desgloseCostos.innerHTML = detalles
    .map((detalle) => {
      const subtotal = detalle.cantidad * detalle.precio_unitario;

      return `
        <li class="list-group-item d-flex justify-content-between px-0">
          <span class="small">
            ${detalle.descripcion}
            (${detalle.cantidad} ${detalle.cantidad === 1 ? "día" : "días"})
          </span>
          <span class="fw-semibold">
            ${CONFIG.SIMBOLO_MONEDA}${subtotal.toFixed(2)}
          </span>
        </li>
      `;
    })
    .join("");

  txtSubtotal.textContent = `${CONFIG.SIMBOLO_MONEDA}${resumen.subtotal.toFixed(2)}`;

  txtImpuesto.textContent = `${CONFIG.SIMBOLO_MONEDA}${resumen.impuesto.toFixed(2)}`;

  txtTotal.textContent = `${CONFIG.SIMBOLO_MONEDA}${resumen.total.toFixed(2)}`;
}

async function cargarVehiculo() {
  const id = Number(
    new URLSearchParams(window.location.search).get("vehiculoId"),
  );

  if (!id) {
    window.location.href = "index.html";
    return;
  }

  try {
    const data = await api.obtenerVehiculoPorId(id);

    vehiculoActual = new Vehiculo(data);

    infoVehiculo.innerHTML = `
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <h4 class="mb-1">${vehiculoActual.nombreCompleto}</h4>
          <span class="badge bg-secondary">
            ${vehiculoActual.categoria}
          </span>
        </div>

        <div class="text-end">
          <span class="fs-5 fw-bold text-primary">
            ${vehiculoActual.precioFormateado}
          </span>
        </div>
      </div>
    `;

    actualizarCalculadora();
  } catch (error) {
    alertaReserva.innerHTML = `
      <div class="alert alert-danger">
        ${error.message}
      </div>
    `;
  }
}

formReserva.addEventListener("submit", async (e) => {
  e.preventDefault();

  if (!vehiculoActual) return;

  const usuario = sesion.obtenerUsuario();

  const payload = {
    cliente_id: usuario.cliente_id || usuario.id,
    vehiculo_id: vehiculoActual.id,
    fecha_inicio: inputInicio.value,
    fecha_fin: inputFin.value,
    metodo_pago: selectPago.value,
    seguro: checkSeguro.checked,
  };

  try {
    const respuesta = await api.crearReserva(payload);
    const factura = respuesta.factura;

    sessionStorage.setItem("ultima_factura", JSON.stringify(factura));

    window.location.href = `factura.html?id=${factura.id}`;
  } catch (error) {
    alertaReserva.innerHTML = `
      <div class="alert alert-danger">
        ${error.message}
      </div>
    `;
  }
});

[inputInicio, inputFin, checkSeguro].forEach((elemento) => {
  elemento.addEventListener("change", () => {
    if (inputFin.value < inputInicio.value) {
      inputFin.value = inputInicio.value;
    }

    actualizarCalculadora();
  });
});

document.addEventListener("DOMContentLoaded", () => {
  configurarFechasIniciales();
  cargarVehiculo();
});
