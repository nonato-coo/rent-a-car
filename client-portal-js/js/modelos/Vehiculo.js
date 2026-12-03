// js/modelos/vehiculo.js
import { CONFIG } from "../config.js";

export class Vehiculo {
  #stockTotal;
  #habilitado;

  constructor({
    id,
    marca,
    modelo,
    anio,
    categoria,
    precio_por_dia,
    stock_total = 0,
    habilitado = 1,
    disponibles = null, // por si el endpoint devuelve disponibles calculados
  }) {
    this.id = id;
    this.marca = marca;
    this.modelo = modelo;
    this.anio = Number(anio);
    this.categoria = categoria;
    this.precioPorDia = Number(precio_por_dia);
    this.#stockTotal = Number(stock_total);
    this.#habilitado = Number(habilitado);
    this.disponibles =
      disponibles !== null ? Number(disponibles) : Number(stock_total);
  }

  get stockTotal() {
    return this.#stockTotal;
  }

  get habilitado() {
    return this.#habilitado === 1;
  }

  // Réplica exacta de puede_alquilarse() en Python
  puedeAlquilarse() {
    return this.#habilitado === 1 && this.disponibles > 0;
  }

  get nombreCompleto() {
    return `${this.marca} ${this.modelo} (${this.anio})`;
  }

  get precioFormateado() {
    return `${CONFIG.SIMBOLO_MONEDA}${this.precioPorDia.toFixed(2)} / día`;
  }
}
