# Farmacia — Mapa de funcionamiento y conexiones del sistema

> Documento técnico de referencia: **cómo funciona cada parte y con qué está
> conectada** (vistas ↔ endpoints ↔ funciones del núcleo ↔ tablas de la base de
> datos), con extractos del código. Complementa a
> `preparacion-entrevista-tecnica.md`.

---

## 1. Vista general: las 4 capas y quién habla con quién

```
┌────────────────────────────────────────────────────────────────────┐
│ NAVEGADOR (HTML + Bootstrap + JS con fetch)                        │
└──────────────┬─────────────────────────────────────────────────────┘
               │ GET / POST (formularios y AJAX, siempre con CSRF)
┌──────────────▼─────────────────────────────────────────────────────┐
│ CAPA DE PRESENTACIÓN                                               │
│  index.php ............ front controller: autentica, autoriza,      │
│                         enruta ?vista= e incluye el layout+vista   │
│  vistas/*.php ......... pantallas (solo lectura + formularios)     │
│  vistas/modulo/views/*.php ... pantallas del submódulo (layout propio)    │
└──────────────┬─────────────────────────────────────────────────────┘
               │ POST a endpoints / include de funciones
┌──────────────▼─────────────────────────────────────────────────────┐
│ CAPA DE ACCIÓN (php/*.php y php/modulo/*.php)                      │
│  Validan sesión + CSRF + rol → llaman al núcleo → flash+redirect   │
└──────────────┬─────────────────────────────────────────────────────┘
               │ llamadas a funciones
┌──────────────▼─────────────────────────────────────────────────────┐
│ NÚCLEO (config/*.php)                                              │
│  config.php (conexión PDO) · helpers.php · auth.php (sesiones/    │
│  roles/CSRF) · inventario.php (lotes/stock/reservas) ·             │
│  auditoria.php (bitácora) · esquema.php (migraciones) ·            │
│  pdf_reporte.php (generador PDF)                                   │
└──────────────┬─────────────────────────────────────────────────────┘
               │ SQL (prepared statements, transacciones, FOR UPDATE)
┌──────────────▼─────────────────────────────────────────────────────┐
│ BASE DE DATOS MySQL/MariaDB — 27 tablas (esquema v18)              │
└────────────────────────────────────────────────────────────────────┘
```

Regla de oro del proyecto: **las vistas nunca tocan la BD directamente con
escrituras**; escriben solo a través de los endpoints, y los endpoints nunca
imprimen HTML (responden con `flash()` + `redirigir()`, o JSON en los
servicios AJAX).

---

## 2. Conexión página por página (quién con quién)

### 2.1 Punto de venta (el flujo más importante)

| Vista | Se conecta con | Tablas que toca |
|---|---|---|
| `vistas/productos.php` + `vistas/_tarjeta_producto.php` | `php/carrito_agregar.php` (agregar), `php/producto_eliminar.php` (baja con motivo), `index.php?vista=producto_form` (editar) | `producto`, `producto_lote` (lectura) |
| `vistas/carrito.php` | `php/carrito_actualizar.php` (cantidades), `php/carrito_eliminar.php` (quitar/vaciar), `js/carrito_stock.js` → `php/carrito_stock_disponible.php` (stock en vivo JSON) | sesión + `stock_reserva` (libera al entrar) |
| `vistas/pago.php` | `php/venta_procesar.php` (procesar), `php/cliente_buscar.php` (autocompletar cédula) | aparta en `stock_reserva`; lee `producto_lote` |
| `php/venta_procesar.php` | `inv_descontar_fefo()` (inventario.php), `aud_registrar()`, `eliminar_carrito_pendiente()` | **transacción**: `venta`, `venta_detalle`, `venta_pago`, `producto_lote`, `movimiento_inventario`, `clientes`, `stock_reserva` |

Flujo de la venta (conexiones en orden):

```
Carrito --POST--> php/carrito_agregar.php --llama--> reserva_disponible()
                    (¿hay stock en estante?      (config/inventario.php →
                     descontando reservas ajenas)  SELECT producto_lote)

Pagar (vista=pago) --al cargar--> reserva_guardar()  --INSERT--> stock_reserva
                    --POST--> php/venta_procesar.php
                         ├─ beginTransaction()
                         ├─ inv_descontar_fefo()  --FOR UPDATE--> producto_lote
                         ├─ INSERT venta / venta_detalle / venta_pago
                         ├─ INSERT movimiento_inventario (VENTA)
                         ├─ commit()
                         ├─ upsert clientes (después del commit)
                         └─ reserva_liberar() + aud_registrar('ventas','venta')
```

Extracto de la conexión clave (`php/venta_procesar.php`):

