"""
docs/generar_manual.py — Farma Descuento
Genera docs/Manual_Farma_Descuento.pdf a partir de docs/manual.md.

  - Portada con el logo, índice numerado y número de página al pie.
  - Hoja carta (8,5 x 11 pulgadas), vertical.
  - {{DIAGRAMA}} en el texto se reemplaza por docs/arquitectura.svg.

Para actualizar el manual: edita docs/manual.md y vuelve a correr
(usa el Python de las pruebas, que ya trae Playwright y Chromium):

    tests/.venv/Scripts/python.exe docs/generar_manual.py

Formato aceptado en manual.md (Markdown sencillo):
  "# " sección, "## " subsección, tablas con "|", listas "- " y "1. ",
  **negrita** y `código`.
"""
import base64
import datetime
import html
import re
from pathlib import Path

from playwright.sync_api import sync_playwright

DOCS = Path(__file__).resolve().parent
RAIZ = DOCS.parent
ORIGEN = DOCS / "manual.md"
SALIDA = DOCS / "Manual_Farma_Descuento.pdf"
LOGO = RAIZ / "img" / "logo.png"
DIAGRAMA = DOCS / "arquitectura.svg"

MESES = ["enero", "febrero", "marzo", "abril", "mayo", "junio", "julio",
         "agosto", "septiembre", "octubre", "noviembre", "diciembre"]


# ── Markdown sencillo → HTML ────────────────────────────────
def en_linea(texto: str) -> str:
    """Escapa el texto y aplica `código` y **negrita**."""
    partes = re.split(r"(`[^`]+`)", texto)
    salida = []
    for p in partes:
        if p.startswith("`") and p.endswith("`") and len(p) > 1:
            salida.append("<code>" + html.escape(p[1:-1]) + "</code>")
        else:
            t = html.escape(p)
            t = re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", t)
            salida.append(t)
    return "".join(salida)


def tabla(filas: list) -> str:
    celdas = [[c.strip() for c in f.strip().strip("|").split("|")] for f in filas]
    cab, cuerpo = celdas[0], [c for c in celdas[2:]]
    h = ["<table><thead><tr>"]
    h += ["<th>" + en_linea(c) + "</th>" for c in cab]
    h.append("</tr></thead><tbody>")
    for fila in cuerpo:
        h.append("<tr>" + "".join("<td>" + en_linea(c) + "</td>" for c in fila) + "</tr>")
    h.append("</tbody></table>")
    return "".join(h)


def convertir(md: str):
    """Devuelve (html del cuerpo, lista de secciones para el índice)."""
    lineas = md.splitlines()
    out, secciones = [], []
    n_sec = n_sub = 0
    i = 0
    while i < len(lineas):
        l = lineas[i]
        s = l.strip()
        if not s:
            i += 1
            continue
        if s.startswith("```"):
            # Bloque de código: se copia tal cual (con su sangría) hasta el ``` de cierre
            i += 1
            bloque = []
            while i < len(lineas) and not lineas[i].strip().startswith("```"):
                bloque.append(lineas[i].rstrip())
                i += 1
            i += 1
            out.append('<pre><code>' + html.escape("\n".join(bloque)) + '</code></pre>')
        elif s.startswith("## "):
            n_sub += 1
            out.append(f'<h3>{n_sec}.{n_sub} {en_linea(s[3:])}</h3>')
            i += 1
        elif s.startswith("# "):
            n_sec += 1
            n_sub = 0
            titulo = s[2:]
            secciones.append((n_sec, titulo))
            out.append(f'<h2 id="s{n_sec}"><span class="num">{n_sec}</span>{en_linea(titulo)}</h2>')
            i += 1
        elif s == "{{DIAGRAMA}}":
            svg = DIAGRAMA.read_text(encoding="utf-8")
            out.append('<figure class="diagrama">' + svg +
                       '<figcaption>Arquitectura del sistema: navegador, servidor PHP y datos</figcaption></figure>')
            i += 1
        elif s.startswith("|"):
            bloque = []
            while i < len(lineas) and lineas[i].strip().startswith("|"):
                bloque.append(lineas[i])
                i += 1
            out.append(tabla(bloque))
        elif s.startswith("- "):
            out.append("<ul>")
            while i < len(lineas) and lineas[i].strip().startswith("- "):
                out.append("<li>" + en_linea(lineas[i].strip()[2:]) + "</li>")
                i += 1
            out.append("</ul>")
        elif re.match(r"\d+\. ", s):
            out.append("<ol>")
            while i < len(lineas) and re.match(r"\d+\. ", lineas[i].strip()):
                out.append("<li>" + en_linea(re.sub(r"^\d+\. ", "", lineas[i].strip())) + "</li>")
                i += 1
            out.append("</ol>")
        else:
            parrafo = []
            while i < len(lineas) and lineas[i].strip() and not re.match(
                    r"(#|\||- |\d+\. |\{\{|```)", lineas[i].strip()):
                parrafo.append(lineas[i].strip())
                i += 1
            out.append("<p>" + en_linea(" ".join(parrafo)) + "</p>")
    return "\n".join(out), secciones


