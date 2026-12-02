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
		unzip \
	&& docker-php-ext-install pdo_pgsql mbstring bcmath pcntl \
	&& rm -rf /var/lib/apt/lists/*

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
CMD ["sh", "-c", "php artisan migrate --force && (php artisan storage:link || true) && php artisan serve --host=0.0.0.0 --port=8000"]
