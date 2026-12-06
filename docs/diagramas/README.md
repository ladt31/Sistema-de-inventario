# Farmacia — Diagrama de Flujo de Datos y Modelo Entidad-Relación

> Documento con los diagramas del sistema (esquema v18): DFD de nivel 0 y
> nivel 1, modelo entidad-relación del núcleo y de soporte, más las **tablas
> descriptivas** de cada elemento. Las imágenes están en esta misma carpeta
> (`docs/diagramas/`).

---

## 1. Diagrama de Flujo de Datos

### 1.1 Nivel 0 — Contexto

![DFD Nivel 0](dfd-nivel0-contexto.png)

El sistema como un único proceso y sus entidades externas.

**Tabla 1 — Entidades externas del DFD**

| Entidad externa | Qué envía al sistema | Qué recibe del sistema |
|---|---|---|
| Vendedor / Cajero | Credenciales, ventas (carrito y pagos), consultas de stock | Ticket, stock vendible, precios del día |
| Administrador | Usuarios, precios, tasas, configuración, bajas con motivo | KPIs de ventas, alertas de stock, bitácora, reportes PDF |
| Agregador | Entradas de mercancía, traslados, categorías | Alertas de stock, estado de lotes |
| Auditor / Ente de control | Filtros de consulta de la bitácora | Bitácora filtrada + PDF exportado fiel a lo filtrado |
| Cliente | Cédula/RIF y nombre (para la factura) | Factura / ticket |
| BCV (fuente externa) | Tasa oficial del día | — |

### 1.2 Nivel 1 — Procesos y almacenes de datos

![DFD Nivel 1](dfd-nivel1-procesos.png)

**Tabla 2 — Procesos**

| N° | Proceso | Qué hace | Entradas principales | Salidas principales | Archivos reales |
|---|---|---|---|---|---|
| 1.0 | Autenticación y acceso | Verifica credenciales (bcrypt), bloquea por intentos, crea la sesión con el rol | Credenciales | Sesión y rol | `login.php`, `config/auth.php` |
| 2.0 | Gestión de catálogo | CRUD lógico de medicamentos, categorías y productores (se desactivan, no se borran) | Medicamentos, categorías, bajas con motivo | Ficha, catálogo activo | `vistas/productos*.php`, `php/producto_guardar.php`, `php/categoria_*.php`, `organizacion.php`, `models/`, `controllers/`, `vistas/modulo/` y `php/modulo/` |
| 3.0 | Gestión de inventario | Entradas al almacén, traslados entre lugares, correcciones (plazo 7 días), bajas de lote | Entradas, traslados, correcciones | Stock por lote y lugar, movimientos | `vistas/asignaciones.php`, `php/lote_*.php`, `php/entrada_corregir.php`, `config/inventario.php` |
| 4.0 | Punto de venta | Carrito → cobro con pagos mixtos; descuenta FEFO del estante con bloqueo de filas; reserva temporal de 10 min | Carrito, datos del cliente, pagos | Ticket, stock descontado, venta registrada | `vistas/carrito.php`, `vistas/pago.php`, `php/venta_procesar.php` |
| 5.0 | Tasación y configuración | Tasa del día (auto BCV cada 12 h o manual), formas de pago, datos fiscales | Tasa oficial, configuración | Tasa vigente, métodos de pago | `vistas/tasacion.php`, `vistas/configuracion.php`, `php/tasa_*.php` |
| 6.0 | Auditoría y reportes | Registra cada evento (quién, qué, cuándo, IP, resultado) y genera PDF | Eventos de todos los procesos, filtros del auditor | Bitácora en pantalla, PDF fiel a lo filtrado | `config/auditoria.php`, `vistas/auditoria.php`, `php/*_pdf.php` |

**Tabla 3 — Almacenes de datos**

