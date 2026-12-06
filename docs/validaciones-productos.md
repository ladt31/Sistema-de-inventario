# 💊 Documento Técnico: Validaciones del Módulo Productos — Farmacia

**JavaScript (validación de formato) + Fetch (control del código de barras repetido)**

---

## 📋 Índice

1. [Resumen General del Módulo](#1-resumen-general-del-módulo)
2. [Mapa de Archivos de Productos](#2-mapa-de-archivos-de-productos)
3. [Tabla Resumen de TODAS las Validaciones](#3-tabla-resumen-de-todas-las-validaciones)
4. [Capa 1 — Validación de formato en el navegador (Validaciones 1 a 13)](#4-capa-1--validación-de-formato-en-el-navegador)
5. [Capa 2 — Control con fetch del código de barras (Validaciones 14 a 16)](#5-capa-2--control-con-fetch-del-código-de-barras)
6. [Capa 3 — El servicio que responde al fetch (Validaciones 17 a 21)](#6-capa-3--el-servicio-que-responde-al-fetch)
7. [Capa 4 — El servidor al guardar (ya existía)](#7-capa-4--el-servidor-al-guardar-ya-existía)
8. [Desglose archivo por archivo, línea por línea](#8-desglose-archivo-por-archivo-línea-por-línea)
9. [Flujo Completo: Diagramas](#9-flujo-completo-diagramas)
10. [⭐ LAS VALIDACIONES MÁS FÁCILES PARA EXPLICAR AL PROFESOR](#10-las-validaciones-más-fáciles-para-explicar)
11. [🔧 GUÍA: Si el Profesor te Pide Cambiar o Crear una Validación](#11-guía-si-el-profesor-te-pide-cambiar-o-crear-una-validación)
12. [📖 Glosario: Palabras Clave y Términos Técnicos](#12-glosario-palabras-clave-y-términos-técnicos)
13. [📝 Preguntas Frecuentes del Profesor y Respuestas](#13-preguntas-frecuentes-y-respuestas)
14. [🎯 Tips para Sacar 20/20](#14-tips-para-sacar-2020)

---

## 1. Resumen General del Módulo

El módulo **Productos** de Farmacia permite a administradores y agregadores **registrar y editar medicamentos** desde el formulario [`vistas/producto_form.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/producto_form.php). Se le agregaron dos scripts de JavaScript:

| Script | Qué hace | Tipo de técnica |
|--------|----------|-----------------|
| `js/producto_validacion.js` | Revisa el **formato** de cada campo mientras se escribe y no deja guardar con errores | Validación de formato (expresiones regulares) |
| `js/producto_codigo.js` | Pregunta al servidor, **sin recargar la página**, si el código de barras ya lo usa otro medicamento | Control asíncrono con **fetch** (AJAX) |

### ¿Qué es una validación?
> Una **validación** es una verificación que el código hace ANTES de ejecutar una acción, para asegurarse de que los datos sean correctos, seguros y consistentes. Si la validación falla, se muestra un mensaje de error y NO se ejecuta la acción.

### ¿Qué es una validación de formato?
> Revisa que el dato **tenga la forma correcta**: que un código tenga solo números, que un precio tenga como máximo 2 decimales, que una fecha no haya pasado. No necesita consultar la base de datos.

### ¿Qué es un control con fetch?
> Es una consulta que JavaScript le hace al servidor **en segundo plano**, mientras el usuario sigue en la página. Aquí se usa para responder una pregunta que solo la base de datos sabe: *"¿este código de barras ya existe?"*

**Concepto clave — validación en capas**: cada dato se revisa en varios lugares. El navegador avisa rápido (comodidad del usuario), y el servidor vuelve a revisar todo al guardar (seguridad). Si alguien desactiva JavaScript, el servidor igual rechaza los datos malos.

```
Capa 1: Navegador — formato (producto_validacion.js)       → avisa al instante
Capa 2: Navegador — fetch del código (producto_codigo.js)  → avisa antes de guardar
Capa 3: Servidor  — servicio JSON (producto_codigo_disponible.php) → responde al fetch
Capa 4: Servidor  — al guardar (producto_guardar.php)      → la defensa definitiva
```

---

## 2. Mapa de Archivos de Productos

| Archivo | Función | Tipo | Estado |
|---------|---------|------|--------|
| [`producto_validacion.js`](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js) | Validación de formato de todos los campos | Frontend (JavaScript) | Nuevo, 272 líneas |
| [`producto_codigo.js`](file:///c:/xampp/htdocs/farmadescuento/js/producto_codigo.js) | Consulta con fetch del código repetido | Frontend (JavaScript) | Nuevo, 147 líneas |
| [`producto_codigo_disponible.php`](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php) | Servicio que responde en JSON | Backend (PHP) | Nuevo, 77 líneas |
| [`producto_form.php`](file:///c:/xampp/htdocs/farmadescuento/vistas/producto_form.php) (vista) | Formulario; carga los dos scripts | Frontend (HTML/PHP) | Modificado |
| [`producto_guardar.php`](file:///c:/xampp/htdocs/farmadescuento/php/producto_guardar.php) | Guarda el medicamento y valida en el servidor | Backend (PHP) | Sin cambios |
| [`auth.php`](file:///c:/xampp/htdocs/farmadescuento/config/auth.php) | `usuario_actual()`, `puede_gestionar_usuarios()`, `puede_agregar()` | Backend (PHP) | Sin cambios |
| [`config.php`](file:///c:/xampp/htdocs/farmadescuento/config/config.php) | `UPLOAD_MAX_KB` (3 MB), `SESSION_TIMEOUT_MINUTES`, `conexion()` | Backend (PHP) | Sin cambios |

---

## 3. Tabla Resumen de TODAS las Validaciones

| # | Validación | Archivo | Línea | Tipo | ¿Qué protege? |
|---|-----------|---------|-------|------|----------------|
| 1 | Código: obligatorio, solo números, máx. 13 | `producto_validacion.js` | L61-64 | Formato | Códigos con letras o demasiado largos |
| 2 | Dígito verificador EAN-13 | `producto_validacion.js` | L40-44, L65-67 | Formato (aviso) | Un número mal tecleado a mano |
| 3 | Nombre: 3 a 120 caracteres permitidos | `producto_validacion.js` | L71-81 | Formato | Símbolos raros y nombres vacíos |
| 4 | Categoría obligatoria | `producto_validacion.js` | L83-86 | Obligatorio | Medicamento sin clasificar |
| 5 | Precio USD: hasta 2 decimales y mayor que 0 | `producto_validacion.js` | L53-56, L88-93 | Formato + rango | Precios gratis o mal escritos |
| 6 | Precio Bs.: hasta 2 decimales | `producto_validacion.js` | L95-99 | Formato | Montos mal escritos |
| 7 | Stock inicial y mínimo: enteros ≥ 0 | `producto_validacion.js` | L46-51, L101-107 | Formato + rango | Stock con decimales o negativo |
| 8 | Concentración: número + unidad | `producto_validacion.js` | L109-115 | Formato (aviso) | Concentraciones ilegibles |
| 9 | Fecha de vencimiento no pasada | `producto_validacion.js` | L117-122 | Lógica de negocio | Registrar un lote ya vencido |
| 10 | Foto: JPG/PNG y máx. 3 MB | `producto_validacion.js` | L124-135 | Tipo y tamaño de archivo | Subidas que el servidor rechazaría |
| 11 | Descripción: máx. 2000 caracteres | `producto_validacion.js` | L137-141 | Longitud | Textos que no caben |
| 12 | Número que el navegador no entiende | `producto_validacion.js` | L183 | Tipo de dato | Valores como `5,5,0` |
| 13 | Revisión completa al guardar | `producto_validacion.js` + `producto_form.php` | L232-259 / L139, L599-608 | Bloqueo del envío | Enviar el formulario con errores |
| 14 | Código repetido (fetch) | `producto_codigo.js` | L69-123 | Unicidad (consulta asíncrona) | Dos medicamentos con el mismo código |
| 15 | Espera de 500 ms y cancelación | `producto_codigo.js` | L29, L83-84, L97, L126-131 | Control de peticiones | Saturar al servidor y respuestas viejas |
| 16 | Enter del lector de código de barras | `producto_codigo.js` | L135-141 | Control de eventos | Enviar el formulario a medio llenar |
| 17 | Solo método GET | `producto_codigo_disponible.php` | L34-36 | Método HTTP | Usos indebidos del servicio (405) |
| 18 | Sesión vigente | `producto_codigo_disponible.php` | L40-45 | Autenticación | Consultas sin iniciar sesión (401) |
| 19 | Permiso de escritura | `producto_codigo_disponible.php` | L46-48 | Autorización | Clientes consultando (403) |
| 20 | Formato del código en el servidor | `producto_codigo_disponible.php` | L50-55 | Formato | Datos manipulados (422) |
| 21 | Consulta preparada que excluye el propio ID | `producto_codigo_disponible.php` | L57-66 | Inyección SQL + lógica | Falso "repetido" al editar |

**Niveles de resultado** que usa la Capa 1:

| Nivel | Color | ¿Deja guardar? |
|-------|-------|----------------|
| `error` | 🔴 Rojo | ❌ No |
| `aviso` | 🟠 Ámbar | ✅ Sí |
| `ok` | 🟢 Verde | ✅ Sí |
| `info` | ⚪ Gris (contador de la descripción) | ✅ Sí |

---

## 4. Capa 1 — Validación de formato en el navegador

Todas estas reglas viven en el objeto `REGLAS` de [`producto_validacion.js` — Líneas 60-142](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L60-L142). Cada regla es una **función** que recibe el valor escrito y devuelve un resultado con `nivel` y `texto`, creado por la función auxiliar `res()` (línea 36):

```javascript
const res = (nivel, texto) => ({ nivel: nivel, texto: texto || '' });
```

---

### Validación 1: Código de barras — obligatorio, solo números, máximo 13

#### 📍 Archivo: [`producto_validacion.js` — Líneas 61-64](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L61-L64)

```javascript
producto_codigo: function (v) {
    if (v === '') return res(ERROR, 'Escribe el código de barras.');
    if (!/^\d+$/.test(v)) return res(ERROR, 'Solo números, sin espacios, guiones ni letras.');
    if (v.length > 13) return res(ERROR, 'Máximo 13 dígitos.');
```

#### ¿Qué hace?
1. Si el campo está vacío → error.
2. Si tiene algo que no sea un dígito → error. La expresión regular `/^\d+$/` significa: *desde el inicio (`^`) hasta el final (`$`), uno o más (`+`) dígitos (`\d`)*.
3. Si tiene más de 13 dígitos → error.

#### Ejemplos:
| Escrito | Resultado |
|---------|-----------|
| *(vacío)* | ❌ "Escribe el código de barras." |
| `75012ABC` | ❌ "Solo números, sin espacios, guiones ni letras." |
| `75012345678901` (14) | ❌ "Máximo 13 dígitos." |
| `7501234567893` | ✅ Verde |

#### ¿Por qué es importante?
Es la misma regla que aplica el servidor (`producto_guardar.php` línea 112: `[0-9]{1,13}`), así el usuario se entera antes de enviar.

---

### Validación 2: Dígito verificador EAN-13 (aviso)

#### 📍 Archivo: [`producto_validacion.js` — Líneas 40-44 y 65-67](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L40-L44)

```javascript
function digitoEan13(codigo) {
    let suma = 0;
    for (let i = 0; i < 12; i++) suma += Number(codigo[i]) * (i % 2 === 0 ? 1 : 3);
    return (10 - (suma % 10)) % 10;
}
```
```javascript
if (v.length === 13 && digitoEan13(v) !== Number(v[12])) {
    return res(AVISO, 'El último dígito no cuadra con un código EAN-13. ...');
}
```

#### ¿Qué hace?
En un código de 13 dígitos (EAN-13), **el último dígito se calcula con los otros 12**. La función multiplica los 12 primeros alternando ×1 y ×3, los suma, y el dígito 13 debe ser lo que falta para llegar a la siguiente decena.

#### Ejemplo práctico (código `750123456789?`):
```
7×1 + 5×3 + 0×1 + 1×3 + 2×1 + 3×3 + 4×1 + 5×3 + 6×1 + 7×3 + 8×1 + 9×3
= 7 + 15 + 0 + 3 + 2 + 9 + 4 + 15 + 6 + 21 + 8 + 27 = 117
Siguiente decena: 120  →  120 − 117 = 3  →  código válido: 7501234567893
```

#### ¿Por qué es un AVISO y no un ERROR?
> [!IMPORTANT]
> El IBUPROFENO ya registrado tiene el código `2685509687658`, que **no cumple** el cálculo. Si fuera error, ese medicamento ya no se podría volver a guardar. Por eso solo se advierte en ámbar y se deja guardar.

---

### Validación 3: Nombre — de 3 a 120 caracteres permitidos

#### 📍 Archivo: [`producto_validacion.js` — Líneas 71-81](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L71-L81)

```javascript
producto_nombre: function (v) {
    if (v === '') return res(ERROR, 'Escribe el nombre del medicamento.');
    if (v.length < 3) return res(ERROR, 'El nombre debe tener al menos 3 caracteres.');
    if (v.length > 120) return res(ERROR, 'Máximo 120 caracteres.');
    const raros = v.replace(/[A-Za-z0-9À-ÿ().,$#\-\/ ]/g, '');
    if (raros) {
        return res(ERROR, 'Carácter no permitido: ' + Array.from(new Set(raros)).join(' ')
            + ' — usa letras, números y . , ( ) - / # $');
    }
    return res(OK);
},
```

#### ¿Qué hace?
1. Revisa que no esté vacío y que mida entre 3 y 120 caracteres.
2. **Truco técnico**: `replace(...)` **borra todos los caracteres permitidos**. Lo que quede (`raros`) son justamente los caracteres no permitidos.
3. `new Set(raros)` quita los repetidos, y el mensaje le dice al usuario **exactamente qué carácter sobra**.

#### Ejemplo: `Ibu@pro!` → ❌ *"Carácter no permitido: @ ! — usa letras, números y . , ( ) - / # $"*

`À-ÿ` es un rango que incluye las letras con acento y la ñ (á, é, í, ó, ú, ñ, ü…). Es el mismo rango que usa el servidor (`\xC0-\xFF` en `producto_guardar.php` línea 116).

---

### Validación 4: Categoría obligatoria

#### 📍 Archivo: [`producto_validacion.js` — Líneas 83-86](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L83-L86)

```javascript
categoria_id: function (v) {
    if (v === '' || v === '0') return res(ERROR, 'Elige una categoría.');
    return res(OK);
},
```

#### ¿Qué hace?
Si en la lista desplegable sigue la opción "Seleccionar…" (valor vacío), muestra error. El servidor exige lo mismo (`$categoria_id === 0` en `producto_guardar.php` línea 109).

---

### Validación 5: Precio en dólares — hasta 2 decimales y mayor que 0

#### 📍 Archivo: [`producto_validacion.js` — Líneas 53-56 y 88-93](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L88-L93)

```javascript
function precio(valor) {
    return /^\d{1,10}(\.\d{1,2})?$/.test(valor);
}
```
```javascript
producto_precio: function (v) {
    if (v === '') return res(ERROR, 'Escribe el precio en dólares.');
    if (!precio(v)) return res(ERROR, 'Escribe un precio como 5.50 (hasta 2 decimales).');
    if (parseFloat(v) <= 0) return res(ERROR, 'El precio debe ser mayor que 0.');
    return res(OK);
},
```

#### ¿Qué significa la expresión regular `/^\d{1,10}(\.\d{1,2})?$/`?
| Parte | Significado |
|-------|-------------|
| `^` | Inicio del texto |
| `\d{1,10}` | De 1 a 10 dígitos (la parte entera) |
| `(\.\d{1,2})?` | Opcional (`?`): un punto y 1 o 2 dígitos (los decimales) |
| `$` | Fin del texto |

#### Ejemplos:
| Escrito | Resultado |
|---------|-----------|
| `5.50` | ✅ |
| `5.555` | ❌ "Escribe un precio como 5.50 (hasta 2 decimales)." |
| `0` | ❌ "El precio debe ser mayor que 0." |

---

### Validación 6: Precio en bolívares (opcional)

#### 📍 Archivo: [`producto_validacion.js` — Líneas 95-99](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L95-L99)

```javascript
producto_precio_bs: function (v) {
    if (v === '') return null;   // opcional: se calcula con la tasa
    if (!precio(v)) return res(ERROR, 'Escribe un monto como 4378.25 (hasta 2 decimales).');
    return res(OK);
},
```

#### ¿Qué hace?
Es opcional (devolver `null` = "nada que decir"), porque el formulario lo calcula solo al escribir el precio en dólares. Si se escribe a mano, debe tener el mismo formato que el precio en dólares. Además, las líneas 211-217 vuelven a revisarlo cada vez que cambia el precio en dólares.

---

### Validación 7: Stock inicial y stock mínimo — enteros de 0 en adelante

#### 📍 Archivo: [`producto_validacion.js` — Líneas 46-51 y 101-107](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L46-L51)

```javascript
function entero(valor, obligatorio, nombre) {
    if (valor === '') return obligatorio ? res(ERROR, 'Escribe el ' + nombre + '.') : null;
    if (!/^\d+$/.test(valor)) return res(ERROR, 'Debe ser un número entero sin decimales, 0 o más.');
    return res(OK);
}
```

#### ¿Qué hace?
Una sola función sirve para dos campos (**reutilización de código**): el stock inicial es obligatorio (`true`) y el stock mínimo no (`false`). `/^\d+$/` rechaza decimales (`10.5`) y negativos (`-3`) porque solo acepta dígitos.

> El stock inicial solo aparece al **registrar**. Al editar, el inventario se maneja por lotes en *Asignaciones*, y el campo no existe en la página (la función `campos()` lo salta).

---

### Validación 8: Concentración — número + unidad (aviso)

#### 📍 Archivo: [`producto_validacion.js` — Líneas 109-115](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L109-L115)

```javascript
concentracion: function (v) {
    if (v === '') return null;
    const patron = /^\d+([.,]\d+)?\s*[A-Za-zµÀ-ÿ%]+(\s*\/\s*(\d+([.,]\d+)?)?\s*[A-Za-z%]+)?$/;
    if (!patron.test(v)) return res(AVISO, 'Formato sugerido: número y unidad, por ejemplo 500 mg o 250 mg/5 ml.');
    return res(OK);
},
```

#### ¿Qué acepta?
`500 mg`, `500GM` (el dato que ya existe), `0,5%`, `250 mg/5 ml`. Rechaza `quinientos`.

#### ¿Por qué es AVISO?
Las concentraciones se escriben de muchas formas. Bloquear podría impedir guardar datos correctos que el patrón no previó.

---

### Validación 9: Fecha de vencimiento no pasada

#### 📍 Archivo: [`producto_validacion.js` — Líneas 117-122](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L117-L122)

```javascript
fecha_vencimiento: function (v) {
    if (v === '') return null;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return res(ERROR, 'La fecha no es válida.');
    if (v < HOY) return res(ERROR, 'Esa fecha ya pasó: el lote estaría vencido.');
    return res(OK);
},
```

#### ¿Qué hace?
Compara la fecha escrita con la fecha de **hoy**. Como ambas tienen el formato `AAAA-MM-DD`, se pueden comparar como texto: `'2026-10-14' < '2026-10-15'` es verdadero.

> [!NOTE]
> `HOY` **no** sale del reloj de la computadora: lo envía el servidor en el atributo `data-hoy` del formulario (`producto_form.php` línea 140), con la hora de Caracas. Así no importa si la computadora tiene la fecha mal.

Es una **validación de lógica de negocio**: no tiene sentido registrar un lote que ya está vencido.

---

### Validación 10: Foto — JPG/PNG y máximo 3 MB

#### 📍 Archivo: [`producto_validacion.js` — Líneas 124-135](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L124-L135)

```javascript
producto_foto: function (v, input) {
    const archivo = input.files && input.files[0];
    if (!archivo) return null;
    if (['image/jpeg', 'image/png'].indexOf(archivo.type) === -1) {
        return res(ERROR, 'La imagen debe ser JPG o PNG.');
    }
    if (archivo.size > MAX_FOTO_KB * 1024) {
        const mb = (archivo.size / 1048576).toFixed(1).replace('.', ',');
        return res(ERROR, 'La imagen pesa ' + mb + ' MB; el máximo es ' + Math.round(MAX_FOTO_KB / 1024) + ' MB.');
    }
    return res(OK, archivo.name);
},
```

#### ¿Qué hace?
1. `input.files[0]` es el archivo elegido. Si no hay archivo, no dice nada (la foto es opcional).
2. `archivo.type` es el **tipo MIME**: solo se aceptan `image/jpeg` e `image/png`.
3. `archivo.size` es el peso en bytes. `MAX_FOTO_KB` (3072) viene de la constante PHP `UPLOAD_MAX_KB` (`config.php` línea 28) por el atributo `data-max-foto-kb`.

#### ¿Por qué es importante?
Antes, el usuario esperaba a que la foto subiera para enterarse de que pesaba demasiado. Ahora lo sabe **antes de enviar**.

---

### Validación 11: Descripción — máximo 2000 caracteres con contador

#### 📍 Archivo: [`producto_validacion.js` — Líneas 137-141](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L137-L141)

```javascript
producto_descripcion: function (v) {
    const quedan = MAX_DESC - v.length;
    if (quedan < 0) return res(ERROR, 'Sobran ' + (-quedan) + ' caracteres (máximo ' + MAX_DESC + ').');
    return res(INFO, 'Quedan ' + quedan + ' caracteres.');
},
```

Muestra en gris *"Quedan 1990 caracteres."* y se actualiza en cada tecla (líneas 203 y 219-222).

---

### Validación 12: Número que el navegador no entiende

#### 📍 Archivo: [`producto_validacion.js` — Línea 183](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L183)

```javascript
if (input.validity && input.validity.badInput) return res(ERROR, 'Escribe solo números.');
```

#### ¿Qué hace?
En un campo `type="number"`, si alguien escribe algo como `5,5,0`, el navegador no puede convertirlo a número y **entrega el campo vacío**. `validity.badInput` detecta ese caso para no confundirlo con "campo vacío".

---

### Validación 13: Revisión completa al guardar (bloqueo del envío)

#### 📍 Archivos:
- [`producto_form.php` — Línea 139](file:///c:/xampp/htdocs/farmadescuento/vistas/producto_form.php#L139): `onsubmit="return validar();"`
- [`producto_form.php` — Líneas 599-608](file:///c:/xampp/htdocs/farmadescuento/vistas/producto_form.php#L599-L608): función `validar()`
- [`producto_validacion.js` — Líneas 232-259](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L232-L259): función `validarTodo()`
- [`producto_validacion.js` — Línea 29](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L29): `form.noValidate = true;`

```javascript
function validar() {
    // v6: si cargó js/producto_validacion.js, revisa todos los campos
    if (window.FDValidacionProducto) return window.FDValidacionProducto.validarTodo();
    ...
}
```
```javascript
function validarTodo() {
    const conError = [];
    campos().forEach(function (input) {
        tocados.add(input);
        const r = revisar(input);
        mostrar(input, r);
        if (r && r.nivel === ERROR) conError.push(input);
    });
    // Código repetido: lo marca js/producto_codigo.js tras consultar al servidor
    const codigo = form.elements['producto_codigo'];
    if (codigo && codigo.dataset.repetido === '1' && conError.indexOf(codigo) === -1) {
        codigo.classList.add('is-invalid');
        conError.unshift(codigo);
    }
    if (!conError.length) {
        resumen.style.display = 'none';
        return true;
    }
    resumen.textContent = conError.length === 1
        ? 'Hay 1 campo por corregir antes de guardar.'
        : 'Hay ' + conError.length + ' campos por corregir antes de guardar.';
    resumen.style.display = '';
    conError[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    conError[0].focus({ preventScroll: true });
    return false;
}
```

#### ¿Qué hace?
1. Al pulsar **Registrar medicamento** o **Guardar cambios**, el formulario ejecuta `validar()`.
2. `validar()` le pasa el trabajo a `validarTodo()`.
3. `validarTodo()` revisa **todos** los campos y cuenta los que tienen nivel `error`. También cuenta el código si el script de fetch lo marcó como repetido.
4. Si hay errores devuelve `false` → **el formulario NO se envía**, aparece *"Hay N campos por corregir"*, la página baja hasta el primer error y pone el cursor ahí.
5. Si no hay errores devuelve `true` → el formulario se envía normal.

#### ¿Por qué `form.noValidate = true`?
> [!WARNING]
> El navegador tiene su propia validación (`required`, `pattern`, `min`). Sus globitos *"Completa este campo"* **frenaban el envío antes de que corriera `validar()`** y casi no se veían. El script los apaga y muestra sus propios mensajes. Si el script no cargara, la validación del navegador sigue activa como respaldo (**mejora progresiva**).

---

## 5. Capa 2 — Control con fetch del código de barras

### Validación 14: Código de barras repetido (consulta con fetch)

#### 📍 Archivo: [`producto_codigo.js` — Líneas 69-123](file:///c:/xampp/htdocs/farmadescuento/js/producto_codigo.js#L69-L123)

```javascript
async function consultar() {
    clearTimeout(temporizador);
    const codigo = input.value.trim();

    // El formato lo revisa js/producto_validacion.js; aquí solo se consulta lo válido
    if (!/^\d{1,13}$/.test(codigo)) {
        ultimo = '';
        marcar(false);
        pintar('', '');
        return;
    }
    if (codigo === ultimo) return;
    ultimo = codigo;

    if (controlador) controlador.abort();
    controlador = new AbortController();
    pintar('cargando', 'Verificando el código…');

    try {
        const params = new URLSearchParams({ codigo: codigo, id: PRODUCTO_ID });
        const resp = await fetch(URL_SERVICIO + '?' + params.toString(), {
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
            signal: controlador.signal,
        });
        if (input.value.trim() !== codigo) return;
        if (resp.status === 401) { marcar(false); pintar('aviso', 'Tu sesión venció: ...'); return; }
        if (!resp.ok) throw new Error('HTTP ' + resp.status);

        const datos = await resp.json();
        if (datos.disponible) {
            marcar(false);
            pintar('ok', 'Código disponible.');
        } else {
            marcar(true);
            pintar('error', 'Este código ya lo usa «' + datos.producto.nombre + '».', { ... });
        }
    } catch (e) {
        if (e.name === 'AbortError') return;   // la reemplazó una consulta más nueva
        ultimo = '';                           // se reintentará en el próximo cambio
        marcar(false);
        pintar('aviso', 'No se pudo verificar el código ahora; se revisará al guardar.');
    }
}
```

#### ¿Qué hace?
1. Solo consulta si el código tiene **formato válido** (1 a 13 dígitos) y es **distinto** del último consultado.
2. Envía una petición **GET** con `fetch` a `php/producto_codigo_disponible.php?codigo=...&id=...`.
3. Espera la respuesta (`await`) y la convierte de **JSON** a objeto (`resp.json()`).
4. Pinta el resultado debajo del campo y deja la marca `data-repetido` en `1` (repetido) o `0` (libre).

#### ¿Qué pasa si falla?
| Situación | Qué ve el usuario | ¿Deja guardar? |
|-----------|-------------------|----------------|
| Código libre | ✔ "Código disponible." (verde) | ✅ Sí |
| Código de otro medicamento | ✖ "Este código ya lo usa «IBUPROFENO»." + enlace "Abrir ese medicamento" | ❌ No |
| Sesión vencida (401) | ⚠ "Tu sesión venció: no se pudo verificar el código." | ✅ Sí |
| Sin conexión / error del servidor | ⚠ "No se pudo verificar el código ahora; se revisará al guardar." | ✅ Sí |

> [!IMPORTANT]
> Si la consulta falla, **no se bloquea** el guardado: el servidor vuelve a revisar el código al guardar (`producto_guardar.php` líneas 145-158). El fetch solo **adelanta** el aviso.

#### ¿Cómo se comunican los dos scripts?
`producto_codigo.js` escribe `data-repetido="1"` en el campo del código. `producto_validacion.js` lo lee en `validarTodo()` (línea 243) y no deja guardar. Es un **contrato** sencillo a través de un atributo HTML.

---

### Validación 15: Espera de 500 ms (debounce) y cancelación de consultas viejas

#### 📍 Archivo: [`producto_codigo.js` — Líneas 29, 83-84, 97 y 126-131](file:///c:/xampp/htdocs/farmadescuento/js/producto_codigo.js#L126-L131)

```javascript
const ESPERA_MS = 500;                              // L29
```
```javascript
input.addEventListener('input', function () {       // L126-131
    clearTimeout(temporizador);
    marcar(false);
    pintar('', '');
    temporizador = setTimeout(consultar, ESPERA_MS);
});
```
```javascript
if (controlador) controlador.abort();               // L83-84
controlador = new AbortController();
```
```javascript
if (input.value.trim() !== codigo) return;          // L97
```

#### ¿Qué hace?
1. **Debounce**: cada tecla reinicia un temporizador de 500 ms. La consulta solo sale cuando el usuario **deja de escribir**. Escribir 13 dígitos genera **1 consulta**, no 13.
2. **Cancelación**: si sale una consulta nueva mientras la anterior no ha respondido, `abort()` cancela la vieja.
3. **Respuesta vieja**: si el usuario cambió el código mientras llegaba la respuesta, se descarta.

#### ¿Por qué es importante?
Evita saturar al servidor y evita que una respuesta lenta de un código viejo pinte un resultado equivocado sobre el código nuevo.

---

### Validación 16: El Enter del lector de código de barras

#### 📍 Archivo: [`producto_codigo.js` — Líneas 135-141](file:///c:/xampp/htdocs/farmadescuento/js/producto_codigo.js#L135-L141)

```javascript
input.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter') return;
    ev.preventDefault();
    consultar();
    const nombre = document.getElementById('producto_nombre');
    if (nombre) nombre.focus();
});
```

#### ¿Qué hace?
Los lectores de código de barras **escriben el código y pulsan Enter solos**. En un formulario, Enter lo envía. `ev.preventDefault()` **anula** ese envío, consulta el código al instante y pasa el cursor al campo del nombre.

---

## 6. Capa 3 — El servicio que responde al fetch

Archivo: [`php/producto_codigo_disponible.php`](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php). Responde **siempre en JSON** (líneas 23-32):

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

---

### Validación 17: Solo método GET (405)

#### 📍 Archivo: [`producto_codigo_disponible.php` — Líneas 34-36](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php#L34-L36)

```php
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_json(405, ['error' => 'Método no permitido.']);
}
```

El servicio **solo lee**, por eso usa GET. Cualquier otro método recibe **405 Method Not Allowed**.

---

### Validación 18: Sesión vigente (401)

#### 📍 Archivo: [`producto_codigo_disponible.php` — Líneas 40-45](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php#L40-L45)

```php
$u = usuario_actual();
$vencida = isset($_SESSION['login_time'])
        && time() - $_SESSION['login_time'] > SESSION_TIMEOUT_MINUTES * 60;
if (!$u || $vencida) {
    responder_json(401, ['error' => 'La sesión venció. Vuelve a iniciar sesión.']);
}
```

#### ¿Por qué no usa `exigir_login()`?
`exigir_login()` **redirige** al login con una página HTML. Un servicio JSON debe responder con un **código de estado** (401 Unauthorized) que JavaScript pueda leer. Por eso la misma revisión se hace a mano, incluida la expiración de la sesión (`SESSION_TIMEOUT_MINUTES` = 120 minutos).

---

### Validación 19: Permiso de escritura (403)

#### 📍 Archivo: [`producto_codigo_disponible.php` — Líneas 46-48](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php#L46-L48)

```php
if (!puede_gestionar_usuarios() && !puede_agregar()) {
    responder_json(403, ['error' => 'No tienes permiso para registrar medicamentos.']);
}
```

Solo administradores y agregadores pueden consultar. Un cliente recibe **403 Forbidden**.

**Diferencia clave**: **401** = "no sé quién eres" (falta sesión). **403** = "sé quién eres, pero no tienes permiso".

---

### Validación 20: Formato del código en el servidor (422)

#### 📍 Archivo: [`producto_codigo_disponible.php` — Líneas 50-55](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php#L50-L55)

```php
$codigo = trim((string) ($_GET['codigo'] ?? ''));
$id     = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;

if (!preg_match('/^\d{1,13}$/', $codigo)) {
    responder_json(422, ['error' => 'El código debe tener entre 1 y 13 dígitos numéricos.']);
}
```

#### ¿Qué hace?
- `?? ''` evita errores si el parámetro no llegó.
- `ctype_digit()` comprueba que el `id` sean solo dígitos antes de convertirlo con `(int)` (**casting**).
- `preg_match()` repite la regla de formato. Aunque el navegador ya la revisó, **el servidor nunca confía en el navegador**: alguien podría llamar al servicio a mano. Responde **422 Unprocessable Entity**.

---

### Validación 21: Consulta preparada que excluye el propio medicamento

#### 📍 Archivo: [`producto_codigo_disponible.php` — Líneas 57-77](file:///c:/xampp/htdocs/farmadescuento/php/producto_codigo_disponible.php#L57-L77)

```php
$sql = 'SELECT producto_id, producto_nombre FROM producto WHERE producto_codigo = :c';
$par = [':c' => $codigo];
if ($id > 0) {
    $sql .= ' AND producto_id <> :id';
    $par[':id'] = $id;
}
$st = conexion()->prepare($sql . ' LIMIT 1');
$st->execute($par);
$fila = $st->fetch();

if (!$fila) {
    responder_json(200, ['disponible' => true]);
}
responder_json(200, ['disponible' => false, 'producto' => ['id' => ..., 'nombre' => ...]]);
```

#### ¿Qué hace?
1. Busca un medicamento con ese código usando **consulta preparada** (`:c`, `:id`).
2. Al **editar** (`$id > 0`) agrega `AND producto_id <> :id` para **no compararlo consigo mismo**. Sin esto, al editar el IBUPROFENO el sistema diría que su propio código "ya lo usa IBUPROFENO".
3. `LIMIT 1`: basta con encontrar uno.
4. Responde `{"disponible": true}` o `{"disponible": false, "producto": {"id": 1, "nombre": "IBUPROFENO"}}`.

> [!IMPORTANT]
> Es **la misma consulta** que ya hacía `producto_guardar.php` al guardar (líneas 147-154). El servicio solo la **adelanta**.

---

## 7. Capa 4 — El servidor al guardar (ya existía)

📍 [`producto_guardar.php` — Líneas 109-158](file:///c:/xampp/htdocs/farmadescuento/php/producto_guardar.php#L109-L158). Esta capa **no se modificó**: es la defensa definitiva y coincide con las reglas del navegador.

| Línea | Regla en el servidor | Equivale a la validación del navegador |
|-------|----------------------|----------------------------------------|
| L109-111 | Código, nombre, precio, stock y categoría obligatorios | 1, 3, 4, 5, 7 |
| L112-114 | Código: `[0-9]{1,13}` | 1 |
| L115-118 | Nombre: caracteres permitidos y máx. 120 | 3 |
| L119-121 | Precio: `^\d{1,10}(\.\d{1,2})?$` | 5 |
| L122-124 | Precio Bs.: mismo patrón | 6 |
| L125-130 | Stock y stock mínimo: `ctype_digit()` | 7 |
| L131-134 | Fecha con formato `AAAA-MM-DD` | 9 |
| L136-143 | La categoría existe en la BD | 4 |
| L145-158 | Código único (consulta preparada) | 14 y 21 |

---

## 8. Desglose archivo por archivo, línea por línea

### ARCHIVO 1: `vistas/producto_form.php` (Líneas 138 a 143) — La etiqueta del formulario

**Qué hace exactamente cada línea:**

- **Línea 138**: Abre el `<form>` con método POST hacia `php/producto_guardar.php` y `enctype="multipart/form-data"`, necesario para poder subir la foto.
- **Línea 139**: `onsubmit="return validar();"` ejecuta la función `validar()` al intentar enviar; si devuelve `false`, el envío se cancela. También define el `id="formProducto"`, que es como los dos scripts encuentran el formulario.
- **Línea 140**: `data-hoy` guarda la fecha de hoy calculada por PHP (`date('Y-m-d')`), escapada con `e()`.
- **Línea 141**: `data-max-foto-kb` guarda el peso máximo de la foto (`UPLOAD_MAX_KB` = 3072).
- **Línea 142**: `data-url-codigo` guarda la dirección del servicio que consulta el fetch.
- **Línea 143**: `data-producto-id` guarda el ID del medicamento que se edita (0 al registrar uno nuevo).

**Para decirlo al profesor:** *"Usamos atributos `data-*` en el formulario para pasarle a JavaScript datos que solo conoce PHP, como la fecha del servidor, el peso máximo de la foto y el ID del medicamento, sin mezclar código PHP dentro de los archivos JavaScript."*

---

### ARCHIVO 2: `vistas/producto_form.php` (Líneas 159 a 162) — El campo del código de barras

**Qué hace exactamente cada línea:**

- **Línea 159**: Crea el `<input>` de texto con `id="producto_codigo"`, que usan los dos scripts para encontrarlo.
- **Línea 160**: `name="producto_codigo"` es el nombre con que llega a PHP (`$_POST['producto_codigo']`) y con el que el objeto `REGLAS` encuentra su regla.
- **Línea 161**: Rellena el valor actual al editar, escapado con `e()` contra XSS.
- **Línea 162**: Validación HTML nativa: `maxlength="13"` (no deja escribir más de 13), `pattern="\d{1,13}"` (solo dígitos) y `required` (obligatorio). Es el respaldo si el JavaScript no carga.

**Para decirlo al profesor:** *"El campo mantiene su validación HTML nativa como respaldo; cuando nuestro script carga, toma el control y muestra mensajes más claros."*

---

### ARCHIVO 3: `vistas/producto_form.php` (Líneas 585 a 608) — `generarCodigo()` y `validar()`

**Qué hace exactamente cada línea:**

- **Líneas 586-588**: `generarCodigo()` crea 12 dígitos al azar con `Math.random()`.
- **Líneas 590-592**: Calcula el dígito verificador EAN-13 (suma alternando ×1 y ×3) y lo agrega como dígito 13, para que el código generado sea válido.
- **Líneas 593-594**: Pone el código en el campo.
- **Líneas 596-597**: `dispatchEvent(new Event('input'))` y `('change')` **simulan** que el usuario escribió, para que los dos scripts reaccionen (validen el formato y consulten si está libre).
- **Línea 599**: Declara `validar()`, la función que llama el `onsubmit`.
- **Línea 601**: Si el script de validación cargó (`window.FDValidacionProducto` existe), le delega todo y devuelve su resultado.
- **Líneas 602-607**: Si no cargó, conserva la revisión antigua del código con `alert()`.

**Para decirlo al profesor:** *"`generarCodigo()` ahora produce códigos EAN-13 válidos y dispara eventos para que los validadores reaccionen; `validar()` delega en el script nuevo, y si este no cargara, mantiene la validación anterior."*

---

### ARCHIVO 4: `vistas/producto_form.php` (Líneas 709 a 730) — Estilos y carga de los scripts

**Qué hace exactamente cada línea:**

- **Línea 709**: `<?php if ($puede_editar): ?>` — solo administradores y agregadores reciben los scripts; un cliente que solo consulta no los carga.
- **Líneas 713-727**: Estilos CSS de los mensajes: `.fd-validacion--error` (rojo), `--aviso` (ámbar), `--ok` (verde), `--info` (gris), `--cargando` (cursiva); `:empty { display:none }` oculta los mensajes vacíos; `::before` agrega los símbolos ✔ ✖ ⚠; `.fd-campo-aviso` pinta el borde ámbar.
- **Línea 728**: Carga `js/producto_validacion.js` con `?v=` + `filemtime()` (fecha de modificación del archivo), para que el navegador descargue la versión nueva cuando el archivo cambie (**cache busting**).
- **Línea 729**: Carga `js/producto_codigo.js` de la misma forma. Va **después** del de validación, porque usa su función `actualizar()`.
- **Línea 730**: Cierra el `if`.

**Para decirlo al profesor:** *"Los scripts se cargan solo para usuarios con permiso de edición, con un parámetro de versión basado en la fecha del archivo para evitar que el navegador use una copia vieja en caché."*

---

### ARCHIVO 5: `js/producto_validacion.js` (Líneas 20 a 36) — Inicio y constantes

**Qué hace exactamente cada línea:**

- **Línea 20**: Abre una **IIFE** `(function () { ... })();`: una función que se ejecuta sola, para que sus variables no choquen con las de otros scripts.
- **Línea 21**: `'use strict'` activa el modo estricto: JavaScript avisa de errores comunes en lugar de ignorarlos.
- **Líneas 23-24**: Busca el formulario `formProducto`; si no existe en la página, termina sin hacer nada (**cláusula de guardia**).
- **Línea 29**: `form.noValidate = true` apaga los globos nativos del navegador.
- **Línea 31**: `HOY` toma la fecha de `data-hoy`; si faltara, usa la de la computadora como respaldo.
- **Línea 32**: `MAX_FOTO_KB` toma el peso máximo de `data-max-foto-kb` (por defecto 3072).
- **Línea 33**: `MAX_DESC = 2000` caracteres para la descripción.
- **Línea 35**: Define los cuatro niveles como constantes: `ERROR`, `AVISO`, `OK`, `INFO`.
- **Línea 36**: `res()` es una **función flecha** que fabrica el objeto `{ nivel, texto }`.

**Para decirlo al profesor:** *"El script se encapsula en una función autoejecutable con modo estricto, valida que el formulario exista antes de continuar y toma su configuración de los atributos `data-*`."*

---

### ARCHIVO 6: `js/producto_validacion.js` (Líneas 38 a 56) — Funciones auxiliares

**Qué hace exactamente cada línea:**

- **Líneas 40-44**: `digitoEan13()` recorre los 12 primeros dígitos con un `for`, multiplica por 1 o 3 según la posición (`i % 2 === 0`) y devuelve el dígito verificador con `(10 - (suma % 10)) % 10`.
- **Líneas 47-51**: `entero()` valida números enteros ≥ 0; recibe si el campo es obligatorio y su nombre para el mensaje.
- **Líneas 54-56**: `precio()` devuelve `true` o `false` según la expresión regular de precios.

**Para decirlo al profesor:** *"Separamos la lógica repetida en funciones auxiliares reutilizables: el cálculo del dígito verificador EAN-13, la validación de enteros y la de precios."*

---

### ARCHIVO 7: `js/producto_validacion.js` (Líneas 58 a 142) — El objeto `REGLAS`

**Qué hace exactamente cada línea:**

- **Línea 60**: Abre el objeto `REGLAS`; cada propiedad tiene el mismo nombre que el atributo `name` del campo.
- **Líneas 61-69**: Regla del código de barras (Validaciones 1 y 2).
- **Líneas 71-81**: Regla del nombre (Validación 3).
- **Líneas 83-86**: Regla de la categoría (Validación 4).
- **Líneas 88-93**: Regla del precio en dólares (Validación 5).
- **Líneas 95-99**: Regla del precio en bolívares (Validación 6).
- **Líneas 101-107**: Reglas del stock inicial y mínimo (Validación 7).
- **Líneas 109-115**: Regla de la concentración (Validación 8).
- **Líneas 117-122**: Regla de la fecha de vencimiento (Validación 9).
- **Líneas 124-135**: Regla de la foto (Validación 10).
- **Líneas 137-141**: Regla de la descripción (Validación 11).

**Para decirlo al profesor:** *"Todas las reglas están centralizadas en un objeto, una función por campo. Para agregar una validación nueva basta con agregar una propiedad con el nombre del campo."*

---

### ARCHIVO 8: `js/producto_validacion.js` (Líneas 144 a 185) — Mostrar y revisar

**Qué hace exactamente cada línea:**

- **Línea 145**: `tocados` es un **WeakSet**: guarda qué campos ya visitó el usuario.
- **Líneas 147-157**: `mensajeDe()` crea **una sola vez** por campo un `<div class="fd-validacion">` con `aria-live="polite"` (accesibilidad: los lectores de pantalla lo leen) y lo inserta con `insertAdjacentElement('afterend')` debajo del grupo del campo, de la zona de la foto o del propio campo. Lo recuerda en `input._fdMensaje`.
- **Líneas 159-164**: `mostrar()` limpia las clases y el texto anteriores; si no hay resultado, termina.
- **Líneas 165-167**: Pone la clase de Bootstrap según el nivel: `is-invalid` (rojo), `fd-campo-aviso` (ámbar) o `is-valid` (verde).
- **Líneas 169-172**: Si el script de fetch marcó el código como repetido, lo mantiene en rojo.
- **Líneas 173-176**: Escribe el mensaje con `textContent` (texto plano, nunca HTML).
- **Líneas 179-185**: `revisar()` busca la regla del campo por su `name`; ignora campos deshabilitados; detecta `badInput`; y ejecuta la regla con el valor sin espacios a los lados (`trim()`).

**Para decirlo al profesor:** *"Estas funciones crean dinámicamente los mensajes bajo cada campo, aplican las clases de color de Bootstrap según el nivel y ejecutan la regla correspondiente a cada campo."*

---

### ARCHIVO 9: `js/producto_validacion.js` (Líneas 187 a 222) — Los eventos

**Qué hace exactamente cada línea:**

- **Líneas 187-191**: `campos()` convierte los nombres de `REGLAS` en los campos reales del formulario, descartando los que no existen o están deshabilitados.
- **Líneas 193-197**: Para cada campo define `alSalir`: lo marca como tocado y lo revisa.
- **Líneas 198-199**: Escucha `blur` (salir del campo) y `change` (cambio confirmado) con `addEventListener`.
- **Líneas 200-206**: Escucha `input` (cada tecla): solo revisa si el campo ya fue tocado, para no regañar antes de tiempo; la descripción siempre se actualiza por el contador.
- **Líneas 211-217**: Cuando cambia el precio en dólares, vuelve a revisar el precio en bolívares (que otro script recalcula solo).
- **Líneas 220-222**: Muestra el contador de la descripción al cargar la página.

**Para decirlo al profesor:** *"Conectamos los eventos `blur`, `change` e `input` para validar al salir del campo y luego en tiempo real, sin marcar errores antes de que el usuario termine de escribir."*

---

### ARCHIVO 10: `js/producto_validacion.js` (Líneas 224 a 272) — Validación total y API pública

**Qué hace exactamente cada línea:**

- **Líneas 225-230**: Crea el cuadro rojo de resumen (`alert alert-danger`, `role="alert"`), oculto, y lo inserta antes de los botones del formulario.
- **Líneas 232-239**: `validarTodo()` revisa todos los campos y junta en `conError` los que tienen nivel `error`.
- **Líneas 242-246**: Si el código está marcado como repetido, lo agrega al principio de la lista.
- **Líneas 248-251**: Sin errores → oculta el resumen y devuelve `true` (se envía).
- **Líneas 252-258**: Con errores → muestra *"Hay N campos por corregir"*, baja la página hasta el primero (`scrollIntoView`), le pone el cursor (`focus`) y devuelve `false` (no se envía).
- **Líneas 262-264**: `actualizar()` vuelve a pintar un campo ya tocado; la usa el script de fetch.
- **Líneas 266-271**: Publica `window.FDValidacionProducto` con las funciones que otros scripts pueden usar.

**Para decirlo al profesor:** *"`validarTodo()` es el punto de control final: revisa todo, cuenta los errores, incluido el código repetido, y bloquea el envío mostrando un resumen y llevando al usuario al primer error."*

---

### ARCHIVO 11: `js/producto_codigo.js` (Líneas 20 a 39) — Inicio del control con fetch

**Qué hace exactamente cada línea:**

- **Líneas 20-21**: IIFE con modo estricto.
- **Líneas 23-25**: Busca el formulario y el campo del código; si falta alguno, si el campo está deshabilitado o si no hay URL del servicio, termina (**cláusula de guardia**).
- **Línea 27**: `URL_SERVICIO` = dirección del servicio (de `data-url-codigo`).
- **Línea 28**: `PRODUCTO_ID` = ID del medicamento que se edita (de `data-producto-id`).
- **Línea 29**: `ESPERA_MS = 500`, el tiempo del debounce.
- **Líneas 31-33**: Variables de control: `temporizador` (la espera), `controlador` (para cancelar) y `ultimo` (último código consultado).
- **Líneas 36-39**: Crea su propia línea de estado debajo del campo, separada de la del formato.

**Para decirlo al profesor:** *"Inicializamos el control asíncrono leyendo la configuración del formulario y preparando las variables que manejan el retraso, la cancelación y el último código consultado."*

---

### ARCHIVO 12: `js/producto_codigo.js` (Líneas 41 a 67) — `pintar()` y `marcar()`

**Qué hace exactamente cada línea:**

- **Líneas 41-43**: `pintar()` cambia la clase de la línea de estado según el nivel y escribe el texto con `textContent`.
- **Líneas 44-52**: Si recibe un enlace, crea un `<a>` con `createElement`, que abre el otro medicamento en una pestaña nueva (`target="_blank"`, `rel="noopener"` por seguridad).
- **Líneas 57-59**: `marcar()` recuerda el estado anterior y escribe `data-repetido` en `1` o `0`.
- **Líneas 60-62**: Si está repetido, pone el campo en rojo.
- **Líneas 63-66**: Si deja de estarlo, quita el rojo y le pide al script de formato que vuelva a pintar el campo.

**Para decirlo al profesor:** *"Estas funciones muestran el resultado de la consulta y marcan el campo con un atributo `data-repetido`, que es como este script le comunica al validador que no debe dejar guardar."*

---

### ARCHIVO 13: `js/producto_codigo.js` (Líneas 69 a 123) — La consulta asíncrona `consultar()`

**Qué hace exactamente cada línea:**

- **Línea 69**: Declara la función **asíncrona** (`async`), que puede esperar respuestas con `await`.
- **Líneas 70-71**: Cancela la espera pendiente y toma el código sin espacios.
- **Líneas 74-79**: Si el formato no es válido, limpia el estado y no consulta.
- **Líneas 80-81**: Si es el mismo código que ya se consultó, no repite la consulta.
- **Líneas 83-85**: Cancela la consulta anterior con `abort()`, crea un `AbortController` nuevo y muestra *"Verificando el código…"*.
- **Línea 88**: `URLSearchParams` arma la parte `?codigo=...&id=...` codificando los caracteres especiales.
- **Líneas 89-94**: `await fetch(...)` envía la petición GET con `Accept: application/json`, la cookie de sesión (`credentials: 'same-origin'`) y la señal de cancelación.
- **Línea 97**: Si el código cambió mientras llegaba la respuesta, la descarta.
- **Líneas 99-103**: Si el servidor responde 401, avisa que la sesión venció.
- **Línea 104**: Cualquier otro error HTTP se lanza como excepción (`throw`).
- **Línea 106**: `await resp.json()` convierte el JSON en un objeto.
- **Líneas 107-116**: Pinta "Código disponible" o "Este código ya lo usa…" con el enlace, y marca el campo.
- **Líneas 117-122**: `catch` atrapa los errores: ignora `AbortError` (cancelación a propósito); los demás muestran un aviso sin bloquear.

**Para decirlo al profesor:** *"Esta función asíncrona consulta al servidor con fetch, cancela con AbortController las peticiones que quedaron viejas, descarta respuestas desordenadas y maneja los errores de red sin bloquear al usuario."*

---

### ARCHIVO 14: `js/producto_codigo.js` (Líneas 125 a 147) — Eventos del control

**Qué hace exactamente cada línea:**

- **Líneas 126-131**: Evento `input`: en cada tecla borra el resultado anterior y reinicia el temporizador de 500 ms con `setTimeout` (**debounce**).
- **Líneas 135-141**: Evento `keydown`: si la tecla es Enter, `preventDefault()` evita enviar el formulario, consulta de inmediato y pasa el cursor al nombre.
- **Línea 144**: Al registrar un medicamento nuevo con un código ya escrito, lo verifica apenas carga la página.
- **Línea 146**: Publica `window.FDCodigoProducto` con la función `consultar`.

**Para decirlo al profesor:** *"Conectamos el evento de escritura con un retraso de 500 milisegundos para no saturar al servidor, e interceptamos el Enter de los lectores de código de barras para que no envíen el formulario antes de tiempo."*

---

### ARCHIVO 15: `php/producto_codigo_disponible.php` (Líneas 19 a 36) — Cabeceras y método

**Qué hace exactamente cada línea:**

- **Líneas 19-21**: Carga la configuración, las funciones auxiliares y la autenticación con `require_once`.
- **Línea 23**: Avisa al navegador que la respuesta es JSON en UTF-8.
- **Línea 24**: `Cache-Control: no-store` impide guardar la respuesta en caché: un código libre ahora podría dejar de estarlo después.
- **Línea 25**: `X-Content-Type-Options: nosniff` impide que el navegador "adivine" otro tipo de contenido.
- **Líneas 27-32**: `responder_json()` fija el código HTTP, imprime el JSON (con acentos legibles gracias a `JSON_UNESCAPED_UNICODE`) y termina con `exit`.
- **Líneas 34-36**: Si el método no es GET, responde 405.

**Para decirlo al profesor:** *"Configuramos el endpoint para responder siempre en JSON sin caché, con una función que centraliza el código de estado HTTP y el cuerpo de la respuesta."*

---

### ARCHIVO 16: `php/producto_codigo_disponible.php` (Líneas 38 a 55) — Sesión, permiso y formato

**Qué hace exactamente cada línea:**

- **Líneas 40-42**: Obtiene el usuario de la sesión y calcula si la sesión venció (más de 120 minutos sin actividad).
- **Líneas 43-45**: Sin usuario o con sesión vencida → 401.
- **Líneas 46-48**: Sin permiso de administrador ni de agregador → 403.
- **Línea 50**: Lee el código de la URL, lo convierte a texto y le quita los espacios.
- **Línea 51**: Lee el ID solo si son dígitos (`ctype_digit`); si no, usa 0.
- **Líneas 53-55**: Si el código no tiene de 1 a 13 dígitos → 422.

**Para decirlo al profesor:** *"El servidor vuelve a validar la autenticación, la autorización y el formato, porque nunca confía en lo que envía el navegador."*

---

### ARCHIVO 17: `php/producto_codigo_disponible.php` (Líneas 57 a 77) — Consulta y respuesta

**Qué hace exactamente cada línea:**

- **Líneas 58-59**: Arma la consulta SQL con el marcador `:c` y su valor en un arreglo aparte.
- **Líneas 60-63**: Al editar, agrega `AND producto_id <> :id` para excluir el propio medicamento.
- **Líneas 64-66**: Prepara la consulta con `LIMIT 1`, la ejecuta con los parámetros y lee la primera fila.
- **Líneas 68-70**: Si no hay fila → `{"disponible": true}`.
- **Líneas 71-77**: Si hay fila → `{"disponible": false, "producto": {"id": ..., "nombre": ...}}`.

**Para decirlo al profesor:** *"Usamos una consulta preparada con PDO que excluye el propio registro al editar, para evitar falsos positivos, y devolvemos solo el ID y el nombre del medicamento encontrado."*

---

### ARCHIVO 18: `php/producto_guardar.php` (Líneas 109 a 158) — La validación final del servidor

**Qué hace exactamente cada línea:**

- **Líneas 109-111**: Revisa que los campos obligatorios no estén vacíos.
- **Líneas 112-134**: Repite con PHP las reglas de formato del código, nombre, precios, stock y fecha.
- **Líneas 136-143**: Verifica que la categoría exista en la base de datos.
- **Líneas 145-158**: Solo si no hubo errores antes, comprueba que el código sea único (la misma consulta del servicio).

**Para decirlo al profesor:** *"Este es el respaldo del servidor: aunque alguien desactive JavaScript, al guardar se vuelven a aplicar todas las reglas de formato y de unicidad."*

---

## 9. Flujo Completo: Diagramas

### A) Al pulsar "Registrar medicamento"

```
USUARIO PULSA "REGISTRAR MEDICAMENTO"
              │
              ▼
    ┌──────────────────────────────┐
    │ onsubmit → validar()          │
    └─────────────┬────────────────┘
                  ▼
    ┌──────────────────────────────┐
    │ validarTodo(): revisa los 11  │
    │ campos de REGLAS (9 al editar)│
    └─────────────┬────────────────┘
                  ▼
    ┌──────────────────────────────┐
    │ ¿Algún campo con nivel ERROR? │ ──SÍ──► "Hay N campos por corregir"
    └─────────────┬────────────────┘          cursor al primer error
                  │ NO                         NO SE ENVÍA
                  ▼
    ┌──────────────────────────────┐
    │ ¿Código marcado repetido      │ ──SÍ──► Bloquea, campo en rojo
    │ (data-repetido = 1)?          │          NO SE ENVÍA
    └─────────────┬────────────────┘
                  │ NO
                  ▼
    ┌──────────────────────────────┐
    │ Se envía a producto_guardar.php│
    │ → el servidor valida TODO      │ ──Error──► mensaje flash, no guarda
    │   otra vez                     │
    └─────────────┬────────────────┘
                  │ OK
                  ▼
           Medicamento guardado
```

### B) Al escribir el código de barras (fetch)

```
USUARIO ESCRIBE O ESCANEA EL CÓDIGO
              │
              ▼
    ┌──────────────────────────────┐
    │ Cada tecla reinicia 500 ms    │ ← debounce
    │ (Enter del lector: ya)        │
    └─────────────┬────────────────┘
                  ▼
    ┌──────────────────────────────┐
    │ ¿1 a 13 dígitos y distinto    │ ──NO──► no consulta
    │ del último consultado?        │
    └─────────────┬────────────────┘
                  │ SÍ
                  ▼
    ┌──────────────────────────────┐
    │ abort() a la consulta vieja   │
    │ fetch GET ?codigo=…&id=…      │
    └─────────────┬────────────────┘
                  ▼
    NAVEGADOR ═══════════════► SERVIDOR (producto_codigo_disponible.php)
                                 │ ¿GET? ¿sesión? ¿permiso? ¿formato?
                                 │   no → 405 / 401 / 403 / 422
                                 ▼
                               SELECT … WHERE producto_codigo = :c
                                 AND producto_id <> :id   ──► BASE DE DATOS
                                 │
    NAVEGADOR ◄═══════════════ JSON {"disponible": true | false, …}
              │
              ▼
    ┌──────────────────────────────┐
    │ ¿El código cambió mientras    │ ──SÍ──► descarta la respuesta
    │ llegaba la respuesta?         │
    └─────────────┬────────────────┘
                  │ NO
                  ▼
    disponible → ✔ "Código disponible."  (data-repetido = 0)
    repetido   → ✖ "Ya lo usa «…»"       (data-repetido = 1, no deja guardar)
    error red  → ⚠ "Se revisará al guardar" (deja guardar)
```

---

## 10. ⭐ LAS VALIDACIONES MÁS FÁCILES PARA EXPLICAR

### A) Validación de formato: Precio mayor que 0

**Nombre técnico**: *Validación de formato y de rango del precio con expresión regular*

**Archivo**: [`producto_validacion.js` — Líneas 88-93](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L88-L93)

```javascript
producto_precio: function (v) {
    if (v === '') return res(ERROR, 'Escribe el precio en dólares.');           // ← ¿Está vacío?
    if (!precio(v)) return res(ERROR, 'Escribe un precio como 5.50 (hasta 2 decimales).'); // ← ¿Formato?
    if (parseFloat(v) <= 0) return res(ERROR, 'El precio debe ser mayor que 0.'); // ← ¿Mayor que 0?
    return res(OK);                                                                // ← Todo bien
},
```

#### Cómo explicárselo al profesor en 30 segundos:
> *"Esta regla revisa el precio en tres pasos. Primero, que no esté vacío. Segundo, con una expresión regular, que sea un número con máximo dos decimales: 5.50 sirve, 5.555 no. Tercero, que sea mayor que cero, porque no se puede vender un medicamento gratis. Si falla cualquiera, el campo se pone rojo con un mensaje y el formulario no se envía. Además, el servidor repite la misma regla al guardar."*

#### ¿Por qué es la más fácil?
1. **Es intuitiva**: todos entienden que un precio no puede ser 0 ni tener tres decimales.
2. **Es corta**: tres `if` seguidos.
3. **Se ve en vivo**: escribes `5.555` y aparece el mensaje en rojo.

---

### B) Control con fetch: Código de barras repetido

**Nombre técnico**: *Verificación asíncrona de unicidad con Fetch API y respuesta JSON*

#### Cómo explicárselo al profesor en 30 segundos:
> *"Cuando el usuario deja de escribir el código de barras por medio segundo, JavaScript usa fetch para preguntarle al servidor, sin recargar la página, si ese código ya existe. El servidor hace una consulta preparada a la tabla producto, excluyendo el medicamento que se está editando, y responde en JSON. Si el código ya lo usa otro medicamento, el campo se pone rojo, se muestra cuál es y el formulario no deja guardar. Si no hay conexión, solo avisa, porque el servidor vuelve a revisar al guardar."*

#### Demostración en vivo (para el profesor):
1. Abre *Productos → Nuevo medicamento*.
2. Escribe `2685509687658` (el código del IBUPROFENO) → a los 0,5 s aparece ✖ *"Este código ya lo usa «IBUPROFENO»."*
3. Pulsa **Generar código** → aparece ✔ *"Código disponible."*
4. Abre las herramientas del navegador (F12 → pestaña **Red / Network**) y verás la petición `producto_codigo_disponible.php` con su respuesta JSON.

---

## 11. 🔧 GUÍA: Si el Profesor te Pide Cambiar o Crear una Validación

### Escenario A: "Agrega una validación de formato al lote"

**Lo que el profesor quiere**: Que el lote solo acepte letras, números y guiones, entre 3 y 20 caracteres.

**Paso 1 — Navegador**: En [`producto_validacion.js`](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js), dentro del objeto `REGLAS` (por ejemplo **después de la línea 141**, antes del `};` de la línea 142), agrega:

```javascript
        lote: function (v) {
            if (v === '') return null;   // opcional
            if (!/^[A-Za-z0-9-]{3,20}$/.test(v)) {
                return res(ERROR, 'El lote solo admite letras, números y guiones (3 a 20).');
            }
            return res(OK);
        },
```

No hay que tocar nada más: `campos()` encuentra solo el campo `name="lote"` (`producto_form.php` línea 414) y le conecta los eventos.

**Paso 2 — Servidor**: En [`producto_guardar.php`](file:///c:/xampp/htdocs/farmadescuento/php/producto_guardar.php), **después de la línea 134**, agrega:

```php
if (!$es_edicion && $lote !== '' && !preg_match('/^[A-Za-z0-9-]{3,20}$/', $lote)) {
    $errores[] = 'El lote solo admite letras, numeros y guiones (3 a 20).';
}
```

> El `!$es_edicion` es importante: al editar, `$lote` viene de la base de datos (línea 99) y un lote viejo con otro formato impediría guardar.

**Cómo explicar**: *"Agregué una regla al objeto REGLAS con el mismo nombre del campo, así el script la aplica sola. Y la repetí en PHP para la validación en dos capas."*

---

### Escenario B: "Haz que la verificación del código sea más rápida"

**Dónde**: [`producto_codigo.js` — Línea 29](file:///c:/xampp/htdocs/farmadescuento/js/producto_codigo.js#L29)

```javascript
// ANTES:
const ESPERA_MS    = 500;
// DESPUÉS:
const ESPERA_MS    = 300;
```

**Cómo explicar**: *"Es el tiempo del debounce. Con 300 ms la consulta sale antes, pero si el usuario escribe lento puede salir más de una consulta. 500 ms es un buen equilibrio."*

---

### Escenario C: "Haz que un código EAN-13 inválido no deje guardar"

**Dónde**: [`producto_validacion.js` — Línea 66](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L66)

```javascript
// ANTES:
return res(AVISO, 'El último dígito no cuadra con un código EAN-13. ...');
// DESPUÉS:
return res(ERROR, 'El último dígito no cuadra con un código EAN-13. ...');
```

> [!CAUTION]
> Con este cambio el **IBUPROFENO** (código `2685509687658`) ya no se podría volver a guardar hasta corregirle el código. Explícalo así: *"Por eso lo dejamos como aviso: endurecer la regla rompería un dato que ya existe."*

---

### Escenario D: "Exige que el nombre tenga al menos 5 caracteres"

**Dónde**: [`producto_validacion.js` — Línea 73](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L73)

```javascript
// ANTES:
if (v.length < 3) return res(ERROR, 'El nombre debe tener al menos 3 caracteres.');
// DESPUÉS:
if (v.length < 5) return res(ERROR, 'El nombre debe tener al menos 5 caracteres.');
```

Y en el servidor, [`producto_guardar.php` — línea 115](file:///c:/xampp/htdocs/farmadescuento/php/producto_guardar.php#L115), agrega la condición `mb_strlen($nombre) < 5 ||` dentro del `if`.

---

### Escenario E: "Haz obligatorio el precio en bolívares"

**Dónde**: [`producto_validacion.js` — Línea 96](file:///c:/xampp/htdocs/farmadescuento/js/producto_validacion.js#L96)

```javascript
// ANTES:
if (v === '') return null;   // opcional: se calcula con la tasa
// DESPUÉS:
if (v === '') return res(ERROR, 'Escribe el precio en bolívares.');
```

---

### Escenario F: "Cambia el peso máximo de la foto a 2 MB"

**Dónde**: [`config.php` — Línea 28](file:///c:/xampp/htdocs/farmadescuento/config/config.php#L28)

```php
// ANTES:
if (!defined('UPLOAD_MAX_KB')) define('UPLOAD_MAX_KB', 3072);   // 3 MB
// DESPUÉS:
if (!defined('UPLOAD_MAX_KB')) define('UPLOAD_MAX_KB', 2048);   // 2 MB
```

**Cómo explicar**: *"No toqué el JavaScript: el límite llega al script por el atributo `data-max-foto-kb`, así que cambiando la constante PHP cambian a la vez el servidor y el navegador."*

---

## 12. 📖 Glosario: Palabras Clave y Términos Técnicos

### Conceptos generales

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **Validación** | Revisión que se hace antes de ejecutar una acción para asegurar que los datos son correctos | Todo el documento |
| **Validación de formato** | Revisa la *forma* del dato (dígitos, decimales, fecha), sin consultar la base de datos | `producto_validacion.js` |
| **Validación del lado del cliente** | La que hace el navegador con HTML o JavaScript; rápida, pero se puede burlar | Capas 1 y 2 |
| **Validación del lado del servidor** | La que hace PHP; no depende del navegador y es la que protege los datos | Capas 3 y 4 |
| **Validación en dos capas** | Usar ambas: el cliente para la comodidad del usuario, el servidor para la seguridad | Sección 1 |
| **Lógica de negocio** | Reglas que vienen del negocio, no de la técnica (no registrar un lote vencido) | Validación 9 |
| **Mejora progresiva** | La página funciona sin JavaScript; el JavaScript solo la mejora | `form.noValidate`, `validar()` |
| **Cláusula de guardia** | Un `if` al inicio que termina la función si falta algo (`if (!form) return;`) | L24 de `producto_validacion.js`, L25 de `producto_codigo.js` |

### JavaScript

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **DOM** | Representación de la página HTML que JavaScript puede leer y modificar | `document.getElementById(...)` |
| **IIFE** | *Immediately Invoked Function Expression*: función que se ejecuta sola, `(function(){ ... })();`, para aislar sus variables | L20 de ambos scripts |
| **`'use strict'`** | Modo estricto: JavaScript reporta errores comunes en lugar de ignorarlos | L21 de ambos scripts |
| **`const` / `let`** | `const` declara un valor que no se reasigna; `let`, una variable que sí cambia | En todo el código |
| **Función flecha** | Forma corta de escribir una función: `(nivel, texto) => ({...})` | `res()`, L36 |
| **Objeto** | Conjunto de pares nombre-valor entre llaves `{ }` | `REGLAS`, `{ nivel, texto }` |
| **Expresión regular (regex)** | Patrón para revisar el formato de un texto, por ejemplo `/^\d{1,13}$/` | Validaciones 1, 3, 5, 8, 9 |
| **`.test()`** | Método de una regex que devuelve `true` si el texto cumple el patrón | `/^\d+$/.test(v)` |
| **Evento** | Algo que ocurre en la página (una tecla, un clic, salir de un campo) | `input`, `blur`, `change`, `keydown` |
| **`addEventListener`** | Conecta una función a un evento | Líneas 198-200, 126, 135 |
| **`input`** | Evento que ocurre en cada tecla | Validación en vivo y debounce |
| **`blur`** | Evento que ocurre al salir de un campo | Marca el campo como "tocado" |
| **`change`** | Evento que ocurre cuando se confirma un cambio (elegir archivo u opción) | Foto, categoría |
| **`keydown`** | Evento que ocurre al bajar una tecla | Enter del lector |
| **`preventDefault()`** | Cancela la acción normal del navegador (aquí, enviar el formulario con Enter) | L137 de `producto_codigo.js` |
| **`dispatchEvent()`** | Dispara un evento desde el código, como si el usuario hubiera escrito | `generarCodigo()` |
| **`onsubmit` / `return false`** | Atributo que corre al enviar; si devuelve `false`, el envío se cancela | `producto_form.php` L139 |
| **`noValidate`** | Apaga la validación nativa del navegador en un formulario | L29 de `producto_validacion.js` |
| **Validación nativa (HTML5)** | Atributos `required`, `pattern`, `min`, `maxlength` que revisa el navegador solo | `producto_form.php` L162 |
| **`validity.badInput`** | Indica que el navegador no pudo entender lo escrito en un campo numérico | Validación 12 |
| **`dataset` / atributos `data-*`** | Atributos HTML propios para guardar datos; JavaScript los lee con `elemento.dataset` | `data-hoy`, `data-repetido` |
| **`WeakSet`** | Colección de objetos que no impide que se liberen de memoria | `tocados`, L145 |
| **`classList`** | Permite agregar o quitar clases CSS de un elemento | `is-invalid`, `is-valid` |
| **`textContent`** | Escribe texto plano en un elemento; nunca lo interpreta como HTML | `mostrar()`, `pintar()` |
| **`innerHTML`** | Escribe HTML que el navegador interpreta (peligroso con datos externos; **no se usa** aquí) | — |
| **`createElement` / `insertAdjacentElement`** | Crean un elemento nuevo y lo insertan en un lugar del DOM | Mensajes bajo cada campo |
| **`scrollIntoView` / `focus`** | Desplazan la página hasta un elemento y le ponen el cursor | `validarTodo()` |
| **`window`** | El objeto global del navegador; lo que se guarda ahí lo ven otros scripts | `window.FDValidacionProducto` |
| **`aria-live`** | Atributo de accesibilidad: los lectores de pantalla anuncian los cambios de ese elemento | Mensajes de validación |
| **`try` / `catch`** | Intenta un código y, si falla, atrapa el error para manejarlo | `consultar()` |

### Fetch, AJAX y HTTP

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **AJAX** | Técnica para pedir datos al servidor sin recargar la página | Control del código |
| **Fetch API (`fetch`)** | La función moderna de JavaScript para hacer peticiones AJAX | L89 de `producto_codigo.js` |
| **Asíncrono** | Que no detiene la página mientras espera una respuesta | `async function consultar()` |
| **`async` / `await`** | `async` marca una función asíncrona; `await` espera el resultado de una promesa | L69, L89, L106 |
| **Promesa (Promise)** | Objeto que representa un resultado que llegará después | Lo que devuelve `fetch` |
| **JSON** | Formato de texto para intercambiar datos: `{"disponible": true}` | Respuesta del servicio |
| **`resp.json()`** | Convierte el texto JSON de la respuesta en un objeto de JavaScript | L106 |
| **Endpoint / servicio / API** | Dirección del servidor que responde a peticiones de programas | `producto_codigo_disponible.php` |
| **GET** | Método HTTP para **pedir** datos sin modificar nada | El fetch y el servicio |
| **POST** | Método HTTP para **enviar** datos que modifican algo | Guardar el medicamento |
| **Código de estado HTTP** | Número que resume el resultado de la petición | 200, 401, 403, 405, 422 |
| **200 OK** | La petición salió bien | Código libre o repetido |
| **401 Unauthorized** | No hay sesión válida ("no sé quién eres") | Sesión vencida |
| **403 Forbidden** | Hay sesión pero sin permiso ("sé quién eres, pero no puedes") | Usuario cliente |
| **405 Method Not Allowed** | Se usó un método HTTP no permitido | Si no es GET |
| **422 Unprocessable Entity** | Los datos llegaron pero no son válidos | Código con letras |
| **Cabecera (header)** | Información extra que viaja con la petición o la respuesta | `Accept`, `Content-Type`, `Cache-Control` |
| **`Content-Type`** | Dice qué tipo de dato es la respuesta (`application/json`) | Servicio, L23 |
| **`Cache-Control: no-store`** | Prohíbe guardar la respuesta en caché | Servicio, L24 |
| **`nosniff`** | Prohíbe al navegador adivinar el tipo de contenido | Servicio, L25 |
| **`credentials: 'same-origin'`** | Le dice a fetch que envíe la cookie de sesión al mismo sitio | L92 |
| **Cookie de sesión** | Identificador que el navegador envía para que PHP sepa quién es el usuario | `$_SESSION` |
| **`URLSearchParams`** | Arma la parte `?codigo=...&id=...` de la URL, codificando caracteres especiales | L88 |
| **Debounce** | Esperar a que el usuario deje de escribir antes de ejecutar algo | 500 ms, Validación 15 |
| **`setTimeout` / `clearTimeout`** | Programan una función para después / cancelan esa programación | L130 / L127 |
| **`AbortController`** | Objeto que permite cancelar una petición fetch en curso | L83-84 |
| **`AbortError`** | Error que aparece cuando se cancela una petición a propósito (se ignora) | L118 |
| **Condición de carrera** | Cuando respuestas que llegan en desorden producen un resultado equivocado | Se evita en L97 |

### PHP, base de datos y seguridad

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **`require_once`** | Incluye otro archivo PHP una sola vez | Servicio, L19-21 |
| **`header()`** | Envía una cabecera HTTP desde PHP | Servicio, L23-25 |
| **`http_response_code()`** | Fija el código de estado HTTP de la respuesta | `responder_json()` |
| **`json_encode()`** | Convierte un arreglo PHP en texto JSON | `responder_json()` |
| **`JSON_UNESCAPED_UNICODE`** | Deja los acentos legibles en el JSON (`é` en vez de `\u00e9`) | `responder_json()` |
| **`exit`** | Termina la ejecución del script | `responder_json()` |
| **`$_GET` / `$_POST`** | Datos que llegan por la URL / por un formulario | `$_GET['codigo']` |
| **`??` (fusión de null)** | Usa un valor por defecto si el dato no existe: `$_GET['codigo'] ?? ''` | Servicio, L50-51 |
| **`trim()`** | Quita los espacios al inicio y al final | Servicio, L50 |
| **`ctype_digit()`** | Comprueba que un texto tenga solo dígitos | Servicio, L51 |
| **Casting `(int)`** | Convierte un valor a número entero a la fuerza | Servicio, L51 |
| **`preg_match()`** | Aplica una expresión regular en PHP | Servicio, L53 |
| **PDO** | Biblioteca de PHP para conectarse a la base de datos | `conexion()` |
| **Consulta preparada** | La consulta y los datos viajan separados (`:c`, `:id`); el dato nunca se interpreta como SQL | Servicio, L58-65 |
| **Inyección SQL** | Ataque que mete código SQL dentro de un dato para alterar la consulta | Lo evitan las consultas preparadas |
| **`LIMIT 1`** | Pide a la base de datos solo una fila | Servicio, L64 |
| **`<>`** | "Distinto de" en SQL | `producto_id <> :id` |
| **Falso positivo** | Marcar un error que no lo es (el propio código como "repetido" al editar) | Lo evita `<> :id` |
| **XSS (Cross-Site Scripting)** | Ataque que inyecta JavaScript en la página a través de datos | Lo evitan `e()` y `textContent` |
| **`e()` / `htmlspecialchars`** | Escapa los caracteres especiales de HTML antes de mostrarlos | `producto_form.php` |
| **CSRF** | Ataque que hace que el navegador de la víctima envíe una acción sin querer | El formulario usa `csrf_input()` |
| **Autenticación** | Comprobar **quién** es el usuario | Sesión, 401 |
| **Autorización** | Comprobar **qué puede hacer** el usuario | Permiso, 403 |
| **Cache busting** | Agregar `?v=...` a un archivo para que el navegador baje la versión nueva | `filemtime()`, L728-729 |
| **EAN-13** | Estándar de código de barras de 13 dígitos; el último es un dígito verificador | Validación 2 |
| **Dígito verificador** | Dígito calculado con los demás que permite detectar errores de tecleo | `digitoEan13()` |
| **Tipo MIME** | Identificador del tipo de archivo (`image/jpeg`, `image/png`) | Validación 10 |

### Bootstrap y CSS

| Término | Qué significa | Dónde aparece |
|---------|---------------|---------------|
| **Bootstrap** | Framework CSS que ya usa el sistema para los estilos | Todo el formulario |
| **`is-invalid` / `is-valid`** | Clases de Bootstrap que pintan el borde rojo / verde | `mostrar()` |
| **`fd-campo-aviso`** | Clase propia que pinta el borde ámbar | `producto_form.php` L724 |
| **`:empty`** | Selector CSS que aplica a elementos sin contenido (oculta mensajes vacíos) | L715 |
| **`::before`** | Agrega contenido antes del texto (los símbolos ✔ ✖ ⚠) | L721-723 |

---

## 13. 📝 Preguntas Frecuentes del Profesor y Respuestas

### P: "¿Qué diferencia hay entre la validación de formato y el control con fetch?"
> **R**: La de formato revisa la **forma** del dato en el navegador, sin preguntarle a nadie (que el código tenga solo números). El control con fetch responde algo que **solo sabe la base de datos** (si ese código ya existe), por eso tiene que consultar al servidor.

### P: "¿Qué es fetch y por qué no se recarga la página?"
> **R**: `fetch` es la función de JavaScript para hacer peticiones HTTP en segundo plano (técnica AJAX). La página sigue igual mientras espera; cuando llega la respuesta JSON, JavaScript solo cambia el mensaje debajo del campo.

### P: "¿Qué es `async` / `await`?"
> **R**: `async` marca una función que puede esperar resultados que tardan, como una petición a internet. `await` espera ese resultado sin congelar la página. Así el código se lee de arriba abajo, aunque la respuesta llegue después.

### P: "¿Para qué sirve el debounce de 500 ms?"
> **R**: Para no consultar al servidor en cada tecla. Si escribes 13 dígitos, sin debounce saldrían 13 consultas; con debounce sale **una sola**, cuando dejas de escribir.

### P: "¿Para qué sirve el AbortController?"
> **R**: Para cancelar una consulta vieja cuando sale una nueva. Así una respuesta lenta de un código anterior no pisa el resultado del código actual.

### P: "¿Por qué el servicio usa GET y no POST? ¿No necesita token CSRF?"
> **R**: Porque solo **lee**: no crea, no cambia y no borra nada. GET es el método para pedir información. El token CSRF protege acciones que modifican datos, como guardar el medicamento, y ese formulario sí lo tiene (`csrf_input()`).

### P: "¿Qué pasa si desactivo JavaScript?"
> **R**: El formulario funciona como antes: aparecen los globos nativos del navegador (`required`, `pattern`) y, al guardar, `producto_guardar.php` valida todo, incluido el código repetido. Por eso decimos que la validación del cliente es **comodidad**, y la del servidor es **seguridad**.

### P: "¿Por qué apagaron la validación del navegador con `noValidate`?"
> **R**: Porque sus globitos frenaban el envío **antes** de que corriera nuestra función `validar()` y casi no se veían: el usuario creía que había guardado. Nuestro script muestra mensajes claros bajo cada campo y un resumen. Si el script no carga, la validación nativa vuelve a funcionar.

### P: "¿Por qué el EAN-13 y la concentración son solo avisos?"
> **R**: Porque como errores romperían datos que ya existen: el IBUPROFENO tiene un código que no cumple el EAN-13 y una concentración escrita "500GM". Un aviso ayuda sin impedir el trabajo.

### P: "¿Cómo evitan la inyección SQL en el servicio?"
> **R**: Con una **consulta preparada** de PDO: la consulta lleva marcadores (`:c`, `:id`) y los datos viajan aparte. La base de datos nunca interpreta el código escrito como SQL. Además, antes se valida que el código sean solo dígitos.

### P: "¿Cómo evitan XSS al mostrar el nombre del medicamento repetido?"
> **R**: Se escribe con `textContent`, que trata todo como texto plano. Si un nombre trajera `<script>`, se vería como texto y no se ejecutaría. Nunca usamos `innerHTML` con datos del servidor.

### P: "¿Qué es un 401 y un 403?"
> **R**: **401** significa que no hay sesión válida: el servidor no sabe quién eres. **403** significa que sí sabe quién eres, pero no tienes permiso. En el servicio, un cliente sin permiso de edición recibe 403.

### P: "¿Por qué al editar se excluye el propio medicamento (`producto_id <> :id`)?"
> **R**: Porque si no, al editar el IBUPROFENO, el sistema encontraría su propio código y diría *"ya lo usa IBUPROFENO"*. Sería un **falso positivo**.

### P: "¿Cómo se comunican los dos scripts?"
> **R**: Con un atributo HTML: `producto_codigo.js` escribe `data-repetido="1"` en el campo del código, y `producto_validacion.js` lo lee al guardar. Además, el de validación publica `window.FDValidacionProducto.actualizar()` para que el otro pueda repintar el campo.

---

## 14. 🎯 Tips para Sacar 20/20

> [!TIP]
> ### Usa estos términos técnicos (impresionan al profesor):
> - **"Validación de formato con expresiones regulares"** en vez de "revisar que esté bien escrito"
> - **"Petición asíncrona con Fetch API"** en vez de "preguntarle al servidor"
> - **"Respuesta en formato JSON"** en vez de "el servidor contesta"
> - **"Debounce"** en vez de "esperar a que termine de escribir"
> - **"Cancelación de peticiones con AbortController"** en vez de "cortar la consulta vieja"
> - **"Códigos de estado HTTP 401, 403, 422"** en vez de "errores del servidor"
> - **"Consulta preparada con PDO"** en vez de "buscar en la base de datos"
> - **"Validación en capas"** — navegador para la experiencia, servidor para la seguridad
> - **"Mejora progresiva"** — sin JavaScript el formulario sigue funcionando

> [!IMPORTANT]
> ### Lo que debes memorizar:
> 1. Hay **21 validaciones** en **4 capas**: formato en el navegador (13), control con fetch (3), servicio JSON (5) y servidor al guardar (ya existía).
> 2. Hay **dos técnicas**: validación de formato (expresiones regulares en `producto_validacion.js`) y control asíncrono (fetch en `producto_codigo.js`).
> 3. Hay **cuatro niveles**: error (bloquea), aviso (deja guardar), ok y info.
> 4. El fetch espera **500 ms** (debounce), cancela consultas viejas (**AbortController**) y descarta respuestas desordenadas.
> 5. El servicio responde **200** (libre o repetido), **401** (sin sesión), **403** (sin permiso), **405** (no es GET) o **422** (formato inválido).
> 6. Si el fetch falla, **no bloquea**: `producto_guardar.php` revisa todo al guardar.

> [!CAUTION]
> ### Errores que NO debes cometer frente al profesor:
> - ❌ Decir que la validación de JavaScript es "segura": se puede desactivar. La segura es la del servidor.
> - ❌ Decir que fetch "recarga la página": justamente **no** la recarga.
> - ❌ Confundir **401** con **403**: 401 = sin sesión; 403 = sin permiso.
> - ❌ Decir que el servicio modifica la base de datos: **solo lee** (`SELECT`), por eso es GET.
> - ❌ Olvidar que al editar se excluye el propio medicamento (`producto_id <> :id`).
> - ❌ Decir que el EAN-13 bloquea: es solo un **aviso**, y explica por qué (el IBUPROFENO).
