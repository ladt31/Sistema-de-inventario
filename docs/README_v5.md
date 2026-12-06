# Farmacia v5 — Novedades

Esta versión **no elimina nada** de la v4: agrega cinco funciones y ajusta las
pantallas necesarias para integrarlas.

| # | Función | Dónde está | Quién accede |
|---|---------|-----------|--------------|
| 1 | **Tasación** (tasa del día) | Menú *Gestión → Tasación* | Solo Administrador |
| 2 | **Ticket de venta** imprimible | Botón *Ticket* en el historial y aviso al terminar una venta | Empleados (todas) · Cliente (las suyas) |
| 3 | **Medicamento ≠ Asignación (lote)** | Menú *Gestión → Asignaciones (lotes)* | Administrador y Agregador |
| 4 | **Categorías** (crear, editar, eliminar, listar) | Menú *Gestión → Categorías* | Administrador y Agregador (eliminar: solo Admin) |
| 5 | **Filtros del historial de ventas** | Vista *Ventas* | Todos (el filtro por usuario solo empleados) |

---

## Instalación

### Si ya usas el sistema (base de datos `farmacia` existente)

1. **Haz un respaldo** de la base de datos desde phpMyAdmin (Exportar).
2. Copia la carpeta `farmadescuento` en `C:\xampp\htdocs\`.
3. Entra al sistema. La primera vez que un usuario inicia sesión se aplica sola
   la migración `sql/migracion_v5.sql` (solo **agrega** tablas y columnas).

   Si prefieres hacerlo a mano: phpMyAdmin → `farmacia` → *Importar* →
   `sql/migracion_v5.sql`. Se puede ejecutar varias veces sin problema.

### Instalación nueva (base de datos vacía)

1. Crea la base de datos `farmacia` en phpMyAdmin.
2. Importa `farmacia_v5_completo.sql` (está junto a la carpeta del
   proyecto: es el dump original + la migración v5).

> Usa una sola versión del sistema contra la misma base de datos. Si vendes con
> la v4 después de migrar, esa venta descuenta el stock de la ficha pero no de
> los lotes, y los totales dejarían de coincidir.

---

## 1. Tasación

- La tasa vigente sigue guardándose en `configuracion.tasa_cambio` (todo el
  sistema la lee con `obtener_tasa_cambio_global()`), y ahora cada cambio queda
  en la tabla **`tasa_cambio_historial`** (fecha, valor, origen, usuario, nota).
- **Modo manual**: la tasa solo cambia cuando un administrador la guarda.
  **Modo automático**: se refresca desde el BCV cada 12 h (comportamiento
  anterior). Guardar una tasa a mano activa el modo manual.
- Candados aplicados para que **solo el administrador** la modifique:
  - `index.php` bloquea la vista `tasacion` a otros roles.
  - `php/tasa_guardar.php` y `php/tasa_actualizar.php` rechazan a no-admins.
  - En el formulario de medicamento la tasa es de solo lectura para el agregador
    y `php/producto_guardar.php` la ignora si no la envía un administrador.
  - `php/venta_procesar.php` ya **no confía en la tasa del formulario**: usa la
    del servidor.

## 2. Tickets

- `ticket.php?id=N` muestra el ticket; `&f=80` (térmica 80 mm, por defecto),
  `&f=58` (térmica 58 mm) o `&f=carta` (hoja estándar). `&imprimir=1` abre el
  diálogo de impresión automáticamente.
- En el diálogo de impresión del navegador elige la impresora térmica y márgenes
  *Ninguno*; el tamaño de papel lo fija la propia página (`@page`).
- Datos de la empresa (RIF, dirección, teléfono, pie): constantes `EMPRESA_*` y
  `TICKET_PIE` en `config/config.php`. Las que queden vacías no se imprimen.
- El carrito ahora pide **método de pago** (obligatorio), referencia y, de forma
  opcional, nombre y cédula/RIF del cliente.

## 3. Medicamento y Asignación (lote)

| Concepto | Tabla | Qué guarda |
|----------|-------|-----------|
| **Medicamento** | `producto` | Qué es: código, nombre, precio, categoría, principio activo, receta, foto… |
| **Asignación / lote** | `producto_lote` | Cuánto hay: lote, vencimiento, cantidad, ubicación, departamento |

- `producto.producto_stock` se conserva como **total sincronizado** (suma de los
  lotes activos), por eso el carrito, las alertas de stock y el panel siguen
  funcionando igual.
- Al **crear** un medicamento se registra su *asignación inicial*. Al **editarlo**
  ya no se toca el stock: los lotes se listan en la ficha y se gestionan en
  *Asignaciones* (nuevo lote, ajuste de cantidad con motivo, dar de baja,
  reactivar, eliminar).
- Las ventas descuentan en orden **FEFO** (primero el lote que vence antes) y
  cada movimiento de `movimiento_inventario` indica el `lote_id` afectado.
- La migración convierte en lote lo que cada medicamento ya tenía en su ficha.
- Lógica central: `config/inventario.php`.

## 4. Categorías

- CRUD completo en `vistas/categorias.php` con buscador y conteo de medicamentos
  y unidades por categoría. Nueva columna opcional `categoria_descripcion`.
- No se puede eliminar una categoría que todavía tiene medicamentos.

## 5. Filtros del historial de ventas

- Rango de fechas (con atajos: hoy, 7 días, este mes, mes anterior), categoría,
  método de pago, usuario y texto (código, cliente, cédula o referencia).
- Los totales (ventas, USD, Bs.) corresponden a **todo** el resultado filtrado.
  Con filtro de categoría se muestra además lo vendido solo de esa categoría.
- Las ventas anteriores a la v5 aparecen con método de pago *Sin especificar*.

---

## Archivos

**Nuevos**

```
ticket.php
config/esquema.php          auto-migración de la base de datos
config/inventario.php       lógica de lotes (FEFO, sincronización de stock)
vistas/tasacion.php         php/tasa_guardar.php
vistas/categorias.php       php/categoria_guardar.php · php/categoria_eliminar.php
vistas/asignaciones.php     php/lote_guardar.php · php/lote_estado.php
sql/migracion_v5.sql
```

**Modificados** (los cambios están marcados con comentarios `v5`)

```
index.php                   rutas, permisos y menú "Gestión"
config/config.php           zona horaria y datos de la empresa para el ticket
config/helpers.php          historial y modo de la tasa, métodos de pago
php/tasa_actualizar.php     solo administradores
php/producto_guardar.php    tasa solo admin · alta crea el primer lote
php/venta_procesar.php      tasa del servidor, método de pago, descuento FEFO
vistas/carrito.php          método de pago, referencia y cliente
vistas/producto_form.php    sección de asignaciones separada de la ficha
vistas/productos.php        accesos a los lotes · mensajes · búsqueda corregida
vistas/ventas_listado.php   filtros, totales y botón Ticket
vistas/inicio.php           tarjetas de Tasación y Categorías
organizacion.php            ?tab=asignaciones abre la nueva vista
```

## Corrección incluida

El buscador de **Productos** fallaba con `SQLSTATE[HY093]` (el mismo marcador
`:q` repetido en una consulta preparada). Quedó corregido en `vistas/productos.php`.