| Almacén | Contenido | Tablas reales |
|---|---|---|
| D1 · Usuarios | Cuentas, permisos e intentos de acceso | `usuario`, `roles`, `login_attempts` |
| D2 · Catálogo | Qué se vende y su clasificación | `producto`, `categoria`, `productores` |
| D3 · Inventario | Cuánto hay, dónde y qué se movió | `producto_lote`, `movimiento_inventario`, `stock_reserva`, `entrada_correccion` |
| D4 · Ventas | Ventas, líneas, pagos y clientes | `venta`, `venta_detalle`, `venta_pago`, `clientes` |
| D5 · Configuración | Tasas, formas de pago y parámetros | `tasa_cambio_historial`, `metodo_pago`, `configuracion` |
| D6 · Bitácora | Constancia de todas las acciones | `auditoria` |

**Tabla 4 — Símbolos usados en el DFD**

| Símbolo | Significado | Ejemplo en el proyecto |
|---|---|---|
| Rectángulo | Entidad externa (persona o sistema fuera del alcance) | Vendedor, BCV |
| Rectángulo redondeado numerado | Proceso (transforma datos) | 4.0 Punto de venta |
| Cilindro | Almacén de datos (tablas) | D3 · Inventario |
| Flecha etiquetada | Flujo de datos (qué viaja) | "stock vendible (FEFO) · reserva 10 min" |

---

## 2. Modelo Entidad-Relación

### 2.1 Núcleo: catálogo, inventario y ventas

![ER Núcleo](er-nucleo-catalogo-inventario-ventas.png)

**Tabla 5 — Entidades del núcleo (atributos principales)**

| Entidad | Atributos (PK/FK marcados) | Descripción |
|---|---|---|
| ROL | `rol_id` PK · rol_administrador · rol_visitante · rol_agregador | Flags de permiso; una fila por usuario |
| USUARIO | `usuario_id` PK · nombre · usuario (UK) · clave (bcrypt) · email · activo · `rol_id` FK | Cuentas del personal |
| CATEGORIA | `categoria_id` PK · nombre · iva_tipo · categoria_activo | Clasificación (se deshabilita, no se borra) |
| PRODUCTOR | `productor_id` PK · nombre · email · teléfono · activo | Laboratorios/proveedores |
| PRODUCTO | `producto_id` PK · codigo (UK) · nombre · precio · stock · stock_minimo · stock_maximo · activo · baja_motivo · `categoria_id` FK · `productor_id` FK | Ficha del medicamento |
| PRODUCTO_LOTE | `lote_id` PK · codigo · vencimiento · cantidad_inicial · cantidad_actual · ubicacion · activo · `producto_id` FK · `departamento_id` FK | Inventario real por lote y lugar |
| DEPARTAMENTO | `departamento_id` PK · codigo (UK) · nombre · activo | Estantes/puntos de exhibición |
| VENTA | `venta_id` PK · codigo_venta · fecha · total_usd · total_bs · tasa_cambio · estado · `usuario_id` FK | Cabecera de la venta |
| VENTA_DETALLE | `detalle_id` PK · cantidad · precio_unitario · subtotal · `venta_id` FK · `producto_id` FK | Líneas de la venta |
| VENTA_PAGO | `pago_id` PK · metodo FK · monto · referencia · `venta_id` FK | Pagos mixtos de una venta |
| METODO_PAGO | `metodo_codigo` PK · nombre · moneda · es_efectivo · activo | Formas de pago configurables |

**Tabla 6 — Relaciones del núcleo (cardinalidad)**

| Origen | Cardinalidad | Destino | Significado |
|---|---|---|---|
| ROL | 1 : N | USUARIO | Un rol define los permisos de muchos usuarios |
| CATEGORIA | 1 : N | PRODUCTO | Una categoría clasifica muchos medicamentos |
| PRODUCTOR | 1 : N | PRODUCTO | Un productor fabrica muchos medicamentos |
| PRODUCTO | 1 : N | PRODUCTO_LOTE | Un medicamento tiene muchos lotes |
| DEPARTAMENTO | 1 : N | PRODUCTO_LOTE | Un departamento ubica muchos lotes |
| USUARIO | 1 : N | VENTA | Un usuario registra muchas ventas |
| VENTA | 1 : N | VENTA_DETALLE | Una venta tiene una o más líneas |
| PRODUCTO | 1 : N | VENTA_DETALLE | Un medicamento aparece en muchas líneas |
| VENTA | 1 : N | VENTA_PAGO | Una venta se cobra con uno o varios pagos |
| METODO_PAGO | 1 : N | VENTA_PAGO | Una forma de pago se usa en muchos cobros |

