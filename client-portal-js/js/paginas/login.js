// js/paginas/login.js
import { api } from "../api.js";
import { sesion } from "../auth.js";

if (sesion.estaAutenticado()) {
  window.location.href = "index.html";
}

const alertaAuth = document.getElementById("alerta-auth");
const formLogin = document.getElementById("form-login");
const formRegistro = document.getElementById("form-registro");

function mostrarAlerta(mensaje, tipo = "danger") {
  alertaAuth.innerHTML = `<div class="alert alert-${tipo} py-2 small">${mensaje}</div>`;
}

formLogin.addEventListener("submit", async (e) => {
  e.preventDefault();
  const email = document.getElementById("login-correo").value.trim();
  const password = document.getElementById("login-password").value;

  try {
    const respuesta = await api.login(email, password);
    const usuario = respuesta.usuario || respuesta;
    sesion.iniciar(usuario);
    window.location.href = "index.html";
  } catch (error) {
    mostrarAlerta(error.message);
  }
});

formRegistro.addEventListener("submit", async (e) => {
  e.preventDefault();
  const payload = {
    nombre: document.getElementById("reg-nombre").value.trim(),
    email: document.getElementById("reg-correo").value.trim(),
    password: document.getElementById("reg-password").value,
    telefono: document.getElementById("reg-telefono").value.trim(),
    direccion: document.getElementById("reg-direccion").value.trim(),
  };

  try {
    const respuesta = await api.registrarCliente(payload);
    const clienteCreado = respuesta.usuario || respuesta.cliente || respuesta;
    sesion.iniciar(clienteCreado);
    window.location.href = "index.html";
  } catch (error) {
    mostrarAlerta(error.message);
  }
});
