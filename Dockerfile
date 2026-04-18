# Этап 1: Используем PHP-FPM
FROM php:8.2-fpm-alpine as php

# Устанавливаем необходимые расширения PHP
RUN docker-php-ext-install pdo_mysql mysqli

# Копируем файлы проекта
COPY . /var/www/html/

# Этап 2: Nginx для обслуживания статики и проксирования PHP
FROM nginx:alpine

# Копируем PHP-файлы из предыдущего этапа
COPY --from=php /var/www/html /var/www/html

# Копируем конфиг Nginx для PHP
RUN echo 'server { \
    listen 80; \
    server_name _; \
    root /var/www/html; \
    index index.html index.php; \
    location / { \
        try_files $uri $uri/ =404; \
    } \
    location ~ \.php$ { \
        fastcgi_pass 127.0.0.1:9000; \
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; \
        include fastcgi_params; \
    } \
}' > /etc/nginx/conf.d/default.conf

EXPOSE 80
