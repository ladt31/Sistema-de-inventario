# Qué es el sistema

Farmacia es un sistema web para administrar una farmacia: catálogo de medicamentos, inventario por lotes (almacén y departamentos), ventas con pagos en dólares y bolívares, y reportes en PDF, incluido un reporte fiscal para el SENIAT. Funciona en el navegador, en una PC con XAMPP o en cualquier PC con Docker.

| Área | Qué resuelve |
| --- | --- |
| Productos | Ficha de cada medicamento: código de barras, precio en USD y Bs., IVA propio (exento, 8 %, 16 %, 31 % o personalizado), venta individual o por paquete, categoría, laboratorio, foto, receta |
| Inventario | Lotes con vencimiento, entradas al almacén (corregibles), traslados a departamentos, bajas por vencimiento o daño |
| Ventas | Carrito, cobro con varios métodos a la vez (pago mixto) y formas de pago configurables, vuelto autorizado, ticket imprimible con desglose de IVA |
| Tasa de cambio | Tasa del dólar del día, manual o automática desde el BCV |
| Reportes PDF | Almacén, departamentos, ficha de stock y reporte fiscal de ventas (diario, semanal, mensual, anual) |
| Administración | Usuarios y roles, categorías, departamentos, productores y datos fiscales de la empresa |

Lo usan tres tipos de usuario: el **administrador** (todo), el **agregador** u operador (inventario, ventas y reportes) y el **cliente** (consulta el catálogo, compra y ve sus compras).

# Arquitectura y tecnologías

{{DIAGRAMA}}

El usuario abre pantallas (`index.php` decide cuál y si tiene permiso) y envía formularios a los archivos de `php/`. Ambos usan el núcleo `config/`, el único que habla con la base de datos.

| Pieza | Tecnología |
| --- | --- |
| Lenguaje del servidor | PHP 8.2 con PDO (consultas preparadas) |
| Base de datos | MariaDB 10.4 (XAMPP) o 10.11 (Docker), base `farmacia` |
| Servidor web | Apache (XAMPP en Windows o contenedor Docker) |
| Interfaz | HTML, Bootstrap 5 (local), Font Awesome, JavaScript sin frameworks, modo claro y oscuro automático |
| PDF | Motor propio en `config/pdf_reporte.php` (sin librerías) |
| Pruebas | Python con pytest y Playwright (`tests/e2e/`) |

| Carpeta | Contenido |
| --- | --- |
| raíz | `index.php` (enrutador y menú), `login.php`, `register.php`, `forgot_password.php`, `logout.php`, `ticket.php` |
| `vistas/` | Una pantalla por archivo (productos, carrito, pago, ventas, asignaciones, reportes, usuarios, tasación, configuración…) |
| `php/` | Acciones: guardar, eliminar, cobrar, trasladar, reportes PDF, servicios JSON |
| `config/` | Configuración, conexión, sesión y permisos, funciones, inventario, motor PDF, migraciones |
| `organizacion.php`, `models/`, `controllers/`, `vistas/modulo/` y `php/modulo/` | Módulo Departamentos & Productores (estructura MVC con API JSON) |
| `sql/` | Volcado de la base y migraciones (bloqueada para la web) |
| `css/`, `js/`, `img/` | Estilos, scripts y fotos de productos |
| `docker/`, `Dockerfile`, `docker-compose.yml` | Instalación en Docker |
| `tests/` | Pruebas automáticas (bloqueada para la web) |

# Roles y permisos

Cada usuario tiene uno de tres roles, guardados como indicadores en la tabla `roles` (una fila por usuario): **Administrador**, **Agregador** (también llamado Operador) y **Cliente** (en el código, "visitante"). `index.php` bloquea cada pantalla según el rol y cada acción de `php/` vuelve a comprobarlo.

| Qué | Administrador | Agregador | Cliente |
| --- | --- | --- | --- |
| Ver catálogo, comprar, ver sus compras y su ticket | Sí | Sí | Sí |
| Ver todas las ventas y sus tickets | Sí | Sí | No |
| Crear y editar medicamentos | Sí | Sí | No |
| Eliminar medicamentos | Sí | No | No |
| Crear y editar categorías | Sí | Sí | No |
| Eliminar categorías | Sí | No | No |
| Lotes: entrada, traslado, edición, baja, reactivar | Sí | Sí | No |
| Lotes: eliminar | Sí | No | No |
| Alertas de stock, Asignaciones, Reportes PDF | Sí | Sí | No |
| Departamentos & Productores | Sí | Sí | No |
| Tasación, Configuración, Usuarios | Sí | No | No |
| Autorizar un vuelto (con su usuario y clave) | Sí | No | No |

Menú: Inicio, Productos y Ventas (o "Mis Compras" para el cliente) para todos; Alertas Stock, Departamentos & Productores y Gestión (Asignaciones, Categorías, Reportes PDF) para administrador y agregador; Tasación, Configuración y Usuarios solo para el administrador. Si alguien abre una pantalla sin permiso, vuelve al inicio con el aviso "acceso denegado".

# Acceso al sistema

Se entra con **nombre de usuario y clave** en `login.php`. La clave se comprueba con `password_verify` y el usuario debe estar activo.

| Función | Cómo funciona |
| --- | --- |
| Iniciar sesión | Usuario (máx. 60) y clave (máx. 128), con token CSRF. Al entrar se renueva el identificador de sesión y se registra la visita (usuario e IP) |
| Bloqueo por intentos | 5 intentos fallidos en 15 minutos bloquean la IP durante 15 minutos (tabla `login_attempts`) |
| Duración de la sesión | Se cierra tras 120 minutos sin actividad; cada página renueva el tiempo. La cookie es `httponly` y `SameSite=Lax` |
| Registrarse | `register.php`: nombre y apellido (letras, 3–40), correo opcional, usuario único (4–20, letras, números, `_` y `.`), clave de 7 o más. Crea una cuenta de cliente activa y entra directamente |
| Recuperar la clave | `forgot_password.php`: sin correo. Paso 1, se escriben usuario y correo y deben coincidir; paso 2, clave nueva (7 o más). Con 5 intentos fallidos en 15 minutos se bloquea |
| Cerrar sesión | `logout.php` guarda el carrito pendiente, borra la sesión y vuelve al login. Si la sesión vence, también vuelve al login |
| Carrito pendiente | Si se cierra la sesión (o vence) con productos en el carrito, se guardan y se restauran al volver a entrar. Se borra al vender o al vaciar el carrito |

