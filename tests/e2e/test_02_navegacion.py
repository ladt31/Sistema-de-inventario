"""Navegación: todas las pantallas del sistema cargan sin errores."""
import pytest

from conftest import BASE, sin_errores

VISTAS = [
    ("index.php?vista=inicio", None),
    ("index.php?vista=productos", None),
    ("index.php?vista=producto_form", None),
    ("index.php?vista=carrito", "Carrito de Compras"),
    ("index.php?vista=ventas_listado", None),
    ("index.php?vista=stock_bajo", None),
    ("index.php?vista=user_list&pagina=1", None),
    ("index.php?vista=tasacion", None),
    ("index.php?vista=categorias", None),
    ("index.php?vista=asignaciones", None),
    ("index.php?vista=reportes", "Reportes de inventario"),
    ("modulo/index.php", None),
]


@pytest.mark.parametrize("ruta,texto", VISTAS, ids=[v[0] for v in VISTAS])
def test_vista_carga(admin, ruta, texto):
    resp = admin.goto(BASE + ruta)
    assert resp.status < 400, f"{ruta} respondió {resp.status}"
    assert "login.php" not in admin.url, f"{ruta} pidió iniciar sesión"
    assert "acceso=denegado" not in admin.url, f"{ruta} negó el acceso al administrador"
    if texto:
        assert texto in admin.inner_text("body")
    admin.wait_for_load_state("networkidle")
    sin_errores(admin)


def test_menu_gestion_tiene_reportes(admin):
    admin.goto(BASE + "index.php?vista=inicio")
    admin.click("#navGestion")
    enlace = admin.locator('.dropdown-menu a[href="index.php?vista=reportes"]')
    assert enlace.is_visible()
    enlace.click()
    admin.wait_for_url("**vista=reportes")
    assert "Reportes de inventario" in admin.inner_text("h1")
