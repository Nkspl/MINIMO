<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/catalogo.php';
exigir_permiso('maestro');
$message = $_SESSION['catalogo_mensaje'] ?? '';
unset($_SESSION['catalogo_mensaje']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_post();
    try {
        guardar_codigo($conn, null);
        $_SESSION['catalogo_mensaje'] = 'Código creado exitosamente.';
        header('Location: revisar_codigo.php?field=parte&search=' . rawurlencode(trim($_POST['parte'])), true, 303);
        exit;
    } catch (DomainException $e) {
        $message = $e->getMessage();
    }
}
$grupos = $conn->query('SELECT codigo,descripcion FROM grupo_articulos ORDER BY codigo');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Crear Código - MINIMO</title>
  <link rel="stylesheet" href="css/style.css">
  <script src="js/app.js" defer></script>
</head>
<body>
  <?php include __DIR__ . '/includes/header.php'; ?>
  <main class="content">
    <h2>Crear Código</h2>
    <?php if ($message): ?>
      <p role="status"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if (!$grupos->num_rows): ?><p>Antes de crear repuestos, registra un grupo con el asistente de instalación.</p><?php endif; ?>
    <form method="POST" enctype="multipart/form-data">
        <?= csrf_campo() ?>
      <label>Parte (código):
        <input type="text" name="parte" value="<?= h($_POST['parte'] ?? '') ?>" required>
      </label>

      <label>Descripción:
        <input type="text" name="descripcion" value="<?= h($_POST['descripcion'] ?? '') ?>" required>
      </label>

      <label>Código OEM:
        <input type="text" name="codigo_oem" value="<?= h($_POST['codigo_oem'] ?? '') ?>">
      </label>

      <label>Grupo Código:
        <select name="grupo_codigo" required>
          <option value="">-- Selecciona un grupo --</option>
          <?php while ($g = $grupos->fetch_assoc()): ?>
            <option value="<?= $g['codigo'] ?>">
              <?= $g['codigo'] ?> – <?= htmlspecialchars($g['descripcion']) ?>
            </option>
          <?php endwhile; ?>
        </select>
      </label>

      <label>Rotativo:
        <select name="rotativo">
          <option value="S">S</option>
          <option value="N" selected>N</option>
        </select>
      </label>

      <label>Kit:
        <select name="kit">
          <option value="S">S</option>
          <option value="N" selected>N</option>
        </select>
      </label>

      <label>Condición Habilitada:
        <select name="condicion_habil">
          <option value="S">S</option>
          <option value="N" selected>N</option>
        </select>
      </label>

      <label>Estado:
        <select name="estado">
          <option value="ACTIVE" selected>ACTIVE</option>
          <option value="PENDOBS">PENDOBS</option>
          <option value="PENDING">PENDING</option>
        </select>
      </label>

      <label>Imágenes (hasta 5):
        <input type="file" name="imagenes[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple>
      </label>

      <label>Video (≤2 min):
        <input type="file" name="video" accept="video/mp4">
      </label>

      <label>Documentos (PDF/Word):
        <input type="file" name="documentos[]" multiple accept=".pdf,.doc,.docx">
      </label>

      <button type="submit">Crear</button>
    </form>
  </main>
</body>
</html>