Las claves se guardan cifradas con bcrypt (`password_hash`, costo 10).

# Panel de inicio y menú

El inicio cambia según el rol. No tiene gráficos; muestra avisos, indicadores y accesos directos.

| Rol | Qué ve |
| --- | --- |
| Administrador | Saludo con la fecha; indicadores de usuarios (totales, activos con %, inactivos, administradores); 6 accesos directos (Usuarios, Productos, Inventario, Ventas, Tasación, Categorías); los 5 usuarios más recientes, que se actualizan solos cada 30 segundos; panel de visitas de clientes y agregadores con buscador (7 por página) |
| Agregador | Saludo "Operador" y 4 accesos: Productos, Inventario, Ventas, Categorías |
| Cliente | Tarjetas "Catálogo de Productos" y "Mis Pedidos"; en el teléfono, los 4 productos más nuevos |

Administrador y agregador ven además dos avisos arriba: medicamentos **agotados** y con **stock bajo** (hasta 50 de cada uno), con enlace a cada producto.

La barra superior tiene el menú, el carrito (unidades y total en $) y el menú de perfil (nombre, correo, rol, fecha de acceso, cerrar sesión). En el teléfono, los no administradores tienen una barra inferior con Inicio, Categorías, Carrito y Perfil. La interfaz cambia sola a modo oscuro si el equipo lo usa, y los mensajes de éxito o error se ocultan solos a los pocos segundos.

# Productos

Un **medicamento** (tabla `producto`) describe qué es el producto; cuánto hay y dónde está vive en sus lotes (ver Inventario).

## Catálogo (Productos)

- **Agrupado por departamento:** una sección por cada departamento activo, con atajos arriba para saltar a cada uno. En cada sección aparecen los medicamentos que tienen unidades en ese departamento (lotes trasladados desde el almacén), con la cantidad que hay **ahí** («20 uds. aquí»). Un medicamento que está en varios departamentos aparece en cada uno, con la etiqueta «También en…».
- Lo que sigue solo en el almacén (o sin stock) **no aparece** hasta trasladarlo. El personal ve un aviso con esos medicamentos y un enlace a Asignaciones.
- Búsqueda por nombre o código de barras y filtros por categoría y por **departamento**. La vista está en `vistas/productos.php` y cada tarjeta en `vistas/_tarjeta_producto.php`.
- La venta no cambia: «Agregar» usa el stock total del medicamento y al cobrar se descuenta por lotes (FEFO, primero el del departamento).
- Cada tarjeta: foto, distintivo Rx (requiere receta), avisos "Vencido", "Stock bajo" o "AGOTADO", categoría, nombre, concentración, código, productor y país, precio que paga el cliente (con IVA) en USD y en Bs., "IVA X % incluido" o "Exento de IVA", unidades disponibles y fecha de vencimiento del próximo lote.
- Producto por paquete: "PAQUETE xN" sobre el precio, el precio de la unidad suelta (si tiene) y el stock también en paquetes ("= 12 paq. + 3 sueltas").
- Personal: "Almacén: X · Total: Y" y el enlace "N lotes · gestionar".
- Botones: Agregar al carrito (todos, de a 1, desactivado si no hay stock), Editar (administrador y agregador), Eliminar (solo administrador, con confirmación). Un producto por paquete muestra **Paquete** y, si tiene precio por unidad, **Unidad**; "Paquete" se desactiva si no alcanzan las unidades para uno completo.

## Ficha del medicamento

| Campo | Regla |
| --- | --- |
| Código de barras | Obligatorio, solo números, hasta 13 dígitos, **único** (se comprueba mientras se escribe); botón "Generar código" EAN-13 |
| Nombre | Obligatorio, hasta 120 caracteres |
| Categoría | Obligatoria |
| Precio USD | Obligatorio, hasta 2 decimales, **sin IVA**; el precio en Bs. se calcula con la tasa del día (y al revés). En un producto por paquete es el precio del paquete completo |
| IVA del producto | Según su categoría (por defecto: usa el IVA de su grupo), Exento (0 %), Reducido (8 %), General (16 %), General + adicional (31 %) o Personalizado (se escribe el %, de 0 a 100 con hasta 2 decimales). Debajo se ve el IVA actual de la categoría elegida |
| Se vende como | Producto individual o Paquete |
| Unidades por paquete | Solo paquete: obligatorio, de 2 a 10000 |
| Precio por unidad suelta | Solo paquete, opcional, en USD sin IVA; vacío = solo se vende el paquete completo |
| Stock mínimo | Entero, 10 por defecto; por debajo, el medicamento entra en las alertas |
| Principio activo, concentración, laboratorio, productor, presentación, vía, registro sanitario | Opcionales |
| Requiere receta | Sí o no |
| Descripción | Hasta 2000 caracteres |
| Foto | JPG o PNG, hasta 3 MB; se guarda en `img/productos/` con nombre seguro |

El **alta de medicamentos** está en **Gestión › Asignaciones › Nuevo medicamento** (`index.php?vista=asignaciones&medicamento=nuevo`; la dirección antigua `vista=producto_form` lleva ahí). Al guardar se vuelve a Asignaciones con los lotes del medicamento nuevo, listo para «Trasladar» a un departamento y que aparezca en Productos. **Editar** un medicamento sigue en su ficha (botón Editar de Productos). Al **crear** un medicamento se registra también su primer lote (stock inicial, código de lote, vencimiento y ubicación), que entra al almacén. Al **editar**, el stock no se toca desde la ficha: se ve la lista de lotes con el botón "Gestionar asignaciones".

## IVA y venta por paquete