```php
require_once __DIR__ . '/../config/inventario.php';   // ← núcleo de inventario
// dentro de la transacción:
$usados = inv_descontar_fefo($pdo, $pid, $uds, 'VENTA', $motivo, $uid);
// ...
$pdo->commit();
reserva_liberar($pdo, reserva_sesion_id());            // suelta la reserva
```

### 2.2 Inventario y lotes

| Vista/endpoint | Se conecta con | Tablas |
|---|---|---|
| `vistas/asignaciones.php` | `php/lote_guardar.php` (entrada/editar), `php/lote_traslado.php`, `php/lote_estado.php` (baja/reactivar), `php/entrada_reglas_guardar.php` | `producto_lote`, `producto`, `movimiento_inventario`, `departamentos` |
| `php/lote_traslado.php` | `inv_trasladar()` (inventario.php) | mueve unidades entre lotes del mismo código; `movimiento_inventario` (TRASLADO) |
| `vistas/entradas.php` | `php/entrada_corregir.php` | `movimiento_inventario` (ENTRADA/AJUSTE), `entrada_correccion`, `producto_lote` |
| `vistas/stock_bajo.php` | (solo lectura; enlaces a asignaciones) | `producto` + `producto_lote` (agregación estante/almacén) |

La conexión troncal del inventario (`config/inventario.php`):

```php
inv_ubicaciones($pdo, $producto_id);   // total / almacén / estante
inv_trasladar($pdo, $lote_id, $destino, $cantidad, $motivo, $usuario_id);
inv_descontar_fefo($pdo, $producto_id, $cantidad, $tipo, $motivo, $usuario_id);
reserva_disponible($pdo, $producto_id, $sesion);     // estante − reservas ajenas
reserva_guardar($pdo, $sesion, $producto_id, $unidades);
inv_sincronizar_producto($pdo, $producto_id);        // recalcula producto_stock
```

### 2.3 Catálogo, categorías y bajas

| Vista | Se conecta con | Tablas |
|---|---|---|
| `vistas/producto_form.php` | `php/producto_guardar.php` | `producto`, `categoria`, `producto_lote` (primer lote), `producto_departamento` |
| `vistas/categorias.php` | `php/categoria_guardar.php`, `php/categoria_eliminar.php` (deshabilitar), `php/categoria_activar.php` | `categoria` (conteo de `producto`) |
| `vistas/productos_desactivados.php` | `php/producto_reactivar.php` | `producto` (activos=0) + motivo de baja |
| `vistas/_tarjeta_producto.php` | `php/producto_eliminar.php` | `producto` (baja lógica con motivo) |

La baja con motivo (`config/inventario.php`):

```php
producto_desactivar($id, $usuario_id, $motivo);   // guarda producto_baja_motivo
producto_baja_bloquea_reactivacion($motivo);      // perdida/robo/vencido/danado
producto_reactivar($id);                          // rechaza si el motivo bloquea
```

### 2.4 Usuarios, roles y acceso

| Vista/endpoint | Se conecta con | Tablas |
|---|---|---|
| `login.php` (autopost) | `config/auth.php` → `autenticar_usuario()` | `usuario`, `roles`, `login_attempts`, `visitas` |
| `register.php` | `registrarUsuario()` (auth.php) | `usuario`, `roles` (transacción) |
| `vistas/user_list.php` | `php/user_toggle.php` (activar/desactivar) | `usuario`, `roles` |
| `vistas/user_update.php` | modo nuevo: `index.php?vista=user_update` · edición: `php/user_save.php` | `usuario`, `roles` (transacción + doble auth) |
| `index.php` (menú) | `puede_gestionar_usuarios()`, `puede_agregar()` | `roles` (flags por rol) |

Cadena de autenticación:

```
login.php --POST--> config/auth.php:autenticar_usuario()
   ├─ SELECT usuario JOIN roles (bcrypt password_verify)
   ├─ registrar_intento_login() → login_attempts   (anti fuerza bruta)
   ├─ $_SESSION['usuario'] = [...]                  (sesión + regeneración)
   └─ restaurar_carrito_pendiente() → carrito_pendiente
```

### 2.5 Gestión, tasación, configuración y reportes

| Vista | Se conecta con | Tablas |
|---|---|---|
| `vistas/tasacion.php` | `php/tasa_guardar.php`, `php/tasa_actualizar.php` | `configuracion`, `tasa_cambio_historial` |
| `vistas/configuracion.php` | `php/configuracion_guardar.php`, `php/forma_pago_guardar.php` | `configuracion`, `metodo_pago`, `categoria` (IVA) |
| `vistas/formas_pago.php` | `php/forma_pago_guardar.php` (crear/editar/activar/desactivar) | `metodo_pago` |
| `vistas/reportes.php` | `php/reporte_*_pdf.php` (4 reportes) | lectura agregada de `producto`, `producto_lote`, `departamentos`, `venta*` |
| `vistas/auditoria.php` | `php/auditoria_pdf.php` | `auditoria` (filtros + paginación) |

