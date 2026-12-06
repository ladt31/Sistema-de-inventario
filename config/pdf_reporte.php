<?php
// ============================================================
// config/pdf_reporte.php — Farmacia (v7)
// Generador de PDF propio, sin librerías externas.
//
// Escribe el PDF a mano (formato PDF 1.4) con las dos fuentes
// estándar Helvetica y Helvetica-Bold, que todo lector de PDF trae
// incorporadas, así que no hay que embeber archivos de fuente.
// El texto se convierte de UTF-8 a Windows-1252 (WinAnsiEncoding)
// para que salgan bien los acentos y la ñ.
//
// Lo usan los reportes de php/reporte_*.php por medio de las
// funciones fd_reporte_*() del final de este archivo.
//
// Coordenadas: en puntos (1 pt = 1/72 de pulgada), medidas desde la
// esquina SUPERIOR izquierda, como en una pantalla. La clase hace la
// conversión al sistema del PDF, que mide desde abajo.
// ============================================================

if (!class_exists('FDPdf')) {

class FDPdf
{
    // Anchos de Helvetica y Helvetica-Bold (milésimas del tamaño), ASCII 32..126
    private const ANCHOS = [
        'R' => [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
                556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
                1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,
                667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
                333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,
                556,556,333,500,278,556,500,722,500,500,500,334,260,334,584],
        'B' => [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,
                556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
                975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,
                667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
                333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,
                611,611,389,556,333,611,556,778,556,556,500,389,280,389,584],
    ];
    // Letras con acento → letra base, solo para medir el ancho
    private const BASE = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
        'Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N',
        'à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','ç'=>'c','Ç'=>'C',
        '¿'=>'?','¡'=>'!','°'=>'o','·'=>'.','–'=>'-','—'=>'M','…'=>'M','«'=>'<','»'=>'>',
    ];

    public  float $ancho;
    public  float $alto;
    public  float $margen    = 36;
    public  float $margenPie = 40;
    public  float $y         = 36;
    /** @var callable|null fn(FDPdf $pdf): void */
    public  $encabezado = null;
    /** @var callable|null fn(FDPdf $pdf, int $pagina): void */
    public  $pie = null;

    private array  $paginas = [];
    private int    $actual  = -1;
    private bool   $negrita = false;
    private float  $tam     = 10;
    private string $titulo  = '';

    public function __construct(bool $horizontal = false, string $titulo = '', string $papel = 'A4')
    {
        // A4 (595 x 842) por defecto; 'carta' = 8,5 x 11 pulgadas (612 x 792)
        [$corto, $largo] = $papel === 'carta' ? [612.0, 792.0] : [595.28, 841.89];
        $this->ancho  = $horizontal ? $largo : $corto;
        $this->alto   = $horizontal ? $corto : $largo;
        $this->titulo = $titulo;
    }

    // ── Texto ────────────────────────────────────────────────
    private function cp1252(string $s): string
    {
        $c = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
    }

    private function escapar(string $s): string
    {
        return strtr($this->cp1252($s), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    /** Ancho en puntos de un texto con la fuente actual (o la indicada) */
    public function anchoTexto(string $s, ?bool $negrita = null, ?float $tam = null): float
    {
        $tabla = self::ANCHOS[($negrita ?? $this->negrita) ? 'B' : 'R'];
        $total = 0;
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $car) {
            $car = self::BASE[$car] ?? $car;
            $o   = strlen($car) === 1 ? ord($car) : 0;
            $total += ($o >= 32 && $o <= 126) ? $tabla[$o - 32] : 556;
        }
        return $total * ($tam ?? $this->tam) / 1000;
    }

    /** Recorta el texto con "…" para que quepa en $max puntos */
    public function recortar(string $s, float $max): string
    {
        if ($this->anchoTexto($s) <= $max) return $s;
        $puntos = $this->anchoTexto('…');
        while ($s !== '' && $this->anchoTexto($s) + $puntos > $max) {
            $s = mb_substr($s, 0, -1);
        }
        return rtrim($s) . '…';
    }

    /** Parte un texto en líneas que quepan en $max puntos */
    public function partir(string $s, float $max): array
    {
        $lineas = [];
        $linea  = '';
        foreach (preg_split('/\s+/u', trim($s)) as $palabra) {
            $prueba = $linea === '' ? $palabra : $linea . ' ' . $palabra;
            if ($linea !== '' && $this->anchoTexto($prueba) > $max) {
                $lineas[] = $linea;
                $linea = $palabra;
            } else {
                $linea = $prueba;
            }
        }
        if ($linea !== '') $lineas[] = $linea;
        return array_map(fn($l) => $this->recortar($l, $max), $lineas);
    }

    // ── Estado de dibujo ─────────────────────────────────────
    public function fuente(bool $negrita, float $tam): void
    {
        $this->negrita = $negrita;
        $this->tam     = $tam;
    }

    private function op(string $s): void
    {
        $this->paginas[$this->actual] .= $s . "\n";
    }

    private static function color(string $hex): string
    {
        $hex = ltrim($hex, '#');
        return sprintf('%.3F %.3F %.3F',
            hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }

    // ── Páginas ──────────────────────────────────────────────
    public function nuevaPagina(): void
    {
        if ($this->actual >= 0 && $this->pie) ($this->pie)($this, $this->actual + 1);
        $this->paginas[] = '';
        $this->actual    = count($this->paginas) - 1;
        $this->y         = $this->margen;
        if ($this->encabezado) ($this->encabezado)($this);
    }

    /** Si no caben $alto puntos en la página, pasa a la siguiente. Devuelve true si cambió. */
    public function asegurarEspacio(float $alto): bool
    {
        if ($this->y + $alto <= $this->alto - $this->margenPie) return false;
        $this->nuevaPagina();
        return true;
    }

    public function anchoUtil(): float
    {
        return $this->ancho - 2 * $this->margen;
    }

    // ── Primitivas ───────────────────────────────────────────
    public function rect(float $x, float $y, float $w, float $h, string $relleno = '', string $borde = ''): void
    {
        $ops = [];
        if ($relleno !== '') $ops[] = self::color($relleno) . ' rg';
        if ($borde   !== '') $ops[] = self::color($borde) . ' RG 0.6 w';
        $modo = $relleno !== '' && $borde !== '' ? 'B' : ($relleno !== '' ? 'f' : 'S');
        $ops[] = sprintf('%.2F %.2F %.2F %.2F re %s', $x, $this->alto - $y - $h, $w, $h, $modo);
        $this->op(implode(' ', $ops));
    }

    public function linea(float $x1, float $y1, float $x2, float $y2, string $color = '#CBD5E1', float $grosor = 0.6): void
    {
        $this->op(sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S',
            self::color($color), $grosor, $x1, $this->alto - $y1, $x2, $this->alto - $y2));
    }

    /** Texto con su línea base en $y */
    public function texto(float $x, float $y, string $s, string $color = '#0F172A'): void
    {
        $this->op(sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET',
            self::color($color), $this->negrita ? 'F2' : 'F1', $this->tam,
            $x, $this->alto - $y, $this->escapar($s)));
    }

    /** Texto dentro de una caja: alineado (L, C, R), centrado en vertical y recortado */
    public function celda(float $x, float $y, float $w, float $h, string $s, string $align = 'L',
                          string $color = '#0F172A', string $relleno = ''): void
    {
        if ($relleno !== '') $this->rect($x, $y, $w, $h, $relleno);
        $pad = 4;
        $s   = $this->recortar($s, $w - 2 * $pad);
        $tw  = $this->anchoTexto($s);
        $tx  = $align === 'R' ? $x + $w - $pad - $tw : ($align === 'C' ? $x + ($w - $tw) / 2 : $x + $pad);
        $ty  = $y + $h / 2 + $this->tam * 0.35;
        $this->texto($tx, $ty, $s, $color);
    }

    // ── Salida ───────────────────────────────────────────────
    public function salida(): string
    {
        if ($this->actual < 0) $this->nuevaPagina();
        if ($this->pie) ($this->pie)($this, $this->actual + 1);

        $total = (string) count($this->paginas);
        $objs  = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs[5] = sprintf('<< /Title (%s) /Producer (Farmacia) /CreationDate (D:%s) >>',
            $this->escapar($this->titulo), date('YmdHis'));

        $kids = [];
        $n    = 6;
        foreach ($this->paginas as $contenido) {
            // {nb} = total de páginas, se conoce recién al final
            $contenido = str_replace('{nb}', $total, $contenido);
            $pag = $n++;
            $cnt = $n++;
            $kids[] = $pag . ' 0 R';
            $objs[$pag] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->ancho, $this->alto, $cnt);
            $objs[$cnt] = '<< /Length ' . strlen($contenido) . " >>\nstream\n" . $contenido . "\nendstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);

        $pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $num => $cuerpo) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $cuerpo . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $max  = max(array_keys($objs));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }
}

}

