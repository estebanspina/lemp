<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'development';
const DB_USER = 'root';
const DB_PASS = 'pass';
const REQUIRED_EXTENSIONS = ['curl', 'mbstring', 'xml', 'dom', 'gd', 'imagick', 'zip', 'intl', 'openssl', 'exif', 'fileinfo', 'opcache'];

function e(string $value) : string {

    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function extension_available(string $ext) : bool {

    // Zend extensions register under their own name: OPcache is reported as "Zend OPcache".
    return extension_loaded($ext) || ($ext === 'opcache' && extension_loaded('Zend OPcache'));
}

function tool_version(string $command) : string {

    if (!function_exists('shell_exec')) {

        return 'n/a';
    }

    $output = @shell_exec($command . ' 2>&1');

    return is_string($output) && preg_match('/(\d+(?:\.\d+)+)/', $output, $m) === 1 ? $m[1] : 'n/a';
}

function package_version(string $package) : string {

    if (!function_exists('shell_exec')) {

        return 'n/a';
    }

    $output = @shell_exec('dpkg-query -W -f=\'${Version}\' ' . escapeshellarg($package) . ' 2>/dev/null');

    if (!is_string($output) || trim($output) === '') {

        return 'n/a';
    }

    // Drop the Debian epoch ("4:") and packaging suffix ("+dfsg-1").
    return preg_replace('/^\d+:|\+.*$/', '', trim($output));
}

function os_name() : string {

    $release = @parse_ini_file('/etc/os-release');

    return is_array($release) && isset($release['PRETTY_NAME']) ? $release['PRETTY_NAME'] : php_uname('s');
}

function uptime() : string {

    $raw = @file_get_contents('/proc/uptime');

    if ($raw === false) {

        return 'n/a';
    }

    $seconds = (int) floor((float) $raw);
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);

    return ($days > 0 ? "{$days}d " : '') . "{$hours}h {$minutes}m";
}

function memory_total() : string {

    $raw = @file_get_contents('/proc/meminfo');

    if ($raw === false || preg_match('/MemTotal:\s+(\d+)\s+kB/', $raw, $m) !== 1) {

        return 'n/a';
    }

    return (int) round(((int) $m[1]) / 1024) . ' MB';
}

function swap_status() : string {

    $raw = @file_get_contents('/proc/meminfo');

    if ($raw === false || preg_match('/SwapTotal:\s+(\d+)\s+kB/', $raw, $t) !== 1 || (int) $t[1] === 0) {

        return 'none';
    }

    preg_match('/SwapFree:\s+(\d+)\s+kB/', $raw, $f);
    $total = (int) round(((int) $t[1]) / 1024);
    $free = isset($f[1]) ? (int) round(((int) $f[1]) / 1024) : $total;

    return $total . ' MB (' . ($total - $free) . ' MB used)';
}

function cpu_count() : int {

    $raw = @file_get_contents('/proc/cpuinfo');

    return $raw === false ? 0 : (int) preg_match_all('/^processor\s*:/m', $raw);
}

function nginx_version() : string {

    $server = $_SERVER['SERVER_SOFTWARE'] ?? '';

    return preg_match('#nginx/([\d.]+)#i', $server, $m) === 1 ? $m[1] : 'n/a';
}

function database_status() : array {

    if (!extension_loaded('pdo_mysql')) {

        return ['ok' => false, 'version' => 'n/a', 'message' => 'pdo_mysql not loaded'];
    }

    try {

        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME),
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
        );
        $raw = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $version = preg_match('/^(\d+(?:\.\d+)+)/', $raw, $m) === 1 ? $m[1] : $raw;

        return ['ok' => true, 'version' => $version, 'message' => 'Connected'];
    } catch (PDOException) {

        return ['ok' => false, 'version' => 'n/a', 'message' => 'Connection failed'];
    }
}

function row(string $label, string $value, ?bool $ok = null) : void {

    $state = $ok === null ? '' : ($ok ? ' ok' : ' bad');

    echo '<div class="row"><span class="label">' . e($label) . '</span><span class="value' . $state . '">' . e($value) . '</span></div>';
}

