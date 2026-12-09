#!/bin/sh
# The files volume is written as root by other services. Uploads from meeting-service (via _internal/files.php) go to
# file_mount/uploads only, so that one directory is made writable for Apache's user before Apache starts.
set -e
mkdir -p /var/www/html/file_mount/uploads
chown www-data:www-data /var/www/html/file_mount/uploads
exec apache2-foreground "$@"