- **El precio de la ficha es sin IVA; el IVA se suma al vender.** Debajo de la sección "IVA y presentación de venta" un recuadro muestra en vivo el precio que paga el cliente, por ejemplo "Paquete x10: $8,00 + IVA 16 % = $9,28 (Bs …)".
- **Según su categoría** usa el IVA que tiene su grupo en **Gestión > Configuración > IVA por categoría**. Así se fija el IVA de todo un conjunto (por ejemplo, Vitaminas al 16 %) y solo se cambia en la ficha el producto que paga distinto (por ejemplo, una Vitamina C con IVA reducido 8 %). Las alícuotas están en `config/config.php` (`IVA_ALICUOTA_REDUCIDA`, `IVA_ALICUOTA_GENERAL`, `IVA_ALICUOTA_ADICIONAL`).
- **Paquete:** el stock se sigue contando en **unidades**. Vender 1 paquete de 10 descuenta 10 unidades de los lotes; vender 1 unidad suelta descuenta 1. Ejemplo: 25 unidades en stock = 2 paquetes + 5 sueltas.
- Las funciones están en `config/helpers.php`: `iva_tipos()`, `producto_iva_pct()`, `producto_modos_venta()` y `precio_con_iva()`.

El navegador avisa en vivo de errores de formato (código EAN-13, nombre corto, concentración tipo "500 mg", fecha pasada, foto grande) y el servidor repite las validaciones. Eliminar un medicamento borra también su foto, sus lotes y sus movimientos; si ya tiene ventas, la base no lo permite.

# Inventario: almacén, lotes y traslados

El inventario se lleva por **lotes**, y cada lote está en un **lugar**: el almacén o un departamento. De ahí salen los dos totales que muestra el sistema:

| Total | Qué cuenta | Qué lo cambia |
| --- | --- | --- |
| **Stock en almacén** | Unidades de los lotes que todavía no se trasladaron a un departamento | Baja al trasladar a un departamento; sube con una entrada de mercancía o una devolución al almacén |
| **Stock total** | Todas las unidades activas del medicamento, en almacén y en departamentos | Solo cambia con una **venta**, una **baja** (vencido o dañado), un **ajuste** de cantidad o una **entrada** de mercancía. Un traslado **no** lo cambia |

Ejemplo: hay 60 Gasas en el almacén y se trasladan 40 a Medicamentos Generales. El almacén queda en 20, el departamento en 40 y el stock total sigue en 60. Si luego se venden 4, el total baja a 56.

## Dónde se ven los dos totales

- **Gestión > Asignaciones (lotes):** tarjetas "Stock en almacén", "En departamentos" y "Stock total"; al filtrar un medicamento, los tres números en el encabezado.
- **Reparto de cada lote:** en la columna Cantidad, un lote del almacén muestra en qué departamentos está el resto de ese lote ("→ Medicamentos Generales: 40") y un lote de departamento muestra cuánto queda en el almacén ("Almacén: 20").
- **Productos:** cada tarjeta muestra "Almacén: X · Total: Y" (solo para administradores y agregadores; los clientes ven solo las unidades disponibles).
- **Reportes PDF:** el del almacén tiene las columnas "En almacén" y "Stock total"; la ficha de stock tiene los tres indicadores.

## Operaciones del inventario

| Operación | Dónde | Qué hace | Movimiento que registra |
| --- | --- | --- | --- |
| Entrada de mercancía | Asignaciones > "Entrada al almacén" | Al elegir el medicamento se **rellenan solos** el código de lote, el vencimiento, la ubicación y la cantidad de su último lote. Si el código ya está en el almacén, la cantidad **se suma** a ese lote (debe tener el mismo vencimiento); si es otro código, crea un lote nuevo **en el almacén**. Sube el stock total. Aplica las reglas de entrada | ENTRADA |
| Corregir una entrada | Gestión > Historial de entradas > "Corregir" | Cambia la cantidad, el código, el vencimiento o la nota de una entrada ya hecha. La cantidad no puede quedar por debajo de lo que ya salió del lote. Pide el motivo y guarda el antes y el después | AJUSTE (si cambia la cantidad) y un registro en `entrada_correccion` |
| Trasladar | Botón "Trasladar" en cada lote | Mueve N unidades del lote a un departamento, a otro departamento o de vuelta al almacén. Si en el destino ya hay un lote con el mismo código, se suman; si no, se crea. El stock total no cambia | Dos TRASLADO: salida (−N) y entrada (+N) |
| Editar lote | Botón "Editar" | Cambia código, vencimiento, ubicación, nota o cantidad. El lugar no se cambia aquí (se usa Trasladar) | AJUSTE (si cambia la cantidad), con el motivo escrito |
| Dar de baja | Botón "Dar de baja" | Retira el lote entero (vencido, dañado, devolución). Pide el motivo | BAJA |
| Reactivar | En un lote dado de baja | Lo vuelve a poner en uso | ENTRADA |
| Eliminar | Solo administrador, lote sin unidades | Borra el registro del lote | — |
| Venta | Al cobrar | Descuenta del lote que vence antes; con igual vencimiento, primero del departamento (mostrador) y luego del almacén | VENTA, uno por lote tocado |

## Reglas

