<?php
// Genera los PDF con las TABLAS del DFD y del Modelo ER de Farmacia,
// usando el generador propio del proyecto (config/pdf_reporte.php).
// Uso:  php docs/diagramas/generar-pdf.php   (desde cualquier carpeta)
require_once __DIR__ . '/../../config/pdf_reporte.php';

$DEST = __DIR__ . '/';

// ════════════════════════════════════════════════════════════
//  PDF 1 — DIAGRAMA DE FLUJO DE DATOS (en tablas)
// ════════════════════════════════════════════════════════════
$pdf = fd_reporte_nuevo('Diagrama de Flujo de Datos', 'Farmacia · esquema v18',
    'Documentación técnica', true, 'Sistema de gestión de farmacia · DFD en tablas',
    'DFD nivel 0 y nivel 1 en formato tabular', 'A4');

fd_reporte_indicadores($pdf, [
    ['Entidades externas', '6'], ['Procesos', '6'], ['Almacenes de datos', '6'],
    ['Nivel 0', 'Contexto'], ['Nivel 1', 'Procesos'],
]);

fd_reporte_seccion($pdf, '1. Entidades externas (nivel 0)', 'quién se relaciona con el sistema');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Entidad externa', 'ancho' => 130],
    ['titulo' => 'Qué envía al sistema', 'ancho' => 320],
    ['titulo' => 'Qué recibe del sistema', 'ancho' => 320],
], [
    ['Vendedor / Cajero', 'Credenciales, ventas (carrito y pagos), consultas de stock', 'Ticket, stock vendible, precios del día'],
    ['Administrador', 'Usuarios, precios, tasas, configuración, bajas con motivo', 'KPIs de ventas, alertas de stock, bitácora, reportes PDF'],
    ['Agregador', 'Entradas de mercancía, traslados, categorías', 'Alertas de stock, estado de lotes'],
    ['Auditor / Ente de control', 'Filtros de consulta de la bitácora', 'Bitácora filtrada + PDF fiel a lo filtrado'],
    ['Cliente', 'Cédula/RIF y nombre (para la factura)', 'Factura / ticket'],
    ['BCV (fuente externa)', 'Tasa oficial del día', '—'],
]);

fd_reporte_seccion($pdf, '2. Procesos (nivel 1)', 'qué hace cada proceso y dónde vive en el código');
fd_reporte_tabla($pdf, [
    ['titulo' => 'N°', 'ancho' => 28, 'align' => 'C'],
    ['titulo' => 'Proceso', 'ancho' => 145],
    ['titulo' => 'Qué hace', 'ancho' => 350],
    ['titulo' => 'Archivos reales', 'ancho' => 247],
], [
    ['1.0', 'Autenticación y acceso', 'Verifica credenciales (bcrypt), bloquea por intentos fallidos y crea la sesión con el rol', 'login.php · config/auth.php'],
    ['2.0', 'Gestión de catálogo', 'CRUD lógico de medicamentos, categorías y productores (se desactivan, no se borran)', 'vistas/productos · php/producto_* · modulo/'],
    ['3.0', 'Gestión de inventario', 'Entradas al almacén, traslados entre lugares, correcciones (plazo 7 días), bajas de lote', 'asignaciones · php/lote_* · config/inventario.php'],
    ['4.0', 'Punto de venta', 'Carrito → cobro con pagos mixtos; descuenta FEFO del estante con bloqueo; reserva 10 min', 'carrito.php · pago.php · venta_procesar.php'],
    ['5.0', 'Tasación y configuración', 'Tasa del día (BCV cada 12 h o manual), formas de pago y datos fiscales', 'tasacion.php · configuracion.php'],
    ['6.0', 'Auditoría y reportes', 'Registra cada evento (quién, qué, cuándo, IP, resultado) y genera los PDF', 'config/auditoria.php · php/*_pdf.php'],
]);

