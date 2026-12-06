# Dónde están los PDF de productos

Los reportes en PDF de los productos (medicamentos) están en una sola pantalla:

| Dato | Valor |
| --- | --- |
| Menú | **Gestión › Reportes PDF** |
| Dirección | `index.php?vista=reportes` |
| Archivo de la pantalla | `vistas/reportes.php` |
| Quién la ve | Administrador y agregador (el cliente no) |
| Qué contiene | Tres tarjetas: **Reporte del almacén**, **Reporte por departamentos** y **Ficha de stock por medicamento**, más una tabla "Stock por departamento" con un botón PDF por fila |

Cada tarjeta tiene dos botones: **Ver PDF** (lo abre en una pestaña nueva) y **Descargar** (lo guarda como archivo). El reporte del almacén tiene además **Solo por reponer**.

Hay un cuarto PDF que no es de productos sino de ventas: el **reporte fiscal de ventas**. Está en **Ventas › Historial de ventas**, recuadro de la derecha, y lo genera `php/reporte_ventas_pdf.php`. Usa el mismo motor de PDF, así que todo lo que se explica aquí sobre cómo modificar un PDF también sirve para él.

Los reportes de productos **no muestran precios**: son documentos de inventario (cuántas unidades hay y dónde). Es una decisión de diseño, no un error.

# Cómo funciona por dentro

## El recorrido de un PDF

1. El usuario pulsa **Ver PDF** en `vistas/reportes.php`. El botón es un enlace o un formulario `GET` que apunta a un archivo de `php/`, por ejemplo `php/reporte_almacen_pdf.php?filtro=bajo`.
2. Ese archivo revisa el permiso con `fd_reporte_acceso()`: sin sesión manda al login; si el usuario es cliente responde **403** ("No tienes permiso").
3. Consulta la base de datos MariaDB con **PDO** (consultas SQL preparadas).
4. Arma las filas en PHP (arreglos) y calcula totales y estados (Agotado, Stock bajo, Disponible).
5. Dibuja el documento con el **motor de PDF propio** `config/pdf_reporte.php`: encabezado azul, indicadores, secciones y tablas.
6. Lo envía al navegador con `fd_reporte_enviar()`: con `Content-Disposition: inline` se ve en el navegador; con `&descargar=1` se descarga (`attachment`).

El PDF **no se guarda en el servidor**: se genera de cero cada vez que se pide, con los datos de ese momento.

## Mapa de archivos

| Archivo | Qué hace |
| --- | --- |
| `vistas/reportes.php` | La pantalla con las tarjetas y los botones |
| `php/reporte_almacen_pdf.php` | Reporte del almacén (todos los medicamentos y su stock) |
| `php/reporte_departamentos_pdf.php` | Reporte por departamentos (todos o uno) |
| `php/reporte_producto_pdf.php` | Ficha de stock de un medicamento |
| `php/reporte_ventas_pdf.php` | Reporte fiscal de ventas (diario, semanal, mensual, anual) |
| `config/pdf_reporte.php` | El motor: clase `FDPdf` y las funciones `fd_reporte_*` que usan todos los reportes |
| `config/inventario.php` | Cálculos de inventario que usan los reportes: `inv_lotes_de_producto()`, `inv_estado_lote()`, `LOTE_DIAS_POR_VENCER` |
| `config/config.php` | Constantes generales, por ejemplo `STOCK_MINIMO` (10) |
| `tests/e2e/test_06_reportes.py` | Pruebas automáticas de los reportes |

## El motor de PDF propio

El sistema **no usa librerías externas** (como FPDF, TCPDF o Dompdf). `config/pdf_reporte.php` escribe el archivo PDF "a mano", siguiendo el formato **PDF 1.4**:

- Usa solo las dos fuentes estándar **Helvetica** y **Helvetica-Bold**, que todo lector de PDF ya trae. Por eso no hay que incluir archivos de fuente y el PDF pesa poco (unos 15 a 25 KB).
- El texto se convierte de **UTF-8** a **Windows-1252** (`WinAnsiEncoding`) para que salgan los acentos y la ñ.
- Mide cada letra con una tabla de anchos para alinear a la derecha, centrar, recortar con "…" y partir párrafos en líneas.
- Las medidas son en **puntos** (1 pt = 1/72 de pulgada), contadas desde la esquina **superior izquierda** (como en una pantalla). La clase las convierte al sistema del PDF, que mide desde abajo.
- Al final escribe la estructura interna del PDF: objetos, tabla `xref` y `trailer`.

Tamaños de página: **A4** = 595 × 842 pt; **carta** = 612 × 792 pt. En horizontal se intercambian.

# Reporte del almacén

**Archivo:** `php/reporte_almacen_pdf.php` · **Página:** A4 horizontal · **Archivo descargado:** `reporte_almacen_AAAAMMDD_HHMMSS.pdf`

