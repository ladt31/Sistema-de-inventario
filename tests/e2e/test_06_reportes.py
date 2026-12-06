"""Reportes PDF: almacén, departamentos y ficha de stock por medicamento."""
import re

from conftest import BASE, paginas_pdf, sin_errores, texto_pdf

# Cualquier rastro de precio: "$5", "Bs.", "USD" o la palabra precio (salvo "sin precios" del pie)
PRECIO = re.compile(r"(\$\s?\d|Bs\.|USD|[Pp]recio(?!s\b))")


def _pdf(page, ruta):
    r = page.request.get(BASE + ruta)
    assert r.status == 200, f"{ruta} respondió {r.status}: {r.text()[:200]}"
    assert r.headers["content-type"] == "application/pdf", ruta
    cuerpo = r.body()
    assert cuerpo.startswith(b"%PDF-1.4") and cuerpo.rstrip().endswith(b"%%EOF"), ruta
    return cuerpo, texto_pdf(cuerpo)


def _sin_precios(texto, ruta):
    m = PRECIO.search(texto)
    assert not m, f"{ruta} muestra precios: …{texto[max(0, m.start() - 40):m.end() + 40]}…"


def _datos_pantalla(page):
    page.goto(BASE + "index.php?vista=reportes")
    productos = []
    for op in page.locator("#rep_producto option").all()[1:]:
        partes = [p.strip() for p in op.inner_text().split("·")]
        productos.append({"id": op.get_attribute("value"), "codigo": partes[1],
                          "stock": int(partes[2].split()[0])})
    deps = []
    for fila in page.locator("#rep-tabla-departamentos tbody tr").all():
        c = [t.strip() for t in fila.locator("td").all_inner_texts()]
        if len(c) >= 4:
            deps.append({"codigo": c[0], "nombre": c[1], "medicamentos": int(c[2]), "unidades": c[3]})
    total = page.inner_text("#rep-total-unidades")
    return productos, deps, total


def test_pantalla_de_reportes(admin):
    admin.goto(BASE + "index.php?vista=reportes")
    for sel in ["#rep-almacen", "#rep-departamentos", "#rep-producto", "#rep-tabla-departamentos"]:
        assert admin.locator(sel).is_visible(), sel
    assert admin.locator('a[data-reporte="almacen"]').get_attribute("target") == "_blank"
    sin_errores(admin)


def test_reporte_almacen(admin):
    productos, _, total = _datos_pantalla(admin)
    cuerpo, texto = _pdf(admin, "php/reporte_almacen_pdf.php")
    assert "Reporte del almacén" in texto and "Inventario del almacén" in texto
    assert "Página 1 de " + str(paginas_pdf(cuerpo)) in texto
    for p in productos:
        assert p["codigo"] in texto, f"Falta el código {p['codigo']} en el reporte del almacén"
    assert total in texto, f"El total de unidades {total} no coincide con la pantalla"
    _sin_precios(texto, "almacén")


def test_reporte_almacen_solo_por_reponer(admin):
    _, texto = _pdf(admin, "php/reporte_almacen_pdf.php?filtro=bajo")
    assert "Medicamentos por reponer" in texto
    assert "Disponible" not in texto, "El filtro dejó pasar medicamentos con stock suficiente"
    _sin_precios(texto, "almacén (por reponer)")


def test_reporte_departamentos_completo(admin):
    _, deps, _ = _datos_pantalla(admin)
    assert deps, "No hay departamentos activos para probar"
    _, texto = _pdf(admin, "php/reporte_departamentos_pdf.php")
    assert "Reporte por departamentos" in texto and "Resumen" in texto
    for d in deps:
        assert d["nombre"] in texto, f"Falta el departamento {d['nombre']}"
        assert f"{d['unidades']} unidades" in texto, f"Unidades de {d['nombre']} no coinciden con la pantalla"
        if d["medicamentos"] == 0:
            assert "no tiene medicamentos asignados" in texto
    _sin_precios(texto, "departamentos")


def test_reporte_de_un_departamento(admin):
    _, deps, _ = _datos_pantalla(admin)
    dep = max(deps, key=lambda d: d["medicamentos"])
    valor = admin.locator("#rep_dep option", has_text=dep["nombre"]).get_attribute("value")
    _, texto = _pdf(admin, f"php/reporte_departamentos_pdf.php?dep={valor}")
    assert "Departamento: " + dep["nombre"] in texto
    assert f"{dep['unidades']} unidades" in texto
    for otro in deps:
        if otro["nombre"] != dep["nombre"]:
            assert otro["nombre"] not in texto, f"El reporte de {dep['nombre']} incluye {otro['nombre']}"
    assert "Resumen" not in texto
    _sin_precios(texto, "un departamento")


def test_departamento_inexistente_responde_404(admin):
    assert admin.request.get(BASE + "php/reporte_departamentos_pdf.php?dep=999999").status == 404


def test_ficha_de_cada_medicamento(admin):
    productos, _, _ = _datos_pantalla(admin)
    assert productos, "No hay medicamentos para probar"
    for p in productos:
        _, texto = _pdf(admin, f"php/reporte_producto_pdf.php?id={p['id']}")
        assert "Ficha de stock" in texto and p["codigo"] in texto
        assert "Lotes del medicamento" in texto and "Últimos movimientos" in texto
        _sin_precios(texto, f"ficha {p['codigo']}")


def test_ficha_inexistente_responde_404(admin):
    assert admin.request.get(BASE + "php/reporte_producto_pdf.php?id=999999").status == 404
    assert admin.request.get(BASE + "php/reporte_producto_pdf.php?id=abc").status == 404


def test_boton_descargar_entrega_un_pdf(admin):
    admin.goto(BASE + "index.php?vista=reportes")
    with admin.expect_download() as info:
        admin.click('#rep-almacen a[href*="descargar=1"]')
    nombre = info.value.suggested_filename
    assert nombre.startswith("reporte_almacen_") and nombre.endswith(".pdf")
    with open(info.value.path(), "rb") as f:
        assert f.read(8) == b"%PDF-1.4"


def test_descargar_por_departamento_desde_el_formulario(admin):
    admin.goto(BASE + "index.php?vista=reportes")
    with admin.expect_download() as info:
        admin.click('#rep-departamentos button[name="descargar"]')
    assert info.value.suggested_filename.startswith("reporte_departamentos_")


def test_ficha_sin_elegir_medicamento_avisa(admin):
    admin.goto(BASE + "index.php?vista=reportes")
    antes = len(admin.context.pages)
    admin.click('#rep-producto button[type="submit"]:not([name])')
    admin.wait_for_timeout(500)
    assert len(admin.context.pages) == antes, "Se abrió la ficha sin elegir medicamento"
    assert "is-invalid" in admin.get_attribute("#rep_producto", "class")
