# Resumen del sistema Farmacia

## Funcionamiento general

Farmacia es una aplicación web para administrar productos, inventario, ventas, usuarios y reportes. El navegador carga las vistas desde `index.php`, las acciones se procesan en `php/` y la configuración compartida se encuentra en `config/`.

## Tecnologías

- PHP 8.2 con PDO.
- MariaDB o MySQL.
- Apache en XAMPP o Docker.
- HTML, Bootstrap 5 y JavaScript.
- Generación propia de PDFs con `config/pdf_reporte.php`.

## Estructura principal

- `index.php`: enrutador principal y navegación del sistema.
- `auth/`: inicio de sesión, registro y recuperación de contraseña.
- `vistas/`: pantallas de productos, ventas, inventario, reportes y configuración.
- `php/`: operaciones CRUD, ventas, tickets y generación de reportes.
- `config/`: conexión, sesiones, permisos, inventario, correo y funciones comunes.
- `models/`: modelos de la gestión organizativa.
- `controllers/`: controladores de departamentos y productores.
- `vistas/modulo/views/`: vistas de departamentos y productores.
- `php/modulo/`: API JSON de departamentos y productores.
- `sql/`: estructura y migraciones de la base de datos.
- `css/` y `js/`: estilos y scripts compartidos.
- `docs/`: documentación técnica, manuales y guías Markdown.

## Acceso y roles

El sistema utiliza tres tipos de usuario:

- Administrador: acceso completo.
- Agregador u operador: inventario, ventas y reportes.
- Cliente o visitante: catálogo, compras y consulta de sus ventas.

Los permisos se verifican en las vistas y vuelven a validarse en las acciones PHP.

## Usuarios registrados

Las contraseñas reales no se pueden obtener del archivo SQL porque se guardan
mediante bcrypt. **No se encontraron contraseñas claras verificables** en el
proyecto ni se puede recuperar una contraseña a partir de su hash.

| Usuario | Nombre | Estado | Rol conocido | contraseña
| --- | --- | --- | --- |
| `admin` | Administrador Principal | Activo | Administrador | Admin1234
| `sayami` | saray amir | Activo | Cliente o visitante | 1234567
| `pedrimate` | pedri materan | Activo | Agregador | 1234567
| `Levid` | levid delgado | Activo | Rol según registro | 1234567

El usuario de instalación conocido por la documentación antigua es `admin`,
pero **su contraseña no está disponible ni puede verificarse aquí**. La clave
documentada antes como `admin123` no coincide con los hashes incluidos en
`sql/farmacia.sql`.

Para otorgar un acceso conocido, un administrador debe restablecer la contraseña
desde el sistema o ejecutar el procedimiento de recuperación de clave.|

## Base de datos

La base de datos predeterminada es `farmacia`. La configuración se obtiene de las variables de entorno `DB_HOST`, `DB_NAME`, `DB_USER` y `DB_PASS`. Si no existen variables de entorno, PHP usa `localhost`, `farmacia`, `root` y contraseña vacía.

## Departamentos y productores

La pantalla se abre desde `organizacion.php`. Sus operaciones se realizan mediante `php/modulo/` y sus datos se leen con los modelos en `models/`. Las vistas están separadas en `vistas/modulo/views/`.

## Ventas e inventario

- Los medicamentos se administran con lotes.
- Las entradas pueden corregirse y trasladarse entre almacén y departamentos.
- Las ventas permiten varios métodos de pago y generan tickets imprimibles.
- La tasa de cambio puede configurarse manualmente o actualizarse automáticamente.

## Reportes

Los reportes se generan desde `php/` y comparten el motor `config/pdf_reporte.php`. Incluyen inventario, departamentos, productos y ventas. El encabezado y los metadatos PDF usan el nombre **Farmacia**.