| Parámetro (en la dirección) | Efecto |
| --- | --- |
| (ninguno) | Todos los medicamentos |
| `filtro=bajo` | Solo los que tienen stock bajo o están agotados ("Medicamentos por reponer") |
| `descargar=1` | Se descarga en vez de abrirse |

**Contenido:**

1. Encabezado: "Farmacia", "Sistema de inventario · Reporte de stock", título y subtítulo.
2. Cinco indicadores: Medicamentos, En almacén, Stock total, Con stock bajo, Agotados.
3. Tabla de 11 columnas: #, Código, Medicamento (nombre + concentración), Presentación, Categoría, Lotes (con unidades), Próx. venc., Mínimo, En almacén, Stock total, Estado.
4. Nota al pie que explica cada término.

**Reglas que aplica:**

- **Stock total** = suma de los lotes activos. Si el medicamento aún no tiene lotes, se usa el stock de su ficha.
- **En almacén** = lotes activos sin departamento.
- **Estado:** Agotado si el stock es 0 (rojo); Stock bajo si es igual o menor al mínimo de su ficha (naranja); si no, Disponible (verde).
- **Próx. venc.** sale en rojo si la fecha ya pasó.

# Reporte por departamentos

**Archivo:** `php/reporte_departamentos_pdf.php` · **Página:** A4 vertical · **Archivo:** `reporte_departamentos_…pdf` o `reporte_departamento_CODIGO_…pdf`

| Parámetro | Efecto |
| --- | --- |
| (ninguno) | Todos los departamentos activos, con resumen |
| `dep=3` | Solo el departamento 3 (si no existe o está inactivo responde **404**) |
| `descargar=1` | Se descarga |

**Contenido:**

1. Con todos: tres indicadores (Departamentos, Con stock, Unidades asignadas) y una tabla **Resumen**: código, departamento, cuántos medicamentos y cuántas unidades tiene cada uno, más una fila "En almacén (sin trasladar)".
2. Una sección por departamento: nombre y código, su descripción (si tiene) y la tabla #, Código, Medicamento, Presentación, Lotes, Próx. venc., Cantidad, con la fila "Total del departamento".
3. Al final, la sección **En almacén (sin trasladar)**: lo que todavía no se pasó a ningún departamento.

Una cantidad en 0 sale en rojo; un vencimiento pasado, también.

# Ficha de stock por medicamento

**Archivo:** `php/reporte_producto_pdf.php` · **Página:** A4 vertical · **Archivo:** `ficha_stock_CODIGO_AAAAMMDD.pdf`

| Parámetro | Efecto |
| --- | --- |
| `id=3` | El medicamento 3 (obligatorio; si no existe responde **404**) |
| `descargar=1` | Se descarga |

**Contenido:**

1. Título de sección con el nombre y la concentración, y el código a la derecha.
2. Datos en dos columnas: Presentación, Categoría, Principio activo, Laboratorio, Vía, Registro sanitario, Ubicación (ficha) y Condiciones (requiere receta, refrigerado).
3. Seis indicadores: Stock total, En almacén, En departamentos, Stock mínimo, Lotes activos y Estado.
4. Tabla **Lotes del medicamento**: Lote, Lugar, Ubicación, Vencimiento, Estado, Cantidad y "Total activo". El estado de cada lote sale de `inv_estado_lote()`: Dado de baja, Vencido, Agotado, **Por vencer** (vence en los próximos 60 días) o Vigente.
5. Tabla **Últimos movimientos** (hasta 15): Fecha, Tipo (ENTRADA, TRASLADO, VENTA, AJUSTE, BAJA), Cantidad, Stock antes y después, Lote y Motivo.

# Las piezas del motor (funciones y métodos)

## Funciones para armar un reporte

Están al final de `config/pdf_reporte.php`. Son las que se usan para modificar o crear reportes sin tocar el motor.

| Función | Qué hace | Parámetros principales |
| --- | --- | --- |
| `fd_reporte_acceso()` | Exige sesión y rol de administrador o agregador; devuelve el nombre de quien genera | — |
| `fd_reporte_nuevo()` | Crea el documento con encabezado y pie, y abre la primera página | `$titulo`, `$subtitulo`, `$usuario`, `$horizontal` (true/false), `$marca` (texto bajo "Farmacia"), `$nota_pie`, `$papel` ('A4' o 'carta') |
| `fd_reporte_indicadores()` | Fila de recuadros con un número grande | `[['Etiqueta', 'valor', '#color opcional'], ...]` |
| `fd_reporte_seccion()` | Título de sección con banda azul clara; a la derecha, un detalle | `$titulo`, `$detalle` |
| `fd_reporte_tabla()` | Tabla con encabezado azul que se repite en cada página y filas en franjas (cebra) | `$cols`, `$filas`, `$vacio` (texto si no hay filas), `$tam` (letra, 8,5 por defecto) |
| `fd_reporte_parrafo()` | Párrafo que se parte en varias líneas | `$texto`, `$tam`, `$color` |
| `fd_reporte_enviar()` | Termina el PDF y lo manda al navegador | `$pdf`, `$archivo` (nombre del archivo) |
| `fd_reporte_num()` | Número con punto de miles: 1.077 | número |
| `fd_reporte_fecha()` | Fecha AAAA-MM-DD a DD/MM/AAAA, o "—" | fecha |