### 2.2 Soporte: trazabilidad y configuración

![ER Soporte](er-soporte-trazabilidad-config.png)

**Tabla 7 — Entidades de soporte**

| Entidad | Atributos principales | Para qué sirve |
|---|---|---|
| MOVIMIENTO_INVENTARIO | `movimiento_id` PK · tipo (ENTRADA/VENTA/TRASLADO/BAJA/AJUSTE) · cantidad · stock_anterior/nuevo · motivo · `producto_id/lote_id/usuario_id` FK | Historial de todo lo que mueve el stock |
| ENTRADA_CORRECCION | `correccion_id` PK · cantidad/lote/venc antes y después · motivo · `movimiento_id/usuario_id` FK | Correcciones de entradas (plazo 7 días), con valor anterior y actual |
| STOCK_RESERVA | `reserva_id` PK · sesion_id · unidades · expira_en · `producto_id` FK | Reserva temporal (10 min) entre cajeros |
| AUDITORIA | `auditoria_id` PK · usuario_nombre/rol · modulo · accion · resultado · ip · fecha | Bitácora de auditoría exportable a PDF |
| CARRITO_PENDIENTE | `usuario_id` PK/FK · datos_carrito (JSON) · actualizado_en | Carrito que sobrevive al cierre de sesión |
| CLIENTE | `cliente_documento` PK · nombre · compras · ultima_compra | Directorio de clientes por cédula/RIF |
| TASA_CAMBIO_HISTORIAL | `tasa_id` PK · tasa · origen · fecha | Historial de tasas del dólar |
| CONFIGURACION | `clave` PK · valor | Parámetros del sistema (tasa vigente, versión del esquema…) |
| LOGIN_ATTEMPTS | `attempt_id` PK · ip · usuario · success · fecha | Anti fuerza bruta |

**Tabla 8 — Relaciones de soporte**

| Origen | Cardinalidad | Destino | Significado |
|---|---|---|---|
| PRODUCTO | 1 : N | MOVIMIENTO_INVENTARIO | Todo movimiento pertenece a un medicamento |
| PRODUCTO_LOTE | 1 : N | MOVIMIENTO_INVENTARIO | Y a un lote concreto |
| USUARIO | 1 : N | MOVIMIENTO_INVENTARIO | Quién lo ejecutó |
| MOVIMIENTO_INVENTARIO | 1 : N | ENTRADA_CORRECCION | Una entrada puede corregirse varias veces |
| PRODUCTO | 1 : N | STOCK_RESERVA | Reservas temporales por medicamento |
| USUARIO | 1 : N | AUDITORIA | Cada acción queda a nombre de alguien |
| USUARIO | 1 : 0..1 | CARRITO_PENDIENTE | Un carrito guardado por usuario |

> Nota: `AUDITORIA`, `CLIENTE`, `TASA_CAMBIO_HISTORIAL` y `CONFIGURACION`
> guardan referencias lógicas (sin FK física) para no romperse si se depura
> otra tabla; las FK reales del esquema están en la sección 3 del documento
> `arquitectura-y-conexiones.md`.

---

## 3. Cómo se generaron

Las imágenes se produjeron con **Mermaid** (diagramas como código) renderizado en navegador a 2×/4K y los PDF imprimiendo las mismas páginas (contenido vectorial, nítido a cualquier zoom).

## 4. Versiones simplificadas (`*-simple.*`)

Los mismos 4 diagramas en versión resumida — solo los puntos principales:

| Archivo | Qué conserva |
|---|---|
| `dfd-nivel0-contexto-simple` | 3 entidades externas (Usuarios, Cliente, BCV) y sus flujos esenciales |
| `dfd-nivel1-procesos-simple` | 3 procesos (Acceso, Inventario, Punto de venta) y 4 almacenes |
| `er-nucleo-catalogo-inventario-ventas-simple` | 7 entidades con solo PK/FK y su dato principal |
| `er-soporte-trazabilidad-config-simple` | Movimientos, reservas y auditoría con sus campos clave |

*Esquema v18 — Farmacia.*
