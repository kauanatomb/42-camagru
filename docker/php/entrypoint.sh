#!/bin/sh
set -e

php /var/www/html/database/init.php
chown -R www-data:www-data /var/www/html/database /var/www/html/public/uploads

exec php-fpm