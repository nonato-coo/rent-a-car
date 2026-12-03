// js/utils/funcional.js
import { CONFIG } from "../config.js";

// =========================================================================
// 1. FILTRADO PURO (.filter y expresiones lambda)
// =========================================================================

// Filtra únicamente vehículos habilitados y con disponibilidad > 0
export const filtrarDisponibles = (vehiculos) =>
  vehiculos.filter((v) => v.puedeAlquilarse());

// Filtra por marca (si marca está vacía, devuelve el arreglo intacto)
export const filtrarPorMarca = (vehiculos, marca) =>
  marca
    ? vehiculos.filter(
        (v) => v.marca.toLowerCase() === marca.trim().toLowerCase(),
      )
    : vehiculos;

// Filtra por año exacto
export const filtrarPorAnio = (vehiculos, anio) =>
  anio ? vehiculos.filter((v) => v.anio === Number(anio)) : vehiculos;

// Filtra por categoría (Sedán, SUV, etc.)
export const filtrarPorCategoria = (vehiculos, categoria) =>
  categoria
    ? vehiculos.filter(
        (v) => v.categoria.toLowerCase() === categoria.trim().toLowerCase(),
      )
    : vehiculos;

// Función compuesta que encadena todos los filtros de búsqueda en una sola llamada
export const aplicarFiltrosCatalogo = (
  vehiculos,
  { marca = "", anio = "", categoria = "", soloDisponibles = true } = {},
) => {
  const base = soloDisponibles ? filtrarDisponibles(vehiculos) : [...vehiculos];
  return filtrarPorCategoria(
    filtrarPorAnio(filtrarPorMarca(base, marca), anio),
    categoria,
  );
};

// Extrae valores únicos ordenados para llenar los <select> de filtros dinámicamente
export const obtenerMarcasUnicas = (vehiculos) =>
  [...new Set(vehiculos.map((v) => v.marca))].sort();

export const obtenerAniosUnicos = (vehiculos) =>
  [...new Set(vehiculos.map((v) => v.anio))].sort((a, b) => b - a);

// =========================================================================
// 2. CÁLCULOS PUROS DE RENTA Y FACTURACIÓN (.reduce y lambdas)
// =========================================================================

// Calcula los días entre dos fechas (mínimo 1 día)
export const calcularDiasAlquiler = (fechaInicio, fechaFin) => {
  if (!fechaInicio || !fechaFin) return 1;
  const inicio = new Date(fechaInicio);
  const fin = new Date(fechaFin);
  const diffMs = fin - inicio;
  const dias = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
  return dias > 0 ? dias : 1;
};

// Calcula subtotal, impuesto (13% según factura.py) y total usando reduce()
export const calcularResumenCostos = (
  detalles,
  tasaImpuesto = CONFIG.IMPUESTO_TASA,
) => {
  const subtotal = detalles.reduce(
    (acumulado, item) =>
      acumulado + Number(item.cantidad) * Number(item.precio_unitario),
    0,
  );
  const impuesto = subtotal * tasaImpuesto;
  const total = subtotal + impuesto;

  return {
    subtotal: Number(subtotal.toFixed(2)),
    impuesto: Number(impuesto.toFixed(2)),
    total: Number(total.toFixed(2)),
  };
};

// =========================================================================
// 3. TRANSFORMACIÓN A PLANTILLAS HTML (.map)
// =========================================================================

// Transforma cada instancia de Vehiculo en una tarjeta Bootstrap HTML
export const renderizarTarjetasVehiculos = (vehiculos) =>
  vehiculos
    .map(
      (v) => `
      <div class="col-md-4 mb-4">
        <div class="card h-100 shadow-sm">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <h5 class="card-title mb-0">${v.marca} ${v.modelo}</h5>
              <span class="badge bg-secondary">${v.anio}</span>
            </div>
            <p class="text-muted small mb-2">Categoría: <strong>${v.categoria}</strong></p>
            <p class="fs-5 fw-bold text-primary mb-3">${v.precioFormateado}</p>
            <p class="small mb-3">
              ${
                v.puedeAlquilarse()
                  ? `<span class="text-success">● Disponible (${v.disponibles} unid.)</span>`
                  : `<span class="text-danger">● No disponible</span>`
              }
            </p>
            <div class="mt-auto">
              <a href="reserva.html?vehiculoId=${v.id}" 
                 class="btn ${v.puedeAlquilarse() ? "btn-primary" : "btn-secondary disabled"} w-100">
                ${v.puedeAlquilarse() ? "Cotizar y Reservar" : "Agotado"}
              </a>
            </div>
          </div>
        </div>
      </div>`,
    )
    .join("");

// Transforma los detalles de una factura en filas <tr> de tabla
export const renderizarFilasFactura = (detalles) =>
  detalles
    .map(
      (d) => `
      <tr>
        <td>${d.descripcion}</td>
        <td class="text-center">${d.cantidad}</td>
        <td class="text-end">${CONFIG.SIMBOLO_MONEDA}${Number(d.precio_unitario ?? d.precioUnitario).toFixed(2)}</td>
        <td class="text-end fw-bold">${CONFIG.SIMBOLO_MONEDA}${Number(d.subtotal).toFixed(2)}</td>
      </tr>`,
    )
    .join("");
