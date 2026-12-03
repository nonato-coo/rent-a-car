// js/auth.js

export class Sesion {
  #storageKey;

  constructor(storageKey = "rentacar_cliente_sesion") {
    this.#storageKey = storageKey;
  }

  iniciar(datosCliente) {
    localStorage.setItem(this.#storageKey, JSON.stringify(datosCliente));
  }

  obtenerUsuario() {
    const raw = localStorage.getItem(this.#storageKey);
    return raw ? JSON.parse(raw) : null;
  }

  estaAutenticado() {
    return this.obtenerUsuario() !== null;
  }

  cerrar(paginaRedireccion = "login.html") {
    localStorage.removeItem(this.#storageKey);
    window.location.href = paginaRedireccion;
  }

  // Protege páginas privadas redirigiendo si no hay sesión activa
  requerirAutenticacion(paginaLogin = "login.html") {
    if (!this.estaAutenticado()) {
      window.location.href = paginaLogin;
      return false;
    }
    return true;
  }
}

export const sesion = new Sesion();
