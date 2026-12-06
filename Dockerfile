# ============================================================
#  Farma Descuento — imagen del sistema (PHP 8.2 + Apache)
#  Se usa con docker-compose.yml, que agrega la base MariaDB.
#  El sistema queda en http://localhost:8080/farmadescuento/
# ============================================================
FROM php:8.2-apache

# PDO MySQL (el resto de extensiones que usa el sistema
# — mbstring, iconv, curl, fileinfo, json — ya vienen en la imagen)
RUN docker-php-ext-install pdo_mysql
RUN a2enmod rewrite

# Zona horaria de Venezuela y límites de subida de fotos
COPY docker/php.ini /usr/local/etc/php/conf.d/farmadescuento.ini

# Apache: bloquea carpetas internas y redirige / al sistema
COPY docker/apache-farmadescuento.conf /etc/apache2/conf-available/farmadescuento.conf
RUN a2enconf farmadescuento
COPY docker/index.html /var/www/html/index.html

# Código del sistema (lo que no se copia está en .dockerignore)
COPY . /var/www/html/farmadescuento/

# Apache (www-data) debe poder guardar las fotos de productos
RUN mkdir -p /var/www/html/farmadescuento/img/productos \
 && chown -R www-data:www-data /var/www/html/farmadescuento/img

EXPOSE 80
