<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'development';
const DB_USER = 'user';
const DB_PASS = 'pass';
const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mysqli', 'mbstring', 'xml', 'curl', 'zip', 'intl', 'gd'];

function e(string $value) : string {

    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function tool_version(string $command) : string {

    if (!function_exists('shell_exec')) {

        return 'n/a';
    }

    $output = @shell_exec($command . ' 2>&1');

    return is_string($output) && preg_match('/(\d+(?:\.\d+)+)/', $output, $m) === 1 ? $m[1] : 'n/a';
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

$db = database_status();
$missing  = array_values(array_filter(REQUIRED_EXTENSIONS, fn (string $ext): bool => !extension_loaded($ext)));
$allOk = $db['ok'] && $missing === [];
$extTotal = count(REQUIRED_EXTENSIONS);
?>

<!doctype html>

<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>VM Status</title>
    <style>:root{color-scheme:light dark;--a:#f7f7f8;--b:#fff;--c:#141414;--d:#6b6b73;--e:#ebebee;--f:#15803d;--g:#b91c1c}@media (prefers-color-scheme:dark){:root{--a:#0e0e10;--b:#17171a;--c:#ededf0;--d:#8b8b94;--e:#26262b;--f:#4ade80;--g:#f87171}}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:1rem;background:var(--a);color:var(--c);font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}main{width:100%;max-width:880px;background:var(--b);border:1px solid var(--e);border-radius:14px;padding:1.5rem 1.75rem 1.25rem}.k1{display:inline-flex;align-items:center;gap:.5rem;font-size:.75rem;font-weight:600;letter-spacing:.08em;text-transform:uppercase}.k2{width:8px;height:8px;border-radius:50%;background:currentColor}h1{margin:.75rem 0 .2rem;font-size:1.4rem;font-weight:600;letter-spacing:-.01em}.k3{margin:0;color:var(--d)}.k7{display:grid;grid-template-columns:1fr 1fr;gap:0 2rem;margin-top:.5rem}section{padding:1rem 0 .9rem;border-top:1px solid var(--e)}h2{margin:0 0 .5rem;font-size:.72rem;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--d)}dl{display:grid;grid-template-columns:1fr auto;gap:.3rem 1rem;margin:0}dt{color:var(--d)}dd{margin:0;text-align:right;font-variant-numeric:tabular-nums}.k4{color:var(--f)}.k5{color:var(--g)}.k6{color:var(--d)}footer{margin-top:.75rem;font-size:.75rem;color:var(--d)}@media (max-width:720px){.k7{grid-template-columns:1fr}}</style>
  </head>
  <body>
    <main>
      <div class="k1 <?= $allOk ? 'k4' : 'k5' ?>">
        <span class="k2"></span><?= $allOk ? 'Operational' : 'Attention needed' ?>
      </div>
      <h1>Virtual machine is up and running</h1>
      <p class="k3"><?= $allOk ? 'Created successfully. All services are responding without issues.' : 'Created successfully, but one or more services need attention.' ?></p>
      <div class="k7">
        <section>
          <h2>System</h2>
          <dl>
            <dt>Operating system</dt><dd><?= e(os_name()) ?></dd>
            <dt>Kernel</dt><dd><?= e(php_uname('r')) ?></dd>
            <dt>Hostname</dt><dd><?= e(gethostname() ?: 'n/a') ?></dd>
            <dt>Uptime</dt><dd><?= e(uptime()) ?></dd>
            <dt>CPUs</dt><dd><?= cpu_count() ?></dd>
            <dt>Memory</dt><dd><?= e(memory_total()) ?></dd>
            <dt>Swap</dt><dd><?= e(swap_status()) ?></dd>
          </dl>
        </section>
        <section>
          <h2>Software</h2>
          <dl>
            <dt>Nginx</dt><dd><?= e(nginx_version()) ?></dd>
            <dt>PHP</dt><dd><?= e(PHP_VERSION) ?> <span class="k6">(<?= e(PHP_SAPI) ?>)</span></dd>
            <dt>MariaDB</dt><dd class="<?= $db['ok'] ? 'k4' : 'k5' ?>"><?= e($db['ok'] ? $db['version'] : 'unavailable') ?></dd>
            <dt>Composer</dt><dd><?= e(tool_version('composer --version')) ?></dd>
            <dt>Git</dt><dd><?= e(tool_version('git --version')) ?></dd>
            <dt>cURL</dt><dd><?= e(tool_version('curl --version')) ?></dd>
          </dl>
        </section>
        <section>
          <h2>Capabilities</h2>
          <dl>
            <dt>PHP extensions</dt>
            <dd class="<?= $missing === [] ? 'k4' : 'k5' ?>"><?= $missing === [] ? ($extTotal . ' of ' . $extTotal . ' loaded') : e('Missing: ' . implode(', ', $missing)) ?></dd>
            <dt>memory_limit</dt><dd><?= e((string) ini_get('memory_limit')) ?></dd>
            <dt>upload_max_filesize</dt><dd><?= e((string) ini_get('upload_max_filesize')) ?></dd>
            <dt>post_max_size</dt><dd><?= e((string) ini_get('post_max_size')) ?></dd>
          </dl>
        </section>
        <section>
          <h2>Database</h2>
          <dl>
            <dt>Status</dt><dd class="<?= $db['ok'] ? 'k4' : 'k5' ?>"><?= e($db['message']) ?></dd>
            <dt>Database</dt><dd><?= e(DB_NAME) ?></dd>
          </dl>
        </section>
      </div>
      <footer><?= e(date('Y-m-d H:i T')) ?></footer>
    </main>
  </body>
</html>
