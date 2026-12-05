# Rent a Car

Aplicación web de gestión de alquiler de vehículos, desarrollada como proyecto final de la asignatura **Paradigmas de Programación**.

## Tecnologías

- **Backend:** Python, FastAPI y SQLite.
- **Portal administrativo:** PHP.
- **Portal del cliente:** JavaScript, HTML y CSS.

## Arquitectura

El sistema está organizado en tres componentes:

- `backend-fastapi/`: API REST y lógica del sistema.
- `admin-portal-php/`: interfaz para la administración.
- `client-portal-js/`: interfaz para los clientes.
- `docs/`: documentación y diagramas del proyecto.

Los portales se comunican con el backend mediante solicitudes HTTP.

## Diagramas

Los diagramas del sistema se encuentran en la carpeta [`docs/`](docs/):

- [Diagrama de clases](docs/diagrama_de_clases.svg)
- [Diagrama de base de datos](docs/diagrama_de_base_de_datos.svg)

## Manuales

Los manuales de usuarios se encuentran en la carpeta [`docs/`](docs/):

- [Manual de clientes](docs/Manual%20de%20Usuario%20JS.pdf)
- [Manual de administradores](docs/Manual%20de%20Usuario%20PHP.pdf)

## Instalación y ejecución

### Requisitos previos

Antes de ejecutar el proyecto, es necesario tener instalado:

- [Python](https://www.python.org/downloads/) 3.10 o superior.
- [PHP](https://www.php.net/downloads.php) 8 o superior.
- [Git](https://git-scm.com/downloads).
- Un navegador web moderno.

Se recomienda verificar que Python, PHP y Git estén disponibles desde la terminal:

```bash
python --version
php --version
git --version
```

### 1. Descargar el proyecto

Clonar el repositorio desde GitHub:

```bash
git clone https://github.com/nonato-coo/rent-a-car.git
```

Ingresar a la carpeta del proyecto:

```bash
cd rent-a-car
```

### 2. Configurar y ejecutar el backend

Ingresar a la carpeta del backend:

```bash
cd backend-fastapi
```

Crear un entorno virtual de Python:

```bash
python -m venv venv
```

Activar el entorno virtual.

**Windows:**

```bash
venv\Scripts\activate
```

**Linux o macOS:**

```bash
source venv/bin/activate
```

Instalar las dependencias:

```bash
pip install -r requirements.txt
```

Iniciar el servidor:

```bash
uvicorn main:app --reload
```

El backend estará disponible en:

http://127.0.0.1:8000

La documentación interactiva de la API se encuentra en:

http://127.0.0.1:8000/docs

La base de datos SQLite se inicializa automáticamente al iniciar el backend.

### 3. Cargar los datos de prueba

Con el entorno virtual activado, abrir una segunda terminal y ejecutar:

```bash
cd rent-a-car/backend-fastapi
```

Activar el entorno virtual si es necesario e insertar los datos de demostración:

```bash
python seed.py
```

Este proceso agrega usuarios y vehículos de prueba sin duplicar los registros existentes.

### 4. Ejecutar el portal administrativo

Abrir una nueva terminal e ingresar a:

```bash
cd rent-a-car/admin-portal-php
```

Verificar que el archivo `config.php` tenga configurada la dirección correcta del backend:

```php
define('API_BASE_URL', 'http://127.0.0.1:8000');
```

Iniciar el servidor PHP:

```bash
php -S localhost:8080
```

Abrir el portal administrativo en el navegador:

http://localhost:8080

### 5. Ejecutar el portal del cliente

Abrir otra terminal e ingresar a:

```bash
cd rent-a-car/client-portal-js
```

Verificar que el archivo `js/config.js` tenga configurada la dirección del backend:

```javascript
API_BASE_URL: "http://127.0.0.1:8000",
```

Iniciar un servidor web local:

```bash
python -m http.server 3000
```

Abrir el portal del cliente:

http://localhost:3000

### Orden de ejecución

Para utilizar el sistema correctamente, mantener abiertos los tres servidores:

1. Backend FastAPI: puerto `8000`.
2. Portal administrativo PHP: puerto `8080`.
3. Portal del cliente: puerto `3000`.

Los portales requieren que el backend esté funcionando para consultar y administrar la información.

## Datos de acceso de prueba

| Tipo          | Usuario          | Contraseña |
| ------------- | ---------------- | ---------- |
| Administrador | ana@rentacar.com | admin123   |
| Cliente       | juan@gmail.com   | cliente123 |

## Integrantes

| Integrante                    | Responsabilidad               |
| ----------------------------- | ----------------------------- |
| Axel Javier Rodas Salgado     | Backend y API FastAPI         |
| Fharen Margarita Vasquez Meza | Portal administrativo PHP     |
| Kenneth David Rodríguez Pavón | Portal de clientes JavaScript |

## Asignatura

**Paradigmas de Programación**  
Docente: Ing. Ricardo Toro  
Facultad de Ingeniería en Sistemas  
Universidad Nacional Autónoma de Honduras (UNAH)

05/12/2026