# ── Página completa ─────────────────────────────────────────
CSS = """
@page { size: Letter; margin: 20mm 18mm 20mm 18mm; }
* { box-sizing: border-box; }
body { font-family: 'Segoe UI', Helvetica, Arial, sans-serif; color: #0F172A;
       font-size: 10pt; line-height: 1.5; margin: 0; }
.portada { height: 235mm; display: flex; flex-direction: column; justify-content: space-between;
           page-break-after: always; }
.portada .banda { background: #1E3A8A; color: #fff; padding: 28mm 14mm 14mm; border-bottom: 3mm solid #F5C400; }
.portada img { height: 22mm; margin-bottom: 8mm; background: #fff; border-radius: 3mm; padding: 2mm; }
.portada h1 { font-size: 30pt; margin: 0 0 3mm; line-height: 1.1; }
.portada .sub { font-size: 14pt; color: #BFDBFE; margin: 0; }
.portada .datos { padding: 0 2mm; color: #475569; font-size: 10pt; }
.portada .datos strong { color: #0F172A; }
.indice { page-break-after: always; }
.indice h2 { border: 0; }
.indice ol { columns: 2; column-gap: 10mm; padding-left: 6mm; }
.indice li { margin: 1.5mm 0; break-inside: avoid; }
h2 { font-size: 15pt; color: #1E3A8A; margin: 9mm 0 3mm; padding-bottom: 2mm;
     border-bottom: 1.2pt solid #DBEAFE; break-after: avoid; display: flex; align-items: center; gap: 3mm; }
h2 .num { background: #1E3A8A; color: #fff; font-size: 10pt; border-radius: 50%;
          width: 7mm; height: 7mm; display: inline-flex; align-items: center; justify-content: center; flex: none; }
h3 { font-size: 11.5pt; color: #1E3A8A; margin: 5mm 0 2mm; break-after: avoid; }
p { margin: 0 0 2.5mm; }
ul, ol { margin: 0 0 3mm; padding-left: 6mm; }
li { margin-bottom: 1mm; }
code { font-family: Consolas, 'Courier New', monospace; font-size: 8.6pt; background: #F1F5F9;
       padding: 0.2mm 1mm; border-radius: 1mm; color: #1E3A8A; }
table { width: 100%; border-collapse: collapse; margin: 1mm 0 4mm; font-size: 8.8pt; }
thead { display: table-header-group; }
th { background: #1E3A8A; color: #fff; text-align: left; padding: 1.6mm 2mm; font-weight: 600; }
td { padding: 1.4mm 2mm; border-bottom: 0.5pt solid #E2E8F0; vertical-align: top; }
tr { break-inside: avoid; }
tbody tr:nth-child(even) td { background: #F8FAFC; }
th code { background: transparent; color: #fff; }
figure.diagrama { margin: 2mm 0 4mm; break-inside: avoid; }
figure.diagrama svg { display: block; width: 82%; height: auto; margin: 0 auto; }
figcaption { font-size: 8.5pt; color: #64748B; text-align: center; margin-top: 1mm; }
pre { background: #0F172A; color: #E2E8F0; border-radius: 2mm; padding: 2.5mm 3.5mm; margin: 1mm 0 4mm;
      font-size: 8.2pt; line-height: 1.45; white-space: pre-wrap; word-break: break-word; break-inside: avoid; }
pre code { background: transparent; color: inherit; padding: 0; font-size: inherit; }
"""

