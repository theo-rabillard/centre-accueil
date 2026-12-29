FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod ssl \
 && openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 800 -subj "/CN=Centre d'accueil" -keyout /etc/ssl/private/centre.key -out /etc/ssl/certs/centre.pem \
 && printf 'expose_php=Off\nlog_errors=On\nerror_log=/dev/stderr\nupload_max_filesize=512M\npost_max_size=520M\n' > /usr/local/etc/php/conf.d/centre.ini
# Port 80 : publie seulement sur cet ordinateur. Port 443 : reseau local. CENTRE_ZONE dit au logiciel d'ou vient la visite.
COPY apache.conf /etc/apache2/sites-available/000-default.conf
COPY app /var/www/centre
RUN chmod -R a+rX /var/www/centre
