// js/api.js
import { CONFIG } from "./config.js";

export class ApiClient {
  #baseUrl;

  constructor(baseUrl = CONFIG.API_BASE_URL) {
    this.#baseUrl = baseUrl;
  }

  async #request(endpoint, options = {}) {
    const url = `${this.#baseUrl}${endpoint}`;
    const headers = {
      "Content-Type": "application/json",
      ...options.headers,
    };

    const response = await fetch(url, { ...options, headers });
    const data = await response.json().catch(() => null);

    if (!response.ok) {
      const mensajeError = data?.detail || `Error HTTP ${response.status}`;
      throw new Error(mensajeError);
    }

    return data;
  }

  // --- Auth (auth_router.py) ---
  login(email, password) {
    return this.#request(CONFIG.ENDPOINTS.LOGIN, {
      method: "POST",
      body: JSON.stringify({ email, password }),
    });
  }

  registrarCliente(datos) {
    return this.#request(CONFIG.ENDPOINTS.REGISTRO, {
      method: "POST",
      body: JSON.stringify(datos),
    });
  }

  // --- Vehículos (vehiculos_router.py) ---
  obtenerVehiculos() {
    return this.#request(CONFIG.ENDPOINTS.VEHICULOS);
  }

  obtenerVehiculoPorId(id) {
    return this.#request(`${CONFIG.ENDPOINTS.VEHICULOS}/${id}`);
  }

  // --- Cotización, Reservas y Alquileres (operaciones_router.py / clientes_router.py) ---
  cotizarAlquiler(vehiculo_id, fecha_inicio, fecha_fin) {
    return this.#request(CONFIG.ENDPOINTS.COTIZAR, {
      method: "POST",
      body: JSON.stringify({ vehiculo_id, fecha_inicio, fecha_fin }),
    });
  }

  crearReserva(datosReserva) {
    return this.#request(CONFIG.ENDPOINTS.RESERVAS, {
      method: "POST",
      body: JSON.stringify(datosReserva),
    });
  }

  obtenerAlquileresCliente(clienteId) {
    return this.#request(
      `${CONFIG.ENDPOINTS.CLIENTES}/${clienteId}/alquileres`,
    );
  }

  // --- Facturas (facturas_router.py) ---
  obtenerFacturaPorId(id) {
    return this.#request(`${CONFIG.ENDPOINTS.FACTURAS}/${id}`);
  }
}

export const api = new ApiClient();