- Un traslado no puede mover más unidades de las que tiene el lote, ni a su mismo lugar, ni a un departamento inactivo; tampoco desde un lote dado de baja.
- El código de lote es único por medicamento **y por lugar**: el mismo lote puede estar repartido entre el almacén y varios departamentos.
- Estados de un lote: Vigente, Por vencer (vence en los próximos 60 días), Vencido, Agotado y Dado de baja.
- **Historial de entradas** (Gestión, administrador y agregador): lista todas las entradas de mercancía con fecha, medicamento, lote, cantidad, vencimiento, quién la hizo y sus correcciones.
- **Autorrelleno de la entrada:** lo que se escribió al registrar el medicamento (lote, vencimiento, ubicación y stock inicial) no se vuelve a escribir. Al elegirlo en «Entrada al almacén», el sistema trae esos datos de su último lote (`php/entrada_datos_producto.php`) y avisa de dónde salieron. Solo se rellenan los campos vacíos o los que puso el propio sistema: lo que escribe el usuario no se toca. Si el medicamento no tiene lotes, se usan los datos de su ficha o los valores por defecto de las reglas.
- **Reglas de entrada** (recuadro «Reglas de entrada» debajo del mismo formulario de entrada; las cambia solo el administrador, el agregador las ve): exigir vencimiento, exigir ubicación, exigir nota, días mínimos que le deben quedar al producto antes de vencer, ubicación por defecto y prefijo del código de lote (prefijo + fecha). Las reglas de vencimiento también se aplican al primer lote de un medicamento nuevo con stock.
- **Ubicaciones:** el campo Ubicación ofrece una lista con las ubicaciones ya usadas y avisa si se escribe una parecida a otra (por ejemplo «Estate b-2» frente a «ESTATE B2») para no tener dos nombres para el mismo estante.
- Cada operación queda en el historial (tabla `movimiento_inventario`) con fecha, usuario, cantidad, stock antes y después, y motivo; la ficha de stock en PDF muestra los últimos 15.
- La lógica está en `config/inventario.php` (`inv_trasladar`, `inv_stock_almacen`, `inv_descontar_fefo`); los formularios envían a `php/lote_guardar.php`, `php/lote_traslado.php` y `php/lote_estado.php`.

# Vencimientos, bajas y alertas de stock

| Función | Dónde | Regla |
| --- | --- | --- |
| Estado de cada lote | Asignaciones | Vigente; **Por vencer** si vence en los próximos 60 días; **Vencido** si la fecha ya pasó; Agotado sin unidades; Dado de baja |
| Tarjetas de vencimiento | Asignaciones | "Lotes por vencer" y "Lotes vencidos", con enlace a la lista filtrada |
| Baja por vencimiento o daño | Botón "Dar de baja" | Retira el lote entero y pide el motivo; baja el stock total |
| Unidades sueltas dañadas | "Editar" el lote | Se baja la cantidad y se escribe el motivo; queda como AJUSTE |
| Alertas de stock | Menú "Alertas Stock" | Agotados (stock 0) y stock bajo (stock igual o menor al mínimo de la ficha, 10 si no tiene), hasta 100 de cada uno |
| Avisos en el inicio | Panel de inicio | Agotados y stock bajo, hasta 50 de cada uno |
| Aviso después de vender | Al registrar una venta | Lista los productos que quedaron en stock bajo |
| PDF de reposición | Reportes PDF > Almacén > "Solo stock bajo" | Los que hay que reponer |

Las alertas usan el **stock total**. Las ventas descuentan primero del lote que vence antes; si solo quedan lotes vencidos activos, también se venden de ahí, por eso conviene darlos de baja a tiempo.

# Carrito y cobro

## Carrito

- Vive en la sesión de cada usuario. Guarda el precio con IVA en USD del momento en que se agregó el producto (y su % de IVA); el stock no se reserva, se descuenta al vender.
- Un mismo producto por paquete puede estar en dos líneas: "· Paquete xN" y "· Unidad suelta". El stock se revisa sumando las unidades de las dos.
- Cantidades enteras de 1 a 9999 (aviso si pasa de 100). Con 0 se quita el producto. Los subtotales se recalculan al escribir.
- Mientras se escribe, el sistema consulta el stock disponible y avisa "Solo hay N disponibles", bloqueando Guardar y Pagar.
- Totales en USD y en Bs. con la tasa vigente; en modo automático, si la tasa tiene más de 12 horas, se actualiza desde el BCV al abrir el carrito.
- Botones: Guardar cambios, Quitar, Vaciar (con confirmación) y Pagar.

## Cobro (Pagar)

Las formas de pago salen de la tabla `metodo_pago` y se administran en **Gestión > Formas de pago** (ver más abajo). Las que trae el sistema:

| Método | Moneda | Referencia |
| --- | --- | --- |
| Efectivo ($) | USD | No |
| Zelle | USD | Obligatoria, 6 a 30 letras o números |
| Efectivo (Bs.) | Bs. | No |
| Pago Móvil | Bs. | Obligatoria, solo números |
| Transferencia | Bs. | Obligatoria, solo números |
| Punto de venta (tarjeta) | Bs. | Obligatoria, 4 a 12 números |

La referencia se valida mientras se escribe y en el servidor: formato, y que no se haya usado ya en otra venta con el mismo método (indica en cuál). No se puede repetir un método en el mismo cobro, ni montos con más de 2 decimales.

1. **Pago mixto:** hasta 8 líneas de pago, cada una con su método y su monto en su moneda. Atajos de monto exacto y billetes de $5, 10, 20, 50 y 100. Los montos aceptan "1.250,50" o "1250.50".
2. **Cuadre:** se compara todo en Bs.; si falta dinero, avisa "Falta por pagar Bs. X ($Y)".
3. **Vuelto:** solo si se pagó en efectivo y nunca más que el efectivo recibido. Se entrega en efectivo $, efectivo Bs. o Pago Móvil y **siempre** lo autoriza un administrador con su usuario y clave. Con 5 autorizaciones fallidas en 15 minutos se bloquea para ese cajero.
4. **Cliente:** cédula o RIF y nombre, salvo que se marque "Factura genérica". Cédula de persona natural (V o E, 5 a 8 números, sin dígito) o RIF de persona natural o jurídica (V, E, J, G, C o P con su dígito verificador; las cédulas cortas se completan con ceros: V-5123456-8 → V-05123456-8). A los J, G y C siempre se les pide el dígito. Si el dígito no cuadra con el cálculo del SENIAT se avisa, pero la venta se registra.
5. **Registro:** la tasa la pone el servidor. Se guardan la venta, sus líneas y sus pagos en una sola transacción; el stock se descuenta por lote (primero el que vence antes y, con igual vencimiento, el del departamento) y se genera un código de factura `FAC-XXXXXX`.
6. Si algo falla, el formulario conserva lo escrito (menos la clave). Si sale bien, el carrito se vacía y se ofrece imprimir el ticket, recordando el vuelto a entregar.
7. Cada línea de la venta guarda su % de IVA, el precio sin IVA, si fue paquete o unidad suelta y las unidades que salieron del inventario (`venta_detalle.iva_pct`, `precio_base`, `modo`, `unidades`).

