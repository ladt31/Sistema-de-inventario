# 🛒 Documento Técnico: Validaciones del Módulo Carrito — Farmacia

**JavaScript (validación de formato) + Fetch / AJAX (control del stock en la base de datos)**

---

## 📋 Índice

1. [Resumen General del Módulo](#1-resumen-general-del-módulo)
2. [Mapa de Archivos del Carrito](#2-mapa-de-archivos-del-carrito)
3. [Tabla Resumen de TODAS las Validaciones](#3-tabla-resumen-de-todas-las-validaciones)
4. [Capa 1 — Validación de formato en el navegador (Validaciones 1 a 10)](#4-capa-1--validación-de-formato-en-el-navegador)
5. [Capa 2 — Control con fetch del stock (Validaciones 11 a 14)](#5-capa-2--control-con-fetch-del-stock)
6. [Capa 3 — El servicio que responde al fetch (Validaciones 15 a 19)](#6-capa-3--el-servicio-que-responde-al-fetch)
7. [Extra — «Agregar al carrito» sin duplicados (Validaciones 20 a 22)](#7-extra--agregar-al-carrito-sin-duplicados)
8. [Capa 4 — El servidor al guardar y al vender (ya existía)](#8-capa-4--el-servidor-al-guardar-y-al-vender-ya-existía)
9. [Desglose archivo por archivo, línea por línea](#9-desglose-archivo-por-archivo-línea-por-línea)
10. [Flujo Completo: Diagramas](#10-flujo-completo-diagramas)
11. [🧪 Cómo probarlo (demostración en vivo)](#11-cómo-probarlo-demostración-en-vivo)
12. [⭐ LAS VALIDACIONES MÁS FÁCILES PARA EXPLICAR AL PROFESOR](#12-las-validaciones-más-fáciles-para-explicar)
13. [🔧 GUÍA: Si el Profesor te Pide Cambiar o Crear una Validación](#13-guía-si-el-profesor-te-pide-cambiar-o-crear-una-validación)
14. [📖 Glosario: Palabras Clave y Términos Técnicos](#14-glosario-palabras-clave-y-términos-técnicos)
15. [📝 Preguntas Frecuentes del Profesor y Respuestas](#15-preguntas-frecuentes-y-respuestas)
16. [🎯 Tips para Sacar 20/20](#16-tips-para-sacar-2020)

---

## 1. Resumen General del Módulo

El módulo **Carrito** de Farmacia es el paso previo a la venta: el cajero agrega medicamentos desde [`vistas/productos.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/productos.php), ajusta las cantidades en [`vistas/carrito.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/carrito.php) y pasa a cobrar en [`vistas/pago.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/pago.php). El carrito vive en la **sesión PHP** (`$_SESSION['carrito']`); el stock real solo se descuenta al vender.

Igual que en el módulo Productos, la cantidad tiene **dos validaciones separadas**, cada una en su script:

| Script | Qué hace | Tipo de técnica |
|--------|----------|-----------------|
| `js/carrito_validacion.js` | Revisa la **forma** de la cantidad mientras se escribe (entero de 1 a 9999, sin ceros a la izquierda, aviso desde 100), recalcula los totales y no deja guardar ni pagar con errores | Validación de formato (expresiones regulares) |
| `js/carrito_stock.js` | Pregunta a la **base de datos**, sin recargar la página, si hay stock para esa cantidad | Control asíncrono con **fetch** (AJAX) |

Además, `js/carrito_validacion.js` evita que un **doble clic en «Agregar»** sume dos unidades (sección 7).

### ¿Qué es una validación?
> Una **validación** es una verificación que el código hace ANTES de ejecutar una acción, para asegurarse de que los datos sean correctos, seguros y consistentes. Si la validación falla, se muestra un mensaje de error y NO se ejecuta la acción.

### ¿Qué es una validación de formato?
> Revisa que el dato **tenga la forma correcta**: que la cantidad tenga solo dígitos, que no empiece por cero, que no pase de 4 cifras. No necesita consultar la base de datos.

### ¿Qué es un control con fetch (AJAX)?
> Es una consulta que JavaScript le hace al servidor **en segundo plano**, mientras el usuario sigue en la página. Aquí responde una pregunta que solo la base de datos sabe: *"¿hay stock suficiente de este medicamento para esta cantidad, ahora mismo?"*

### ¿Por qué el stock va por AJAX y no se calcula en el navegador?
> El carrito guarda el producto en la sesión, pero el stock **cambia** mientras tanto: otra caja vende, alguien ajusta el inventario. Si el número se escribiera en la página al abrirla, quedaría viejo. Con fetch se pregunta **en el momento** en que se escribe la cantidad, al abrir el carrito y justo antes de guardar o de pagar.

**Concepto clave — validación en capas**: cada dato se revisa en varios lugares. El navegador avisa rápido (comodidad del usuario), y el servidor vuelve a revisar todo al guardar (seguridad). Si alguien desactiva JavaScript, el servidor igual rechaza los datos malos.

```
Capa 1: Navegador — formato (carrito_validacion.js)            → avisa al instante
Capa 2: Navegador — fetch del stock (carrito_stock.js)         → avisa antes de guardar o pagar
Capa 3: Servidor  — servicio JSON (carrito_stock_disponible.php) → responde al fetch
Capa 4: Servidor  — al guardar y al vender (carrito_actualizar.php, venta_procesar.php) → la defensa definitiva
```

---

## 2. Mapa de Archivos del Carrito

| Archivo | Función | Tipo | Estado |
|---------|---------|------|--------|
| [`carrito_validacion.js`](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js) | Validación de formato de la cantidad (parte A) y «Agregar» sin duplicados (parte B) | Frontend (JavaScript) | Nuevo, 336 líneas |
| [`carrito_stock.js`](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js) | Consulta con fetch del stock en la base de datos | Frontend (JavaScript) | Nuevo, 173 líneas |
| [`carrito_stock_disponible.php`](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php) | Servicio que responde en JSON | Backend (PHP) | Nuevo, 77 líneas |
| [`carrito.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/carrito.php) (vista) | Tabla del carrito; pasa los datos en `data-*` y carga los dos scripts | Frontend (HTML/PHP) | Modificado |
| [`productos.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/productos.php) (vista) | Tarjetas con el formulario «Agregar»; carga `carrito_validacion.js` | Frontend (HTML/PHP) | Modificado (solo la carga del script) |
| [`carrito_agregar.php`](file:///c:/xampp/htdocs/farmadescuento/php/carrito_agregar.php) | Agrega un medicamento a la sesión revisando el stock | Backend (PHP) | Sin cambios |
| [`carrito_actualizar.php`](file:///c:/xampp/htdocs/farmadescuento/php/carrito_actualizar.php) | Guarda las cantidades nuevas revisando el stock | Backend (PHP) | Sin cambios |
| [`pago.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/pago.php) (vista) | Pantalla de cobro; ya traía su propia validación JavaScript | Frontend (HTML/PHP/JS) | Sin cambios |
| [`venta_procesar.php`](file:///c:/xampp/htdocs/farmadescuento/php/venta_procesar.php) | Registra la venta y descuenta el stock real con bloqueo de fila | Backend (PHP) | Sin cambios |
| [`auth.php`](file:///c:/xampp/htdocs/farmadescuento/config/auth.php) | `usuario_actual()`, `exigir_login()` | Backend (PHP) | Sin cambios |
| [`config.php`](file:///c:/xampp/htdocs/farmadescuento/config/config.php) | `SESSION_TIMEOUT_MINUTES`, `conexion()` | Backend (PHP) | Sin cambios |

---

## 3. Tabla Resumen de TODAS las Validaciones

| # | Validación | Archivo | Línea | Tipo | ¿Qué protege? |
|---|-----------|---------|-------|------|----------------|
| 1 | Número que el navegador no entiende | `carrito_validacion.js` | L89 | Tipo de dato | Valores como `1,5,0` |
| 2 | Cantidad obligatoria, solo dígitos | `carrito_validacion.js` | L90-91 | Formato | Vacío, decimales, signos, letras |
| 3 | Mínimo 1: el cero no borra | `carrito_validacion.js` | L92 | Rango | Quitar un producto sin querer |
| 4 | Sin ceros a la izquierda | `carrito_validacion.js` | L93 | Formato | Cantidades como `05` o `007` |
| 5 | Máximo 9999 (4 dígitos) | `carrito_validacion.js` | L59, L94-96 | Longitud + rango | Cantidades absurdas |
| 6 | Más de 100: cantidad inusual | `carrito_validacion.js` | L60, L97 | Formato (aviso) | Un cero de más tecleado por error |
| 7 | Vista previa de subtotales y totales | `carrito_validacion.js` | L140-161 | Cálculo en vivo | Totales sin sentido con datos inválidos |
| 8 | Guardar solo si el formato es válido y hay stock | `carrito_validacion.js` | L164-170, L214-238 | Bloqueo del envío | Enviar errores; doble envío |
| 9 | Revisión completa: «Pagar» y envío implícito | `carrito_validacion.js` | L174-203, L242-264 | Bloqueo de navegación | Ir a cobrar con cantidades malas |
| 10 | Marcado al cargar | `carrito_validacion.js` | L278-282 | Estado inicial | Cantidades viejas mal formadas |
| 11 | Stock suficiente (fetch) | `carrito_stock.js` | L83-153 | Existencia + negocio (consulta asíncrona) | Vender lo que no hay |
| 12 | Espera de 400 ms y cancelación | `carrito_stock.js` | L31, L100-101, L115, L157-163 | Control de peticiones | Saturar al servidor y respuestas viejas |
| 13 | Verificación al abrir el carrito | `carrito_stock.js` | L164-165 | Lógica de negocio | Stock que bajó desde que se agregó |
| 14 | Comunicación entre los dos scripts | `carrito_stock.js` + `carrito_validacion.js` | L66-78, L168-172 / L72-73, L121-125, L197-203 | Contrato por atributo | Guardar o pagar sin esperar al servidor |
| 15 | Solo método GET | `carrito_stock_disponible.php` | L35-37 | Método HTTP | Usos indebidos del servicio (405) |
| 16 | Sesión vigente | `carrito_stock_disponible.php` | L42-47 | Autenticación | Consultas sin iniciar sesión (401) |
| 17 | Formato del ID y la cantidad en el servidor | `carrito_stock_disponible.php` | L49-59 | Formato | Datos manipulados (422) |
| 18 | Consulta preparada; el medicamento existe | `carrito_stock_disponible.php` | L62-70 | Inyección SQL + existencia | Productos borrados (404) |
| 19 | Respuesta con disponibilidad y stock | `carrito_stock_disponible.php` | L72-77 | Lógica de negocio | — |
| 20 | Segundo clic en «Agregar» no cuenta | `carrito_validacion.js` | L305-310, L318-323 | Control del envío | Agregar dos veces |
| 21 | Datos ocultos de «Agregar» válidos | `carrito_validacion.js` | L311-317 | Formato | HTML manipulado o roto |
| 22 | Botón liberado al volver con «atrás» | `carrito_validacion.js` | L299-303, L326-333 | Estado de la página | Botón bloqueado para siempre |

**Niveles de resultado** que usan las Capas 1 y 2:

| Nivel | Color | ¿Deja guardar / pagar? |
|-------|-------|------------------------|
| `error` | 🔴 Rojo | ❌ No |
| `aviso` | 🟠 Ámbar (cantidad inusual, sin conexión) | ✅ Sí |
| `ok` | 🟢 Verde ("Stock disponible: 1000.") | ✅ Sí |
| `cargando` | ⚪ Gris en cursiva ("Verificando stock…") | ⏳ Espera la respuesta |

Debajo de cada cantidad hay **dos líneas**: arriba la de **formato** y abajo la de **stock**.

---

## 4. Capa 1 — Validación de formato en el navegador

Todo vive en la **parte A** de [`carrito_validacion.js` — Líneas 50-290](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L50-L290). Como el carrito tiene **un solo tipo de campo** (la cantidad de cada fila), en vez de un objeto `REGLAS` hay **una función** `revisar(input)` que se aplica a todos los campos `cantidades[...]`. El resultado se fabrica con la función auxiliar `res()` (línea 37):

```javascript
const res = (nivel, texto) => ({ nivel: nivel, texto: texto || '' });
```

Las reglas, en orden ([Líneas 85-99](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L85-L99)):

```javascript
function revisar(input) {
    const v = input.value.trim();

    if (input.validity && input.validity.badInput) return res(ERROR, 'Escribe solo números.');
    if (v === '')            return res(ERROR, 'Escribe la cantidad.');
    if (!/^\d+$/.test(v))    return res(ERROR, 'Solo números enteros, sin decimales ni signos.');
    if (/^0+$/.test(v))      return res(ERROR, 'La cantidad mínima es 1. Para quitarlo usa el botón ✕.');
    if (/^0\d/.test(v))      return res(ERROR, 'Escríbelo sin ceros a la izquierda.');
    if (v.length > 4 || parseInt(v, 10) > MAX_CANTIDAD) {
        return res(ERROR, 'Máximo ' + MAX_CANTIDAD + ' unidades por medicamento.');
    }
    if (parseInt(v, 10) > INUSUAL) return res(AVISO, 'Cantidad inusual: revisa que sea correcta.');
    return res(OK);
}
```

> El **orden importa**: cada regla supone que las anteriores pasaron. Por ejemplo, la de ceros a la izquierda (`/^0\d/`) solo se evalúa cuando ya se sabe que son dígitos y que no son todos ceros.

---

### Validación 1: Número que el navegador no entiende

#### 📍 Archivo: [`carrito_validacion.js` — Línea 89](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L89)

```javascript
if (input.validity && input.validity.badInput) return res(ERROR, 'Escribe solo números.');
```

#### ¿Qué hace?
En un campo `type="number"`, si alguien pega algo como `1,5,0`, el navegador no puede convertirlo a número y **entrega el campo vacío**. `validity.badInput` detecta ese caso para no confundirlo con "campo vacío".

---

### Validación 2: Cantidad obligatoria y solo dígitos

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 90-91](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L90-L91)

```javascript
if (v === '')            return res(ERROR, 'Escribe la cantidad.');
if (!/^\d+$/.test(v))    return res(ERROR, 'Solo números enteros, sin decimales ni signos.');
```

#### ¿Qué hace?
1. Si el campo quedó vacío → error.
2. La expresión regular `/^\d+$/` significa: *desde el inicio (`^`) hasta el final (`$`), uno o más (`+`) dígitos (`\d`)*. Rechaza `2.5`, `-3`, `+2` y `1e3`, que un campo numérico sí deja escribir.

#### Ejemplos:
| Escrito | Resultado |
|---------|-----------|
| *(vacío)* | ❌ "Escribe la cantidad." |
| `2.5` | ❌ "Solo números enteros, sin decimales ni signos." |
| `-3` | ❌ "Solo números enteros, sin decimales ni signos." |
| `3` | ✅ Verde |

#### ¿Por qué es importante?
El servidor convierte con `(int)` (`carrito_actualizar.php` línea 17), así que `2.5` se habría guardado como `2` **sin avisar**.

---

### Validación 3: Mínimo 1 — el cero NO borra el producto

#### 📍 Archivo: [`carrito_validacion.js` — Línea 92](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L92)

```javascript
if (/^0+$/.test(v)) return res(ERROR, 'La cantidad mínima es 1. Para quitarlo usa el botón ✕.');
```

#### ¿Qué hace?
`/^0+$/` = *solo ceros* (`0`, `00`, `000`). En el servidor, una cantidad `0` **elimina el producto** (`carrito_actualizar.php` líneas 21-24). Como el formulario se envía al cambiar, borrar el `1` para escribir otro número podía quitar la fila sin querer. Ahora el cero se frena en el navegador y el mensaje señala el camino correcto: el botón ✕, que abre un **modal de confirmación**.

---

### Validación 4: Sin ceros a la izquierda (NUEVA)

#### 📍 Archivo: [`carrito_validacion.js` — Línea 93](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L93)

```javascript
if (/^0\d/.test(v)) return res(ERROR, 'Escríbelo sin ceros a la izquierda.');
```

#### ¿Qué hace?
`/^0\d/` = *empieza (`^`) por un cero seguido de otro dígito*. Atrapa `05`, `007`, `0100`.

#### Ejemplos:
| Escrito | Resultado |
|---------|-----------|
| `05` | ❌ "Escríbelo sin ceros a la izquierda." |
| `50` | ✅ (el cero no está a la izquierda) |

#### ¿Por qué es importante?
Un cero a la izquierda suele ser un **error de tecleo**: el cajero quería `50` y escribió `05`. Además, es la misma regla que aplica el servicio JSON (`/^[1-9]\d{0,3}$/`, el primer dígito va de 1 a 9), así navegador y servidor aceptan exactamente lo mismo.

---

### Validación 5: Máximo 9999 unidades (NUEVA)

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 59 y 94-96](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L94-L96)

```javascript
const MAX_CANTIDAD = 9999;   // 4 dígitos, igual que el servicio de stock
```
```javascript
if (v.length > 4 || parseInt(v, 10) > MAX_CANTIDAD) {
    return res(ERROR, 'Máximo ' + MAX_CANTIDAD + ' unidades por medicamento.');
}
```

#### ¿Qué hace?
Rechaza más de 4 dígitos. Se revisa **también la longitud** (`v.length > 4`) y no solo el número, porque un texto larguísimo como `99999999999999999999` pierde precisión al convertirlo con `parseInt`.

#### ¿Por qué es importante?
Es una **validación de longitud y de rango**: ninguna farmacia vende 50.000 cajas de un medicamento en una venta. El campo HTML también trae `max="9999"` (`carrito.php` línea 175) como respaldo nativo.

---

### Validación 6: Cantidad inusual — más de 100 (aviso, NUEVA)

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 60 y 97](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L97)

```javascript
const INUSUAL = 100;    // a partir de aquí solo se avisa
```
```javascript
if (parseInt(v, 10) > INUSUAL) return res(AVISO, 'Cantidad inusual: revisa que sea correcta.');
```

#### ¿Qué hace?
De 101 a 9999 el campo se pone **ámbar** con *"Cantidad inusual: revisa que sea correcta."*, pero **sí deja guardar**.

#### ¿Por qué es un AVISO y no un ERROR?
> [!IMPORTANT]
> Vender 150 unidades es raro, pero **puede ser real** (una clínica que compra al mayor). Si fuera error, impediría ventas legítimas. El aviso detecta el error típico (un cero de más: `150` en vez de `15`) sin bloquear el trabajo. Es el mismo criterio que el dígito EAN-13 del módulo Productos.

---

### Validación 7: Vista previa de subtotales y totales

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 140-161](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L140-L161)

```javascript
function cantidadPara(input) {
    const r = revisar(input);
    return r.nivel === ERROR || sinStock(input) ? datos(input).original : parseInt(input.value, 10);
}

function recalcular() {
    let totalUsd = 0;
    inputs.forEach(function (input) {
        const d   = datos(input);
        const sub = d.precio * cantidadPara(input);
        totalUsd += sub;
        const fila = input.closest('tr');
        if (!fila) return;
        const celBs  = fila.querySelector('[data-subtotal-bs]');
        const celUsd = fila.querySelector('[data-subtotal-usd]');
        if (celBs  && TASA > 0) celBs.textContent  = bs(sub * TASA);
        if (celUsd)             celUsd.textContent = usd(sub);
    });
    if (elSubUsd) elSubUsd.textContent = usd(totalUsd);
    if (elTotUsd) elTotUsd.textContent = usd(totalUsd);
    if (elTotBs && TASA > 0) elTotBs.textContent = bs(totalUsd * TASA);
}
```

#### ¿Qué hace?
1. En cada tecla recalcula el subtotal de la fila y los tres totales del resumen, **antes de guardar**.
2. Si la cantidad tiene **error de formato** o el servidor dijo que **no hay stock**, usa la cantidad guardada (`original`, sacada de `input.defaultValue`). Así los totales nunca muestran `$50,000.00` por una cantidad que no se puede vender.
3. La tasa llega del servidor en `data-tasa` (`carrito.php` línea 141): el navegador **no decide** la tasa, solo la usa para mostrar.
4. Los formatos imitan a PHP: `$30.00` con `toLocaleString('en-US')` y `Bs. 26.373,60` con `'de-DE'` (líneas 39-41).

> [!NOTE]
> Es solo una **vista previa**. Lo que vale es lo que el servidor recalcula al guardar y al vender.

---

### Validación 8: Guardar solo si el formato es válido y hay stock

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 164-170 y 214-238](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L214-L238)

```javascript
function enviar() {
    if (enviando) return;
    enviando = true;
    // readOnly y no disabled: un campo disabled no viaja en el POST
    inputs.forEach(function (i) { i.readOnly = true; });
    form.submit();
}
```
```javascript
input.addEventListener('change', async function () {
    const r = revisar(input);
    mostrar(input, r);
    if (r.nivel === ERROR) {
        input.focus();
        return;
    }
    if (parseInt(input.value, 10) === datos(input).original) return;
    await esperarStock([input]);
    recalcular();
    if (sinStock(input)) {
        input.focus();
        return;
    }
    // Mientras se consultaba el usuario pudo seguir escribiendo
    if (revisar(input).nivel === ERROR) return;
    enviar();
});
```

#### ¿Qué hace?
1. El carrito **siempre** se guardó solo al cambiar la cantidad. Se conserva, pero ahora hay **tres filtros**: formato válido → cantidad distinta de la guardada → el servidor confirma el stock (`await esperarStock`).
2. `async` / `await` permite **esperar la respuesta del fetch** antes de decidir si se envía.
3. `enviando` es una **bandera** contra el doble envío.
4. Los campos se ponen en `readOnly`, **no** en `disabled`: un campo deshabilitado **no viaja en el POST**.
5. Enter (líneas 234-238) dispara el mismo `change` con `dispatchEvent`.

#### ¿Y si el script no carga?
> [!IMPORTANT]
> En `carrito.php` líneas 294-301 sigue el auto-envío original, pero dentro de `if (!window.FDValidacionCarrito)`. Si el script cargó, publica ese objeto (líneas 284-289) y el respaldo no se activa; si no cargó, el carrito funciona como antes (**mejora progresiva**).

---

### Validación 9: Revisión completa — «Pagar» y envío implícito

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 174-203 y 242-264](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L242-L264)

```javascript
function validarTodo() {
    const conError = [];
    inputs.forEach(function (input) {
        const r = revisar(input);
        mostrar(input, r);
        if (r.nivel === ERROR || sinStock(input)) conError.push(input);
    });
    ...
    resumen.textContent = conError.length === 1
        ? 'Hay 1 cantidad por corregir antes de continuar.'
        : 'Hay ' + conError.length + ' cantidades por corregir antes de continuar.';
    ...
    return false;
}
```
```javascript
btnPagar.addEventListener('click', async function (ev) {
    ev.preventDefault();
    if (btnPagar.dataset.revisando === '1') return;
    if (!validarTodo()) return;
    btnPagar.dataset.revisando = '1';
    btnPagar.classList.add('disabled');
    try {
        await esperarStock(inputs);
    } finally {
        btnPagar.dataset.revisando = '0';
        btnPagar.classList.remove('disabled');
    }
    if (validarTodo()) window.location.href = btnPagar.href;
});
```

#### ¿Qué hace?
1. `validarTodo()` cuenta como error **tanto** el formato malo **como** la marca de stock del otro script (`sinStock`), muestra el cuadro rojo `#carrito-aviso` (`carrito.php` línea 134), baja hasta el primero y le pone el cursor.
2. «Pagar» es un **enlace**. Como hay que **esperar al servidor** y un evento no puede esperar, se cancela **siempre** la navegación con `preventDefault()`, se revisa el formato, se espera el stock de todas las filas y, si todo está bien, **se navega desde el código** con `window.location.href`.
3. Mientras espera, el botón queda gris (`disabled`) y `data-revisando` impide un segundo clic.
4. `try / finally` asegura que el botón se libere aunque algo falle.

#### ¿Por qué bloquear «Pagar» si `venta_procesar.php` igual revisa el stock?
Porque `venta_procesar.php` lo revisaría **dentro de una transacción**, fallaría, haría `rollBack()` y devolvería al carrito con un error genérico. Es mejor frenar antes, con el campo exacto señalado.

---

### Validación 10: Marcado al cargar

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 278-282](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L278-L282)

```javascript
inputs.forEach(function (input) {
    mensajeDe(input);
    const r = revisar(input);
    if (r.nivel === ERROR) mostrar(input, r);
});
```

#### ¿Qué hace?
1. Crea la **línea de formato** de cada campo apenas carga, para que la línea de stock del otro script quede **siempre debajo** (el otro script se ancla a `input._fdMensaje`).
2. Solo pinta lo que ya está mal; lo correcto no se pinta de verde hasta que el usuario lo toque (felicitar antes de tiempo es ruido).

---

## 5. Capa 2 — Control con fetch del stock

Todo vive en [`carrito_stock.js`](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js). Funciona igual que `producto_codigo.js` del módulo Productos, pero con **un estado por cada fila** del carrito, guardado en un `WeakMap` (línea 38).

### Validación 11: Stock suficiente (consulta con fetch)

#### 📍 Archivo: [`carrito_stock.js` — Líneas 83-153](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L83-L153)

```javascript
async function consultar(input) {
    const e = estadoDe(input);
    clearTimeout(e.temporizador);
    const cantidad = input.value.trim();
    const id       = idDe(input);

    // El formato lo revisa js/carrito_validacion.js; aquí solo se consulta lo válido
    if (!FORMATO.test(cantidad) || !id) { ... return true; }
    if (cantidad === e.ultimo && e.pendiente) return e.pendiente;
    if (cantidad === e.ultimo) return input.dataset.sinStock !== '1';
    e.ultimo = cantidad;

    if (e.controlador) e.controlador.abort();
    e.controlador = new AbortController();
    pintar(input, 'cargando', 'Verificando stock…');

    e.pendiente = (async function () {
        try {
            const params = new URLSearchParams({ id: id, cantidad: cantidad });
            const resp = await fetch(URL_SERVICIO + '?' + params.toString(), {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                signal: e.controlador.signal,
            });
            if (input.value.trim() !== cantidad) return true;
            if (resp.status === 401) { ... 'Tu sesión venció: no se pudo verificar el stock.' ... }
            if (resp.status === 404) { marcar(input, true); ... 'Este medicamento ya no existe. Quítalo del carrito.' ... }
            if (!resp.ok) throw new Error('HTTP ' + resp.status);

            const datos = await resp.json();
            if (datos.disponible) {
                marcar(input, false);
                pintar(input, 'ok', ... 'Stock disponible: ' + datos.stock + '.');
                return true;
            }
            marcar(input, true);
            pintar(input, 'error', ... 'Solo hay ' + datos.stock + ' disponibles.');
            return false;
        } catch (err) {
            if (err.name === 'AbortError') return true;
            e.ultimo = '';
            marcar(input, false);
            pintar(input, 'aviso', 'No se pudo verificar el stock ahora; se revisará al guardar.');
            return true;
        } finally {
            e.pendiente = null;
        }
    })();
    return e.pendiente;
}
```

#### ¿Qué hace?
1. Solo consulta si la cantidad tiene **formato válido** (`/^[1-9]\d{0,3}$/`, línea 32) y el ID sale del nombre del campo `cantidades[3]` (función `idDe()`, líneas 53-56).
2. Envía una petición **GET** con `fetch` a `php/carrito_stock_disponible.php?id=3&cantidad=5`.
3. Espera la respuesta (`await`) y la convierte de **JSON** a objeto (`resp.json()`).
4. Pinta el resultado en la línea de stock y deja la marca `data-sin-stock` en `1` (no alcanza) o `0` (alcanza).
5. **Devuelve una promesa** que resuelve en `true` o `false`: así el script de formato puede **esperarla** antes de guardar o pagar.
6. Si ya hay una consulta en curso para la misma cantidad, **devuelve esa misma promesa** (`e.pendiente`) en vez de lanzar otra.

#### ¿Qué pasa en cada caso?
| Situación | Qué ve el usuario | ¿Deja guardar? |
|-----------|-------------------|----------------|
| Hay stock | ✔ "Stock disponible: 1000." (verde) | ✅ Sí |
| Justo todo el stock | ✔ "Te llevas todo el stock (1000)." | ✅ Sí |
| No alcanza | ✖ "Solo hay 1000 disponibles." | ❌ No |
| Stock 0 | ✖ "Agotado: ya no hay unidades. Quítalo del carrito." | ❌ No |
| Medicamento borrado (404) | ✖ "Este medicamento ya no existe. Quítalo del carrito." | ❌ No |
| Sesión vencida (401) | ⚠ "Tu sesión venció: no se pudo verificar el stock." | ✅ Sí |
| Sin conexión / error del servidor | ⚠ "No se pudo verificar el stock ahora; se revisará al guardar." | ✅ Sí |

> [!IMPORTANT]
> Si la consulta falla, **no se bloquea** el guardado: `carrito_actualizar.php` vuelve a revisar el stock al guardar (líneas 35-38) y `venta_procesar.php` lo garantiza al vender. El fetch solo **adelanta** el aviso.

---

### Validación 12: Espera de 400 ms (debounce) y cancelación de consultas viejas

#### 📍 Archivo: [`carrito_stock.js` — Líneas 31, 100-101, 115 y 157-163](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L157-L163)

```javascript
const ESPERA_MS = 400;                                   // L31
```
```javascript
input.addEventListener('input', function () {            // L157-163
    const e = estadoDe(input);
    clearTimeout(e.temporizador);
    marcar(input, false);
    pintar(input, '', '');
    e.temporizador = setTimeout(function () { consultar(input); }, ESPERA_MS);
});
```
```javascript
if (e.controlador) e.controlador.abort();                // L100-101
e.controlador = new AbortController();
```
```javascript
if (input.value.trim() !== cantidad) return true;        // L115
```

#### ¿Qué hace?
1. **Debounce**: cada tecla reinicia un temporizador de 400 ms. Escribir `1500` genera **1 consulta**, no 4.
2. **Cancelación**: si sale una consulta nueva mientras la anterior no ha respondido, `abort()` cancela la vieja.
3. **Respuesta vieja**: si el usuario cambió la cantidad mientras llegaba la respuesta, se descarta.

Cada fila tiene **su propio** temporizador y controlador (el `WeakMap` de la línea 38): escribir en una fila no cancela la consulta de otra.

---

### Validación 13: Verificación al abrir el carrito

#### 📍 Archivo: [`carrito_stock.js` — Líneas 164-165](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L164-L165)

```javascript
// Al abrir el carrito se verifica cada fila (el stock pudo bajar)
consultar(input);
```

#### ¿Qué hace?
Apenas carga la página consulta **cada fila**. Caso típico: el cajero agregó 5 unidades ayer, hoy otra caja vendió 4 y quedan 2. Al abrir el carrito la fila sale en rojo: *"Solo hay 2 disponibles."*, y «Pagar» queda bloqueado hasta corregirla.

---

### Validación 14: Cómo se comunican los dos scripts

#### 📍 Archivos:
- [`carrito_stock.js` — Líneas 66-78](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L66-L78): `marcar()`
- [`carrito_stock.js` — Líneas 168-172](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L168-L172): `window.FDStockCarrito`
- [`carrito_validacion.js` — Líneas 72-73, 121-125 y 197-203](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L197-L203): lectura de la marca y `esperarStock()`

```javascript
// carrito_stock.js
function marcar(input, sinStock) {
    const antes = input.dataset.sinStock === '1';
    input.dataset.sinStock = sinStock ? '1' : '0';
    ...
    if (sinStock !== antes && window.FDValidacionCarrito) window.FDValidacionCarrito.recalcular();
}
window.FDStockCarrito = { verificar: consultar, sinStock: ... };
```
```javascript
// carrito_validacion.js
const stock    = () => window.FDStockCarrito || null;
const sinStock = input => input.dataset.sinStock === '1';

async function esperarStock(lista) {
    const s = stock();
    if (!s) return;
    await Promise.all(lista
        .filter(input => revisar(input).nivel !== ERROR)
        .map(input => s.verificar(input)));
}
```

#### ¿Qué hace?
1. **Por atributo**: el script de stock escribe `data-sin-stock="1"`; el de formato lo lee en `mostrar()` (lo mantiene en rojo), en la vista previa y en `validarTodo()`.
2. **Por función**: el de formato llama a `FDStockCarrito.verificar()` y **espera** su promesa antes de guardar o pagar. `Promise.all` espera **todas** las filas a la vez.
3. **Al revés**: el de stock llama a `FDValidacionCarrito.actualizar()` (repintar) y `recalcular()` (totales) cuando cambia la marca.
4. Si el script de stock **no cargó**, `stock()` devuelve `null` y no hay nada que esperar: el carrito funciona solo con el formato.

> El orden de carga importa: `carrito_validacion.js` va **antes** que `carrito_stock.js` (`carrito.php` líneas 289-290), porque el de stock usa las funciones y la línea de mensaje del de formato.

---

## 6. Capa 3 — El servicio que responde al fetch

Archivo: [`php/carrito_stock_disponible.php`](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php). Responde **siempre en JSON** (líneas 24-33):

```php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function responder_json(int $estado, array $datos): void
{
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}
```

> `Cache-Control: no-store` es clave aquí: el stock cambia con cada venta, una respuesta guardada en caché estaría desactualizada.

---

### Validación 15: Solo método GET (405)

#### 📍 Archivo: [`carrito_stock_disponible.php` — Líneas 35-37](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php#L35-L37)

```php
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_json(405, ['error' => 'Método no permitido.']);
}
```

El servicio **solo lee**, por eso usa GET. Cualquier otro método recibe **405 Method Not Allowed**.

---

### Validación 16: Sesión vigente (401)

#### 📍 Archivo: [`carrito_stock_disponible.php` — Líneas 42-47](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php#L42-L47)

```php
$u = usuario_actual();
$vencida = isset($_SESSION['login_time'])
        && time() - $_SESSION['login_time'] > SESSION_TIMEOUT_MINUTES * 60;
if (!$u || $vencida) {
    responder_json(401, ['error' => 'La sesión venció. Vuelve a iniciar sesión.']);
}
```

#### ¿Por qué no usa `exigir_login()`?
`exigir_login()` **redirige** al login con una página HTML. Un servicio JSON debe responder con un **código de estado** (401) que JavaScript pueda leer.

#### ¿Por qué no hay 403 como en Productos?
Porque **cualquier usuario con sesión** puede tener carrito (administrador, agregador y cliente). En Productos solo administradores y agregadores registran medicamentos; aquí no hay un permiso extra que revisar.

---

### Validación 17: Formato del ID y la cantidad en el servidor (422)

#### 📍 Archivo: [`carrito_stock_disponible.php` — Líneas 49-59](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php#L49-L59)

```php
$id       = (string) ($_GET['id'] ?? '');
$cantidad = (string) ($_GET['cantidad'] ?? '');

if (!ctype_digit($id) || (int) $id <= 0) {
    responder_json(422, ['error' => 'El medicamento no es válido.']);
}
if (!preg_match('/^[1-9]\d{0,3}$/', $cantidad)) {
    responder_json(422, ['error' => 'La cantidad debe ser un entero de 1 a 9999.']);
}
```

#### ¿Qué hace?
- `?? ''` evita errores si el parámetro no llegó.
- `ctype_digit()` comprueba que el ID sean solo dígitos.
- `/^[1-9]\d{0,3}$/` = *un dígito de 1 a 9 y luego de 0 a 3 dígitos más*: es decir, de 1 a 9999 sin ceros a la izquierda. **Es la suma de las Validaciones 2, 3, 4 y 5 del navegador en una sola expresión.**
- Aunque el navegador ya revisó, **el servidor nunca confía en el navegador**: alguien podría llamar al servicio a mano. Responde **422 Unprocessable Entity**.

---

### Validación 18: Consulta preparada y medicamento existente (404)

#### 📍 Archivo: [`carrito_stock_disponible.php` — Líneas 62-70](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php#L62-L70)

```php
$st = conexion()->prepare(
    'SELECT producto_nombre, producto_stock FROM producto WHERE producto_id = :id LIMIT 1'
);
$st->execute([':id' => (int) $id]);
$fila = $st->fetch();

if (!$fila) {
    responder_json(404, ['error' => 'El medicamento ya no existe.', 'existe' => false]);
}
```

#### ¿Qué hace?
1. Busca el medicamento con una **consulta preparada** (`:id`): el dato nunca se interpreta como SQL.
2. Si no existe (lo borraron después de agregarlo al carrito) responde **404 Not Found**, y el navegador pide quitarlo.

---

### Validación 19: Respuesta con disponibilidad y stock

#### 📍 Archivo: [`carrito_stock_disponible.php` — Líneas 72-77](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php#L72-L77)

```php
$stock = (int) $fila['producto_stock'];
responder_json(200, [
    'disponible' => (int) $cantidad <= $stock,
    'stock'      => $stock,
    'nombre'     => $fila['producto_nombre'],
]);
```

Responde `{"disponible": true, "stock": 1000, "nombre": "acetaminofén"}` o `{"disponible": false, ...}`. Devuelve el **stock** para que el mensaje diga cuántas hay, y el **nombre** para mensajes futuros.

> [!IMPORTANT]
> Es **la misma comparación** que ya hacía `carrito_actualizar.php` al guardar (`$cantidad > $stock_real`, línea 35). El servicio solo la **adelanta**.

---

## 7. Extra — «Agregar al carrito» sin duplicados

La **parte B** de [`carrito_validacion.js` — Líneas 295-335](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L295-L335) se activa en `vistas/productos.php`, donde cada tarjeta tiene un formulario mínimo (líneas 354-363, 372-381 y 385-394 según el rol). El script los encuentra con el selector `form[action$="carrito_agregar.php"]` (`$=` = "termina en").

### Validación 20: El segundo clic en «Agregar» no cuenta

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 305-310 y 318-323](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L305-L323)

```javascript
form.addEventListener('submit', function (ev) {
    if (form.dataset.enviando === '1') {
        ev.preventDefault();
        return;
    }
    ...
    form.dataset.enviando = '1';
    if (boton) {
        boton.disabled = true;
        boton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Agregando…';
    }
});
```

#### ¿Por qué es importante?
`carrito_agregar.php` **suma** la cantidad a la que ya había (líneas 39-40). Dos peticiones = dos unidades. Es un caso de **idempotencia**: una acción del usuario, un efecto.

> Aquí sí se usa `innerHTML`, pero con **texto fijo** del propio script, nunca con datos del servidor ni del usuario. No hay riesgo de XSS.

### Validación 21: Los datos ocultos de «Agregar» son válidos

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 311-317](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L311-L317)

Comprueba que `producto_id` sea un entero positivo y `cantidad` un entero ≥ 1 antes de enviar. Es la regla del servidor (`carrito_agregar.php` línea 18).

### Validación 22: El botón se libera al volver con «atrás»

#### 📍 Archivo: [`carrito_validacion.js` — Líneas 299-303 y 326-333](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L326-L333)

El navegador guarda la página en la **caché de "atrás/adelante"** (bfcache). El evento `pageshow` devuelve el botón a su estado normal, **salvo** que hubiera llegado deshabilitado por agotado (la variable `agotado` recuerda cómo venía).

---

## 8. Capa 4 — El servidor al guardar y al vender (ya existía)

Esta capa **no se modificó**. Es la defensa definitiva y coincide con las reglas del navegador.

### [`carrito_actualizar.php`](file:///c:/xampp/htdocs/farmadescuento/php/carrito_actualizar.php)

| Línea | Regla en el servidor | Equivale a la validación del navegador |
|-------|----------------------|----------------------------------------|
| L12 | POST y `cantidades` debe ser un arreglo | — |
| L16-17 | `(int)` al ID y a la cantidad | 2 |
| L19 | Negativo → 0 | 2 |
| L21-24 | 0 → quita el producto de la sesión | 3 (el navegador lo frena antes) |
| L27-31 | El producto existe; si no, se ignora la fila | 18 |
| L35-38 | Más que el stock → aviso y **se mantiene la cantidad anterior** | 11 y 19 |

### [`carrito_agregar.php`](file:///c:/xampp/htdocs/farmadescuento/php/carrito_agregar.php)

| Línea | Regla en el servidor | Equivale |
|-------|----------------------|----------|
| L11-13 | Solo método POST | 20 y 21 |
| L15-18 | `(int)` y ambos mayores que 0 | 21 |
| L22-27 | El producto existe | — |
| L31-32 | `$cantidad > $stock_real` → "No hay suficiente stock" | 11 |
| L39-40 | La cantidad se **suma** a la que ya había | Por eso importa la 20 |

### La pantalla de cobro y la venta

[`vistas/pago.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/pago.php) ya traía su propia validación JavaScript (líneas 396-714): cédula/RIF con expresión regular (L430), datos del cliente (L470-479), montos (L480-489), vuelto con clave de administrador (L490-501) y «Procesar venta» una sola vez (L683-704). [`index.php` — Líneas 30-33](file:///c:/xampp/htdocs/farmadescuento/index.php#L30-L33) no deja abrir el cobro con el carrito vacío.

[`venta_procesar.php`](file:///c:/xampp/htdocs/farmadescuento/php/venta_procesar.php) repite todo y, sobre todo, **garantiza el stock**:

| Línea | Regla | Qué protege |
|-------|-------|-------------|
| L28-35 | Solo POST y carrito no vacío | Ventas sin productos |
| L38-39 | La **tasa** se toma del servidor | Que el cliente altere la tasa |
| L265-274 | `SELECT ... FOR UPDATE`: **bloquea la fila** del producto | Dos cajas vendiendo la última unidad a la vez |
| L290-301 | `inv_descontar_fefo()` descuenta de los lotes y lanza excepción si no alcanza | Vender sin stock |
| L329-336 | Cualquier excepción → `rollBack()` y de vuelta al carrito | Ventas a medias |

> [!IMPORTANT]
> `FOR UPDATE` es la validación de stock **definitiva**: aunque el fetch diga que hay 2 unidades, si otra caja vendió una un segundo después, la transacción lo detecta y no vende. Por eso el fetch es **comodidad**, y esto es **seguridad**.

---

## 9. Desglose archivo por archivo, línea por línea

### ARCHIVO 1: `vistas/carrito.php` (Líneas 133 a 142) — El aviso y el formulario

- **Línea 134**: Cuadro rojo `#carrito-aviso` (`alert alert-danger`, `role="alert"`), oculto. `validarTodo()` lo llena.
- **Línea 140**: Abre el `<form>` hacia `php/carrito_actualizar.php` con `id="formActualizarCarrito"`, que es como los dos scripts lo encuentran.
- **Línea 141**: `data-tasa` guarda la tasa de cambio para la vista previa.
- **Línea 142**: `data-url-stock` guarda la dirección del servicio que consulta el fetch.

**Para decirlo al profesor:** *"Usamos atributos `data-*` en el formulario para pasarle a JavaScript datos que solo conoce PHP, como la tasa y la dirección del servicio, sin mezclar PHP dentro de los archivos JavaScript."*

---

### ARCHIVO 2: `vistas/carrito.php` (Líneas 173 a 186) — Cada campo de cantidad

- **Línea 173**: `name="cantidades[3]"`: con corchetes, PHP recibe un **arreglo** con el ID como clave. De ahí saca el ID `carrito_stock.js`.
- **Línea 174**: `value` es la cantidad guardada; es el `defaultValue` que leen los scripts.
- **Línea 175**: Validación HTML nativa de respaldo: `min="1"`, `max="9999"`, `step="1"`, `inputmode="numeric"` (teclado numérico en el móvil) y `required`.
- **Líneas 176-177**: `data-precio` y `data-nombre` (escapado con `e()` contra XSS).
- **Línea 178**: `aria-label` para lectores de pantalla.
- **Líneas 182 y 185**: `data-subtotal-bs` y `data-subtotal-usd` marcan las celdas que actualiza la vista previa.

---

### ARCHIVO 3: `vistas/carrito.php` (Líneas 214, 248, 257 y 261) — Totales y «Pagar»

- **Líneas 214, 248 y 257**: `id="subtotal_usd_label"`, `id="total_bs_label"` e `id="total_usd_label"`: los totales que actualiza `recalcular()`.
- **Línea 261**: el enlace «Pagar» recibe `id="btn-pagar"` para que el script pueda cancelar su navegación.

---

### ARCHIVO 4: `vistas/carrito.php` (Líneas 269 a 301) — Estilos, scripts y respaldo

- **Líneas 269-274**: Comentario que explica las dos validaciones y por qué el de formato va primero.
- **Líneas 275-288**: Estilos de los mensajes, los mismos de `producto_form.php`, más `--cargando` (gris en cursiva, línea 281) para "Verificando stock…".
- **Línea 289**: Carga `js/carrito_validacion.js` con `?v=` + `filemtime()` (**cache busting**).
- **Línea 290**: Carga `js/carrito_stock.js` de la misma forma. Va **después**, porque usa las funciones del de formato.
- **Líneas 294-301**: El auto-envío original, dentro de `if (!window.FDValidacionCarrito)`: solo se activa si el script de formato **no** cargó.

**Para decirlo al profesor:** *"Los scripts se cargan en orden, con un parámetro de versión para evitar la caché, y el código antiguo queda como respaldo si el JavaScript nuevo no llega: mejora progresiva."*

---

### ARCHIVO 5: `js/carrito_validacion.js` (Líneas 33 a 82) — Inicio, constantes y datos

- **Líneas 33-34**: **IIFE** con `'use strict'`.
- **Línea 36**: Los niveles `ERROR`, `AVISO`, `OK`.
- **Línea 37**: `res()`, la **función flecha** que fabrica `{ nivel, texto }`.
- **Líneas 39-41**: `fmt()`, `usd()` y `bs()` dan formato a los montos con `toLocaleString`.
- **Líneas 50-52**: Busca el formulario; si no existe (en productos), termina (**cláusula de guardia**).
- **Línea 56**: `form.noValidate = true` apaga los globos nativos.
- **Líneas 58-60**: `TASA`, `MAX_CANTIDAD = 9999` e `INUSUAL = 100`.
- **Líneas 62-67**: Los campos de cantidad y los elementos que actualiza el script.
- **Línea 69**: `enviando`, la bandera contra el doble envío.
- **Líneas 72-73**: `stock()` y `sinStock()`, el puente con el script de stock.
- **Líneas 76-82**: `datos()` lee `data-nombre`, `data-precio` y `defaultValue`.

---

### ARCHIVO 6: `js/carrito_validacion.js` (Líneas 85 a 135) — Reglas, mostrar y actualizar

- **Líneas 85-99**: `revisar()` aplica las Validaciones 1 a 6 en orden.
- **Líneas 102-110**: `mensajeDe()` crea **una sola vez** por campo un `<div class="fd-validacion">` con `aria-live="polite"` debajo del campo y lo recuerda en `input._fdMensaje`.
- **Líneas 112-130**: `mostrar()` pone `is-invalid` / `fd-campo-aviso` / `is-valid`; si el campo está marcado sin stock, lo mantiene rojo (líneas 122-125); escribe el texto con `textContent`.
- **Líneas 133-135**: `actualizar()` vuelve a pintar un campo; la usa el script de stock.

---

### ARCHIVO 7: `js/carrito_validacion.js` (Líneas 140 a 203) — Vista previa, envío, revisión total y espera

- **Líneas 140-161**: `cantidadPara()` y `recalcular()` (Validación 7).
- **Líneas 164-170**: `enviar()` envía una sola vez con los campos en `readOnly` (Validación 8).
- **Líneas 174-193**: `validarTodo()` (Validación 9).
- **Líneas 197-203**: `esperarStock()` espera con `Promise.all` las consultas de stock de las filas con formato válido (Validación 14).

---

### ARCHIVO 8: `js/carrito_validacion.js` (Líneas 206 a 290) — Eventos y API pública

- **Líneas 207-210**: Evento `input`: revisa el formato y recalcula.
- **Líneas 214-231**: Evento `change` **asíncrono**: formato → distinto → `await esperarStock` → guarda.
- **Líneas 234-238**: Evento `keydown`: Enter → `change`.
- **Líneas 242-244**: Evento `submit`: nada sale con errores ni dos veces.
- **Líneas 249-264**: Clic en «Pagar»: cancela, revisa, espera el stock y navega con `window.location.href`.
- **Líneas 267-274**: `pageshow`: libera la bandera, los campos y «Pagar» al volver con «atrás».
- **Líneas 278-282**: Estado inicial (Validación 10).
- **Líneas 284-289**: Publica `window.FDValidacionCarrito`. Es también la **marca** que desactiva el respaldo de la vista.

---

### ARCHIVO 9: `js/carrito_stock.js` (Líneas 24 a 62) — Inicio del control con fetch

- **Líneas 24-25**: IIFE con modo estricto.
- **Líneas 27-28**: Busca el formulario; si falta o no tiene `data-url-stock`, termina (**cláusula de guardia**).
- **Línea 30**: `URL_SERVICIO` = dirección del servicio.
- **Línea 31**: `ESPERA_MS = 400`, el tiempo del debounce.
- **Línea 32**: `FORMATO`, la misma regla que el servidor: `/^[1-9]\d{0,3}$/`.
- **Línea 38**: `estados`, un **WeakMap** con el estado de cada campo.
- **Líneas 40-51**: `estadoDe()` crea **una sola vez** la línea de stock, debajo de la de formato, y el estado: temporizador, controlador, última cantidad y consulta pendiente.
- **Líneas 53-56**: `idDe()` saca el ID del nombre `cantidades[3]` con una expresión regular con **grupo de captura** `(\d+)`.
- **Líneas 58-62**: `pintar()` escribe la línea de stock con `textContent`.

---

### ARCHIVO 10: `js/carrito_stock.js` (Líneas 66 a 153) — `marcar()` y `consultar()`

- **Líneas 66-78**: `marcar()` escribe `data-sin-stock`, pone o quita el rojo y avisa al script de formato para repintar y recalcular.
- **Línea 83**: `consultar()` es **asíncrona** y devuelve una promesa.
- **Líneas 90-95**: Si el formato no es válido, limpia y no consulta.
- **Líneas 96-98**: Si es la misma cantidad, reutiliza la consulta en curso o el resultado anterior.
- **Líneas 100-102**: Cancela la consulta anterior y muestra *"Verificando stock…"*.
- **Líneas 106-112**: `await fetch(...)` con `URLSearchParams`, `Accept: application/json`, la cookie de sesión y la señal de cancelación.
- **Línea 115**: Descarta respuestas de una cantidad vieja.
- **Líneas 117-127**: Maneja 401, 404 y cualquier otro error HTTP.
- **Líneas 129-141**: `resp.json()` y pinta "Stock disponible", "Te llevas todo", "Solo hay N" o "Agotado".
- **Líneas 142-147**: `catch`: ignora `AbortError`; los demás errores avisan sin bloquear.
- **Líneas 148-150**: `finally` limpia la consulta pendiente.

**Para decirlo al profesor:** *"Esta función asíncrona consulta el stock con fetch, cancela con AbortController las peticiones viejas, reutiliza la consulta en curso, descarta respuestas desordenadas y maneja los errores de red sin bloquear al usuario."*

---

### ARCHIVO 11: `js/carrito_stock.js` (Líneas 155 a 173) — Eventos y API pública

- **Líneas 157-163**: Evento `input`: borra el resultado anterior y reinicia el temporizador de 400 ms (**debounce**).
- **Línea 165**: Al cargar, consulta cada fila.
- **Líneas 168-172**: Publica `window.FDStockCarrito` con `verificar` y `sinStock`.

---

### ARCHIVO 12: `php/carrito_stock_disponible.php` (Líneas 20 a 77) — El servicio JSON

- **Líneas 20-22**: Carga la configuración, las funciones auxiliares y la autenticación.
- **Líneas 24-26**: Cabeceras: JSON, sin caché, `nosniff`.
- **Líneas 28-33**: `responder_json()` fija el código HTTP, imprime el JSON y termina.
- **Líneas 35-37**: Solo GET → si no, 405.
- **Líneas 42-47**: Sesión vigente → si no, 401.
- **Líneas 49-59**: Formato del ID y la cantidad → si no, 422.
- **Líneas 62-66**: Consulta preparada del nombre y el stock.
- **Líneas 68-70**: No existe → 404.
- **Líneas 72-77**: Responde disponibilidad, stock y nombre.

**Para decirlo al profesor:** *"El servicio solo lee, por eso es GET; valida sesión y formato porque nunca confía en el navegador; usa una consulta preparada y responde con códigos HTTP que JavaScript sabe interpretar."*

---

## 10. Flujo Completo: Diagramas

### A) Al escribir una cantidad (dos validaciones a la vez)

```
USUARIO ESCRIBE EN "CANTIDAD" (p. ej. 5000)
              │
              ├────────────── carrito_validacion.js ───────────────┐
              │                                                     ▼
              │                                  ┌──────────────────────────────┐
              │                                  │ revisar(): ¿badInput? ¿vacío? │
              │                                  │ ¿dígitos? ¿0? ¿05? ¿>9999?    │
              │                                  │ ¿>100 (aviso)?                │
              │                                  └─────────────┬────────────────┘
              │                                                ▼
              │                                  Línea de FORMATO + vista previa
              │
              └────────────── carrito_stock.js ────────────────────┐
                                                                    ▼
                                                 ┌──────────────────────────────┐
                                                 │ Cada tecla reinicia 400 ms    │ ← debounce
                                                 └─────────────┬────────────────┘
                                                               ▼
                                                 ┌──────────────────────────────┐
                                                 │ ¿1 a 9999 sin ceros a la izq.?│ ──NO──► no consulta
                                                 └─────────────┬────────────────┘
                                                               │ SÍ
                                                               ▼
                                                 abort() a la consulta vieja
                                                 fetch GET ?id=3&cantidad=5000
                                                               │
    NAVEGADOR ═══════════════════════════════════════════════► SERVIDOR (carrito_stock_disponible.php)
                                                                 │ ¿GET? ¿sesión? ¿formato? ¿existe?
                                                                 │   no → 405 / 401 / 422 / 404
                                                                 ▼
                                                               SELECT producto_stock … WHERE producto_id = :id
                                                                 │                          ──► BASE DE DATOS
    NAVEGADOR ◄═══════════════════════════════════════════════ JSON {"disponible": false, "stock": 1000}
              │
              ▼
    ✖ "Solo hay 1000 disponibles."  (data-sin-stock = 1, la vista previa vuelve a la cantidad guardada)
```

### B) Al confirmar la cantidad (Enter) o pulsar «Pagar»

```
ENTER EN LA CANTIDAD                         CLIC EN «PAGAR»
        │                                            │
        ▼                                            ▼  preventDefault() siempre
┌───────────────────────┐                  ┌───────────────────────┐
│ ¿Error de formato?     │ ──SÍ──► no guarda│ validarTodo(): ¿algún │ ──SÍ──► "Hay N cantidades
└──────────┬────────────┘                  │ formato o sin stock?  │          por corregir"
           │ NO                             └──────────┬────────────┘
           ▼                                           │ NO
┌───────────────────────┐                             ▼
│ ¿Igual a la guardada?  │ ──SÍ──► nada     ┌───────────────────────┐
└──────────┬────────────┘                  │ await esperarStock()  │ ← todas las filas
           │ NO                             │ (botón gris)          │   con Promise.all
           ▼                                └──────────┬────────────┘
┌───────────────────────┐                             ▼
│ await esperarStock()   │                  ┌───────────────────────┐
└──────────┬────────────┘                  │ validarTodo() otra vez │ ──Error──► se queda
           ▼                                └──────────┬────────────┘
┌───────────────────────┐                             │ OK
│ ¿data-sin-stock = 1?   │ ──SÍ──► no guarda          ▼
└──────────┬────────────┘                  window.location.href = pago
           │ NO                                        │
           ▼                                           ▼
enviar() → carrito_actualizar.php           pago.php → venta_procesar.php
           │  (vuelve a revisar el stock)              (FOR UPDATE + FEFO)
           ▼
"Carrito actualizado."
```

---

## 11. 🧪 Cómo probarlo (demostración en vivo)

Inicia sesión y agrega un medicamento al carrito. Estas pruebas se hicieron con *acetaminofén* (stock 1000, $10.00, tasa 879,12).

| # | Prueba | Pasos | Qué debe pasar |
|---|--------|-------|----------------|
| 1 | Verificación al abrir | Abre el carrito | Bajo la cantidad aparece ✔ *"Stock disponible: 1000."* (vino del servidor por AJAX). |
| 2 | Mayor al stock (base de datos) | Escribe `5000` y pulsa Enter | Arriba ⚠ *"Cantidad inusual…"* (formato); abajo ✖ *"Solo hay 1000 disponibles."* (servidor). **No** recarga y el total se queda en el valor guardado. |
| 3 | Cero | Escribe `0` | ✖ *"La cantidad mínima es 1. Para quitarlo usa el botón ✕."* No se consulta al servidor. |
| 4 | Ceros a la izquierda | Escribe `05` | ✖ *"Escríbelo sin ceros a la izquierda."* |
| 5 | Decimales | Escribe `2.5` | ✖ *"Solo números enteros, sin decimales ni signos."* |
| 6 | Demasiados dígitos | Escribe `12345` | ✖ *"Máximo 9999 unidades por medicamento."* |
| 7 | Cantidad inusual | Escribe `150` | ⚠ ámbar *"Cantidad inusual…"* + ✔ *"Stock disponible: 1000."*; sí deja guardar. |
| 8 | Todo el stock | Escribe `1000` | ✔ *"Te llevas todo el stock (1000)."* |
| 9 | Valor válido | Escribe `4` y pulsa Enter | Vista previa `$40.00`; recarga con *"Carrito actualizado."* |
| 10 | «Pagar» bloqueado | Escribe `5000` y pulsa **Pagar** | *"Hay 1 cantidad por corregir antes de continuar."*; no abre el cobro. |
| 11 | «Pagar» permitido | Con una cantidad válida pulsa **Pagar** | Abre *Cobrar venta*. |
| 12 | Doble clic en «Agregar» | En Productos, doble clic rápido en «Agregar» | *"Agregando…"* con spinner; en el carrito aparece **1** unidad. |
| 13 | Ver el AJAX | F12 → **Red / Network**, escribe una cantidad | Aparece `carrito_stock_disponible.php?id=3&cantidad=…` con su respuesta JSON. |
| 14 | El servicio a mano | Abre en otra pestaña `php/carrito_stock_disponible.php?id=3&cantidad=0` | `422 {"error":"La cantidad debe ser un entero de 1 a 9999."}`. Con `id=999`: 404. Sin sesión: 401. |

---

## 12. ⭐ LAS VALIDACIONES MÁS FÁCILES PARA EXPLICAR

### A) Validación de formato: sin ceros a la izquierda y máximo 9999

**Nombre técnico**: *Validación de formato y longitud con expresiones regulares*

**Archivo**: [`carrito_validacion.js` — Líneas 93-96](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L93-L96)

```javascript
if (/^0\d/.test(v))      return res(ERROR, 'Escríbelo sin ceros a la izquierda.');     // ← ¿05?
if (v.length > 4 || parseInt(v, 10) > MAX_CANTIDAD) {                                   // ← ¿más de 4 cifras?
    return res(ERROR, 'Máximo ' + MAX_CANTIDAD + ' unidades por medicamento.');
}
```

#### Cómo explicárselo al profesor en 30 segundos:
> *"Antes de preguntar al servidor revisamos la forma de la cantidad. Con expresiones regulares exigimos solo dígitos, sin ceros a la izquierda porque un `05` suele ser un `50` mal tecleado, y como máximo cuatro cifras. Si pasa de 100 solo avisamos en ámbar, porque puede ser una venta al mayor. El servicio PHP aplica la misma regla en una sola expresión: `/^[1-9]\d{0,3}$/`."*

---

### B) Control con fetch: stock en la base de datos

**Nombre técnico**: *Verificación asíncrona de disponibilidad con Fetch API y respuesta JSON*

#### Cómo explicárselo al profesor en 30 segundos:
> *"Cuando el cajero deja de escribir la cantidad por 400 milisegundos, JavaScript usa fetch para preguntarle al servidor, sin recargar la página, si hay stock. El servidor valida la sesión y el formato, hace una consulta preparada a la tabla producto y responde en JSON con el stock. Si no alcanza, el campo se pone rojo con 'Solo hay N disponibles' y no se puede guardar ni pagar: antes de hacerlo, el script espera esa respuesta con await. Si no hay conexión, solo avisa, porque el servidor vuelve a revisar al guardar y al vender."*

#### Demostración en vivo:
1. Abre el carrito con F12 → **Red / Network**.
2. Escribe `5000` → a los 0,4 s sale la petición `carrito_stock_disponible.php?id=3&cantidad=5000` y aparece ✖ *"Solo hay 1000 disponibles."*
3. Haz clic en la petición → pestaña **Respuesta**: `{"disponible":false,"stock":1000,"nombre":"acetaminofén"}`.

---

## 13. 🔧 GUÍA: Si el Profesor te Pide Cambiar o Crear una Validación

### Escenario A: "Cambia el máximo a 500 unidades"

Hay que cambiarlo en **tres** lugares para que las capas coincidan:

1. [`carrito_validacion.js` — Línea 59](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L59): `const MAX_CANTIDAD = 500;`
2. [`carrito_stock.js` — Línea 32](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L32) y [`carrito_stock_disponible.php` — Línea 57](file:///c:/xampp/htdocs/farmadescuento/php/carrito_stock_disponible.php#L57): la expresión `/^[1-9]\d{0,3}$/` admite hasta 9999; para 500 deja la expresión y agrega en PHP `|| (int) $cantidad > 500` dentro del `if`.
3. [`carrito.php` — Línea 175](file:///c:/xampp/htdocs/farmadescuento/vistas/carrito.php#L175): `max="500"`.

---

### Escenario B: "Que el aviso de cantidad inusual salga desde 50"

**Dónde**: [`carrito_validacion.js` — Línea 60](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L60)

```javascript
// ANTES:
const INUSUAL = 100;
// DESPUÉS:
const INUSUAL = 50;
```

---

### Escenario C: "Haz que la verificación del stock sea más rápida"

**Dónde**: [`carrito_stock.js` — Línea 31](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L31)

```javascript
// ANTES:
const ESPERA_MS = 400;
// DESPUÉS:
const ESPERA_MS = 250;
```

**Cómo explicar**: *"Es el tiempo del debounce. Más corto responde antes, pero puede mandar más de una consulta si el usuario escribe lento."*

---

### Escenario D: "Que la cantidad inusual sea error y no aviso"

**Dónde**: [`carrito_validacion.js` — Línea 97](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L97)

```javascript
// ANTES:
if (parseInt(v, 10) > INUSUAL) return res(AVISO, 'Cantidad inusual: revisa que sea correcta.');
// DESPUÉS:
if (parseInt(v, 10) > INUSUAL) return res(ERROR, 'Máximo ' + INUSUAL + ' unidades por venta.');
```

> [!CAUTION]
> Explica la consecuencia: *"Así ya no se podrían hacer ventas al mayor desde el carrito; por eso lo dejamos como aviso."*

---

### Escenario E: "Muestra también el nombre en el mensaje del stock"

**Dónde**: [`carrito_stock.js` — Línea 140](file:///c:/xampp/htdocs/farmadescuento/js/carrito_stock.js#L140). El servicio ya devuelve `datos.nombre`:

```javascript
: 'Solo hay ' + datos.stock + ' de «' + datos.nombre + '».');
```

Sigue siendo seguro contra XSS porque `pintar()` usa `textContent`.

---

### Escenario F: "Agrega una nueva regla de formato: múltiplos de 2 para un producto en blíster doble"

**Dónde**: [`carrito_validacion.js` — antes de la línea 97](file:///c:/xampp/htdocs/farmadescuento/js/carrito_validacion.js#L97). Primero pasa el dato en la vista (`carrito.php` línea 176): `data-multiplo="2"`. Luego:

```javascript
const multiplo = parseInt(input.dataset.multiplo, 10) || 1;
if (parseInt(v, 10) % multiplo !== 0) return res(ERROR, 'Se vende de ' + multiplo + ' en ' + multiplo + '.');
```

Y repítelo en `carrito_actualizar.php` para la validación en dos capas.

---

## 14. 📖 Glosario: Palabras Clave y Términos Técnicos

### Conceptos generales

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **Validación** | Revisión antes de ejecutar una acción para asegurar que los datos son correctos | Todo el documento |
| **Validación de formato** | Revisa la *forma* del dato sin consultar la base de datos | `carrito_validacion.js` |
| **Validación contra la base de datos** | Revisa un dato que solo sabe el servidor (el stock) | `carrito_stock.js` + servicio |
| **Lógica de negocio** | Reglas del negocio (no vender más de lo que hay) | Validaciones 11, 13, 19 |
| **Validación del lado del cliente / del servidor** | La del navegador (rápida, se puede burlar) / la de PHP (la que protege) | Capas 1-2 / 3-4 |
| **Validación en capas** | Usar ambas: el cliente para la comodidad, el servidor para la seguridad | Sección 1 |
| **Mejora progresiva** | La página funciona sin JavaScript; el JavaScript solo la mejora | Respaldo en `carrito.php` |
| **Cláusula de guardia** | Un `if` al inicio que termina si falta algo | L52 de `carrito_validacion.js`, L28 de `carrito_stock.js` |
| **Idempotencia** | Repetir una acción produce el mismo efecto que hacerla una vez | Validación 20 |
| **Vista previa** | Cálculo que se muestra antes de guardar, sin ser el definitivo | Validación 7 |

### JavaScript

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **IIFE** | Función que se ejecuta sola para aislar sus variables | L33 y L24 |
| **`'use strict'`** | Modo estricto | Ambos scripts |
| **Función flecha** | `n => '$' + fmt(n, 'en-US')` | L37-41, L72-73 |
| **Expresión regular** | Patrón para revisar un texto: `/^\d+$/`, `/^0\d/`, `/^[1-9]\d{0,3}$/` | Validaciones 2-5, 17 |
| **Grupo de captura** | Parte de una regex entre paréntesis que se puede extraer: `/^cantidades\[(\d+)\]$/` | `idDe()`, L54 |
| **`dataset` / `data-*`** | Atributos HTML propios que JavaScript lee | `data-tasa`, `data-url-stock`, `data-sin-stock` |
| **`defaultValue`** | Valor con el que llegó el campo desde el HTML | L80 |
| **`validity.badInput`** | El navegador no entendió el número | L89 |
| **`WeakSet` / `WeakMap`** | Colecciones que no impiden liberar memoria; el `WeakMap` asocia un estado a cada campo | `estados`, L38 de `carrito_stock.js` |
| **Bandera (flag)** | Variable que recuerda un estado | `enviando`, `data-revisando` |
| **Evento** | `input`, `change`, `keydown`, `submit`, `click`, `pageshow` | Secciones 4 y 5 |
| **`preventDefault()`** | Cancela la acción normal del navegador (enviar, navegar) | «Pagar», Enter, segundo clic |
| **`dispatchEvent()`** | Dispara un evento desde el código | Enter → `change`, L237 |
| **`form.submit()`** | Envía el formulario sin disparar el evento `submit` | `enviar()`, L169 |
| **`readOnly` vs `disabled`** | `readOnly` sí viaja en el POST; `disabled` no | L168 |
| **`window.location.href`** | Navega a otra dirección desde el código | «Pagar», L262 |
| **`textContent` / `innerHTML`** | Texto plano / HTML interpretado (solo con texto fijo) | Mensajes / spinner |
| **`window`** | Objeto global que ven todos los scripts | `FDValidacionCarrito`, `FDStockCarrito` |
| **`aria-live`** | Los lectores de pantalla anuncian los cambios | Líneas de formato y stock |

### Fetch, AJAX y HTTP

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **AJAX** | Pedir datos al servidor sin recargar la página | Control del stock |
| **Fetch API (`fetch`)** | La función moderna de JavaScript para hacer AJAX | L107 de `carrito_stock.js` |
| **Asíncrono** | No detiene la página mientras espera una respuesta | `consultar()`, `change`, «Pagar» |
| **`async` / `await`** | Marca una función asíncrona / espera una promesa | L83, L107, L214, L222, L257 |
| **Promesa (Promise)** | Resultado que llegará después | Lo que devuelve `verificar()` |
| **`Promise.all`** | Espera varias promesas a la vez | `esperarStock()`, L200 |
| **`try` / `catch` / `finally`** | Intenta, atrapa el error, y siempre ejecuta lo final | `consultar()`, «Pagar» |
| **JSON** | Formato de texto para intercambiar datos: `{"disponible": true}` | Respuesta del servicio |
| **`resp.json()`** | Convierte la respuesta JSON en un objeto | L129 |
| **Endpoint / servicio** | Dirección del servidor que responde a programas | `carrito_stock_disponible.php` |
| **GET / POST** | Pedir datos sin modificar / enviar datos que modifican | El fetch / guardar el carrito |
| **200 / 401 / 404 / 405 / 422** | OK / sin sesión / no existe / método no permitido / datos inválidos | Validaciones 15-19 |
| **`Cache-Control: no-store`** | Prohíbe guardar la respuesta en caché | Servicio, L25 |
| **`credentials: 'same-origin'`** | Envía la cookie de sesión al mismo sitio | L110 |
| **`URLSearchParams`** | Arma `?id=3&cantidad=5` codificando caracteres especiales | L106 |
| **Debounce** | Esperar a que el usuario deje de escribir | 400 ms, Validación 12 |
| **`AbortController` / `AbortError`** | Cancelar una petición en curso / el error que se ignora al cancelar | L100-101 / L143 |
| **Condición de carrera** | Respuestas en desorden que producen un resultado equivocado | Se evita en L115 |

### PHP, base de datos y seguridad

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **`$_SESSION`** | Datos del usuario entre páginas | `$_SESSION['carrito']` |
| **`$_GET` / `$_POST`** | Datos por la URL / por un formulario | `$_GET['id']`, `cantidades[...]` |
| **`??` (fusión de null)** | Valor por defecto si el dato no existe | Servicio, L49-50 |
| **`ctype_digit()`** | Comprueba que un texto sean solo dígitos | Servicio, L54 |
| **`preg_match()`** | Aplica una expresión regular en PHP | Servicio, L57 |
| **Casting `(int)`** | Convierte a entero | Servicio, L65 y L72 |
| **PDO / consulta preparada** | Conexión a la BD / consulta con marcadores, el dato nunca es SQL | Servicio, L62-65 |
| **Inyección SQL** | Ataque que mete SQL en un dato | La evitan las consultas preparadas |
| **XSS** | Ataque que inyecta JavaScript a través de datos | Lo evitan `e()` y `textContent` |
| **`FOR UPDATE` / transacción** | Bloqueo de fila / operaciones que se hacen todas o ninguna | `venta_procesar.php` |
| **FEFO** | Se vende primero el lote que vence antes | `inv_descontar_fefo()` |
| **Cache busting** | `?v=filemtime()` para bajar la versión nueva del script | `carrito.php` L289-290 |

### Bootstrap y CSS

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **`is-invalid` / `is-valid`** | Borde rojo / verde de Bootstrap | `mostrar()`, `marcar()` |
| **`fd-campo-aviso`** | Borde ámbar propio | `carrito.php` |
| **`fd-validacion--cargando`** | Texto gris en cursiva para "Verificando stock…" | `carrito.php` L281 |
| **`:empty` / `::before`** | Oculta mensajes vacíos / agrega ✔ ✖ ⚠ | `carrito.php` |
| **`disabled` (clase)** | En un enlace de Bootstrap, lo pinta gris y sin clic | «Pagar» mientras espera |

---

## 15. 📝 Preguntas Frecuentes y Respuestas

### P: "¿Qué diferencia hay entre la validación de formato y la de base de datos?"
> **R**: La de formato revisa la **forma** de la cantidad en el navegador, sin preguntarle a nadie (que sean dígitos, sin ceros a la izquierda, máximo 9999). La de base de datos responde algo que **solo sabe el servidor**: si hay stock para esa cantidad ahora mismo. Por eso usa fetch.

### P: "¿Por qué el stock no se pone en la página al abrirla?"
> **R**: Porque quedaría viejo: otra caja puede vender mientras el cajero está en el carrito. Con fetch se pregunta **en el momento** en que se escribe la cantidad, al abrir y justo antes de guardar o pagar.

### P: "¿Qué es fetch y por qué no se recarga la página?"
> **R**: `fetch` hace peticiones HTTP en segundo plano (AJAX). La página sigue igual mientras espera; cuando llega el JSON, JavaScript solo cambia el mensaje debajo del campo.

### P: "¿Cómo espera el carrito la respuesta antes de guardar?"
> **R**: `consultar()` devuelve una **promesa**. El evento `change` es `async` y hace `await esperarStock([input])`; recién cuando llega la respuesta decide si envía. En «Pagar» se espera con `Promise.all` el stock de todas las filas.

### P: "Si «Pagar» es un enlace, ¿cómo esperan al servidor antes de navegar?"
> **R**: Un evento no puede esperar, así que se cancela **siempre** con `preventDefault()`, se espera el stock y, si todo está bien, se navega desde el código con `window.location.href`.

### P: "¿Para qué sirve el debounce de 400 ms?"
> **R**: Para no consultar al servidor en cada tecla. Escribir `1500` son cuatro teclas pero **una** consulta.

### P: "¿Por qué el servicio no devuelve 403 como el de Productos?"
> **R**: Porque cualquier usuario con sesión puede tener carrito. No hay un permiso extra que revisar; solo la sesión (401).

### P: "¿Por qué el servidor repite el formato si el navegador ya lo revisó?"
> **R**: Porque **nunca confía en el navegador**: cualquiera puede abrir `carrito_stock_disponible.php?cantidad=-5` a mano. El servidor responde 422.

### P: "¿Qué pasa si se cae la conexión mientras se consulta?"
> **R**: El `catch` muestra un aviso ámbar y **no bloquea**: `carrito_actualizar.php` revisa el stock al guardar y `venta_procesar.php` lo garantiza al vender.

### P: "¿Por qué el cero, los ceros a la izquierda y el máximo son errores, pero más de 100 es solo aviso?"
> **R**: Los primeros nunca son correctos (no se venden 0 ni 05 unidades). Más de 100 es raro pero **puede ser real** en una venta al mayor; un aviso ayuda sin impedir el trabajo.

### P: "¿Cómo se comunican los dos scripts?"
> **R**: Por un atributo y por funciones. El de stock escribe `data-sin-stock="1"` y el de formato lo lee para mantener el rojo y bloquear. El de formato llama a `FDStockCarrito.verificar()` y espera su promesa; el de stock llama a `FDValidacionCarrito.actualizar()` y `recalcular()`.

### P: "¿Qué pasa si desactivo JavaScript?"
> **R**: El carrito funciona como antes: el auto-envío original de `carrito.php`, los atributos nativos `min`, `max` y `required`, y el servidor aplicando todas las reglas.

### P: "¿Cuál es la validación de stock definitiva?"
> **R**: La de `venta_procesar.php`: dentro de una transacción, `SELECT ... FOR UPDATE` bloquea la fila y `inv_descontar_fefo()` descuenta de los lotes; si no alcanza, `rollBack()`.

---

## 16. 🎯 Tips para Sacar 20/20

> [!TIP]
> ### Usa estos términos técnicos (impresionan al profesor):
> - **"Validación de formato con expresiones regulares"** en vez de "revisar que esté bien escrito"
> - **"Validación contra la base de datos con Fetch API (AJAX)"** en vez de "preguntarle al servidor"
> - **"Respuesta en formato JSON con códigos de estado HTTP"** en vez de "el servidor contesta"
> - **"Debounce"** y **"cancelación con AbortController"**
> - **"Promesas, `async` / `await` y `Promise.all`"** en vez de "esperar a que responda"
> - **"Consulta preparada con PDO"** en vez de "buscar en la base de datos"
> - **"Idempotencia del envío"** en vez de "que no agregue dos veces"
> - **"Validación en capas"** y **"mejora progresiva"**

> [!IMPORTANT]
> ### Lo que debes memorizar:
> 1. Hay **22 validaciones**: formato en el navegador (10), fetch del stock (4), servicio JSON (5) y «Agregar» sin duplicados (3); más la capa del servidor al guardar y vender, que ya existía.
> 2. Hay **dos técnicas**: validación de **formato** (`carrito_validacion.js`) y validación contra la **base de datos** con fetch (`carrito_stock.js` + `carrito_stock_disponible.php`).
> 3. Las reglas de formato nuevas: **sin ceros a la izquierda**, **máximo 9999** y **aviso desde 100**. El servidor las junta en `/^[1-9]\d{0,3}$/`.
> 4. El fetch espera **400 ms** (debounce), cancela consultas viejas (**AbortController**), descarta respuestas desordenadas y **devuelve una promesa** que el otro script espera.
> 5. El servicio responde **200** (con `disponible` y `stock`), **401** (sin sesión), **404** (no existe), **405** (no es GET) o **422** (formato inválido).
> 6. Si el fetch falla, **no bloquea**: `carrito_actualizar.php` revisa al guardar y `venta_procesar.php` lo garantiza con `FOR UPDATE`.

> [!CAUTION]
> ### Errores que NO debes cometer frente al profesor:
> - ❌ Decir que la validación de JavaScript es "segura": se puede desactivar. La segura es la del servidor.
> - ❌ Decir que fetch "recarga la página": justamente **no** la recarga.
> - ❌ Decir que el servicio modifica la base de datos: **solo lee** (`SELECT`), por eso es GET.
> - ❌ Confundir **401** con **404**: 401 = sin sesión; 404 = el medicamento no existe.
> - ❌ Decir que "más de 100" bloquea: es solo un **aviso**.
> - ❌ Decir que `form.submit()` dispara el evento `submit`: **no** lo dispara.