// ============================================================
//  Piezas comunes de los reportes de Farmacia
// ============================================================

const FD_PDF_AZUL      = '#1E3A8A';
const FD_PDF_AZUL_CLARO = '#DBEAFE';
const FD_PDF_GRIS      = '#64748B';
const FD_PDF_BORDE     = '#CBD5E1';
const FD_PDF_ZEBRA     = '#F1F5F9';

/**
 * Crea un reporte con el encabezado y el pie de Farmacia.
 * $subtitulo va bajo el título; $usuario es quien lo genera.
 * $marca (bajo "Farmacia") y $nota_pie son opcionales: por
 * defecto quedan los textos de los reportes de inventario.
 */
function fd_reporte_nuevo(string $titulo, string $subtitulo, string $usuario, bool $horizontal = false,
                          string $marca = 'Sistema de inventario · Reporte de stock',
                          string $nota_pie = 'Documento de inventario, sin precios',
                          string $papel = 'A4'): FDPdf
{
    $pdf   = new FDPdf($horizontal, $titulo, $papel);
    $fecha = date('d/m/Y h:i a');

    $pdf->encabezado = function (FDPdf $p) use ($titulo, $subtitulo, $marca) {
        $m = $p->margen;
        $p->rect(0, 0, $p->ancho, 58, FD_PDF_AZUL);
        $p->rect(0, 58, $p->ancho, 3, '#F5C400');
        $p->fuente(true, 17);
        $p->texto($m, 30, 'Farmacia', '#FFFFFF');
        $p->fuente(false, 9);
        $p->texto($m, 45, $marca, '#BFDBFE');
        $p->fuente(true, 13);
        $p->texto($p->ancho - $m - $p->anchoTexto($titulo), 30, $titulo, '#FFFFFF');
        $p->fuente(false, 9);
        $p->texto($p->ancho - $m - $p->anchoTexto($subtitulo), 45, $subtitulo, '#BFDBFE');
        $p->y = 80;
    };

    $pdf->pie = function (FDPdf $p, int $pagina) use ($fecha, $usuario, $nota_pie) {
        $m  = $p->margen;
        $yy = $p->alto - 24;
        $p->linea($m, $yy - 10, $p->ancho - $m, $yy - 10);
        $p->fuente(false, 8);
        $p->texto($m, $yy, 'Generado el ' . $fecha . ' por ' . $usuario . ($nota_pie !== '' ? ' · ' . $nota_pie : ''), FD_PDF_GRIS);
        $t = 'Página ' . $pagina . ' de {nb}';
        // {nb} se reemplaza por un número de 1 a 3 cifras: se mide con "99"
        $p->texto($p->ancho - $m - $p->anchoTexto('Página ' . $pagina . ' de 99'), $yy, $t, FD_PDF_GRIS);
    };

    $pdf->nuevaPagina();
    return $pdf;
}