Los reportes y la auditoría comparten el generador:

```
php/reporte_almacen_pdf.php ─┐
php/reporte_ventas_pdf.php ──┼─ require config/pdf_reporte.php ─ FDPdf
php/reporte_producto_pdf.php ─┤   (fuente Helvetica, WinAnsi, xref a mano)
php/auditoria_pdf.php ────────┘
```

### 2.6 Submódulo Departamentos & Productores

```
organizacion.php (sesión admin/agregador)
   └─ views/departamentos.php ──click──► js: desactivarDep()
        └─ POST php/modulo/departamentos.php
             └─ controllers/DepartamentoController.php
                  ├─ validateCsrf()  (config/Security.php)
                  ├─ desactivar(): conexion() + inv_trasladar()   ← reutiliza el núcleo
                  │    (devuelve lotes al almacén y fusiona por código)
                  └─ aud_registrar()                               ← bitácora central
             (mismo patrón: ProductorController, ProductoController,
              AsignacionController → models/*.php → tabla propia)
```

Conexión importante: el API del módulo carga los helpers del sistema padre
(`require_once $padre . '/config/auth.php'`), así que **comparte sesión,
permisos y bitácora** con la aplicación principal.

---

## 3. Mapa de la base de datos (qué tabla está unida a cuál)

### 3.1 Diagrama entidad-relación (tablas principales)

```
roles 1───∞ usuario 1───∞ venta 1───∞ venta_detalle ∞───1 producto
                              │                │
                              │                └∞ venta_pago ∞── metodo_pago
                              └∞ movimiento_inventario (auditoría de stock)

categoria 1───∞ producto ∞───1 productores
                  │ 1
                  │ ∞
                  ▼
            producto_lote ∞───1 departamentos   (ON DELETE SET NULL)
                  │ 1
                  ▼
        movimiento_inventario  (ENTRADA/VENTA/TRASLADO/BAJA/AJUSTE)
        entrada_correccion     (correcciones: antes/después + motivo)

stock_reserva ∞───1 producto      (reserva temporal entre cajeros, v18)
carrito_pendiente ∞───1 usuario   (carrito guardado entre sesiones)
clientes (independiente; clave = documento)
auditoria (independiente; guarda usuario/rol/IP como texto)
tasa_cambio_historial (independiente; historial de tasas)
login_attempts / password_reset (seguridad)
visitas / solicitudes_stock (panel del dashboard)
producto_departamento = tabla puente producto ∞∞ departamentos
productos (tabla legado del módulo, ya no se usa en el flujo principal)
```

### 3.2 Relaciones con clave foránea REAL (InnoDB)

| FK | De → A | Comportamiento al borrar |
|---|---|---|
| `producto_ibfk_1` | `producto.categoria_id` → `categoria` | restrictivo (y ya nada se borra) |
| `producto_ibfk_2` | `producto.usuario_id` → `usuario` | — |
| `fk_lote_producto` | `producto_lote.producto_id` → `producto` | `ON DELETE CASCADE` |
| `fk_lote_departamento` | `producto_lote.departamento_id` → `departamentos` | `ON DELETE SET NULL` (¡por eso hoy se desactiva en vez de eliminar!) |
| `venta_ibfk_1` | `venta.usuario_id` → `usuario` | — |
| `venta_detalle_ibfk_1` | `venta_detalle.venta_id` → `venta` | `ON DELETE CASCADE` |
| `venta_detalle_ibfk_2` | `venta_detalle.producto_id` → `producto` | — |
| `fk_reserva_producto` | `stock_reserva.producto_id` → `producto` | `ON DELETE CASCADE` (v18) |

El resto de uniones son **lógicas** (se respetan por código, sin FK física):
`usuario.rol_id → roles`, `producto.productor_id → productores`,
`movimiento_inventario.(producto|lote|usuario)_id`,
`entrada_correccion.(movimiento|lote|usuario)_id`,
`venta_pago.metodo → metodo_pago.metodo_codigo`,
`auditoria.usuario_id → usuario`, `solicitudes_stock`,
`visitas`, `carrito_pendiente`.

---

## 4. Flujos completos paso a paso (conexiones en cadena)

### 4.1 Iniciar sesión