PIE = """
<div style="font-size:7.5pt;color:#64748B;width:100%;padding:0 18mm;display:flex;justify-content:space-between;
            font-family:'Segoe UI',Helvetica,Arial,sans-serif">
  <span>Farma Descuento · {pie}</span>
  <span>Página <span class="pageNumber"></span> de <span class="totalPages"></span></span>
</div>
"""

# Textos de la portada y el pie (se cambian con los parámetros, ver main())
DOC = {
    "subtitulo": "Manual completo del sistema",
    "pie": "Manual del sistema",
    "contenido": ("funciones, pantallas, reglas, inventario y traslados, ventas, reportes PDF, configuración "
                  "fiscal, base de datos, seguridad, instalación (XAMPP y Docker) y limitaciones conocidas."),
}


def pagina_html(cuerpo: str, secciones: list) -> str:
    hoy = datetime.date.today()
    fecha = f"{hoy.day} de {MESES[hoy.month - 1]} de {hoy.year}"
    logo = ""
    if LOGO.exists():
        logo = '<img src="data:image/png;base64,' + base64.b64encode(LOGO.read_bytes()).decode() + '" alt="">'
    indice = "".join(f"<li>{en_linea(t)}</li>" for _, t in secciones)
    return f"""<!doctype html><html lang="es"><head><meta charset="utf-8">
<title>Farma Descuento · {html.escape(DOC["pie"])}</title><style>{CSS}</style></head><body>
<section class="portada">
  <div class="banda">{logo}
    <h1>Farma Descuento</h1>
    <p class="sub">{html.escape(DOC["subtitulo"])}</p>
  </div>
  <div class="datos">
    <p><strong>Contenido:</strong> {html.escape(DOC["contenido"])}</p>
    <p><strong>Generado:</strong> {fecha}</p>
  </div>
</section>
<section class="indice"><h2>Índice</h2><ol>{indice}</ol></section>
{cuerpo}
</body></html>"""


def main():
    # Sin parámetros genera el manual. Para otro documento:
    #   generar_manual.py --origen docs/otro.md --salida docs/Otro.pdf
    #                     --subtitulo "..." --pie "..." --contenido "..."
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument("--origen", default=str(ORIGEN))
    ap.add_argument("--salida", default=str(SALIDA))
    for clave in DOC:
        ap.add_argument("--" + clave, default=DOC[clave])
    args = ap.parse_args()
    for clave in DOC:
        DOC[clave] = getattr(args, clave)
    origen, salida = Path(args.origen), Path(args.salida)

    cuerpo, secciones = convertir(origen.read_text(encoding="utf-8"))
    contenido = pagina_html(cuerpo, secciones)
    salida.with_suffix(".html").write_text(contenido, encoding="utf-8")
    with sync_playwright() as p:
        navegador = p.chromium.launch()
        pagina = navegador.new_page()
        pagina.set_content(contenido, wait_until="load")
        pagina.pdf(path=str(salida), format="Letter", print_background=True,
                   display_header_footer=True, header_template="<div></div>",
                   footer_template=PIE.replace("{pie}", html.escape(DOC["pie"])),
                   margin={"top": "20mm", "bottom": "20mm", "left": "18mm", "right": "18mm"})
        navegador.close()
    print(f"PDF generado: {salida} ({len(secciones)} secciones)")


if __name__ == "__main__":
    main()