/** Título de sección con una banda clara */
function fd_reporte_seccion(FDPdf $pdf, string $titulo, string $detalle = ''): void
{
    // Título + descripción + encabezado y primeras filas de su tabla: así un
    // título nunca queda solo al pie de una página
    $pdf->asegurarEspacio(120);
    $x = $pdf->margen;
    $pdf->rect($x, $pdf->y, $pdf->anchoUtil(), 24, FD_PDF_AZUL_CLARO);
    $pdf->rect($x, $pdf->y, 4, 24, FD_PDF_AZUL);
    $pdf->fuente(true, 11.5);
    $pdf->celda($x + 6, $pdf->y, $pdf->anchoUtil() - 6, 24, $titulo, 'L', FD_PDF_AZUL);
    if ($detalle !== '') {
        $pdf->fuente(false, 8.5);
        $w = $pdf->anchoTexto($detalle) + 10;
        $pdf->celda($x + $pdf->anchoUtil() - $w, $pdf->y, $w, 24, $detalle, 'R', FD_PDF_GRIS);
    }
    $pdf->y += 30;
}

/** Párrafo de texto que se parte en varias líneas */
function fd_reporte_parrafo(FDPdf $pdf, string $texto, float $tam = 9, string $color = '#334155'): void
{
    $pdf->fuente(false, $tam);
    foreach ($pdf->partir($texto, $pdf->anchoUtil()) as $l) {
        $pdf->asegurarEspacio($tam + 4);
        $pdf->texto($pdf->margen, $pdf->y + $tam, $l, $color);
        $pdf->y += $tam + 4;
    }
    $pdf->y += 4;
}

