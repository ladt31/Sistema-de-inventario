# Pruebas de extremo a extremo (Playwright) — Farma Descuento

Prueban el sistema en un navegador real (Chromium) contra el XAMPP local:
acceso, todas las pantallas, validaciones de productos, carrito (formato y
stock por AJAX), pantalla de cobro y los reportes PDF.

La carpeta `tests/` está bloqueada para la web con `tests/.htaccess`.

## Qué NO hacen

- No registran ventas, no crean ni borran medicamentos, no cambian usuarios.
- No cierran sesión: al cerrar sesión el sistema guarda el carrito pendiente.
- Cambian el carrito de la sesión de prueba y lo dejan como estaba.
- `test_99_login_fallido.py` registra **un** intento de login fallido. El
  sistema bloquea la IP tras 5 fallidos en 15 minutos: no corras la suite
  completa más de 4 veces seguidas en 15 minutos (o sáltalo, ver abajo).

## Instalar (una sola vez)

```bash
cd C:/xampp/htdocs/farmadescuento/tests
python -m venv .venv
.venv/Scripts/python.exe -m pip install playwright pytest pytest-playwright pypdf
.venv/Scripts/python.exe -m playwright install chromium
```

## Correr

Con Apache y MySQL encendidos en XAMPP:

```bash
cd C:/xampp/htdocs/farmadescuento/tests
.venv/Scripts/python.exe -m pytest
```

- Ver el navegador mientras prueba: `.venv/Scripts/python.exe -m pytest --headed --slowmo 300`
- Solo los reportes: `.venv/Scripts/python.exe -m pytest e2e/test_06_reportes.py`
- Sin el login fallido: `.venv/Scripts/python.exe -m pytest -m "not login_fallido"`

## Configuración

Por defecto usan `http://localhost/farmadescuento/` y el administrador del
volcado de la base local. Para otro entorno:

| Variable     | Para qué                      |
|--------------|-------------------------------|
| `FD_URL`     | Dirección del sistema         |
| `FD_USUARIO` | Usuario administrador         |
| `FD_CLAVE`   | Su clave                      |

## Archivos

| Archivo | Qué prueba |
|---------|------------|
| `e2e/conftest.py` | Inicio de sesión compartido, detección de errores de PHP y de JavaScript, lectura de PDF |
| `e2e/test_01_acceso.py` | Login, páginas y PDF protegidos, servicios JSON sin sesión (401) |
| `e2e/test_02_navegacion.py` | Las 12 pantallas cargan sin errores; menú Gestión → Reportes PDF |
| `e2e/test_03_productos.py` | Formulario vacío no se envía, código con letras, código repetido por fetch |
| `e2e/test_04_carrito.py` | Doble clic en «Agregar», stock por AJAX, formato, «Pagar» bloqueado, guardar, servicio de stock |
| `e2e/test_05_pago.py` | «Procesar venta» sin datos no registra nada; cédula inválida |
| `e2e/test_06_reportes.py` | Los tres reportes PDF: contenido, sin precios, 404, descargas |
| `e2e/test_99_login_fallido.py` | Clave incorrecta muestra el error |
