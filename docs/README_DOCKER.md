# Farmacia en Docker

Con Docker el sistema completo (PHP + Apache, la base MariaDB con todos los
datos y phpMyAdmin) corre en cualquier PC sin instalar XAMPP.

## Qué necesitas

- **Docker Desktop** (Windows o Mac) o Docker Engine con Compose (Linux).
  Descarga: https://www.docker.com/products/docker-desktop/
- Esta carpeta completa del proyecto.

## Encender el sistema

Abre una terminal en esta carpeta (donde está `docker-compose.yml`) y ejecuta:

```bash
docker compose up -d --build
```

En Windows también puedes hacer doble clic en `docker-iniciar.bat`.

La primera vez tarda unos minutos: descarga las imágenes, construye el sistema
y carga la base desde `sql/farmacia.sql`.

| Qué | Dirección |
|-----|-----------|
| Sistema | http://localhost:8080/farmadescuento/ |
| phpMyAdmin | http://localhost:8081/ |

Se entra con los mismos usuarios que tiene la base (`sql/farmacia.sql`).
En phpMyAdmin se entra con el usuario y la clave de la base (ver `.env.example`).

## Apagar y volver a encender

```bash
docker compose down        # apaga (los datos se conservan)
docker compose up -d       # enciende de nuevo
```

`docker compose down -v` **borra** la base y las fotos guardadas en Docker; la
siguiente vez se vuelve a cargar `sql/farmacia.sql` desde cero.

## Usarlo en otra PC o compartirlo

1. Guarda los datos actuales en el archivo SQL (si trabajaste en Docker):

   ```bash
   docker compose exec db sh -c "mariadb-dump -uroot -p\"$MARIADB_ROOT_PASSWORD\" --single-transaction --routines farmacia" > sql/farmacia.sql
   ```

   Si trabajaste en XAMPP, exporta la base `farmacia` desde phpMyAdmin de
   XAMPP (sin la opción "Crear base de datos") y guárdala como `sql/farmacia.sql`.
2. Comprime esta carpeta (sin `tests/.venv`) y pásala a la otra PC.
3. En la otra PC, con Docker Desktop instalado: `docker compose up -d --build`.

Las fotos subidas en Docker viven en el volumen `fd_imagenes`. Para llevarlas
también, cópialas a `img/productos/` antes de comprimir:

```bash
docker compose cp app:/var/www/html/farmadescuento/img/productos/. img/productos/
```

## Claves y puertos

Copia `.env.example` como `.env` y cambia ahí las claves de la base y los
puertos (por ejemplo, si el 8080 ya está ocupado). Las claves de la base se
aplican solo la primera vez que se crea; para cambiarlas después hay que
borrar el volumen (`docker compose down -v`) o cambiarlas en phpMyAdmin.

## Cómo está armado

| Archivo | Para qué |
|---------|----------|
| `Dockerfile` | Imagen del sistema: PHP 8.2 + Apache + extensión pdo_mysql |
| `docker-compose.yml` | Los 3 servicios: `app`, `db` (MariaDB 10.11) y `phpmyadmin` |
| `docker/php.ini` | Zona horaria America/Caracas y límites de subida |
| `docker/apache-farmadescuento.conf` | Bloquea `sql/`, `config/`, `tests/`… y desactiva listados |
| `docker/index.html` | Redirige `http://localhost:8080/` al sistema |
| `sql/farmacia.sql` | Base de datos completa (estructura + datos) |
| `.env.example` | Claves y puertos por defecto |
| `auth/` y `ventas/` | Código de las páginas públicas; `index.php` conserva las rutas históricas |
| `config/dependencies/` | Manifiesto y lock de Composer; las dependencias se instalan en `vendor/` |
| `tools/composer.phar` | Ejecutable local de Composer |

El sistema lee la conexión de las variables `DB_HOST`, `DB_NAME`, `DB_USER` y
`DB_PASS` (las pone `docker-compose.yml`). Sin ellas usa los valores de XAMPP,
así que el mismo código funciona en los dos lados.

El volcado incluido registra el esquema en la versión 18, por lo que una
instalación nueva no necesita migraciones adicionales. `config/esquema.php`
intenta actualizar bases anteriores, pero este paquete no incluye los archivos
`migracion_v*.sql`; para una base antigua hay que recuperar sus migraciones o
importar el volcado incluido.

## Problemas frecuentes

- **"port is already allocated"**: el puerto 8080 u 8081 está ocupado. Cambia
  `APP_PORT` o `PMA_PORT` en `.env`.
- **Ver errores de PHP**: `docker compose logs -f app`.
- **La base no tiene datos**: el SQL solo se carga cuando el volumen está vacío.
  Para recargarlo: `docker compose down -v` y `docker compose up -d`.
