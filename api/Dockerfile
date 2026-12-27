# Production image for the Laravel API and admin panel.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
	--no-dev \
	--no-interaction \
	--no-progress \
	--prefer-dist \
	--no-scripts \
	--optimize-autoloader

FROM oven/bun:1 AS assets
WORKDIR /app
COPY package.json bun.lock ./
RUN bun install --frozen-lockfile
COPY . .
RUN bun run build

FROM php:8.4-cli
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		libpq-dev \
		libonig-dev \
		libzip-dev \
		libpng-dev \
		libjpeg62-turbo-dev \
		libwebp-dev \
		unzip \
	&& docker-php-ext-configure gd --with-jpeg --with-webp \
	&& docker-php-ext-install pdo_pgsql mbstring bcmath pcntl gd \
	&& rm -rf /var/lib/apt/lists/*

# Book forms upload up to ten covers/images; the PHP defaults (2M/8M) reject them.
RUN printf 'upload_max_filesize=20M\npost_max_size=60M\nmemory_limit=512M\n' \
	> /usr/local/etc/php/conf.d/bayt-al-hikmah.ini

WORKDIR /app

COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY . .

RUN mkdir -p \
		storage/app/public \
		storage/framework/cache/data \
		storage/framework/sessions \
		storage/framework/views \
		bootstrap/cache \
	&& php artisan package:discover --ansi \
	&& php artisan storage:link \
	&& chown -R www-data:www-data public storage bootstrap/cache

USER www-data
EXPOSE 8000

# One app instance runs migrations on boot; scale out later with a separate
# release step instead.
CMD ["sh", "-c", "php artisan migrate --force --seed && (php artisan storage:link || true) && php artisan serve --host=0.0.0.0 --port=8000"]