## Formas de pago (Gestión, administrador)

- Lista todas las formas de pago con su moneda, si son efectivo, si permiten dar vuelto, la regla de la referencia, si están activas y cuántas veces se han usado.
- **Agregar:** nombre (único, se comprueba mientras se escribe), moneda (Bs. o USD), es efectivo, permite dar vuelto con ella, lleva referencia, tipo de referencia (solo números o letras y números) con mínimo y máximo de caracteres, icono, orden y activa. El código interno se crea a partir del nombre.
- **Editar, activar y desactivar** cualquiera. Debe quedar siempre al menos una activa. Las desactivadas no aparecen en el cobro, pero las ventas viejas las siguen mostrando.
- **Eliminar:** solo las que se agregaron y nunca se usaron. En las del sistema no se cambia la moneda ni si son efectivo.
- Gestión > Configuración tiene también las casillas para activar o desactivar rápido cada forma de pago.

# Historial de ventas y ticket

## Historial (menú Ventas)

- El personal ve todas las ventas; el cliente, solo las suyas ("Mis Compras").
- Filtros: desde y hasta, categoría (ventas con algún producto de esa categoría), método de pago (incluye las mixtas que lo usan), vendedor y texto (código, cliente, documento o referencia). Atajos: Hoy, Últimos 7 días, Este mes, Mes anterior.
- Totales de todo el resultado filtrado: número de ventas, total USD, total Bs. y, con filtro de categoría, cuánto se vendió solo de esa categoría.
- Columnas: código, fecha, vendedor, cliente, método (con el detalle si es mixto o hubo vuelto y quién lo autorizó), unidades, total USD, total Bs. con su tasa, estado y botón Ticket. Muestra las 200 más recientes.
- Arriba a la derecha, el recuadro del **reporte fiscal de ventas en PDF** (personal).

## Ticket

| Formato | Uso |
| --- | --- |
| 80 mm | Impresora térmica estándar (por defecto) |
| 58 mm | Impresora térmica pequeña |
| Hoja carta | Impresora normal, con tabla |

Contenido: datos de la empresa (de Configuración), número, fecha, quién atendió, cliente o "GENÉRICO" y su documento, cada línea (cantidad × precio, "(paquete xN)" o "(unidad)" si aplica, subtotal en $ y Bs.), el desglose del IVA (exento, base imponible e IVA de cada alícuota; las ventas anteriores a esta función no lo muestran), total USD, tasa del día, total en Bs., formas de pago con montos y referencias, vuelto y el mensaje final "¡Gracias por su compra!". Un cliente que pide el ticket de una venta ajena ve "Ticket no encontrado".

# Tasación (tasa del dólar)

En **Gestión > Tasación** (solo administrador) se define cuántos bolívares vale un dólar. Esa tasa convierte los precios en el carrito, el cobro y el ticket, y cada venta guarda la tasa con la que se hizo.

| Modo | Funcionamiento |
| --- | --- |
| Manual | La escribe el administrador (mayor que 0, hasta 4 decimales, con nota opcional). No cambia sola |
| Automático | Si la tasa tiene más de 12 horas, al abrir el carrito o el cobro se consulta la tasa oficial (API `ve.dolarapi.com`, promedio del BCV). Si no hay internet, se conserva la última |

- Botón "Traer tasa oficial del BCV ahora" en cualquier modo.
- Aviso si la tasa guardada no es la de hoy.
- Historial de las últimas 100 tasas con fecha, valor, variación en %, origen (Manual o BCV), usuario y nota, filtrable por fechas.
- El catálogo muestra el precio en Bs. guardado en la ficha del medicamento; carrito, cobro y ticket usan siempre la tasa vigente.

# Categorías, departamentos y productores

| Catálogo | Dónde | Campos y reglas |
| --- | --- | --- |
| Categorías | Gestión > Categorías | Nombre único (hasta 100) y descripción (hasta 255). Muestra cuántos medicamentos tiene cada una. Crear y editar: administrador y agregador. Eliminar: solo administrador y solo si no tiene medicamentos |
| Departamentos | Departamentos & Productores | Código único en mayúsculas (hasta 20), nombre (hasta 100), descripción y activo. Son los lugares a los que se trasladan los lotes; un departamento inactivo no recibe traslados. Si se elimina, sus lotes vuelven al almacén |
| Productores | Departamentos & Productores | Laboratorio o fabricante: nombre (hasta 120), contacto, correo, teléfono, país y activo. Los activos aparecen en la ficha del medicamento |

El módulo Departamentos & Productores (`organizacion.php`, `models/`, `controllers/`, `vistas/modulo/` y `php/modulo/`) está hecho con modelos, controladores y una API JSON propia con su token de seguridad. Sus pestañas "productos" y "asignaciones" redirigen a las pantallas principales para no duplicar el flujo.

# Usuarios

En el menú **Usuarios** (solo administrador):

- **Listado:** 5 por página, sin el usuario conectado. Búsqueda por nombre, apellido, usuario o correo; filtros por rol y por estado. Cada fila tiene distintivos de rol y estado y los botones Editar y Habilitar/Deshabilitar.
- **Crear:** nombre y apellido (letras, 3–40), usuario único (4–20: letras, números, `_` y `.`), correo opcional y único, clave de 7 a 100 caracteres (letras, números y `$ @ . -`) con confirmación, y rol. Queda activo.
- **Editar:** los mismos campos; la clave es opcional (vacía = se conserva). Para guardar, el administrador confirma con **su propio usuario y clave**.
- **Habilitar o deshabilitar:** un usuario deshabilitado no puede entrar. El enlace lleva un token de seguridad.

Los accesos de cada usuario se ven en el panel de visitas del inicio.

# Reportes PDF

El sistema genera 4 reportes en PDF con su propio motor (`config/pdf_reporte.php`, sin librerías externas). Solo los usan administradores y agregadores. Cada uno se puede ver en una pestaña nueva o descargar.