/**
 * Fila de indicadores: [['Productos', '12'], ['Unidades', '1.077'], ...]
 * Un tercer valor opcional es el color del número.
 */
function fd_reporte_indicadores(FDPdf $pdf, array $items): void
{
    $pdf->asegurarEspacio(56);
    $n   = max(1, count($items));
    $gap = 8;
    $w   = ($pdf->anchoUtil() - $gap * ($n - 1)) / $n;
    $x   = $pdf->margen;
    foreach ($items as $it) {
        $pdf->rect($x, $pdf->y, $w, 46, '#FFFFFF', FD_PDF_BORDE);
        $pdf->fuente(false, 8);
        $pdf->celda($x, $pdf->y + 4, $w, 14, mb_strtoupper($it[0]), 'L', FD_PDF_GRIS);
        $pdf->fuente(true, 16);
        $pdf->celda($x, $pdf->y + 20, $w, 22, (string) $it[1], 'L', $it[2] ?? FD_PDF_AZUL);
        $x += $w + $gap;
    }
    $pdf->y += 58;
}

/**
 * Tabla con encabezado que se repite en cada página.
 *   $cols  = [['titulo' => 'Código', 'ancho' => 90, 'align' => 'L'], ...]
 *            (los anchos se ajustan proporcionalmente al ancho útil)
 *   $filas = [[valor, valor, ...], ...]  o  ['celdas' => [...], 'negrita' => true,
 *            'relleno' => '#hex', 'colores' => [indice => '#hex']]
 *   $tam   = tamaño de letra (8,5 por defecto; menor para tablas con muchas columnas)
 */