**Formato de las columnas de `fd_reporte_tabla()`:**

```
['titulo' => 'Stock total', 'ancho' => 60, 'align' => 'R', 'negrita' => true]
```

- `titulo`: texto del encabezado.
- `ancho`: proporción. Los anchos se reparten de forma proporcional en el ancho útil de la página, así que no hace falta que sumen un valor exacto.
- `align`: `L` izquierda, `C` centro, `R` derecha (para números).
- `negrita`: toda la columna en negrita.

**Formato de las filas:** una lista simple de valores, o una fila especial:

```
['celdas'  => ['', 'Total', '1.077'],
 'negrita' => true,                        // toda la fila en negrita
 'relleno' => FD_PDF_AZUL_CLARO,           // color de fondo
 'colores' => [2 => '#DC2626']]            // color del texto por columna (empieza en 0)
```

## Métodos de la clase FDPdf (nivel bajo)

Para dibujos que las funciones anteriores no cubren (por ejemplo, los datos en dos columnas de la ficha o las líneas de firma).

| Método o propiedad | Qué hace |
| --- | --- |
| `fuente($negrita, $tam)` | Cambia la letra: negrita sí o no, y el tamaño en puntos |
| `texto($x, $y, $texto, $color)` | Escribe un texto con su línea base en la altura `$y` |
| `celda($x, $y, $ancho, $alto, $texto, $align, $color, $relleno)` | Texto dentro de una caja: alineado, centrado en vertical y recortado con "…" si no cabe |
| `rect($x, $y, $ancho, $alto, $relleno, $borde)` | Rectángulo con relleno, borde o ambos |
| `linea($x1, $y1, $x2, $y2, $color, $grosor)` | Línea recta |
| `asegurarEspacio($alto)` | Si no caben `$alto` puntos, pasa a una página nueva |
| `nuevaPagina()` | Página nueva (dibuja el pie de la anterior y el encabezado de la nueva) |
| `anchoUtil()` | Ancho de la página menos los márgenes |
| `anchoTexto($texto)` | Cuánto mide un texto con la letra actual |
| `partir($texto, $max)` | Corta un texto en líneas de `$max` puntos |
| `recortar($texto, $max)` | Acorta un texto con "…" |
| `salida()` | Devuelve el PDF completo como texto (lo usa `fd_reporte_enviar`) |
| `$pdf->y` | Altura actual de escritura: cada pieza la aumenta al dibujarse |
| `$pdf->margen` / `$pdf->margenPie` | Margen (36 pt = 1,27 cm) y espacio reservado para el pie (40 pt) |
| `$pdf->encabezado` / `$pdf->pie` | Funciones que dibujan el encabezado y el pie de cada página |
| `{nb}` | Marca que se reemplaza por el total de páginas ("Página 1 de {nb}") |

## Colores

| Constante | Color | Dónde se usa |
| --- | --- | --- |
| `FD_PDF_AZUL` | `#1E3A8A` | Encabezado, encabezado de tablas, números de indicadores |
| `FD_PDF_AZUL_CLARO` | `#DBEAFE` | Banda de las secciones, filas de totales |
| `FD_PDF_GRIS` | `#64748B` | Textos secundarios, pie de página |
| `FD_PDF_BORDE` | `#CBD5E1` | Bordes de los indicadores |
| `FD_PDF_ZEBRA` | `#F1F5F9` | Filas alternas de las tablas |
| (fijo en `fd_reporte_nuevo`) | `#F5C400` | Franja amarilla bajo el encabezado |

Colores de estado: rojo `#DC2626` (agotado, vencido), naranja `#EA580C` (stock bajo, por vencer), verde `#16A34A` (disponible, vigente).

# Qué se puede modificar y cómo

**Antes de cualquier cambio:** haz una copia del archivo (por ejemplo `reporte_almacen_pdf.php.bak`). Los cambios son en el código PHP con un editor de texto (VS Code, Notepad++). No se necesita reiniciar nada: al volver a pulsar **Ver PDF** ya sale con el cambio.

## Textos del encabezado y del pie

En cada reporte, la llamada a `fd_reporte_nuevo()` define el título y el subtítulo:

