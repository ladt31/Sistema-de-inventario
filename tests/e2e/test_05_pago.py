"""Pantalla de cobro: no registra la venta si faltan datos (no se registra ninguna venta)."""
import pytest

from conftest import BASE, sin_errores


def _abrir_pago(page):
    page.goto(BASE + "index.php?vista=pago")
    if "vista=pago" not in page.url:
        pytest.skip("El carrito está vacío: no hay nada que cobrar")


def test_procesar_venta_sin_datos_no_registra(admin):
    _abrir_pago(admin)
    admin.click("#btn_procesar")
    admin.wait_for_timeout(600)
    assert "vista=pago" in admin.url
    estado = admin.inner_text("#cobro_estado")
    assert "NO se ha registrado" in estado
    assert "forma de pago" in estado
    sin_errores(admin)


def test_cedula_invalida_se_senala(admin):
    _abrir_pago(admin)
    admin.fill("#cliente_documento", "ABC")
    admin.fill("#cliente_nombre", "Cliente de prueba")
    assert "cédula o RIF válido" in admin.inner_text("#cobro_estado")
