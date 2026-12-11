<?php
declare(strict_types=1);
session_set_cookie_params([
    'lifetime' => 0,
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

// ---- Configuración de la base de datos (ajusta a tu servidor) ----
const DB_HOST = 'localhost';
const DB_NAME = 'prestamos';
const DB_USER = 'root';
const DB_PASS = '';

// ---- Acceso a la aplicación ----
// Genera el hash con generar-hash.php y pégalo aquí.
const ADMIN_USER = 'admin';
const ADMIN_HASH = 'PEGA_AQUI_EL_HASH';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

// ---- Inicio de sesión ----
$msgLogin = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'login') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { http_response_code(400); exit('Token inválido.'); }
    if (($_SESSION['bloqueo'] ?? 0) > time()) {
        $msgLogin = 'Demasiados intentos. Espera unos minutos.';
    } else {
        $okUser = hash_equals(ADMIN_USER, (string)($_POST['usuario'] ?? ''));
        $okPass = password_verify((string)($_POST['clave'] ?? ''), ADMIN_HASH);
        if ($okUser && $okPass) {
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            $_SESSION['intentos'] = 0;
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        usleep(600000);
        $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
        if ($_SESSION['intentos'] >= 5) { $_SESSION['bloqueo'] = time() + 300; $_SESSION['intentos'] = 0; }
        $msgLogin = 'Usuario o contraseña incorrectos.';
    }
}

if (empty($_SESSION['auth'])) {
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Acceso · Libro de préstamos</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f2f4f0;color:#1b2a2f;font:15px/1.5 system-ui,sans-serif}
form{background:#fff;border:1px solid #d8ded9;border-radius:8px;padding:24px;width:min(360px,92vw)}
h1{font-size:22px;margin:0 0 16px}
label{display:block;font-size:13px;font-weight:600;margin-bottom:12px}
input{width:100%;margin-top:4px;padding:9px;border:1px solid #d8ded9;border-radius:6px;font:inherit}
button{width:100%;padding:10px;border:0;border-radius:6px;background:#1f6f5c;color:#fff;font:inherit;font-weight:600;cursor:pointer}
.err{color:#b3392f;font-weight:600;margin:0 0 12px}
</style>
</head>
<body>
<form method="post">
  <h1>Libro de préstamos</h1>
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
  <input type="hidden" name="accion" value="login">
  <?php if ($msgLogin): ?><p class="err"><?= e($msgLogin) ?></p><?php endif; ?>
  <label>Usuario<input name="usuario" autocomplete="username" required autofocus></label>
  <label>Contraseña<input name="clave" type="password" autocomplete="current-password" required></label>
  <button type="submit">Entrar</button>
</form>
</body>
</html>
<?php
    exit;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money($v): string { return '$' . number_format((float)$v, 0, ',', '.'); }
function fecha(string $d): string {
    $m = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
    $t = strtotime($d);
    return date('d', $t) . ' ' . $m[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}

function sumarPeriodo(DateTimeImmutable $d, int $k, string $f): DateTimeImmutable {
    if ($f === 'w') return $d->modify('+' . (7 * $k) . ' days');
    if ($f === 'q') return $d->modify('+' . (15 * $k) . ' days');
    $dia = (int)$d->format('j');
    $p = $d->modify('first day of this month')->modify("+$k months");
    return $p->setDate((int)$p->format('Y'), (int)$p->format('n'), min($dia, (int)$p->format('t')));
}

function generarCuotas(float $monto, float $tasa, int $n, string $f, string $tipo, string $inicio): array {
    $r = $tasa / 100; $saldo = $monto; $out = [];
    $fija = $tipo === 'f'
        ? ($r == 0 ? $monto / $n : $monto * $r / (1 - pow(1 + $r, -$n)))
        : $monto / $n + $monto * $r;
    $d0 = new DateTimeImmutable($inicio);
    for ($i = 1; $i <= $n; $i++) {
        if ($tipo === 'f') {
            $int = round($saldo * $r); $tot = round($fija); $cap = $tot - $int;
            if ($i === $n) { $cap = round($saldo); $tot = $cap + $int; }
            $saldo -= $cap;
        } else {
            $int = round($monto * $r); $cap = round($monto / $n);
            if ($i === $n) $cap = round($monto - $cap * ($n - 1));
            $tot = $cap + $int;
        }
        $out[] = ['n' => $i, 'vence' => sumarPeriodo($d0, $i - 1, $f)->format('Y-m-d'), 'cap' => $cap, 'int' => $int, 'tot' => $tot];
    }
    return $out;
}

// ---- Utilidades de las pantallas ----
function volver(string $q): never { header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . $q); exit; }

function hid(string $accion, int $id = 0): string {
    $back = $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'
         . '<input type="hidden" name="accion" value="' . $accion . '">'
         . '<input type="hidden" name="id" value="' . $id . '">'
         . '<input type="hidden" name="back" value="' . e($back) . '">';
}

function estado(array $p): string {
    if ($p['vencidas'] > 0) return '<span class="tag l">' . (int)$p['vencidas'] . ' vencida' . ($p['vencidas'] > 1 ? 's' : '') . '</span>';
    return $p['proximo'] === null ? '<span class="tag">Pagado</span>' : '<span class="tag">Al día</span>';
}

function cargarPrestamos(PDO $pdo, int $cliente = 0): array {
    $st = $pdo->prepare(
        "SELECT p.*, cl.nombre AS deudor, SUM(c.pagada) AS pagadas,
            SUM(c.interes) AS int_total,
            SUM(CASE WHEN c.pagada = 1 THEN c.interes ELSE 0 END) AS int_cobrado,
            SUM(CASE WHEN c.pagada = 1 THEN c.total ELSE 0 END) AS cobrado,
            SUM(CASE WHEN c.pagada = 0 THEN c.total ELSE 0 END) AS saldo,
            SUM(c.pagada = 0 AND c.vence < CURDATE()) AS vencidas,
            MIN(CASE WHEN c.pagada = 0 THEN c.vence END) AS proximo
         FROM prestamos p
         JOIN clientes cl ON cl.id = p.cliente_id
         JOIN cuotas c ON c.prestamo_id = p.id
         WHERE (? = 0 OR p.cliente_id = ?)
         GROUP BY p.id, cl.nombre
         ORDER BY vencidas DESC, proximo IS NULL, proximo, p.id DESC"
    );
    $st->execute([$cliente, $cliente]);
    return $st->fetchAll();
}

function formCliente(array $c = []): string {
    $v = fn($k) => e($c[$k] ?? '');
    return '<form method="post">' . hid('guardar_cliente', (int)($c['id'] ?? 0)) . '<div class="grid">'
        . '<label>Nombre<input name="nombre" required maxlength="80" value="' . $v('nombre') . '"></label>'
        . '<label>Teléfono<input name="telefono" maxlength="30" value="' . $v('telefono') . '"></label>'
        . '<label>Documento (RUT / cédula)<input name="documento" maxlength="30" value="' . $v('documento') . '"></label>'
        . '<label>Dirección<input name="direccion" maxlength="150" value="' . $v('direccion') . '"></label>'
        . '</div><p><button class="pri">Guardar cliente</button></p></form>';
}

function tarjeta(array $p, array $cs, array $frec, string $hoy): string {
    $id = (int)$p['id'];
    ob_start(); ?>
<section class="box">
  <div class="top">
    <div>
      <h2>Préstamo de <?= money($p['monto']) ?></h2>
      <span class="mut"><?= e(rtrim(rtrim((string)$p['tasa'], '0'), '.')) ?>% <?= $frec[$p['frecuencia']] ?> · <?= $p['tipo'] === 'f' ? 'cuota fija' : 'interés simple' ?> · desde <?= fecha($p['primer_vencimiento']) ?></span>
    </div>
    <?= estado($p) ?>
  </div>
  <div class="meta">
    <div><small>Cuotas pagadas</small><b><?= (int)$p['pagadas'] ?> de <?= (int)$p['num_cuotas'] ?></b></div>
    <div><small>Próximo vencimiento</small><b><?= $p['proximo'] ? fecha($p['proximo']) : '—' ?></b></div>
    <div><small>Valor de la cuota</small><b><?= money($cs[0]['total']) ?></b></div>
    <div><small>Interés total</small><b><?= money($p['int_total']) ?></b></div>
    <div><small>Interés cobrado</small><b><?= money($p['int_cobrado']) ?></b></div>
    <div><small>Saldo por cobrar</small><b><?= money($p['saldo']) ?></b></div>
  </div>
  <div class="acts">
    <?php if ($p['proximo'] !== null): ?>
    <form method="post"><?= hid('siguiente', $id) ?><button class="pri">Registrar pago de la siguiente cuota</button></form>
    <?php endif; ?>
    <form method="post" onsubmit="return confirm('¿Eliminar este préstamo y todas sus cuotas?')"><?= hid('eliminar', $id) ?><button>Eliminar préstamo</button></form>
  </div>
  <details style="margin-top:10px"<?= $p['vencidas'] > 0 ? ' open' : '' ?>>
    <summary>Ver cuotas</summary>
    <div class="tw"><table>
      <thead><tr><th>N°</th><th>Vence</th><th>Capital</th><th>Interés</th><th>Cuota</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($cs as $c): $venc = !$c['pagada'] && $c['vence'] < $hoy; ?>
        <tr class="<?= $c['pagada'] ? 'p' : ($venc ? 'v' : '') ?>">
          <td><?= (int)$c['numero'] ?></td><td><?= fecha($c['vence']) ?></td>
          <td><?= money($c['capital']) ?></td><td><?= money($c['interes']) ?></td><td><?= money($c['total']) ?></td>
          <td><form method="post" style="margin:0"><?= hid('alternar', (int)$c['id']) ?><button><?= $c['pagada'] ? 'Deshacer' : 'Marcar pagada' ?></button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </details>
</section>
<?php
    return ob_get_clean();
}

// ---- Acciones (POST) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { http_response_code(400); exit('Token inválido.'); }
    $a = $_POST['accion'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $back = $_POST['back'] ?? '';
    if (!preg_match('/^\?p=[a-z]+(&[a-z]+=[\w%+.-]*)*$/', $back)) $back = '?p=prestamos';

    if ($a === 'logout') {
        $_SESSION = [];
        session_destroy();
        volver('');
    }

    if ($a === 'guardar_cliente') {
        $d = [
            trim(mb_substr($_POST['nombre'] ?? '', 0, 80)), trim(mb_substr($_POST['telefono'] ?? '', 0, 30)),
            trim(mb_substr($_POST['documento'] ?? '', 0, 30)), trim(mb_substr($_POST['direccion'] ?? '', 0, 150)),
        ];
        if ($d[0] === '') { $_SESSION['error'] = 'El nombre del cliente es obligatorio.'; volver($back); }
        if ($id) {
            $pdo->prepare('UPDATE clientes SET nombre=?, telefono=?, documento=?, direccion=? WHERE id=?')->execute([...$d, $id]);
        } else {
            $pdo->prepare('INSERT INTO clientes (nombre, telefono, documento, direccion) VALUES (?,?,?,?)')->execute($d);
            $id = (int)$pdo->lastInsertId();
        }
        volver('?p=cliente&id=' . $id);
    }

    if ($a === 'eliminar_cliente') {
        $n = $pdo->prepare('SELECT COUNT(*) FROM prestamos WHERE cliente_id = ?');
        $n->execute([$id]);
        if ((int)$n->fetchColumn() > 0) { $_SESSION['error'] = 'Este cliente tiene préstamos. Elimínalos primero.'; volver('?p=cliente&id=' . $id); }
        $pdo->prepare('DELETE FROM clientes WHERE id = ?')->execute([$id]);
        volver('?p=clientes');
    }

    if ($a === 'crear') {
        $cid = (int)($_POST['cliente_id'] ?? 0);
        $monto = (float)($_POST['monto'] ?? 0);
        $tasa = (float)($_POST['tasa'] ?? -1);
        $n = (int)($_POST['n'] ?? 0);
        $f = in_array($_POST['frecuencia'] ?? '', ['m','q','w'], true) ? $_POST['frecuencia'] : 'm';
        $tipo = in_array($_POST['tipo'] ?? '', ['f','s'], true) ? $_POST['tipo'] : 'f';
        $ini = $_POST['inicio'] ?? '';
        $ex = $pdo->prepare('SELECT 1 FROM clientes WHERE id = ?');
        $ex->execute([$cid]);
        if (!$ex->fetchColumn() || $monto <= 0 || $tasa < 0 || $n < 1 || $n > 360 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)) {
            $_SESSION['error'] = 'Revisa los datos: cliente, monto > 0, interés ≥ 0, cuotas entre 1 y 360 y una fecha válida.';
            volver('?p=nuevo&cliente=' . $cid);
        }
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO prestamos (cliente_id,monto,tasa,num_cuotas,frecuencia,tipo,primer_vencimiento) VALUES (?,?,?,?,?,?,?)')
            ->execute([$cid, $monto, $tasa, $n, $f, $tipo, $ini]);
        $pid = (int)$pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO cuotas (prestamo_id,numero,vence,capital,interes,total) VALUES (?,?,?,?,?,?)');
        foreach (generarCuotas($monto, $tasa, $n, $f, $tipo, $ini) as $c) {
            $st->execute([$pid, $c['n'], $c['vence'], $c['cap'], $c['int'], $c['tot']]);
        }
        $pdo->commit();
        volver('?p=cliente&id=' . $cid);
    }

    if ($a === 'alternar') {
        $pdo->prepare('UPDATE cuotas SET pagada = 1 - pagada, fecha_pago = IF(pagada = 1, CURDATE(), NULL) WHERE id = ?')->execute([$id]);
    } elseif ($a === 'siguiente') {
        $pdo->prepare('UPDATE cuotas SET pagada = 1, fecha_pago = CURDATE() WHERE prestamo_id = ? AND pagada = 0 ORDER BY numero LIMIT 1')->execute([$id]);
    } elseif ($a === 'eliminar') {
        $pdo->prepare('DELETE FROM prestamos WHERE id = ?')->execute([$id]);
    }
    volver($back);
}

// ---- Datos según la pantalla ----
$pag = in_array($_GET['p'] ?? '', ['clientes', 'cliente', 'nuevo'], true) ? $_GET['p'] : 'prestamos';
$cid = (int)($_GET['id'] ?? 0);
$frec = ['m' => 'mensual', 'q' => 'quincenal', 'w' => 'semanal'];
$hoy = date('Y-m-d');
$error = $_SESSION['error'] ?? ''; unset($_SESSION['error']);
$lista = []; $clientes = []; $cli = null; $cuotas = []; $q = '';

if ($pag === 'prestamos') {
    $lista = cargarPrestamos($pdo);
} elseif ($pag === 'clientes') {
    $q = trim($_GET['q'] ?? '');
    $st = $pdo->prepare(
        "SELECT cl.*, COUNT(DISTINCT p.id) AS n_prest,
            COALESCE(SUM(CASE WHEN c.pagada = 0 THEN c.total END), 0) AS saldo,
            COALESCE(SUM(c.pagada = 0 AND c.vence < CURDATE()), 0) AS vencidas
         FROM clientes cl
         LEFT JOIN prestamos p ON p.cliente_id = cl.id
         LEFT JOIN cuotas c ON c.prestamo_id = p.id
         WHERE cl.nombre LIKE ? OR cl.documento LIKE ? OR cl.telefono LIKE ?
         GROUP BY cl.id ORDER BY cl.nombre"
    );
    $like = '%' . $q . '%';
    $st->execute([$like, $like, $like]);
    $clientes = $st->fetchAll();
} elseif ($pag === 'cliente') {
    $st = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
    $st->execute([$cid]);
    $cli = $st->fetch();
    if (!$cli) volver('?p=clientes');
    $lista = cargarPrestamos($pdo, $cid);
    $st = $pdo->prepare('SELECT * FROM cuotas WHERE prestamo_id IN (SELECT id FROM prestamos WHERE cliente_id = ?) ORDER BY prestamo_id, numero');
    $st->execute([$cid]);
    foreach ($st as $c) $cuotas[$c['prestamo_id']][] = $c;
} else {
    $clientes = $pdo->query('SELECT id, nombre FROM clientes ORDER BY nombre')->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Libro de préstamos</title>
<style>
:root{--bg:#f2f4f0;--s:#fff;--ink:#1b2a2f;--mut:#5d6b70;--line:#d8ded9;--acc:#1f6f5c;--red:#b3392f}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,sans-serif}
a{color:var(--acc)}
.w{max-width:960px;margin:0 auto;padding:16px 16px 48px}
h1{margin:0 0 4px;font-size:26px}
.nav{display:flex;gap:4px;flex-wrap:wrap;align-items:center;margin:12px 0 18px;border-bottom:1px solid var(--line)}
.nav a{padding:10px 14px;text-decoration:none;color:var(--mut);font-weight:600;border-bottom:3px solid transparent;margin-bottom:-1px}
.nav a.on{color:var(--acc);border-color:var(--acc)}
.nav form{margin:0 0 4px auto}
.stats,.grid,.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
.box{background:var(--s);border:1px solid var(--line);border-radius:8px;padding:14px;margin-bottom:14px}
.stats .box{margin:0}.stats small,.meta small{display:block;color:var(--mut);font-size:12px}
.stats b{font-size:20px}.bad b{color:var(--red)}
label{font-size:13px;font-weight:600;display:block}
input,select{width:100%;margin-top:4px;padding:8px;border:1px solid var(--line);border-radius:6px;font:inherit}
button{font:inherit;padding:8px 12px;border:1px solid var(--line);border-radius:6px;background:var(--s);cursor:pointer}
.pri{background:var(--acc);border-color:var(--acc);color:#fff;font-weight:600}
.err{color:var(--red);font-weight:600}
.top{display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px}
.top h2{margin:0;font-size:19px}.mut{color:var(--mut)}
.tag{padding:2px 10px;border-radius:99px;font-size:12px;font-weight:600;height:fit-content;background:#e1f0ea;color:var(--acc);white-space:nowrap}
.tag.l{background:#f8e4e1;color:var(--red)}
.meta{margin:12px 0}.acts{display:flex;gap:8px;flex-wrap:wrap}.acts form{margin:0}
.tw{overflow-x:auto;margin-top:10px}
table{width:100%;border-collapse:collapse;min-width:560px}
th,td{padding:6px 8px;border-bottom:1px solid var(--line);text-align:right;white-space:nowrap}
th:nth-child(-n+2),td:nth-child(-n+2){text-align:left}
tr.p td{color:var(--mut)}tr.v td:nth-child(2){color:var(--red);font-weight:600}
.lt{min-width:0}.lt th,.lt td{text-align:left}.lt .r{text-align:right}
.bar{display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:14px}.bar form{display:flex;gap:8px;margin:0}
summary{cursor:pointer;font-weight:600}
</style>
</head>
<body>
<div class="w">
<h1>Libro de préstamos</h1>
<nav class="nav">
  <a href="?p=prestamos" class="<?= $pag === 'prestamos' ? 'on' : '' ?>">Resumen</a>
  <a href="?p=clientes" class="<?= in_array($pag, ['clientes', 'cliente'], true) ? 'on' : '' ?>">Clientes</a>
  <a href="?p=nuevo" class="<?= $pag === 'nuevo' ? 'on' : '' ?>">Nuevo préstamo</a>
  <form method="post"><?= hid('logout') ?><button>Cerrar sesión</button></form>
</nav>
<?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif; ?>

<?php if ($pag === 'prestamos'):
    $t = ['monto' => 0, 'int' => 0, 'cobrado' => 0, 'saldo' => 0, 'venc' => 0];
    foreach ($lista as $p) { $t['monto'] += $p['monto']; $t['int'] += $p['int_total']; $t['cobrado'] += $p['cobrado']; $t['saldo'] += $p['saldo']; $t['venc'] += $p['vencidas']; } ?>
<div class="stats" style="margin-bottom:16px">
  <div class="box"><small>Total prestado</small><b><?= money($t['monto']) ?></b></div>
  <div class="box"><small>Intereses totales</small><b><?= money($t['int']) ?></b></div>
  <div class="box"><small>Cobrado</small><b><?= money($t['cobrado']) ?></b></div>
  <div class="box"><small>Por cobrar</small><b><?= money($t['saldo']) ?></b></div>
  <div class="box <?= $t['venc'] ? 'bad' : '' ?>"><small>Cuotas vencidas</small><b><?= (int)$t['venc'] ?></b></div>
</div>
<?php if (!$lista): ?>
  <div class="box mut" style="text-align:center">Aún no hay préstamos. Crea un cliente en la pestaña Clientes y luego registra su primer préstamo.</div>
<?php else: ?>
  <div class="box tw"><table class="lt">
    <thead><tr><th>Cliente</th><th class="r">Monto</th><th>Cuotas</th><th>Próximo venc.</th><th class="r">Saldo</th><th>Estado</th></tr></thead>
    <tbody>
    <?php foreach ($lista as $p): ?>
      <tr>
        <td><a href="?p=cliente&amp;id=<?= (int)$p['cliente_id'] ?>"><?= e($p['deudor']) ?></a></td>
        <td class="r"><?= money($p['monto']) ?></td>
        <td><?= (int)$p['pagadas'] ?>/<?= (int)$p['num_cuotas'] ?></td>
        <td><?= $p['proximo'] ? fecha($p['proximo']) : '—' ?></td>
        <td class="r"><?= money($p['saldo']) ?></td>
        <td><?= estado($p) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>

<?php elseif ($pag === 'clientes'): ?>
<div class="bar">
  <form method="get"><input type="hidden" name="p" value="clientes"><input name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, documento o teléfono"><button>Buscar</button></form>
</div>
<details class="box"<?= $error ? ' open' : '' ?>><summary>+ Nuevo cliente</summary><div style="margin-top:12px"><?= formCliente() ?></div></details>
<?php if (!$clientes): ?>
  <div class="box mut" style="text-align:center"><?= $q !== '' ? 'No se encontraron clientes.' : 'Aún no hay clientes. Agrega el primero con el botón de arriba.' ?></div>
<?php else: ?>
  <div class="box tw"><table class="lt">
    <thead><tr><th>Nombre</th><th>Teléfono</th><th>Documento</th><th class="r">Préstamos</th><th class="r">Saldo por cobrar</th><th>Estado</th></tr></thead>
    <tbody>
    <?php foreach ($clientes as $c): ?>
      <tr>
        <td><a href="?p=cliente&amp;id=<?= (int)$c['id'] ?>"><?= e($c['nombre']) ?></a></td>
        <td><?= e($c['telefono']) ?></td><td><?= e($c['documento']) ?></td>
        <td class="r"><?= (int)$c['n_prest'] ?></td><td class="r"><?= money($c['saldo']) ?></td>
        <td><?= $c['vencidas'] > 0 ? '<span class="tag l">' . (int)$c['vencidas'] . ' vencida' . ($c['vencidas'] > 1 ? 's' : '') . '</span>' : ($c['n_prest'] ? '<span class="tag">Al día</span>' : '<span class="mut">Sin préstamos</span>') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>

<?php elseif ($pag === 'cliente'):
    $saldo = array_sum(array_column($lista, 'saldo')); ?>
<p><a href="?p=clientes">← Volver a clientes</a></p>
<div class="box">
  <div class="top">
    <div>
      <h2><?= e($cli['nombre']) ?></h2>
      <span class="mut"><?= implode(' · ', array_filter([e($cli['telefono']), e($cli['documento']), e($cli['direccion'])])) ?: 'Sin datos de contacto' ?></span>
    </div>
    <div><small class="mut">Saldo por cobrar</small><br><b style="font-size:20px"><?= money($saldo) ?></b></div>
  </div>
  <div class="acts" style="margin-top:12px">
    <a href="?p=nuevo&amp;cliente=<?= (int)$cli['id'] ?>"><button class="pri" type="button">+ Nuevo préstamo</button></a>
    <form method="post" onsubmit="return confirm('¿Eliminar este cliente?')"><?= hid('eliminar_cliente', (int)$cli['id']) ?><button>Eliminar cliente</button></form>
  </div>
  <details style="margin-top:12px"><summary>Editar datos</summary><div style="margin-top:12px"><?= formCliente($cli) ?></div></details>
</div>
<?php if (!$lista): ?><div class="box mut" style="text-align:center">Este cliente aún no tiene préstamos.</div><?php endif; ?>
<?php foreach ($lista as $p) echo tarjeta($p, $cuotas[$p['id']], $frec, $hoy); ?>

<?php else: $pre = (int)($_GET['cliente'] ?? 0); ?>
<?php if (!$clientes): ?>
  <div class="box mut" style="text-align:center">Primero necesitas un cliente. <a href="?p=clientes">Crear un cliente</a></div>
<?php else: ?>
<form method="post" class="box">
  <?= hid('crear') ?>
  <h2 style="margin-top:0;font-size:18px">Nuevo préstamo</h2>
  <div class="grid">
    <label>Cliente<select name="cliente_id" required>
      <option value="">Selecciona…</option>
      <?php foreach ($clientes as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $pre === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Monto prestado ($)<input name="monto" type="number" min="1" step="any" required></label>
    <label>Interés por período (%)<input name="tasa" type="number" min="0" step="any" value="3" required></label>
    <label>Número de cuotas<input name="n" type="number" min="1" max="360" value="6" required></label>
    <label>Frecuencia<select name="frecuencia"><option value="m">Mensual</option><option value="q">Quincenal</option><option value="w">Semanal</option></select></label>
    <label>Primer vencimiento<input name="inicio" type="date" value="<?= $hoy ?>" required></label>
    <label>Tipo de interés<select name="tipo"><option value="f">Cuota fija (sobre saldo)</option><option value="s">Interés simple (sobre monto inicial)</option></select></label>
  </div>
  <p><button class="pri" type="submit">Guardar préstamo</button> <a href="?p=clientes" class="mut">¿Cliente nuevo?</a></p>
</form>
<?php endif; ?>
<?php endif; ?>
</div>
</body>
</html>