fd_reporte_seccion($pdf, '3. Almacenes de datos', 'los cilindros del DFD y sus tablas reales');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Almacén', 'ancho' => 110],
    ['titulo' => 'Contenido', 'ancho' => 330],
    ['titulo' => 'Tablas reales', 'ancho' => 330],
], [
    ['D1 · Usuarios', 'Cuentas, permisos e intentos de acceso', 'usuario, roles, login_attempts'],
    ['D2 · Catálogo', 'Qué se vende y su clasificación', 'producto, categoria, productores'],
    ['D3 · Inventario', 'Cuánto hay, dónde está y qué se movió', 'producto_lote, movimiento_inventario, stock_reserva, entrada_correccion'],
    ['D4 · Ventas', 'Ventas, líneas, pagos y clientes', 'venta, venta_detalle, venta_pago, clientes'],
    ['D5 · Configuración', 'Tasas, formas de pago y parámetros', 'tasa_cambio_historial, metodo_pago, configuracion'],
    ['D6 · Bitácora', 'Constancia de todas las acciones', 'auditoria'],
]);

fd_reporte_seccion($pdf, '4. Flujos de datos principales', 'origen → destino y qué datos viajan');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Origen', 'ancho' => 120],
    ['titulo' => 'Destino', 'ancho' => 120],
    ['titulo' => 'Datos que viajan', 'ancho' => 530],
], [
    ['Usuario', '1.0 Autenticación', 'Credenciales (usuario y contraseña)'],
    ['1.0 Autenticación', 'Usuario', 'Sesión iniciada y rol asignado'],
    ['1.0 ↔ D1', 'Usuarios', 'Validación de credenciales y registro de intentos'],
    ['Usuario', '2.0 Catálogo', 'Medicamentos, categorías, bajas con motivo'],
    ['2.0 ↔ D2', 'Catálogo', 'CRUD lógico: desactivar, nunca borrar'],
    ['Usuario', '3.0 Inventario', 'Entradas, traslados y correcciones (plazo 7 días)'],
    ['3.0 ↔ D3', 'Inventario', 'Lotes FEFO, movimientos y reservas temporales'],
    ['3.0 Inventario', '2.0 Catálogo', 'Stock por lote y por lugar (almacén/estante)'],
    ['Usuario', '4.0 Punto de venta', 'Carrito, datos del cliente y pagos mixtos'],
    ['4.0 ↔ 3.0', 'Inventario', 'Stock vendible (FEFO) y reserva temporal de 10 min'],
    ['4.0 Punto de venta', 'D4 Ventas', 'Venta + líneas + pagos + cliente'],
    ['4.0 Punto de venta', 'Usuario', 'Ticket de la venta'],
    ['BCV → 5.0 → 4.0', 'Tasación', 'Tasa oficial del día aplicada al cobro'],
    ['5.0 ↔ D5', 'Configuración', 'Tasas, formas de pago y datos fiscales'],
    ['1.0 – 5.0', '6.0 Auditoría', 'Eventos: quién, qué, cuándo, IP y resultado'],
    ['6.0 ↔ D6', 'Bitácora', 'Escritura y consulta de la bitácora'],
    ['Auditor ↔ 6.0', 'Reportes', 'Filtros de consulta / bitácora + PDF fiel a lo filtrado'],
]);

fd_reporte_seccion($pdf, '5. Símbolos usados en el DFD');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Símbolo', 'ancho' => 150],
    ['titulo' => 'Significado', 'ancho' => 310],
    ['titulo' => 'Ejemplo en el proyecto', 'ancho' => 310],
], [
    ['Rectángulo', 'Entidad externa (persona o sistema fuera del alcance)', 'Vendedor, BCV'],
    ['Rectángulo numerado', 'Proceso (transforma datos)', '4.0 Punto de venta'],
    ['Cilindro', 'Almacén de datos (tablas de la BD)', 'D3 · Inventario'],
    ['Flecha etiquetada', 'Flujo de datos (qué viaja)', '«stock vendible (FEFO) · reserva 10 min»'],
]);

file_put_contents($DEST . 'dfd-tablas.pdf', $pdf->salida());
echo "dfd-tablas.pdf OK\n";

// ════════════════════════════════════════════════════════════
//  PDF 2 — MODELO ENTIDAD-RELACIÓN (en tablas)
// ════════════════════════════════════════════════════════════
$pdf = fd_reporte_nuevo('Modelo Entidad-Relación', 'Farmacia · esquema v18',
    'Documentación técnica', true, 'Sistema de gestión de farmacia · ER en tablas',
    'Entidades, atributos, relaciones y claves foráneas', 'A4');

