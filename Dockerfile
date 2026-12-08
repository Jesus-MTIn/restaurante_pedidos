# Práctica 4.1/4.3 (IS-803) - Imagen de laboratorio para Estación Burger API.
# Base: PHP 8.3 CLI (compatible con composer.json: "php": "^8.3").
FROM php:8.3-cli

# Directorio de trabajo de la aplicación dentro del contenedor.
WORKDIR /app

# Dependencias del sistema y extensiones PHP requeridas por Laravel (SQLite/PostgreSQL) y php-amqplib.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libsqlite3-dev \
        libpq-dev \
        libzip-dev \
        libonig-dev \
    && docker-php-ext-install pdo pdo_sqlite pdo_pgsql bcmath sockets mbstring zip \
    && rm -rf /var/lib/apt/lists/*

# Composer desde imagen oficial (sin instalarlo manualmente en la imagen base).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copia del código fuente (los archivos excluidos se controlan con .dockerignore).
COPY . .

# Instalación de dependencias de producción respetando requisitos de plataforma.
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Directorios de almacenamiento/cache requeridos por Laravel en tiempo de ejecución.
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Puerto interno del servidor de desarrollo de Laravel.
EXPOSE 8000

# Servidor de laboratorio (NO producción): expone la app en el puerto 8000 del contenedor.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