```
$pdf = fd_reporte_nuevo('Reporte del almacén', 'Todos los medicamentos y su stock', $usuario, true);
```

- Cambia el primer texto (título, arriba a la derecha) o el segundo (subtítulo).
- Para cambiar "Sistema de inventario · Reporte de stock" o "Documento de inventario, sin precios" en **todos** los reportes de inventario, edita los valores por defecto de `$marca` y `$nota_pie` en `fd_reporte_nuevo()` (`config/pdf_reporte.php`). Para cambiarlos en uno solo, pásalos como 5.º y 6.º parámetro, como hace el reporte de ventas.
- El texto "Generado el … por …" y "Página X de Y" están en `$pdf->pie`, dentro de `fd_reporte_nuevo()`.

## Colores

Cambia los valores de las constantes `FD_PDF_*` en `config/pdf_reporte.php`. Afecta a todos los reportes a la vez. Los colores se escriben en hexadecimal (`#RRGGBB`). La franja amarilla está escrita como `'#F5C400'` dentro de `fd_reporte_nuevo()`.

## Tamaño de papel y orientación

- Orientación: 4.º parámetro de `fd_reporte_nuevo()`: `true` = horizontal, `false` = vertical. El del almacén es horizontal porque tiene 11 columnas.
- Papel: 7.º parámetro, `'A4'` o `'carta'`. Ejemplo para pasar la ficha a carta vertical:

```
$pdf = fd_reporte_nuevo('Ficha de stock', $p['producto_nombre'], $usuario, false,
    'Sistema de inventario · Reporte de stock', 'Documento de inventario, sin precios', 'carta');
```

Las tablas se reacomodan solas porque sus anchos son proporcionales.

## Márgenes

En la clase `FDPdf`: `public float $margen = 36;` (36 pt = 1,27 cm) y `public float $margenPie = 40;`. Para un reporte solo, cambia `$pdf->margen` justo después de crearlo. Ojo: el encabezado ocupa siempre los primeros 80 pt.

## Agregar, quitar o reordenar una columna

Ejemplo: agregar la columna **Laboratorio** al reporte del almacén. Son tres cambios en `php/reporte_almacen_pdf.php`:

1. **La consulta SQL** debe traer el dato: agrega `p.laboratorio,` en el `SELECT`.
2. **Las celdas** de cada fila: agrega el valor en la posición que quieras dentro de `'celdas' => [...]`, por ejemplo `$f['laboratorio'] ?: '—',` después de Categoría.
3. **Las columnas**: agrega `['titulo' => 'Laboratorio', 'ancho' => 80],` en la misma posición dentro de la lista de `fd_reporte_tabla()`.

Importante: los `'colores' => [6 => …, 10 => …]` se refieren a la **posición** de la columna (empezando en 0). Si insertas una columna antes, súmales 1 (Próx. venc. pasaría a 7 y Estado a 11).

Para **quitar** una columna, borra su valor en `celdas` y su entrada en la lista de columnas (y ajusta los índices de `colores`). Para **reordenar**, mueve ambas cosas al mismo lugar.

## Ancho, alineación y tamaño de letra de una tabla

- `ancho`: número mayor = columna más ancha (se reparte proporcionalmente).
- `align`: `R` para cantidades, `C` para fechas y números cortos.
- Letra: último parámetro de `fd_reporte_tabla()` (por defecto 8,5). El libro de ventas usa 7 porque tiene 11 columnas en vertical. El alto de las filas se ajusta solo.

## Agregar un indicador (recuadro con número)

Agrega un elemento a la lista de `fd_reporte_indicadores()`:

```
fd_reporte_indicadores($pdf, [
    ['Medicamentos', fd_reporte_num(count($filas))],
    ['Vencidos', fd_reporte_num($vencidos), '#DC2626'],   // nuevo, en rojo
]);
```

El valor (`$vencidos`) hay que calcularlo antes, en el bucle que recorre las filas. Caben bien de 3 a 5 por fila; si hay más, haz dos llamadas (dos filas), como la ficha.

## Agregar un dato a la ficha del medicamento

En `php/reporte_producto_pdf.php`, la lista `$datos` define los pares etiqueta y valor (se dibujan de dos en dos). Para agregar, por ejemplo, el IVA del producto:

```
['IVA', iva_texto(producto_iva_pct($p))],
```

Como la consulta usa `SELECT p.*`, cualquier columna de la tabla `producto` ya está disponible en `$p`. Si quieres mostrar el **precio**, se puede (`moneda($p['producto_precio'])`), pero recuerda que estos reportes se diseñaron sin precios: conviene cambiar también la nota del pie.

## Cambiar cantidades fijas y reglas

