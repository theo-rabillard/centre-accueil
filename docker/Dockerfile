FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && sed -ri 's#/var/www/html#/var/www/centre/public#g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/centre/public>\nRequire all granted\nAllowOverride None\n</Directory>\nServerTokens Prod\nServerName localhost\n' > /etc/apache2/conf-enabled/centre.conf \
 && printf 'expose_php=Off\nlog_errors=On\nerror_log=/dev/stderr\n' > /usr/local/etc/php/conf.d/centre.ini
COPY app /var/www/centre
RUN chmod -R a+rX /var/www/centre
