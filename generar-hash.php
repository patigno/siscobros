<?php
// Úsalo solo en tu computador y BÓRRALO del servidor después.
$hash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['clave'] ?? '') !== '') {
    $hash = password_hash($_POST['clave'], PASSWORD_DEFAULT);
}
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>Generar hash</title></head>
<body style="font-family:system-ui;max-width:520px;margin:40px auto;padding:0 16px">
<h1>Generar hash de contraseña</h1>
<form method="post">
  <input name="clave" type="password" placeholder="Tu nueva contraseña" required style="padding:8px;width:100%">
  <p><button>Generar</button></p>
</form>
<?php if ($hash): ?>
  <p>Copia esto y pégalo en <code>ADMIN_HASH</code> dentro de <code>index.php</code>:</p>
  <textarea readonly rows="3" style="width:100%"><?= htmlspecialchars($hash) ?></textarea>
<?php endif; ?>
</body></html>