| Qué | Dónde | Valor actual |
| --- | --- | --- |
| Cuántos movimientos salen en la ficha | `LIMIT 15` en la consulta de `reporte_producto_pdf.php` (y el texto "hasta 15") | 15 |
| Días para "Por vencer" | `LOTE_DIAS_POR_VENCER` en `config/inventario.php` (afecta también a la pantalla de lotes) | 60 |
| Stock mínimo por defecto | `STOCK_MINIMO` en `config/config.php` (cada medicamento puede tener el suyo en su ficha) | 10 |
| Qué es "Stock bajo" | `elseif ($stock <= $minimo)` en almacén y ficha | igual o menor al mínimo |
| Orden de las filas | `ORDER BY p.producto_nombre` en la consulta | por nombre |
| Nombre del archivo | 2.º parámetro de `fd_reporte_enviar()` | `reporte_almacen_` + fecha |

## Agregar un filtro nuevo

Ejemplo: reporte del almacén **por categoría**.

1. En `php/reporte_almacen_pdf.php`, lee el parámetro: `$cat = isset($_GET['cat']) && ctype_digit($_GET['cat']) ? (int) $_GET['cat'] : 0;`
2. Agrega a la consulta `WHERE p.categoria_id = :cat` cuando `$cat > 0`. Usa `prepare()` y `execute([':cat' => $cat])` en lugar de `query()`: así se evita la **inyección SQL**.
3. Cambia el subtítulo para que diga qué categoría es.
4. En `vistas/reportes.php`, convierte la tarjeta del almacén en un formulario `GET` con un `<select name="cat">` de categorías (copia la tarjeta de departamentos, que ya funciona así).

## Agregar una sección, un párrafo o líneas de firma

- Sección nueva: `fd_reporte_seccion($pdf, 'Título', 'detalle');` y después su tabla o párrafo.
- Nota o párrafo: `fd_reporte_parrafo($pdf, 'Texto…', 8, FD_PDF_GRIS);`
- Líneas de firma: el reporte de ventas las dibuja al final con `asegurarEspacio()`, `linea()` y `celda()`; se puede copiar ese bloque a cualquier reporte.

## Crear un reporte nuevo

1. Copia un reporte parecido, por ejemplo `php/reporte_almacen_pdf.php`, con un nombre nuevo (`php/reporte_vencimientos_pdf.php`).
2. Deja los `require_once` del principio y `$usuario = fd_reporte_acceso();` (permisos).
3. Cambia la consulta SQL, el armado de filas, el título y las columnas.
4. Termina siempre con `fd_reporte_enviar($pdf, 'nombre_archivo.pdf');`.
5. Agrega una tarjeta con su botón en `vistas/reportes.php`.
6. Agrega una prueba en `tests/e2e/test_06_reportes.py` (copia `test_reporte_almacen`).

Esqueleto mínimo:

```
<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/pdf_reporte.php';

$usuario = fd_reporte_acceso();
$filas = conexion()->query('SELECT producto_codigo, producto_nombre, producto_stock FROM producto')->fetchAll();

$pdf = fd_reporte_nuevo('Mi reporte', 'Descripción', $usuario);
fd_reporte_seccion($pdf, 'Medicamentos', count($filas) . ' registros');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Código', 'ancho' => 90],
    ['titulo' => 'Medicamento', 'ancho' => 250, 'negrita' => true],
    ['titulo' => 'Stock', 'ancho' => 60, 'align' => 'R'],
], array_map(fn($f) => [$f['producto_codigo'], $f['producto_nombre'], fd_reporte_num($f['producto_stock'])], $filas));
fd_reporte_enviar($pdf, 'mi_reporte_' . date('Ymd') . '.pdf');
```

## Lo que el motor no hace (y cómo se podría)

| Limitación | Por qué | Cómo se podría resolver |
| --- | --- | --- |
| No pone imágenes (logo, fotos de productos) | El motor solo dibuja texto, líneas y rectángulos | Agregar a `FDPdf` un método que incluya una imagen JPEG como objeto `XObject` con filtro `DCTDecode` (el JPEG se copia tal cual dentro del PDF), o pasar a una librería como FPDF o Dompdf |
| Solo dos letras (Helvetica normal y negrita) | Son las fuentes estándar que no hay que incluir | Agregar Helvetica-Oblique (cursiva) es fácil: un objeto de fuente más (`/F3`). Otras fuentes exigen incrustar el archivo TTF |
| Símbolos fuera de Windows-1252 salen como "?" | Emojis, ✔, ⚠ y otros no existen en esa codificación | Usar palabras ("Sí", "Aviso") o una fuente incrustada con Unicode |
| No hay códigos de barras ni QR | No hay dibujo de imágenes | Dibujar las barras con `rect()` (un código Code-128 es una serie de rectángulos) o usar una librería |
| No hay gráficos | — | Barras simples con `rect()`; para gráficos complejos, una librería |
| No hay enlaces ni marcadores | No se escriben anotaciones | Agregar objetos `/Annot` de tipo `/Link` |
| No se comprime el contenido | Se escribe sin filtro `FlateDecode` | Comprimir cada página con `gzcompress()` y marcar `/Filter /FlateDecode` |

