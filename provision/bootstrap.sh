#!/usr/bin/env bash

set -euo pipefail

DB_NAME="${1:?database name required}"
DB_USER="${2:?database user required}"
DB_PASS="${3:?database password required}"
SERVER_NAME="${4:?server name required}"

export DEBIAN_FRONTEND=noninteractive

# Swap file, sized per the Debian installation guide (appendix C.3): swap equal to RAM,
# but not less than 512 MB. RAM is read from the guest, so it follows vb.memory in the Vagrantfile.
# Rounded up to a multiple of 512 MB, because MemTotal is always a bit below the configured RAM.
SWAPFILE="/swapfile"
if ! swapon --show=NAME --noheadings | grep -qx "${SWAPFILE}"; then
    mem_mb=$(( $(awk '/^MemTotal:/ {print $2}' /proc/meminfo) / 1024 ))
    swap_mb=$(( (mem_mb + 511) / 512 * 512 ))
    if [ "${swap_mb}" -lt 512 ]; then
        swap_mb=512
    fi
    if [ ! -f "${SWAPFILE}" ]; then
        fallocate -l "${swap_mb}M" "${SWAPFILE}"
    fi
    chmod 0600 "${SWAPFILE}"
    mkswap "${SWAPFILE}"
    swapon "${SWAPFILE}"
fi
if ! grep -qE "^${SWAPFILE}[[:space:]]" /etc/fstab; then
    echo "${SWAPFILE} none swap sw 0 0" >> /etc/fstab
fi

apt-get update -y
apt-get install -y --no-install-recommends \
    nginx \
    mariadb-server \
    php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip php-intl php-gd php-imagick php-opcache \
    composer git unzip curl ca-certificates openssl

# phpMyAdmin, installed non-interactively. dbconfig is off because the database is created
# below by this script, and no web server is configured automatically: nginx is set up here.
cat <<'EOF' | debconf-set-selections
phpmyadmin phpmyadmin/dbconfig-install boolean false
phpmyadmin phpmyadmin/reconfigure-webserver multiselect
EOF
apt-get install -y --no-install-recommends phpmyadmin

PHP_VERSION="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
PHP_SOCK="/run/php/php${PHP_VERSION}-fpm.sock"

cat > "/etc/php/${PHP_VERSION}/fpm/conf.d/99-dev.ini" <<'EOF'
display_errors = On
display_startup_errors = On
error_reporting = E_ALL
memory_limit = 512M
upload_max_filesize = 64M
post_max_size = 64M
EOF
cp "/etc/php/${PHP_VERSION}/fpm/conf.d/99-dev.ini" "/etc/php/${PHP_VERSION}/cli/conf.d/99-dev.ini"

cat > /etc/mysql/mariadb.conf.d/99-dev.cnf <<'EOF'
[mysqld]
bind-address = 0.0.0.0
EOF
systemctl restart mariadb

mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'%' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'%' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'%';
ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD('${DB_PASS}') OR unix_socket;
FLUSH PRIVILEGES;
SQL

SSL_DIR="/etc/ssl/local"
SSL_CRT="${SSL_DIR}/${SERVER_NAME}.crt"
SSL_KEY="${SSL_DIR}/${SERVER_NAME}.key"
install -d -m 0755 "${SSL_DIR}"
if [ ! -f "${SSL_CRT}" ] || [ ! -f "${SSL_KEY}" ]; then
    openssl req -x509 -newkey rsa:2048 -sha256 -days 3650 -nodes \
        -keyout "${SSL_KEY}" -out "${SSL_CRT}" \
        -subj "/CN=${SERVER_NAME}" \
        -addext "subjectAltName=DNS:${SERVER_NAME},DNS:localhost,IP:192.168.56.10,IP:127.0.0.1" \
        -addext "basicConstraints=critical,CA:TRUE"
    chmod 0600 "${SSL_KEY}"
fi

cat > /etc/nginx/sites-available/app.conf <<'EOF'
# Where plain-HTTP requests are redirected. Requests via localhost (port-forwarded)
# go to the forwarded HTTPS port; everything else goes to the VM's canonical name.
map $host $canonical_base {
    localhost  https://localhost:8443;
    default    https://__SERVER_NAME__;
}

# HTTP: redirect everything to HTTPS.
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;

    return 301 $canonical_base$request_uri;
}

# HTTPS: the application.
server {
    listen 443 ssl http2 default_server;
    listen [::]:443 ssl http2 default_server;
    server_name __SERVER_NAME__;

    ssl_certificate     __SSL_CRT__;
    ssl_certificate_key __SSL_KEY__;
    ssl_protocols       TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;

    root /var/www;
    index index.php index.html;

    # Required for VirtualBox shared folders: sendfile serves stale or broken files.
    sendfile off;

    access_log /var/log/nginx/app.access.log;
    error_log  /var/log/nginx/app.error.log;

    # phpMyAdmin, served from the Debian package in /usr/share/phpmyadmin, not from /var/www.
    # ^~ stops the global .php location below from taking these requests.
    location ^~ /phpmyadmin/ {
        root /usr/share/;
        index index.php;

        location ~ ^/phpmyadmin/(.+\.php)$ {
            try_files $uri =404;
            include fastcgi_params;
            fastcgi_param SCRIPT_FILENAME $request_filename;
            fastcgi_param HTTPS on;
            fastcgi_pass unix:__PHP_SOCK__;
        }
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:__PHP_SOCK__;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
EOF
sed -i \
    -e "s|__PHP_SOCK__|${PHP_SOCK}|" \
    -e "s|__SERVER_NAME__|${SERVER_NAME}|g" \
    -e "s|__SSL_CRT__|${SSL_CRT}|" \
    -e "s|__SSL_KEY__|${SSL_KEY}|" \
    /etc/nginx/sites-available/app.conf
rm -f /etc/nginx/sites-enabled/default
ln -sf /etc/nginx/sites-available/app.conf /etc/nginx/sites-enabled/app.conf

if [ -d /var/www/html ]; then
    rm -rf -- /var/www/html
fi

nginx -t
systemctl enable --now mariadb nginx "php${PHP_VERSION}-fpm"
systemctl restart "php${PHP_VERSION}-fpm" nginx
