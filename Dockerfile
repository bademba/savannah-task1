ARG PHP_IMAGE=php:8.6-fpm-alpine3.24

FROM ${PHP_IMAGE} AS build
RUN docker-php-ext-install pdo_mysql
WORKDIR /build
COPY . .

FROM ${PHP_IMAGE} AS runtime
RUN apk add --no-cache nginx supervisor
WORKDIR /var/www/app
COPY --from=build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=build /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY --from=build /build/ /var/www/app/
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/default.conf /etc/nginx/http.d/default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/supervisord.conf /etc/supervisord.conf
RUN mkdir -p /run/nginx /var/log/supervisor \
    && chown -R root:root /var/www/app \
    && chmod -R a-w /var/www/app

EXPOSE 25601
STOPSIGNAL SIGTERM
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
