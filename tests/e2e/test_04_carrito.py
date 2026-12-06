"""Carrito: «Agregar» sin duplicados, validación de formato y validación de stock por AJAX."""
import re

import pytest

from conftest import BASE, sin_errores

SERVICIO = BASE + "php/carrito_stock_disponible.php"


def _cantidades(page):
    """{id: cantidad} del carrito actual."""
    page.goto(BASE + "index.php?vista=carrito")
    datos = {}
    for inp in page.locator('input[name^="cantidades["]').all():
        pid = int(re.search(r"\[(\d+)\]", inp.get_attribute("name")).group(1))
        datos[pid] = int(inp.input_value())
    return datos


def _stock(page, pid):
    return page.request.get(SERVICIO, params={"id": pid, "cantidad": 1}).json()["stock"]


def _fila(page, pid):
    return page.locator(f'input[name="cantidades[{pid}]"]')


def _celda(page, pid):
    return page.locator(f'td:has(input[name="cantidades[{pid}]"])')


def _esperar_texto(page, pid, texto):
    page.wait_for_function(
        "([pid, t]) => document.querySelector(`td:has(input[name=\"cantidades[${pid}]\"])`).innerText.includes(t)",
        arg=[pid, texto])


@pytest.fixture
def con_producto(admin):
    """Asegura un medicamento con stock en el carrito y devuelve (page, id, cantidad, stock)."""
    for pid, q in _cantidades(admin).items():
        s = _stock(admin, pid)
        if s > q + 1:
            return admin, pid, q, s
    admin.goto(BASE + "index.php?vista=productos")
    form = admin.locator('form[action$="carrito_agregar.php"]:has(button:not([disabled]))').first
    pid = int(form.locator('input[name="producto_id"]').get_attribute("value"))
    with admin.expect_navigation():
        form.locator("button").click()
    return admin, pid, _cantidades(admin)[pid], _stock(admin, pid)


def test_doble_clic_en_agregar_suma_una_sola_unidad(admin):
    admin.goto(BASE + "index.php?vista=productos")
    form = admin.locator('form[action$="carrito_agregar.php"]:has(button:not([disabled]))').first
    pid = int(form.locator('input[name="producto_id"]').get_attribute("value"))
    antes = _cantidades(admin).get(pid, 0)

    admin.goto(BASE + "index.php?vista=productos")
    form = admin.locator(
        f'form[action$="carrito_agregar.php"]:has(input[name="producto_id"][value="{pid}"])').first
    with admin.expect_navigation():
        form.locator("button").dblclick()
    despues = _cantidades(admin).get(pid, 0)
    assert despues == antes + 1, f"Se esperaba {antes + 1} y hay {despues}"

    # Se deja el carrito como estaba
    if antes == 0:
        admin.goto(BASE + f"php/carrito_eliminar.php?id={pid}")
    else:
        _fila(admin, pid).fill(str(antes))
        with admin.expect_navigation():
            _fila(admin, pid).press("Enter")
    assert _cantidades(admin).get(pid, 0) == antes


def test_stock_se_verifica_por_ajax_al_abrir(con_producto):
    page, pid, cant, stock = con_producto
    with page.expect_response(
            lambda r: "carrito_stock_disponible.php" in r.url and f"id={pid}&" in r.url) as info:
        page.goto(BASE + "index.php?vista=carrito")
    assert info.value.status == 200 and info.value.json()["stock"] == stock
    page.wait_for_function(
        "pid => { const t = document.querySelector(`td:has(input[name=\"cantidades[${pid}]\"])`).innerText;"
        " return t.includes('Stock disponible') || t.includes('Te llevas todo'); }", arg=pid)
    sin_errores(page)


@pytest.mark.parametrize("valor,mensaje", [
    ("0", "mínima es 1"),
    ("05", "sin ceros a la izquierda"),
    ("2.5", "Solo números enteros"),
    ("12345", "Máximo 9999"),
])
def test_formato_invalido_no_guarda(con_producto, valor, mensaje):
    page, pid, cant, _ = con_producto
    page.goto(BASE + "index.php?vista=carrito")
    campo = _fila(page, pid)
    campo.fill(valor)
    assert mensaje in _celda(page, pid).inner_text()
    assert "is-invalid" in campo.get_attribute("class")
    campo.press("Enter")
    page.wait_for_timeout(1200)
    assert page.locator(".alert-success").count() == 0
    assert _cantidades(page)[pid] == cant, "La cantidad inválida se guardó"


