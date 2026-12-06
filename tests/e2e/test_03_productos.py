"""Alta de medicamentos (Gestión › Asignaciones › Nuevo medicamento): validaciones del formulario (sin guardar nada)."""
from conftest import BASE, sin_errores


def test_formulario_vacio_no_se_envia(admin):
    admin.goto(BASE + "index.php?vista=asignaciones&medicamento=nuevo")
    admin.click("#formProducto button[type=submit]")
    admin.wait_for_timeout(500)
    assert "medicamento=nuevo" in admin.url
    assert "por corregir" in admin.inner_text("#formProducto")
    assert admin.locator("#formProducto .is-invalid").count() >= 3
    sin_errores(admin)


def test_codigo_con_letras_es_error(admin):
    admin.goto(BASE + "index.php?vista=asignaciones&medicamento=nuevo")
    admin.fill("#producto_codigo", "75AB12")
    admin.locator("#producto_codigo").blur()
    assert "Solo números" in admin.inner_text("#formProducto")


def test_codigo_repetido_por_fetch(admin):
    # Toma un código existente del selector de la pantalla de reportes
    admin.goto(BASE + "index.php?vista=reportes")
    opcion = admin.locator("#rep_producto option").nth(1).inner_text()
    codigo = opcion.split("·")[1].strip()

    admin.goto(BASE + "index.php?vista=asignaciones&medicamento=nuevo")
    with admin.expect_response(lambda r: "producto_codigo_disponible.php" in r.url) as info:
        admin.fill("#producto_codigo", codigo)
    assert info.value.json()["disponible"] is False
    admin.wait_for_function("document.getElementById('formProducto').innerText.includes('ya lo usa')")
    assert admin.locator("#producto_codigo").get_attribute("data-repetido") == "1"
