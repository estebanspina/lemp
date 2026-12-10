# LEMP development environment (Vagrant)

Local LEMP stack in a Debian 12 "Bookworm" VM (`debian/bookworm64`):

| Component | Version                 |
|-----------|-------------------------|
| Linux     | Debian 12 (Bookworm)    |
| Nginx     | Debian package          |
| MariaDB   | Debian package (MySQL-compatible) |
| PHP       | Debian package (PHP-FPM 8.2) |
| phpMyAdmin | Debian package (served by Nginx at `/phpmyadmin/`) |

VM resources: 1 CPU, 2048 MB RAM, and a swap file of 2048 MB (`/swapfile`). The swap size follows the [Debian recommendation](https://www.debian.org/releases/stable/amd64/apcs03.en.html) (equal to RAM, minimum 512 MB) and is created by `provision/bootstrap.sh`. VMs created before the swap file was added get it with `vagrant provision`.

## Requirements

- [VirtualBox](https://www.virtualbox.org/) 7.x
- [Vagrant](https://developer.hashicorp.com/vagrant/downloads) 2.4+
- Hyper-V / Windows Hypervisor Platform must be off for VirtualBox to run at full speed. If `vagrant up` fails with a VT-x / AMD-V error, disable Hyper-V and "Virtual Machine Platform" in *Windows Features*, then reboot.

## Quick start

```powershell
cd c:\Web\development
vagrant up
```

The first `vagrant up` downloads the box and provisions the stack (a few minutes). The VM is named `development.local` in VirtualBox.

### Hostname setup (one time, Windows)

Map `development.local` to the VM's private IP in the Windows hosts file. Open Notepad **as administrator** and add this line to `C:\Windows\System32\drivers\etc\hosts`:

```
192.168.56.10 development.local
```

### HTTPS certificate (one time, Windows)

The VM uses a self-signed certificate, so the browser warns until you trust it. Export it from the VM and import it into the current user's trusted root store (no admin needed):

```powershell
cd c:\Web\development
vagrant ssh -c "cat /etc/ssl/local/development.local.crt" | Out-File -Encoding ascii development.local.crt
certutil -addstore -user Root development.local.crt
```

Confirm the Windows dialog. Chrome and Edge then accept `https://development.local` without a warning. Firefox uses its own store: import the `.crt` under *Settings → Privacy & Security → Certificates → View Certificates → Authorities*.

The certificate is generated once in `/etc/ssl/local/` and covers `development.local`, `localhost`, `127.0.0.1` and `192.168.56.10`. It is valid for 10 years. To regenerate it, run `vagrant ssh -c "sudo rm /etc/ssl/local/*" && vagrant provision`, then import the new `.crt` again.

| What            | Where                                  |
|-----------------|----------------------------------------|
| Website         | https://development.local              |
| Website (port forward) | https://localhost:8443         |
| HTTP            | Redirects to HTTPS (`http://development.local`, `http://localhost:8080`) |
| VM private IP   | https://192.168.56.10                  |
| phpMyAdmin      | https://development.local/phpmyadmin   |
| MariaDB (host)  | `127.0.0.1:33060`                      |
| DB name / user  | `development` / `root`                 |
| DB password     | `pass`                                 |

Open https://development.local to see the status page (`src/index.php`). It confirms the VM is running and shows:

- **System:** OS, kernel, hostname, uptime, CPUs, memory and swap (total and used).
- **Software:** versions of Nginx, PHP, MariaDB, phpMyAdmin (with a link to it), Composer, Git and cURL.
- **PHP:** required PHP extensions and the `memory_limit`, `upload_max_filesize` and `post_max_size` limits.
- **Database:** whether the connection works. The header reads "Operational" only when the database responds, all extensions load and phpMyAdmin is installed.

## PHP extensions

The following PHP extensions are **already installed** by `provision/bootstrap.sh`, so you do not need to install them by hand:

| Extension | Installed by |
|-----------|--------------|
| curl | `php-curl` |
| mbstring | `php-mbstring` |
| xml, dom | `php-xml` |
| gd | `php-gd` |
| imagick | `php-imagick` |
| zip | `php-zip` |
| intl | `php-intl` |
| openssl, exif, fileinfo | `php8.2-common` (part of the base PHP package) |
| opcache | `php-opcache` |

The status page checks all of them under **PHP** and shows "12 of 12 loaded" when they are present. VMs created before `php-imagick` and `php-opcache` were added get them with `vagrant provision`.

`pdo_mysql` (from `php-mysql`) is also installed. It is not in the list above because the **Database** section of the status page checks the connection directly.

## phpMyAdmin

phpMyAdmin is installed by `provision/bootstrap.sh` from the Debian package. Open https://development.local/phpmyadmin (or https://localhost:8443/phpmyadmin) and log in with:

- **User:** `root`
- **Password:** `pass`

The package stays in `/usr/share/phpmyadmin` and nginx serves it at `/phpmyadmin/`, so nothing is added to `src/`. Its configuration is in `/etc/phpmyadmin/`.

phpMyAdmin connects through the local socket as `www-data`. For that to work, the provisioning gives `root@localhost` the password as well as the socket login, so phpMyAdmin and `sudo mariadb` both work.

## Project layout

```
.
├── vagrantfile      # VM definition (box, network, folders, resources)
├── provision/
│   └── bootstrap.sh # Installs and configures Nginx, MariaDB, PHP, phpMyAdmin and the swap file
└── src/             # Synced to /var/www (Nginx document root)
    └── index.php    # Status page
```

Put your application directly in `src/`, with its entry point at `src/index.php`. Nginx falls back to `/index.php` for unknown paths, so front controllers in that position work without changes. Edits on the host appear immediately in the VM.

Frameworks that keep their entry point in `public/` (Laravel, Symfony) need the `root` line in the HTTPS server block of `provision/bootstrap.sh` changed to `/var/www/public`, then `vagrant provision`.

## Common commands

```powershell
vagrant ssh                 # shell into the VM
vagrant provision           # re-run bootstrap.sh (idempotent)
vagrant reload --provision  # restart the VM and re-provision
vagrant halt                # stop the VM
vagrant destroy -f          # delete the VM (your ./src files are kept)
```

Connect to MariaDB from the host with any client, using `127.0.0.1`, port `33060`, user `root`, and the password above. From the VM, use `sudo mariadb` (root over the local socket, no password) or `mariadb -u root -p development`.

To change the DB name, user or password, edit the `db_*` variables in the `Vagrantfile`, then run `vagrant provision`. Existing data is not dropped. The user's password is updated, and the database is created only if missing. If you change the DB settings, also update the constants at the top of `src/index.php`, which the status page uses to check the connection.

## Notes

- **Development only.** The DB user can connect from any host and MariaDB listens on all interfaces. Credentials are in plain text in the repo (`Vagrantfile` and `src/index.php`). The status page also exposes software versions. Do not reuse this setup on a public network or with production data.
- **Shared folder performance.** VirtualBox shared folders are slower than native disks. For heavy I/O (for example `composer install` on a large project), keep `vendor/` inside the VM or switch to NFS/rsync.
- **Line endings.** `provision/bootstrap.sh` must use LF. `.gitattributes` enforces this for Git clones on Windows.
- **phpMyAdmin is full admin.** Logging in as `root` gives full control of the MariaDB server to anyone who can reach the VM's HTTPS port. Keep it on the development network.
- **Error display.** PHP shows all errors (`display_errors = On`). The settings are in `/etc/php/8.2/*/conf.d/99-dev.ini`.

## Troubleshooting

- **Site shows 404 or a blank page:** check that `src/index.php` exists on the host, then run `vagrant ssh -c "sudo tail -n 50 /var/log/nginx/app.error.log"`.
- **Status page shows "Attention needed":** the Database section tells you what failed. Confirm the MariaDB service is running with `vagrant ssh -c "sudo systemctl status mariadb"`.
- **Browser shows "Your connection is not private":** the self-signed certificate is not trusted yet. Import it as described in *HTTPS certificate* above, then restart the browser.
- **Port forwards changed (8443 added):** forwarded ports only apply on boot, so run `vagrant reload` (not just `vagrant provision`).
- **Stale files after editing:** `sendfile off` is already set for shared folders. A hard refresh in the browser usually fixes the rest.
- **Provisioning failed midway:** run `vagrant provision` again. The script is idempotent.
- **phpMyAdmin shows 404 or "Access denied":** a 404 means the nginx block is missing, and "Access denied" means the root password is not set for the socket login. Run `vagrant provision` for both. The logs are in `vagrant ssh -c "sudo tail -n 50 /var/log/nginx/app.error.log"`.
- **Start from scratch:** `vagrant destroy -f && vagrant up`.