| Reporte | Dónde se pide | Hoja | Contenido |
| --- | --- | --- | --- |
| Almacén | Gestión > Reportes PDF (todo o "solo stock bajo") | A4 horizontal | Cada medicamento con lotes, próximo vencimiento, mínimo, **en almacén**, **stock total** y estado (Disponible, Stock bajo, Agotado). Sin precios |
| Por departamentos | Gestión > Reportes PDF (todos o uno), o el botón PDF de cada departamento | A4 vertical | Resumen por departamento y, para cada uno, sus medicamentos con lotes, vencimiento y cantidad. Al final, lo que sigue en el almacén sin trasladar |
| Ficha de stock | Gestión > Reportes PDF, eligiendo un medicamento | A4 vertical | Datos del medicamento, stock total, en almacén, en departamentos, sus lotes con lugar y estado, y los últimos 15 movimientos |
| Reporte fiscal de ventas | Ventas (Historial de Ventas), eligiendo período y fecha | Carta vertical | Ver abajo |

## Reporte fiscal de ventas

Se elige **Diario**, **Semanal** (lunes a domingo), **Mensual** (período de declaración del IVA) o **Anual**, y una fecha. Montos en bolívares a la tasa BCV de cada venta; el USD es solo referencial. Las ventas anuladas no suman.

1. Datos del contribuyente: razón social, RIF, domicilio fiscal, tipo de contribuyente, período y moneda. Si falta el RIF o el domicilio, aparece en rojo.
2. Indicadores: operaciones, total ventas Bs., equivalente USD, ventas exentas, base imponible e IVA (débito fiscal).
3. Resumen fiscal: ventas exentas (medicamentos, art. 18 num. 3 de la Ley del IVA), ventas gravadas con su alícuota (16 %), total facturado y documentos anulados.
4. Ventas por día (semanal y mensual) o por mes (anual).
5. Libro de ventas: cada operación con fecha, N° de factura, RIF o C.I., nombre o razón social ("Consumidor final" si no hay), total con IVA, exentas, base, alícuota, IVA y tasa BCV. No aparece en el anual.
6. Cobros por forma de pago, en Bs. y sin el vuelto, con el total cobrado en divisas como información para el IGTF.
7. Productos más vendidos (top 10).
8. Notas, base legal (Código Orgánico Tributario, Ley del IVA y su Reglamento, Providencias SNAT/2011/00071 y SNAT/2022/000013) y líneas de firma: Elaborado por, Revisado por y Contador Público.

El IVA sale de cada línea vendida (su % guardado al vender); el resumen fiscal muestra una fila por cada alícuota usada (reducida, general, general + adicional o especial) y el libro de ventas indica las alícuotas de cada operación. Las ventas hechas antes de esta función no guardaron el IVA: para ellas se usa el IVA actual de su categoría (base = precio ÷ (1 + alícuota)). En "Productos más vendidos" las unidades de un paquete se cuentan una por una. Es un reporte de control interno: no sustituye las facturas de máquina fiscal o imprenta autorizada.

# Configuración fiscal

En **Gestión > Configuración** (solo administradores) se cargan los datos fiscales que usan el ticket de venta y el reporte fiscal de ventas. Se guardan en la tabla `configuracion` (claves `empresa_*`); si no se ha guardado nada, se usan las constantes de `config/config.php`.

| Campo | Regla |
| --- | --- |
| Razón social | Obligatoria, máximo 150 caracteres |
| RIF | Persona jurídica (**J**), persona natural venezolana o extranjera (**V**, **E**), gobierno (**G**), comunal (**C**) o pasaporte (**P**). Número de 5 a 8 cifras (se completa con ceros a la izquierda) y dígito verificador; con o sin guiones, puntos o espacios; se guarda como J-12345678-9. Una persona natural puede escribir solo su cédula (V-12345678) y el dígito se calcula solo. Se comprueba el **dígito verificador** del SENIAT mientras se escribe y al guardar: si no cuadra se **avisa** (ámbar) pero se guarda igual |
| Domicilio fiscal | Máximo 255 caracteres, tal como aparece en el RIF |
| Teléfono | Solo números, espacios y + - ( ) / |
| Tipo de contribuyente | Ordinario o Sujeto pasivo especial (cambia la nota del IGTF en el reporte) |
| IVA por categoría | Para cada categoría: Exento, Reducido 8 %, General 16 %, General + adicional 31 % o Personalizado (se escribe el %, 0 a 100). Lo usan los productos con IVA "Según su categoría". Debajo de cada categoría se listan sus productos con IVA propio. También se ve (solo lectura) en la columna IVA de Gestión > Categorías |
| Entrada de mercancía al almacén | Enlace a las reglas de entrada, que ahora están en Gestión > Asignaciones > Entrada al almacén |
| Formas de pago | Activar o desactivar cada una, y enlace a Gestión > Formas de pago |

Las alícuotas del IVA (general 16 %, reducida 8 %, general + adicional 31 %) están en `config/config.php`. Si hay un error, el formulario lo indica y conserva lo escrito.

# Validaciones en vivo (AJAX)

Además de las validaciones de cada formulario, `js/validacion_ajax.js` consulta al servidor (`php/validar.php`, respuesta JSON) mientras se escribe, muestra "✔" (verde), "✖" (rojo) o "⚠" (ámbar: advertencia que no bloquea) con el motivo debajo del campo y no deja enviar el formulario mientras un dato está mal o se está comprobando. El servidor repite todo al guardar.