## Cómo probar después de un cambio

1. Revisa que el PHP no tenga errores de escritura: `C:\xampp\php\php.exe -l php/reporte_almacen_pdf.php` (debe decir "No syntax errors").
2. Abre el reporte desde **Gestión › Reportes PDF** y revísalo con datos reales: con muchas filas (que pase de página y repita el encabezado de la tabla) y con ninguna.
3. Corre las pruebas de reportes, con Apache y MySQL encendidos: `tests/.venv/Scripts/python.exe -m pytest tests/e2e/test_06_reportes.py`.
4. Si algo sale mal, vuelve a la copia `.bak`.

Errores típicos: si el PDF no abre y el navegador muestra texto, PHP imprimió un aviso (Warning) antes del PDF; mira el mensaje, suele ser una columna que no existe o una variable mal escrita. Si un texto sale cortado con "…", la columna es angosta: súbele el `ancho`.

# Glosario técnico de PDF y reportes

| Término | Qué significa en este proyecto |
| --- | --- |
| **PDF** (Portable Document Format) | Formato de documento que se ve igual en cualquier equipo. El sistema genera PDF 1.4 |
| **Motor de PDF / generador** | El código que escribe el archivo PDF: `config/pdf_reporte.php` |
| **Clase `FDPdf`** | El objeto que representa un documento en construcción: guarda páginas, letra actual y posición |
| **Método** | Una función que pertenece a una clase, por ejemplo `$pdf->texto()` |
| **Función auxiliar (helper)** | Función de uso común, como `fd_reporte_tabla()`, que arma piezas repetidas |
| **Punto tipográfico (pt)** | Unidad de medida del PDF: 1/72 de pulgada (0,35 mm) |
| **Página A4 / carta** | 595 × 842 pt / 612 × 792 pt. Vertical (*portrait*) u horizontal (*landscape*) |
| **Margen / ancho útil** | Espacio vacío alrededor; el ancho útil es lo que queda para el contenido |
| **Encabezado / pie de página** | Lo que se repite arriba y abajo en cada página (callbacks `encabezado` y `pie`) |
| **Callback** | Una función que se guarda para llamarla después (al crear cada página) |
| **Salto de página** | Pasar a la página siguiente cuando no cabe el contenido (`asegurarEspacio`) |
| **Fuente estándar (Type 1)** | Las 14 letras que todo lector de PDF trae; aquí se usan Helvetica y Helvetica-Bold |
| **Codificación (encoding)** | Cómo se guardan las letras: UTF-8 en el sistema, Windows-1252 (WinAnsi) dentro del PDF |
| **Métrica de la fuente** | Ancho de cada letra, usado para alinear y recortar texto |
| **Objeto PDF** | Cada pieza interna del archivo (catálogo, páginas, fuentes, contenido), numerada `1 0 obj` |
| **Stream de contenido** | La lista de órdenes de dibujo de una página (`BT … Tj ET` para texto, `re` para rectángulos) |
| **Tabla xref / trailer** | Índice al final del PDF con la posición de cada objeto, para que el lector lo abra rápido |
| **Metadatos** | Título, programa productor y fecha guardados dentro del PDF (`/Info`) |
| **Indicador (KPI)** | Recuadro con un número clave: stock total, agotados, etc. |
| **Tabla cebra** | Filas con fondo alterno para leer mejor |
| **Fila de totales** | Última fila en negrita con fondo azul claro |
| **Inline / attachment** | Cabecera `Content-Disposition`: ver en el navegador o descargar como archivo |
| **Cabecera HTTP (header)** | Datos que el servidor envía antes del contenido: tipo (`application/pdf`), nombre, tamaño, caché |
| **Parámetro GET / query string** | Lo que va tras el `?` en la dirección: `?filtro=bajo&descargar=1` |
| **Código de estado HTTP** | 200 correcto, 403 sin permiso, 404 no existe |
| **Generación al vuelo (on the fly)** | El PDF se crea en el momento de pedirlo; no se guarda en el servidor |
| **Plantilla de reporte** | Estructura común (encabezado, indicadores, secciones, tablas) que repiten todos los reportes |
| **Recorte con elipsis** | Acortar un texto que no cabe y terminarlo en "…" |
| **XObject / DCTDecode / FlateDecode** | Objeto de imagen; filtro para JPEG; filtro de compresión. El motor actual no los usa |

# Glosario técnico del proyecto

## Arquitectura y tecnologías