function fd_reporte_tabla(FDPdf $pdf, array $cols, array $filas, string $vacio = 'No hay registros.', float $tam = 8.5): void
{
    $total = array_sum(array_column($cols, 'ancho'));
    $esc   = $pdf->anchoUtil() / $total;
    foreach ($cols as &$c) $c['ancho'] *= $esc;
    unset($c);

    // Con 8,5 pt: encabezado de 20 y filas de 17 (como siempre)
    $altoEnc  = round($tam * 20 / 8.5, 2);
    $altoFila = $tam * 2;

    $dibujarEncabezado = function () use ($pdf, $cols, $altoEnc, $tam) {
        $x = $pdf->margen;
        $pdf->rect($x, $pdf->y, $pdf->anchoUtil(), $altoEnc, FD_PDF_AZUL);
        $pdf->fuente(true, $tam);
        foreach ($cols as $c) {
            $pdf->celda($x, $pdf->y, $c['ancho'], $altoEnc, $c['titulo'], $c['align'] ?? 'L', '#FFFFFF');
            $x += $c['ancho'];
        }
        $pdf->y += $altoEnc;
    };

    $pdf->asegurarEspacio($altoEnc + $altoFila * 2);
    $dibujarEncabezado();

    if (!$filas) {
        $pdf->fuente(false, 9);
        $pdf->celda($pdf->margen, $pdf->y, $pdf->anchoUtil(), $altoFila + 4, $vacio, 'C', FD_PDF_GRIS, '#FFFFFF');
        $pdf->linea($pdf->margen, $pdf->y + $altoFila + 4, $pdf->margen + $pdf->anchoUtil(), $pdf->y + $altoFila + 4);
        $pdf->y += $altoFila + 14;
        return;
    }

    foreach ($filas as $i => $fila) {
        $celdas  = $fila['celdas'] ?? $fila;
        $negrita = !empty($fila['negrita']);
        $relleno = $fila['relleno'] ?? ($i % 2 ? FD_PDF_ZEBRA : '#FFFFFF');
        $colores = $fila['colores'] ?? [];

        if ($pdf->asegurarEspacio($altoFila)) $dibujarEncabezado();

        $x = $pdf->margen;
        $pdf->rect($x, $pdf->y, $pdf->anchoUtil(), $altoFila, $relleno);
        foreach ($cols as $j => $c) {
            $pdf->fuente($negrita || !empty($c['negrita']), $tam);
            $pdf->celda($x, $pdf->y, $c['ancho'], $altoFila, (string) ($celdas[$j] ?? ''),
                $c['align'] ?? 'L', $colores[$j] ?? '#0F172A');
            $x += $c['ancho'];
        }
        $pdf->linea($pdf->margen, $pdf->y + $altoFila, $pdf->margen + $pdf->anchoUtil(), $pdf->y + $altoFila, '#E2E8F0', 0.4);
        $pdf->y += $altoFila;
    }
    $pdf->y += 12;
}

/** Envía el PDF al navegador (inline, o como descarga con ?descargar=1) */
function fd_reporte_enviar(FDPdf $pdf, string $archivo): void
{
    $contenido = $pdf->salida();
    $modo = !empty($_GET['descargar']) ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $modo . '; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $archivo) . '"');
    header('Content-Length: ' . strlen($contenido));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $contenido;
    exit;
}

/** Número con punto de miles, como en el resto del sistema */
function fd_reporte_num(int|float $n): string
{
    return number_format((float) $n, 0, ',', '.');
}

/** Fecha AAAA-MM-DD → DD/MM/AAAA (o "—") */
function fd_reporte_fecha(?string $f): string
{
    return $f ? date('d/m/Y', strtotime($f)) : '—';
}

/**
 * Comprueba el acceso a los reportes: sesión iniciada y rol de
 * administrador o agregador (los mismos que ven Asignaciones).
 * Devuelve el nombre de quien genera el reporte.
 */
function fd_reporte_acceso(): string
{
    exigir_login();
    if (!puede_gestionar_usuarios() && !puede_agregar()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('No tienes permiso para generar reportes de inventario.');
    }
    $u = usuario_actual();
    return trim(($u['nombre'] ?? '') ?: (sesion('usuario_nombre', 'Usuario')));
}
