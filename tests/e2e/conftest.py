"""
tests/e2e/conftest.py — Farma Descuento
Configuración común de las pruebas de extremo a extremo con Playwright.

Variables de entorno (opcionales):
  FD_URL      dirección del sistema           (por defecto http://localhost/farmadescuento/)
  FD_USUARIO  usuario administrador de prueba (por defecto el del volcado de la base local)
  FD_CLAVE    su clave                        (por defecto la del volcado de la base local)

Las pruebas NO registran ventas, NO crean ni borran medicamentos y NO cierran
sesión (al cerrar sesión el sistema guarda el carrito pendiente del usuario).
Solo cambian el carrito de la sesión de prueba y lo dejan como estaba.
"""
import io
import os
import re

import pytest
from pypdf import PdfReader

BASE = os.environ.get("FD_URL", "http://localhost/farmadescuento/").rstrip("/") + "/"
USUARIO = os.environ.get("FD_USUARIO", "admin")
CLAVE = os.environ.get("FD_CLAVE", "Admin1234")

# Señales de que PHP imprimió un error en la página
ERRORES_PHP = re.compile(
    r"(Fatal error|Parse error|Uncaught|<b>Warning</b>|<b>Notice</b>|<b>Deprecated</b>|Warning: |Notice: )"
)


def iniciar_sesion(page, usuario=USUARIO, clave=CLAVE):
    page.goto(BASE + "login.php")
    page.fill("#usuario", usuario)
    page.fill("#contrasena", clave)
    page.click("button[type=submit]")
    page.wait_for_load_state("networkidle")


@pytest.fixture(scope="session")
def estado_sesion(browser, tmp_path_factory):
    """Inicia sesión una sola vez y guarda las cookies para el resto de pruebas."""
    ctx = browser.new_context()
    page = ctx.new_page()
    iniciar_sesion(page)
    assert "login.php" not in page.url, (
        "No se pudo iniciar sesión con el usuario de prueba (revisa FD_USUARIO / FD_CLAVE)"
    )
    ruta = tmp_path_factory.mktemp("sesion") / "estado.json"
    ctx.storage_state(path=str(ruta))
    ctx.close()
    return str(ruta)


def _preparar(page):
    page.errores_js = []
    page.on("pageerror", lambda e: page.errores_js.append(str(e)))
    return page


@pytest.fixture
def admin(browser, estado_sesion):
    """Página con la sesión del administrador de prueba."""
    ctx = browser.new_context(storage_state=estado_sesion, accept_downloads=True)
    page = _preparar(ctx.new_page())
    yield page
    ctx.close()


@pytest.fixture
def anonimo(browser):
    """Página sin sesión."""
    ctx = browser.new_context()
    page = _preparar(ctx.new_page())
    yield page
    ctx.close()


def sin_errores(page):
    """La página no muestra errores de PHP ni lanzó errores de JavaScript."""
    html = page.content()
    m = ERRORES_PHP.search(html)
    assert not m, f"Error de PHP en {page.url}: …{html[max(0, m.start() - 80):m.end() + 160]}…"
    assert not page.errores_js, f"Errores de JavaScript en {page.url}: {page.errores_js}"


def texto_pdf(cuerpo: bytes) -> str:
    """Texto de todas las páginas de un PDF."""
    lector = PdfReader(io.BytesIO(cuerpo))
    return "\n".join(p.extract_text() or "" for p in lector.pages)


def paginas_pdf(cuerpo: bytes) -> int:
    return len(PdfReader(io.BytesIO(cuerpo)).pages)