| Término | Qué significa en este proyecto |
| --- | --- |
| **Aplicación web** | Programa que se usa desde el navegador; corre en un servidor |
| **Arquitectura cliente-servidor** | El navegador (cliente) pide páginas; el servidor (Apache + PHP) responde |
| **Stack tecnológico** | Conjunto de tecnologías: PHP 8.2, MariaDB, Apache, HTML, CSS, JavaScript, Bootstrap 5 |
| **Backend / frontend** | Backend: lo que corre en el servidor (PHP, base de datos). Frontend: lo que se ve en el navegador (HTML, CSS, JS) |
| **PHP** | Lenguaje del servidor en que está hecho el sistema |
| **Apache** | Servidor web que recibe las peticiones y ejecuta PHP |
| **XAMPP** | Paquete para Windows con Apache, MariaDB (MySQL) y PHP |
| **Docker / contenedor** | Forma de empaquetar el sistema con su servidor y su base para usarlo en otra PC (`docker-compose.yml`) |
| **MariaDB / MySQL** | Motor de base de datos relacional donde se guarda todo |
| **Base de datos relacional** | Datos en tablas con filas y columnas, unidas por claves |
| **Tabla / registro / campo** | Tabla = conjunto (ej. `producto`); registro = una fila; campo = una columna |
| **Clave primaria (PK) / foránea (FK)** | Identificador único de una fila (`producto_id`) / referencia a otra tabla (`categoria_id`) |
| **SQL** | Lenguaje para consultar y modificar la base (`SELECT`, `INSERT`, `UPDATE`, `DELETE`) |
| **Consulta preparada** | SQL con marcadores (`:id`) que se rellenan aparte; evita la inyección SQL |
| **PDO** | La capa de PHP para hablar con la base de datos |
| **Transacción** | Varias operaciones que se guardan todas o ninguna (`beginTransaction`, `commit`, `rollBack`) |
| **Migración / esquema** | Cambio ordenado de la estructura de la base; `config/esquema.php` aplica las versiones pendientes (v5 a v12) |
| **Volcado SQL (dump)** | Archivo `.sql` con la estructura y los datos de la base (`sql/farmacia.sql`) |
| **Enrutador (router)** | `index.php` decide qué vista mostrar según `?vista=` |
| **Vista** | Archivo que arma una pantalla (`vistas/*.php`) |
| **Controlador / manejador** | Archivo que recibe un formulario y guarda (`php/*_guardar.php`) |
| **Patrón PRG** | *Post/Redirect/Get*: tras guardar, se redirige para no reenviar el formulario al recargar |
| **Mensaje flash** | Aviso de una sola vez tras una acción ("Guardado correctamente") |
| **Sesión** | Memoria del servidor por usuario conectado (quién es, su carrito) |
| **Cookie** | Dato pequeño que guarda el navegador; aquí, el identificador de la sesión |
| **Rol / permiso** | Administrador, agregador y cliente; cada uno puede hacer cosas distintas |
| **Autenticación / autorización** | Comprobar quién eres (login) / qué puedes hacer (permisos) |

## Datos, validación y seguridad

| Término | Qué significa en este proyecto |
| --- | --- |
| **Formulario / POST / GET** | POST envía datos para guardar; GET pide una página o un reporte |
| **Validación del lado del cliente** | Revisión en el navegador con HTML y JavaScript, antes de enviar |
| **Validación del lado del servidor** | Revisión en PHP al guardar; es la que manda, porque el navegador se puede saltar |
| **AJAX / fetch** | Consultar al servidor sin recargar la página (validaciones en vivo, stock del carrito, autorrelleno de la entrada) |
| **JSON** | Formato de texto con que el servidor responde a esas consultas: `{"valido": true, "mensaje": "…"}` |
| **Endpoint / servicio** | Dirección que responde datos en vez de una página (`php/validar.php`) |
| **Debounce** | Esperar a que se deje de escribir (400 ms) antes de consultar |
| **CSRF** | Ataque que envía formularios falsos; se evita con un *token* secreto en cada formulario |
| **Inyección SQL** | Ataque que mete SQL en un campo; se evita con consultas preparadas |
| **XSS** | Ataque que mete código en la página; se evita escapando el texto con `e()` |
| **Hash de contraseña (bcrypt)** | Las claves se guardan cifradas de forma que no se pueden leer |
| **Limitación de intentos** | Bloqueo tras 5 intentos fallidos de login o de autorización |
| **Dígito verificador** | Último número del RIF, calculado con la fórmula del SENIAT (módulo 11) |
| **Normalizar** | Llevar un dato a un formato único (ej. "j123456789" a "J-12345678-9") |
| **Idempotente** | Que se puede ejecutar varias veces sin cambiar más (las migraciones) |

## Inventario y ventas

