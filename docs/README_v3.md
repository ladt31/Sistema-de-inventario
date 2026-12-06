# Farmacia v3 — Sistema de inventario farmaceutico

Version mejorada del proyecto original. Esta version guarda los datos correctamente
porque requiere que la base de datos `farmacia` tenga todas las tablas
(`roles`, `usuario`, `visitas`, `categoria`, `producto`, `movimiento_inventario`).

## Estructura (distribuida en el proyecto principal)

```
farmadescuento/
├── inventario.php              ← Punto de entrada del modulo de inventario
├── config/
│   ├── config.php              ← Conexion PDO + constantes + sesion segura (v3)
│   ├── auth.php                ← Autenticacion con roles (v3)
│   ├── helpers.php             ← Escape XSS, CSRF, flash, imagenes (v3)
│   └── layout.php              ← Header y footer Bulma reutilizables (v3)
├── vistas/
│   ├── inventario_dashboard.php ← Dashboard con estadisticas de inventario
│   ├── productos.php           ← Listado con buscador y filtro por categoria
│   └── producto_form.php       ← Alta y edicion de medicamentos
├── php/
│   ├── producto_guardar.php    ← INSERT/UPDATE con transaccion PDO
│   └── producto_eliminar.php   ← Eliminar (solo admin)
├── css/
│   └── farma_v3.css            ← Estilos sobre Bulma (gradiente, cards, flash)
└── img/
    └── productos/              ← Imagenes subidas de medicamentos
```

## Acceso al modulo

```
http://localhost/farmadescuento/inventario.php
```

## Base de datos requerida

La base de datos debe llamarse `farmacia` y contener las tablas:
- `roles`
- `usuario`
- `visitas`
- `categoria`
- `producto`
- `movimiento_inventario`

Importa el archivo `sql/setup.sql` desde phpMyAdmin para crear las tablas y datos iniciales.

## Credenciales por defecto

- Usuario: `admin`
- Clave:   `admin123`

> La clave se guarda con `password_hash()` (bcrypt). Cambiala desde phpMyAdmin tras el primer acceso.

## Roles

| Rol              | Permisos                          |
|------------------|-----------------------------------|
| Administrador    | Acceso total, puede eliminar      |
| Agregador        | Puede crear y editar medicamentos |
| Visitante        | Solo lectura                      |

## Mejoras v3 respecto al proyecto original

| Tema              | Antes                          | Ahora (v3)                            |
|-------------------|-------------------------------|---------------------------------------|
| SQL injection     | Queries con concatenacion     | PDO + prepared statements             |
| XSS               | Sin escape de salida          | Helper `e()` en todas las vistas      |
| Sesion            | Sin control de acceso real    | Login + roles + session_regenerate_id |
| CSRF              | No habia                      | Token por formulario, validado en POST|
| Subida imagenes   | `$_FILES['type']` (inseguro)  | `mime_content_type()` + nombre seguro |
| Stock             | Solo se guardaba              | Cada cambio queda en movimiento_inventario |
| Transacciones     | No                            | INSERT/UPDATE + movimiento en transaccion |
