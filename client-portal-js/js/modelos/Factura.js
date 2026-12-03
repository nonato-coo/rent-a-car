// js/modelos/factura.js
import { CONFIG } from "../config.js";

export class DetalleFactura {
  constructor({
    id = null,
    descripcion,
    cantidad,
    precio_unitario,
    subtotal = null,
  }) {
    this.id = id;
    this.descripcion = descripcion;
    this.cantidad = Number(cantidad);
    this.precioUnitario = Number(precio_unitario);
    this.subtotal =
      subtotal !== null
        ? Number(subtotal)
        : this.cantidad * this.precioUnitario;
  }
}

export class Factura {
  constructor({
    id = null,
    alquiler_id,
    cliente_id,
    fecha,
    detalles = [],
    subtotal = null,
    impuesto = null,
    total = null,
    impuesto_tasa = CONFIG.IMPUESTO_TASA,
  }) {
    this.id = id;
    this.alquilerId = alquiler_id;
    this.clienteId = cliente_id;
    this.fecha = fecha;
    this.impuestoTasa = Number(impuesto_tasa);
    this.detalles = detalles.map((d) =>
      d instanceof DetalleFactura ? d : new DetalleFactura(d),
    );

    // Si vienen calculados desde Python los usa; si no, los calcula con reduce()
    const calculado = this.calcularTotales();
    this.subtotal = subtotal !== null ? Number(subtotal) : calculado.subtotal;
    this.impuesto = impuesto !== null ? Number(impuesto) : calculado.impuesto;
    this.total = total !== null ? Number(total) : calculado.total;
  }

  calcularTotales() {
    const subtotal = this.detalles.reduce(
      (acc, item) => acc + item.subtotal,
      0,
    );
    const impuesto = subtotal * this.impuestoTasa;
    return {
      subtotal: Number(subtotal.toFixed(2)),
      impuesto: Number(impuesto.toFixed(2)),
      total: Number((subtotal + impuesto).toFixed(2)),
    };
  }
}
