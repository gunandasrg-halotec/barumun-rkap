# SRS-01, SRS-35: gambar API RKAP (PHP 8.4 + Apache), dibangun di GitHub oleh CD.
# Konteks build adalah akar repositori: `docker build -f apps/api/Dockerfile .`
#
# Rahasia TIDAK ikut masuk gambar: `.env` diberikan saat menjalankan kontainer lewat `--env-file`.
FROM php:8.4-apache

# FR-IMP-01: bawaan PHP hanya 2 MB per berkas, padahal workbook RKAP 2027 1–5 MB dan aturan
# UnggahImporRequest mengizinkan 10 MiB. post_max_size sedikit lebih besar untuk ruang multipart.
RUN apt-get update \
  && apt-get install -y --no-install-recommends \
       libpq-dev libzip-dev libpng-dev libjpeg-dev libfreetype-dev unzip \
  && docker-php-ext-configure gd --with-jpeg --with-freetype \
  && docker-php-ext-install -j2 gd pdo_pgsql zip \
  && a2enmod rewrite \
  && sed -i 's|/var/www/html|/srv/apps/api/public|g' /etc/apache2/sites-available/000-default.conf \
  && printf '<Directory /srv/apps/api/public>\nAllowOverride All\nRequire all granted\nFallbackResource /index.php\n</Directory>\n' \
       > /etc/apache2/conf-enabled/rkap.conf \
  && printf 'upload_max_filesize=10M\npost_max_size=12M\n' > /usr/local/etc/php/conf.d/rkap-unggah.ini \
  && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /srv/apps/api
COPY apps/api/ ./
# Templat XLSX biaya umum wajib ikut rilis API (infra/deploy/README.md langkah 2).
COPY DOCS/data /srv/DOCS/data

RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
  && chown -R www-data:www-data storage bootstrap/cache