| Dato | Dónde | Qué comprueba |
| --- | --- | --- |
| Usuario y correo | Registro, editar usuario | Formato y que no estén usados por otra cuenta |
| RIF | Configuración | Tipo (persona natural o jurídica, gobierno, comunal, pasaporte), formato y dígito verificador; completa el dígito si se escribe solo la cédula; si el dígito no cuadra, aviso que no bloquea |
| Cédula o RIF del cliente | Cobro | Cédula (V, E) o RIF (V, E, J, G, C, P); a J, G y C les exige el dígito verificador; si el dígito no cuadra, aviso que no bloquea |
| Referencia de pago | Cobro | Formato de esa forma de pago y que no se haya usado antes |
| Categoría y departamento | Categorías, módulo de departamentos | Que no exista otro con el mismo nombre |
| Código de lote | Entrada de mercancía, editar lote, corregir entrada | En una entrada: si ya está en el almacén avisa que la cantidad se sumará a ese lote, o lo rechaza si vence en otra fecha o está dado de baja. Al editar: que no se repita en ese lugar |
| Fecha de vencimiento | Entrada, corregir entrada, primer lote de un medicamento nuevo | Fecha válida, días mínimos de las reglas; avisa si ya pasó |
| Ubicación | Entrada, editar lote, medicamento nuevo | Avisa si se parece a una ubicación ya usada escrita distinto |
| Cantidad a trasladar | Trasladar | De 1 hasta lo que tiene el lote, destino distinto del lugar actual y departamento activo |
| Tasa del dólar | Tasación | Número mayor que 0 con hasta 4 decimales; avisa si cambia 20 % o más respecto a la actual |
| Nombre del medicamento | Ficha del medicamento | Avisa si ya existe otro con el mismo nombre y concentración |
| Nombre de productor | Módulo de departamentos > Productores | Que no exista otro con el mismo nombre |
| Código de producto del módulo | Módulo de departamentos > Productos | Formato y que no se repita |
| Nombre de forma de pago | Formas de pago | Que no exista otra con el mismo nombre |

# Base de datos

La base `farmacia` (MariaDB) tiene 24 tablas. El volcado completo con estructura y datos está en `sql/farmacia.sql`.

| Tabla | Qué guarda | Uso |
| --- | --- | --- |
| `usuario` | Cuentas: nombre, usuario, clave cifrada, correo, rol, activo | Principal |
| `roles` | Indicadores administrador, agregador y cliente (una fila por usuario) | Principal |
| `producto` | Ficha del medicamento: código, precios USD y Bs. (sin IVA), stock total, mínimo, receta, foto, categoría, productor, tipo y % de IVA, individual o paquete, unidades por paquete y precio por unidad | Principal |
| `producto_lote` | Lotes: código, vencimiento, cantidad inicial y actual, ubicación, lugar (departamento o almacén), activo | Principal |
| `movimiento_inventario` | Historial: ENTRADA, TRASLADO, VENTA, AJUSTE, BAJA, con stock antes y después, motivo y usuario | Principal |
| `categoria` | Categorías de medicamentos y el IVA de cada una | Principal |
| `departamentos` | Departamentos de la farmacia | Principal |
| `productores` | Laboratorios y fabricantes | Principal |
| `venta` | Cabecera de la venta: código, fecha, totales, tasa, método, vuelto, cliente, estado | Principal |
| `venta_detalle` | Productos de cada venta, con su % de IVA, precio sin IVA, paquete o unidad y unidades descontadas | Principal |
| `metodo_pago` | Formas de pago: nombre, moneda, efectivo, vuelto, regla de referencia, activa, orden | Principal |
| `entrada_correccion` | Correcciones hechas a entradas de mercancía: antes, después, motivo y usuario | Principal |
| `venta_pago` | Cada pago de una venta (pagos mixtos) | Principal |
| `configuracion` | Ajustes clave-valor: tasa, modo, versión del esquema, datos fiscales `empresa_*` | Principal |
| `tasa_cambio_historial` | Historial de tasas del dólar | Principal |
| `login_attempts` | Intentos de inicio de sesión y de autorización de vuelto | Seguridad |
| `visitas` | Accesos de cada usuario con su IP | Panel de inicio |
| `carrito_pendiente` | Carrito guardado al vencer la sesión | Parcial |
| `producto_departamento` | Relación antigua producto-departamento | Solo lectura en el catálogo |
| `productos` | Productos del módulo antiguo (vacía) | Sin uso real |
| `usuarios` | Tabla de usuarios antigua | Sin uso real |
| `password_reset` | Tokens de recuperación de clave | Sin uso |
| `empleado`, `beneficio_laboral` | Datos laborales | Sin uso |

# Seguridad

| Medida | Dónde se aplica |
| --- | --- |
| Claves cifradas con bcrypt | Todas las cuentas |
| Bloqueo por intentos | Login y recuperación de clave (5 fallos en 15 min por IP) y autorización de vuelto (5 fallos en 15 min por cajero) |
| Token CSRF contra envíos falsos | Login, registro, recuperación de clave, productos, categorías, lotes y traslados, tasa, configuración, cobro, crear, editar, activar o desactivar usuarios y la API del módulo |
| Confirmación con clave del administrador | Editar usuarios y autorizar vuelto |
| Consultas preparadas (PDO) | Todo el sistema en uso (queda un archivo antiguo sin uso, ver Limitaciones) |
| Escape de texto en pantalla | Todas las vistas con `e()` |
| Permisos por rol | `index.php` y cada archivo de `php/` |
| Sesión segura | Cookie `httponly` y `SameSite=Lax`, nuevo identificador al entrar, cierre por 120 min sin actividad |
| Fotos | Solo JPG y PNG verificados por contenido, hasta 3 MB, con nombre aleatorio |
| Carpetas bloqueadas para la web | `sql/` (volcado con usuarios), `tests/`, `docker/`, `docs/` y archivos de Docker; en Docker también `config/` y las internas del módulo |
| Errores ocultos (Docker) | PHP no muestra errores en la página; van al registro del contenedor |

# Instalación: XAMPP, Docker y migraciones

El mismo código funciona en XAMPP y en Docker: la conexión a la base se lee de las variables `DB_HOST`, `DB_NAME`, `DB_USER` y `DB_PASS` y, si no existen, usa los valores de XAMPP (localhost, root, sin clave).

## En XAMPP (Windows)

1. Copiar la carpeta en `C:\xampp\htdocs\farmadescuento`.
2. Encender Apache y MySQL en el panel de XAMPP.
3. En phpMyAdmin, crear la base `farmacia` e importar `sql/farmacia.sql`.
4. Entrar a `http://localhost/farmadescuento/`.

## En Docker (cualquier PC)

1. Instalar Docker Desktop.
2. En la carpeta del proyecto: `docker compose up -d --build`, o doble clic en `docker-iniciar.bat`.
3. Sistema en `http://localhost:8080/farmadescuento/` y phpMyAdmin en `http://localhost:8081/`.