```
login.php --POST usuario/clave+CSRF-->
   config/auth.php:autenticar_usuario()
     ├─ SELECT u JOIN roles WHERE usuario_usuario = :u AND activo = 1
     ├─ password_verify(clave, hash bcrypt)
     ├─ intentos fallidos >= MAX ? bloqueado  (login_attempts)
     ├─ registrar_intento_login(exito=1)      (limpia fallos previos)
     ├─ $_SESSION['usuario'] = [id, admin, agregador, login...]
     ├─ restaurar_carrito_pendiente(usuario)  ($_SESSION['carrito'])
     └─ aud_registrar('sesion','iniciar_sesion')
index.php (cualquier página autenticada)
   └─ helpers.php → asegurar_esquema()        (migraciones pendientes v5→v18)
```

### 4.2 Vender (el recorrido completo)

```
1. Productos --[Agregar]--> carrito_agregar.php
     └─ reserva_disponible(): estante − reservas de OTROS cajeros
2. Carrito --[Pagar]--> vista=pago
     └─ reserva_guardar(sesión, producto, uds)  → stock_reserva (10 min)
3. pago.php --[Procesar venta]--> venta_procesar.php (transacción)
     ├─ valida cliente (RIF con dígito verificador) y pagos mixtos
     ├─ inv_descontar_fefo(): SELECT lotes del ESTANTE ... FOR UPDATE
     │      → UPDATE cantidad_actual lote por lote (FEFO)
     │      → INSERT movimiento_inventario (VENTA) por lote
     ├─ INSERT venta → venta_detalle → venta_pago
     ├─ commit()
     ├─ upsert clientes (documento ↔ nombre)
     ├─ reserva_liberar(sesión)
     ├─ eliminar_carrito_pendiente(usuario)
     └─ aud_registrar('ventas','venta', detalle con líneas y pagos)
4. ventas_listado?ticket=N  → ticket.php (impresión del ticket)
```

### 4.3 Deshabilitar un departamento (conexión módulo ↔ núcleo)

```
vistas/modulo/views/departamentos.php --[Deshabilitar]-->
php/modulo/departamentos.php (sesión + CSRF) -->
DepartamentoController::desactivar()
   ├─ conexion()                    ← config.php (MISMA conexión de la TX)
   ├─ beginTransaction()
   ├─ por cada lote activo con unidades:
   │    inv_trasladar(pdo, lote, destino=0, uds, 'Deshabilitar…')
   │      → UPDATE lote origen (resta)
   │      → INSERT/UPDATE lote del mismo código en almacén (fusiona)
   │      → 2 × movimiento_inventario (TRASLADO)
   ├─ UPDATE departamentos SET activo = 0
   ├─ commit()
   └─ aud_registrar('inventario','desactivar', …)
```

### 4.4 Cada acción sensible deja rastro (auditoría)

```
endpoint de acción ──► aud_registrar(modulo, accion, descripcion, extras)
                          └─► INSERT auditoria
                                (usuario_nombre, usuario_rol, ip, pagina,
                                 modulo, accion, descripcion, resultado,
                                 detalle JSON, creado_en)
vistas/auditoria.php ◄── aud_consulta(filtros) ──► SELECT auditoria
php/auditoria_pdf.php ◄─ mismos filtros por GET → PDF fiel a lo filtrado
```

---

## 5. Conexiones de archivos (quién incluye a quién)

```
config/config.php ............ define DB_* y crea la conexión PDO (conexion())
config/helpers.php ........... utilidades + require de:
                                 inventario.php, auditoria.php, esquema.php
                                 y si hay sesión: asegurar_esquema()
config/auth.php .............. sesiones, roles, CSRF, login, carrito pendiente
config/inventario.php ........ usa conexion(); es requerido por los endpoints
config/auditoria.php ......... usa conexion(); aud_* usado por TODO el sistema
config/pdf_reporte.php ....... clase FDPdf; requerido solo por php/*_pdf.php
php/*.php .................... requieren config.php + helpers.php + auth.php
                               (y el endpoint añade el que necesite:
                                inventario.php, pdf_reporte.php…)
vistas/*.php ................. se incluyen DESDE index.php (ya con sesión y
                               helpers cargados); requieren poco o nada
php/modulo/*.php ............. cargan Database/Security/modelos propios
                               + config/helpers/auth del padre (sesión única)
```

---

## 6. Cómo mostrar esto en la entrevista

1. **Dibuja las 4 capas** (sección 1) y explica la regla: vistas no escriben,
   endpoints no imprimen.
2. **Recorre un flujo completo** (4.2 la venta es el mejor): nombra cada
   archivo y cada tabla que toca, y remata con "todo eso es una sola
   transacción con bloqueo de filas".
3. **Muestra el ER** (sección 3) y señala la FK `ON DELETE SET NULL` como la
   lección que llevó al borrado lógico.
4. Cierra con la auditoría (4.4): "ninguna acción sensible queda sin constancia
   de quién, cuándo, desde dónde y con qué resultado".

*Documento generado como referencia técnica del proyecto Farmacia (esquema v18).*