| Término | Qué significa en este proyecto |
| --- | --- |
| **Lote** | Grupo de unidades de un medicamento con el mismo código y vencimiento (`producto_lote`) |
| **Almacén / departamento** | Lugar del lote: sin departamento = almacén |
| **Stock total / en almacén** | Todas las unidades activas / las que aún no se trasladaron |
| **Entrada / traslado / ajuste / baja** | Movimientos de inventario: llega mercancía / cambia de lugar / se corrige la cantidad / sale por vencida o dañada |
| **Kardex / historial de movimientos** | Registro de cada movimiento con stock antes y después (`movimiento_inventario`) |
| **FEFO** | *First Expired, First Out*: se vende primero lo que vence antes |
| **Stock mínimo / punto de reposición** | Cantidad por debajo de la cual hay que reponer |
| **Carrito** | Lista de productos antes de cobrar; vive en la sesión |
| **Pago mixto** | Una venta pagada con varias formas de pago |
| **Tasa de cambio (BCV)** | Bolívares por dólar del día; convierte los precios |
| **IVA / alícuota / base imponible** | Impuesto; su porcentaje (0, 8, 16, 31 %); el monto sin impuesto |
| **Débito fiscal** | IVA cobrado en las ventas, que se declara al SENIAT |
| **IGTF** | Impuesto a las grandes transacciones financieras (pagos en divisas) |
| **Libro de ventas** | Lista de facturas del período con sus montos fiscales |

## Desarrollo y pruebas

| Término | Qué significa en este proyecto |
| --- | --- |
| **Código fuente** | Los archivos `.php`, `.js`, `.css` del sistema |
| **Refactorizar** | Reordenar el código sin cambiar lo que hace |
| **Pruebas de extremo a extremo (E2E)** | Pruebas que abren un navegador real y usan el sistema como una persona (`tests/e2e`, 52 pruebas) |
| **Playwright / pytest** | Herramientas para esas pruebas: manejar el navegador / correrlas y reportar |
| **Lint (`php -l`)** | Revisión de que un archivo PHP no tenga errores de escritura |
| **Entorno de desarrollo / producción** | La PC donde se programa y prueba / donde se usa de verdad |
| **Respaldo (backup)** | Copia de la base o de archivos antes de cambios |
| **Variable de entorno** | Ajuste que se pasa desde fuera (Docker pasa `DB_HOST`, `DB_PASS`) |

# Cómo hablar del proyecto

## Descripción técnica corta

**Farmacia** es una aplicación web de gestión para farmacias, desarrollada en **PHP 8.2** con base de datos **MariaDB**, servida por **Apache** (XAMPP o contenedores **Docker**) y con interfaz en **HTML5, CSS3, JavaScript y Bootstrap 5**. Sigue una arquitectura **cliente-servidor** con un **enrutador central** (`index.php`), **vistas** separadas de los **manejadores** de formularios y acceso a datos mediante **PDO con consultas preparadas**.

## Funciones, en lenguaje técnico

- **Gestión de inventario por lotes** con trazabilidad completa: entradas, traslados entre almacén y departamentos, ajustes y bajas, cada uno registrado en un **historial de movimientos (kardex)** con stock anterior y posterior.
- **Despacho FEFO**: al vender se descuenta primero el lote que vence antes.
- **Punto de venta** con carrito en sesión, **pago mixto multimoneda** (USD y Bs.) con tasa BCV, vuelto con autorización del administrador y validación de referencias bancarias.
- **IVA configurable** por categoría y por producto, venta por unidad o por paquete, y desglose fiscal en ticket y reportes.
- **Reportes PDF generados en el servidor** con un **motor propio sin dependencias**: inventario del almacén, por departamento, ficha de stock y reporte fiscal (libro de ventas) para el SENIAT.
- **Validación en vivo con AJAX** (respuestas JSON) además de la validación del lado del servidor.
- **Seguridad**: control de acceso por roles, tokens **CSRF**, contraseñas con **bcrypt**, limitación de intentos, escape contra **XSS** y consultas preparadas contra **inyección SQL**.
- **Migraciones de esquema automáticas y versionadas** (v5 a v12) y **pruebas E2E** con Playwright.

## Frases útiles

- "El sistema es una **aplicación web monolítica en PHP** con **base de datos relacional**."
- "El inventario es **por lotes**, con **trazabilidad** de cada movimiento y salida **FEFO**."
- "Los PDF se generan **en el servidor, al vuelo**, con un **motor propio** que escribe el formato PDF 1.4 directamente, sin librerías externas."
- "La validación es **doble**: en el **cliente** con AJAX para dar respuesta inmediata, y en el **servidor**, que es la autoritativa."
- "La base evoluciona con **migraciones versionadas e idempotentes** que se aplican solas al iniciar sesión."
- "Se puede **desplegar** en XAMPP o en **contenedores Docker** con un solo comando."
- "La calidad se respalda con **pruebas de extremo a extremo** automatizadas."
