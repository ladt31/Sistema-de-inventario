"""Acceso: inicio de sesión y páginas protegidas."""
from conftest import BASE, iniciar_sesion, sin_errores


def test_login_carga(anonimo):
    anonimo.goto(BASE + "login.php")
    assert anonimo.locator("#usuario").is_visible()
    assert anonimo.locator("#contrasena").is_visible()
    sin_errores(anonimo)


def test_login_correcto_lleva_al_panel(anonimo):
    iniciar_sesion(anonimo)
    assert "index.php" in anonimo.url
    assert anonimo.locator(".fd-navbar").count() == 1
    sin_errores(anonimo)


def test_vista_protegida_sin_sesion_redirige(anonimo):
    anonimo.goto(BASE + "index.php?vista=reportes")
    assert "login.php" in anonimo.url


def test_reportes_pdf_sin_sesion_redirigen_al_login(anonimo):
    for ruta in ["php/reporte_almacen_pdf.php", "php/reporte_departamentos_pdf.php",
                 "php/reporte_producto_pdf.php?id=1"]:
        r = anonimo.request.get(BASE + ruta, max_redirects=0)
        assert r.status == 302, ruta
        assert "login.php" in r.headers.get("location", ""), ruta


def test_servicios_json_sin_sesion_responden_401(anonimo):
    for ruta in ["php/carrito_stock_disponible.php?id=1&cantidad=1",
                 "php/producto_codigo_disponible.php?codigo=123&id=0"]:
        r = anonimo.request.get(BASE + ruta)
        assert r.status == 401, ruta
        assert "error" in r.json()
