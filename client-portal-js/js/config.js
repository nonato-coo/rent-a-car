// js/config.js
export const CONFIG = Object.freeze({
  API_BASE_URL: "http://127.0.0.1:8000",

  ENDPOINTS: {
    LOGIN: "/login",
    REGISTRO: "/registro",
    CLIENTES: "/clientes",
    VEHICULOS: "/vehiculos",
    COTIZAR: "/cotizar",
    RESERVAS: "/reservas",
    ALQUILERES: "/alquileres",
    FACTURAS: "/facturas",
  },

  IMPUESTO_TASA: 0.13,
  SIMBOLO_MONEDA: "$",
});