$db = database_status();
$missing = array_values(array_filter(REQUIRED_EXTENSIONS, fn (string $ext): bool => !extension_available($ext)));
$phpMyAdminVersion = package_version('phpmyadmin');
$phpMyAdminOk = $phpMyAdminVersion !== 'n/a';
$allOk = $db['ok'] && $missing === [] && $phpMyAdminOk;
$extTotal = count(REQUIRED_EXTENSIONS);
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>VM Status</title>
    <style>
      :root { color-scheme: light dark; --bg: #f6f6f7; --card: #ffffff; --text: #1c1c1f; --muted: #6e6e77; --line: #ececef; --ok: #15803d; --bad: #b91c1c; }
      @media (prefers-color-scheme: dark) {
        :root { --bg: #0f0f11; --card: #18181b; --text: #ececf0; --muted: #8d8d96; --line: #26262c; --ok: #4ade80; --bad: #f87171; }
      }
      * { box-sizing: border-box; }
      html, body { height: 100%; }
      body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
      main { min-height: 100%; max-width: 980px; margin: 0 auto; padding: 2rem 1.5rem 1.25rem; display: flex; flex-direction: column; gap: 1.25rem; }
      header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
      h1 { margin: 0; font-size: 1.5rem; font-weight: 600; letter-spacing: -.01em; }
      .lead { margin: .15rem 0 0; color: var(--muted); }
      .badge { display: inline-flex; align-items: center; gap: .6rem; padding: .6rem 1.2rem; border: 2px solid currentColor; border-radius: 999px; font-size: 1.1rem; font-weight: 700; }
      .badge::before { content: ""; width: 12px; height: 12px; border-radius: 50%; background: currentColor; }
      .badge.ok { background: rgba(21, 128, 61, .12); }
      .badge.bad { background: rgba(185, 28, 28, .12); }
      .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; align-content: start; }
      .col { display: flex; flex-direction: column; gap: 1rem; }
      section { padding: .1rem 1.1rem .4rem; background: var(--card); border: 1px solid var(--line); border-radius: 12px; }
      h2 { margin: .7rem 0 .1rem; font-size: .72rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
      .row { display: flex; justify-content: space-between; gap: 1rem; padding: .4rem 0; border-top: 1px solid var(--line); }
      .row:first-of-type { border-top: 0; }
      .label { color: var(--muted); }
      .value { text-align: right; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
      .ok { color: var(--ok); }
      .bad { color: var(--bad); }
      a { color: inherit; text-decoration: underline; text-underline-offset: 3px; }
      footer { text-align: center; font-size: .75rem; color: var(--muted); }
      @media (min-width: 721px) { body { overflow: hidden; } }
      @media (max-width: 720px) { main { padding: 1.25rem 1rem; } .grid { grid-template-columns: 1fr; } }
    </style>
  </head>
  <body>
    <main>
      <header>
        <div>
          <h1>Virtual machine is up and running</h1>
          <p class="lead"><?= $allOk ? 'All services are responding.' : 'One or more services need attention.' ?></p>
        </div>
        <div class="badge <?= $allOk ? 'ok' : 'bad' ?>"><?= $allOk ? 'Operational' : 'Attention needed' ?></div>
      </header>

      <div class="grid">
        <div class="col">
      <section>
        <h2>Software</h2>
        <?php
        row('Nginx', nginx_version());
        row('PHP', PHP_VERSION . ' (' . PHP_SAPI . ')');
        row('MariaDB', $db['ok'] ? $db['version'] : 'unavailable', $db['ok']);
        echo '<div class="row"><span class="label">phpMyAdmin</span><span class="value ' . ($phpMyAdminOk ? 'ok' : 'bad') . '">' . ($phpMyAdminOk ? '<a href="/phpmyadmin/">' . e($phpMyAdminVersion) . '</a>' : 'not installed') . '</span></div>';
        row('Composer', tool_version('composer --version'));
        row('Git', tool_version('git --version'));
        row('cURL', tool_version('curl --version'));
        ?>
      </section>

      <section>
        <h2>Database</h2>
        <?php
        row('Status', $db['message'], $db['ok']);
        row('Server', DB_HOST . ':' . DB_PORT);
        row('Database', DB_NAME);
        row('User', DB_USER);
        ?>
      </section>

        </div>
        <div class="col">
      <section>
        <h2>PHP</h2>
        <?php
        row('Extensions', $missing === [] ? "{$extTotal} of {$extTotal} loaded" : 'Missing: ' . implode(', ', $missing), $missing === []);
        row('memory_limit', (string) ini_get('memory_limit'));
        row('upload_max_filesize', (string) ini_get('upload_max_filesize'));
        row('post_max_size', (string) ini_get('post_max_size'));
        ?>
      </section>

      <section>
        <h2>System</h2>
        <?php
        row('Operating system', os_name());
        row('Kernel', php_uname('r'));
        row('Hostname', gethostname() ?: 'n/a');
        row('Uptime', uptime());
        row('CPUs', (string) cpu_count());
        row('Memory', memory_total());
        row('Swap', swap_status());
        ?>
      </section>
        </div>
      </div>

      <footer><?= e(date('Y-m-d H:i T')) ?></footer>
    </main>
  </body>
</html>