def test_cantidad_inusual_solo_avisa(con_producto):
    page, pid, *_ = con_producto
    page.goto(BASE + "index.php?vista=carrito")
    _fila(page, pid).fill("150")
    assert "Cantidad inusual" in _celda(page, pid).inner_text()
    assert "fd-campo-aviso" in _fila(page, pid).get_attribute("class")


def test_mas_que_el_stock_bloquea_guardar_y_pagar(con_producto):
    page, pid, cant, stock = con_producto
    if stock + 1 > 9999:
        pytest.skip("El stock del medicamento supera el máximo de formato")
    page.goto(BASE + "index.php?vista=carrito")
    page.wait_for_load_state("networkidle")
    total_antes = page.inner_text("#total_usd_label")
    with page.expect_response(
            lambda r: "carrito_stock_disponible.php" in r.url and f"cantidad={stock + 1}" in r.url) as info:
        _fila(page, pid).fill(str(stock + 1))
    assert info.value.json()["disponible"] is False
    _esperar_texto(page, pid, f"Solo hay {stock}" if stock > 0 else "Agotado")
    assert _fila(page, pid).get_attribute("data-sin-stock") == "1"
    assert page.inner_text("#total_usd_label") == total_antes, "La vista previa usó una cantidad sin stock"

    _fila(page, pid).press("Enter")
    page.wait_for_timeout(1200)
    assert "vista=carrito" in page.url and page.locator(".alert-success").count() == 0

    page.click("#btn-pagar")
    page.wait_for_timeout(1200)
    assert "vista=carrito" in page.url, "«Pagar» dejó pasar una cantidad sin stock"
    assert "por corregir" in page.inner_text("#carrito-aviso")
    assert _cantidades(page)[pid] == cant


def test_cantidad_valida_se_guarda(con_producto):
    page, pid, cant, stock = con_producto
    page.goto(BASE + "index.php?vista=carrito")
    nueva = cant + 1
    _fila(page, pid).fill(str(nueva))
    with page.expect_navigation():
        _fila(page, pid).press("Enter")
    assert "Carrito actualizado" in page.inner_text("main")
    assert _cantidades(page)[pid] == nueva
    # Se deja como estaba
    _fila(page, pid).fill(str(cant))
    with page.expect_navigation():
        _fila(page, pid).press("Enter")
    assert _cantidades(page)[pid] == cant


def test_pagar_con_datos_validos_abre_el_cobro(con_producto):
    page, *_ = con_producto
    page.goto(BASE + "index.php?vista=carrito")
    page.wait_for_load_state("networkidle")
    with page.expect_navigation():
        page.click("#btn-pagar")
    assert "vista=pago" in page.url
    assert "Cobrar venta" in page.inner_text("h1")
    sin_errores(page)


@pytest.mark.parametrize("params,estado", [
    ({"id": "1", "cantidad": "0"}, 422),
    ({"id": "1", "cantidad": "05"}, 422),
    ({"id": "1", "cantidad": "2.5"}, 422),
    ({"id": "1", "cantidad": "10000"}, 422),
    ({"id": "abc", "cantidad": "1"}, 422),
    ({"id": "999999", "cantidad": "1"}, 404),
])
def test_servicio_de_stock_valida_en_el_servidor(admin, params, estado):
    r = admin.request.get(SERVICIO, params=params)
    assert r.status == estado
    assert "error" in r.json()


def test_servicio_de_stock_solo_acepta_get(admin):
    assert admin.request.post(SERVICIO + "?id=1&cantidad=1").status == 405


def test_servicio_de_stock_responde_disponibilidad(con_producto):
    page, pid, _, stock = con_producto
    ok = page.request.get(SERVICIO, params={"id": pid, "cantidad": max(1, min(stock, 9999))}).json()
    assert ok["disponible"] is (stock >= 1) and ok["stock"] == stock and ok["nombre"]
    if stock + 1 <= 9999:
        assert page.request.get(SERVICIO, params={"id": pid, "cantidad": stock + 1}).json()["disponible"] is False