fd_reporte_indicadores($pdf, [
    ['Entidades núcleo', '11'], ['Entidades soporte', '9'],
    ['Relaciones', '17'], ['FK reales', '8'], ['Tablas totales', '27'],
]);

fd_reporte_seccion($pdf, '1. Entidades del núcleo (catálogo, inventario y ventas)');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Entidad', 'ancho' => 105],
    ['titulo' => 'Atributos (PK = primaria · FK = foránea · UK = único)', 'ancho' => 445],
    ['titulo' => 'Descripción', 'ancho' => 220],
], [
    ['ROL', 'rol_id PK · rol_administrador · rol_visitante · rol_agregador', 'Flags de permiso; una fila por usuario'],
    ['USUARIO', 'usuario_id PK · nombre · usuario UK · clave (bcrypt) · email · activo · rol_id FK', 'Cuentas del personal'],
    ['CATEGORIA', 'categoria_id PK · nombre · iva_tipo · categoria_activo', 'Clasificación (se deshabilita, no se borra)'],
    ['PRODUCTOR', 'productor_id PK · nombre · email · teléfono · activo', 'Laboratorios / proveedores'],
    ['PRODUCTO', 'producto_id PK · codigo UK · nombre · precio · stock · stock_min/max · activo · baja_motivo · categoria_id FK · productor_id FK', 'Ficha del medicamento'],
    ['PRODUCTO_LOTE', 'lote_id PK · codigo · vencimiento · cantidad_inicial · cantidad_actual · ubicacion · activo · producto_id FK · departamento_id FK', 'Inventario real por lote y lugar'],
    ['DEPARTAMENTO', 'departamento_id PK · codigo UK · nombre · activo', 'Estantes / puntos de exhibición'],
    ['VENTA', 'venta_id PK · codigo_venta · fecha · total_usd · total_bs · tasa_cambio · estado · usuario_id FK', 'Cabecera de la venta'],
    ['VENTA_DETALLE', 'detalle_id PK · cantidad · precio_unitario · subtotal · venta_id FK · producto_id FK', 'Líneas de la venta'],
    ['VENTA_PAGO', 'pago_id PK · metodo FK · monto · referencia · venta_id FK', 'Pagos mixtos de una venta'],
    ['METODO_PAGO', 'metodo_codigo PK · nombre · moneda · es_efectivo · activo', 'Formas de pago configurables'],
], 'Sin entidades', 7.5);

fd_reporte_seccion($pdf, '2. Relaciones del núcleo (cardinalidades)');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Origen', 'ancho' => 120],
    ['titulo' => 'Card.', 'ancho' => 45, 'align' => 'C'],
    ['titulo' => 'Destino', 'ancho' => 140],
    ['titulo' => 'Significado', 'ancho' => 465],
], [
    ['ROL', '1:N', 'USUARIO', 'Un rol define los permisos de muchos usuarios'],
    ['CATEGORIA', '1:N', 'PRODUCTO', 'Una categoría clasifica muchos medicamentos'],
    ['PRODUCTOR', '1:N', 'PRODUCTO', 'Un productor fabrica muchos medicamentos'],
    ['PRODUCTO', '1:N', 'PRODUCTO_LOTE', 'Un medicamento tiene muchos lotes'],
    ['DEPARTAMENTO', '1:N', 'PRODUCTO_LOTE', 'Un departamento ubica muchos lotes'],
    ['USUARIO', '1:N', 'VENTA', 'Un usuario registra muchas ventas'],
    ['VENTA', '1:N', 'VENTA_DETALLE', 'Una venta tiene una o más líneas'],
    ['PRODUCTO', '1:N', 'VENTA_DETALLE', 'Un medicamento aparece en muchas líneas'],
    ['VENTA', '1:N', 'VENTA_PAGO', 'Una venta se cobra con uno o varios pagos'],
    ['METODO_PAGO', '1:N', 'VENTA_PAGO', 'Una forma de pago se usa en muchos cobros'],
]);