| Servicio | Imagen | Qué hace |
| --- | --- | --- |
| app | PHP 8.2 + Apache (`Dockerfile`) | El sistema, con pdo_mysql, zona horaria America/Caracas y carpetas internas bloqueadas |
| db | MariaDB 10.11 | La base; la primera vez carga `sql/farmacia.sql`. Mismo modo SQL que XAMPP |
| phpmyadmin | phpMyAdmin 5.2 | Administrar la base desde el navegador |

Los datos y las fotos quedan en volúmenes de Docker (`fd_datos`, `fd_imagenes`) y sobreviven a `docker compose down`. Claves y puertos se cambian copiando `.env.example` como `.env`. Los pasos para compartirlo con otra PC están en `README_DOCKER.md`.

## Migraciones automáticas

Al entrar al sistema, `config/esquema.php` compara la versión guardada en `configuracion.esquema_version` con la del código (12) y ejecuta los archivos pendientes de `sql/`:

| Versión | Archivo | Qué agrega o repara |
| --- | --- | --- |
| 5 | `migracion_v5.sql` | Lotes, categorías, tasa de cambio y más |
| 6 | `migracion_v6.sql` | Pagos mixtos (`venta_pago`) y vuelto |
| 8 | `migracion_v8.sql` | Claves primarias y numeración automática que faltaban, filas repetidas, columnas que usa el código, lotes huérfanos, stock recalculado e índices |
| 9 | `migracion_v9.sql` | Tabla `entrada_correccion` (corrección de entradas) |
| 10 | `migracion_v10.sql` | IVA por producto y venta por paquete (columnas en `producto` y `venta_detalle`) |
| 11 | `migracion_v11.sql` | Tabla `metodo_pago` con las 6 formas de pago de siempre y las activas de antes |
| 12 | `migracion_v12.sql` | IVA propio de cada categoría (`categoria.iva_tipo`, `iva_porcentaje`); las que estaban marcadas como gravadas pasan a General 16 % |

Son idempotentes: en una base sana no cambian nada.

# Pruebas automáticas

El proyecto trae 53 pruebas de extremo a extremo en `tests/e2e/` (Python, pytest y Playwright). Abren un navegador real contra el XAMPP local y no registran ventas, no crean ni borran medicamentos y no cambian usuarios.

| Archivo | Qué prueba |
| --- | --- |
| `test_01_acceso.py` | Login, páginas y PDF protegidos sin sesión, servicios JSON sin sesión |
| `test_02_navegacion.py` | Las pantallas cargan sin errores de PHP ni de JavaScript; menú Gestión |
| `test_03_productos.py` | Formulario vacío, código con letras, código repetido |
| `test_04_carrito.py` | Doble clic en Agregar, stock por AJAX, formato, Pagar bloqueado |
| `test_05_pago.py` | Procesar venta sin datos, cédula inválida |
| `test_06_reportes.py` | Los reportes PDF se generan y tienen el contenido esperado |
| `test_99_login_fallido.py` | Un intento de login fallido (cuenta para el bloqueo por IP) |

Para correrlas (con Apache y MySQL encendidos), desde `tests/`: `.venv/Scripts/python.exe -m pytest -m "not login_fallido"`. Con `FD_URL`, `FD_USUARIO` y `FD_CLAVE` se apuntan a otro servidor o usuario. La instalación está en `tests/README.md`.

# Limitaciones conocidas y pendientes

Estos puntos se verificaron en el código el 29/10/2026.

## Corregido el 28 y 29/10/2026

| Problema | Corrección |
| --- | --- |
| El auto-registro de clientes daba error fatal (`registrarUsuario()` no existía) | Ahora crea la cuenta de cliente y entra directamente |
| `php/user_save.php` armaba el SQL con datos del formulario y no validaba el token CSRF | Consultas preparadas y validación del token |
| Recuperar la clave no tenía límite de intentos | Bloqueo tras 5 intentos fallidos en 15 minutos |
| Al vencer la sesión se redirigía a una página inexistente (404) | Ahora vuelve al login desde cualquier pantalla |
| Se podía borrar un productor con medicamentos (se revisaba la tabla antigua `productos`) | Ahora revisa también la tabla `producto` |
| El carrito pendiente no se guardaba al cerrar sesión ni se borraba al vender | Se guarda al cerrar sesión y se borra al vender o vaciar el carrito |
| Seis "Nueva asignación" sumaban unidades en vez de moverlas | Convertidas en traslados: el almacén bajó lo que pasó a cada departamento y el stock total quedó correcto |

## Errores pendientes

| Problema | Efecto |
| --- | --- |
| La API del módulo de departamentos solo comprueba su token, no la sesión ni el rol | Protegida en la práctica por el token, pero sin control de sesión |
| Los usuarios 1 y 9 comparten la misma fila de `roles` | Cambiar el rol de uno cambia el del otro |
| `php/user_update.php` es un archivo antiguo sin uso que arma SQL a mano | Hoy falla al abrirse (incluye un archivo que no existe); conviene borrarlo |

## Funcionamiento incompleto

- El carrito permite agregar varias veces por encima del stock; la venta lo rechaza al final.
- No se puede anular ni devolver una venta.
- El precio en Bs. del catálogo queda fijo a la tasa del día en que se guardó la ficha; el carrito y el cobro usan la tasa actual.
- "Ofertas" y "Perfil" de la barra móvil y "Soporte" del menú de perfil no hacen nada.
- El panel de solicitudes de stock lee una tabla que no existe.
- Tablas sin uso: `empleado`, `beneficio_laboral`, `password_reset`, `usuarios`, `productos`.

## Límites del diseño

- Las ventas anteriores al IVA por producto no guardaron su IVA: el reporte fiscal lo calcula para ellas con el IVA que tenga su categoría al momento de generarlo.
- El precio del carrito queda fijo al agregarlo: si se cambia el precio o el IVA del producto, lo que ya estaba en el carrito conserva el anterior.
- El sistema no emite facturas fiscales ni asigna número de control; el reporte fiscal es de control interno.
- El IGTF no se calcula ni se cobra; solo se informa lo cobrado en divisas.