fd_reporte_seccion($pdf, '3. Entidades de soporte (trazabilidad y configuración)');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Entidad', 'ancho' => 150],
    ['titulo' => 'Atributos principales', 'ancho' => 400],
    ['titulo' => 'Para qué sirve', 'ancho' => 220],
], [
    ['MOVIMIENTO_INVENTARIO', 'movimiento_id PK · tipo · cantidad · stock_anterior/nuevo · motivo · fecha · producto_id, lote_id, usuario_id FK', 'Historial de todo lo que mueve el stock'],
    ['ENTRADA_CORRECCION', 'correccion_id PK · cantidad/lote/venc antes y después · motivo · movimiento_id, usuario_id FK', 'Correcciones de entradas (plazo 7 días) con valor anterior y actual'],
    ['STOCK_RESERVA', 'reserva_id PK · sesion_id · unidades · expira_en · producto_id FK', 'Reserva temporal (10 min) entre cajeros'],
    ['AUDITORIA', 'auditoria_id PK · usuario_nombre/rol · modulo · accion · resultado · ip · fecha', 'Bitácora de auditoría exportable a PDF'],
    ['CARRITO_PENDIENTE', 'usuario_id PK/FK · datos_carrito (JSON) · actualizado_en', 'Carrito que sobrevive al cierre de sesión'],
    ['CLIENTE', 'cliente_documento PK · nombre · compras · ultima_compra', 'Directorio de clientes por cédula/RIF'],
    ['TASA_CAMBIO_HISTORIAL', 'tasa_id PK · tasa · origen · fecha', 'Historial de tasas del dólar'],
    ['CONFIGURACION', 'clave PK · valor', 'Parámetros del sistema (tasa vigente, versión del esquema…)'],
    ['LOGIN_ATTEMPTS', 'attempt_id PK · ip · usuario · success · fecha', 'Bloqueo anti fuerza bruta'],
], 'Sin entidades', 7.5);

fd_reporte_seccion($pdf, '4. Relaciones de soporte');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Origen', 'ancho' => 170],
    ['titulo' => 'Card.', 'ancho' => 55, 'align' => 'C'],
    ['titulo' => 'Destino', 'ancho' => 170],
    ['titulo' => 'Significado', 'ancho' => 375],
], [
    ['PRODUCTO', '1:N', 'MOVIMIENTO_INVENTARIO', 'Todo movimiento pertenece a un medicamento'],
    ['PRODUCTO_LOTE', '1:N', 'MOVIMIENTO_INVENTARIO', 'Y a un lote concreto'],
    ['USUARIO', '1:N', 'MOVIMIENTO_INVENTARIO', 'Quién lo ejecutó'],
    ['MOVIMIENTO_INVENTARIO', '1:N', 'ENTRADA_CORRECCION', 'Una entrada puede corregirse varias veces'],
    ['PRODUCTO', '1:N', 'STOCK_RESERVA', 'Reservas temporales por medicamento'],
    ['USUARIO', '1:N', 'AUDITORIA', 'Cada acción queda a nombre de alguien'],
    ['USUARIO', '1:0..1', 'CARRITO_PENDIENTE', 'Un carrito guardado por usuario'],
]);

fd_reporte_seccion($pdf, '5. Claves foráneas reales del esquema', 'las demás uniones son lógicas (por código)');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Constraint', 'ancho' => 160],
    ['titulo' => 'De → A', 'ancho' => 390],
    ['titulo' => 'Al borrar', 'ancho' => 220],
], [
    ['producto_ibfk_1', 'producto.categoria_id → categoria.categoria_id', 'Sin acción (nada se borra)'],
    ['producto_ibfk_2', 'producto.usuario_id → usuario.usuario_id', '—'],
    ['fk_lote_producto', 'producto_lote.producto_id → producto.producto_id', 'ON DELETE CASCADE'],
    ['fk_lote_departamento', 'producto_lote.departamento_id → departamentos.departamento_id', 'ON DELETE SET NULL'],
    ['venta_ibfk_1', 'venta.usuario_id → usuario.usuario_id', '—'],
    ['venta_detalle_ibfk_1', 'venta_detalle.venta_id → venta.venta_id', 'ON DELETE CASCADE'],
    ['venta_detalle_ibfk_2', 'venta_detalle.producto_id → producto.producto_id', '—'],
    ['fk_reserva_producto', 'stock_reserva.producto_id → producto.producto_id', 'ON DELETE CASCADE (v18)'],
]);

file_put_contents($DEST . 'er-tablas.pdf', $pdf->salida());
echo "er-tablas.pdf OK\n";
