<?php
require_once __DIR__ . '/includes/auth.php';
exigir_permiso('usuarios');
$roles = ['STANDARD', 'ADMIN'];
$modules = array_keys(MODULOS);
$mensaje = $_SESSION['usuarios_mensaje'] ?? '';
unset($_SESSION['usuarios_mensaje']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_post();
    try {
        $nombre = trim($_POST['nombre'] ?? '');
        $apellido = trim($_POST['apellido'] ?? '');
        $rol = $_POST['rol'] ?? '';
        if (!$nombre || !$apellido || mb_strlen($nombre) > 100 || mb_strlen($apellido) > 100 || !in_array($rol, $roles, true)) {
            throw new DomainException('Completa nombre, apellido y rol válidos.');
        }
        $conn->begin_transaction();
        if (isset($_POST['create'])) {
            $rut = $_POST['rut'] ?? '';
            $clave = $_POST['clave'] ?? '';
            if (!validar_rut($rut) || strlen($clave) < 12) throw new DomainException('Revisa el RUT y usa una clave de al menos 12 caracteres.');
            $st = $conn->prepare('INSERT INTO users(rut,clave,nombre,apellido,rol) VALUES(?,?,?,?,?)');
            $st->execute([limpiar_rut($rut),password_hash($clave,PASSWORD_DEFAULT),$nombre,$apellido,$rol]);
            $uid = $st->insert_id;
        } else {
            $uid = (int)($_POST['user_id'] ?? 0);
            if ($uid === (int)$_SESSION['user']['id'] && $rol !== 'ADMIN') {
                throw new DomainException('Conserva tu rol de administrador para mantener acceso a esta pantalla.');
            }
            $st = $conn->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $st->execute([$uid]);
            if (!$st->get_result()->fetch_row()) throw new DomainException('Usuario inexistente.');
            $conn->prepare('UPDATE users SET nombre=?,apellido=?,rol=? WHERE id=?')->execute([$nombre,$apellido,$rol,$uid]);
            $conn->prepare('DELETE FROM user_permissions WHERE user_id=?')->execute([$uid]);
        }
        $permiso = $conn->prepare('INSERT INTO user_permissions(user_id,permission) VALUES(?,?)');
        foreach ($modules as $mod) {
            if (isset($_POST['perm'][$mod])) $permiso->execute([$uid,$mod]);
        }
        $conn->commit();
        $_SESSION['usuarios_mensaje'] = 'Usuario guardado.';
        header('Location: usuarios.php', true, 303);
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        $mensaje = $e instanceof DomainException ? $e->getMessage()
            : ($e->getCode() === 1062 ? 'Ese RUT ya está registrado.' : 'No se pudo guardar el usuario.');
    }
}
$users = $conn->query('SELECT id,rut,nombre,apellido,rol FROM users ORDER BY apellido,nombre,id');
$permisosPorUsuario = [];
foreach ($conn->query('SELECT user_id,permission FROM user_permissions') as $permiso) {
    $permisosPorUsuario[$permiso['user_id']][$permiso['permission']] = true;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Configuración Usuarios</title>
  <link rel="stylesheet" href="css/style.css">
  <script src="js/app.js" defer></script>
</head>
<body>
  <?php include 'includes/header.php'; ?>
  <main class="content">
    <h2>Usuarios</h2>
    <?php if ($mensaje): ?><p role="status"><?= h($mensaje) ?></p><?php endif; ?>

    <section>
      <h3>Crear Usuario</h3>
      <form method="POST">
        <?= csrf_campo() ?>
        <input type="hidden" name="create" value="1">
        <label>RUT:<input name="rut" required></label>
        <label>Nombre:<input name="nombre" required></label>
        <label>Apellido:<input name="apellido" required></label>
        <label>Clave:<input type="password" name="clave" minlength="12" required></label>
        <label>Rol:
          <select name="rol">
            <?php foreach ($roles as $r): ?><option value="<?=$r?>"><?=$r?></option><?php endforeach; ?>
          </select>
        </label>
        <fieldset><legend>Permisos para cuenta estándar</legend>
        <?php foreach (MODULOS as $mod => $titulo): ?>
          <label><input type="checkbox" name="perm[<?= h($mod) ?>]" value="1" <?= in_array($mod, ['inventario','comparar'], true) ? 'checked' : '' ?>> <?= h($titulo) ?></label>
        <?php endforeach; ?></fieldset>
        <button type="submit">Crear Usuario</button>
      </form>
    </section>

    <section>
      <h3>Lista de Usuarios</h3>
      <div class="table-responsive">
        <table>
          <thead><tr><th>ID</th><th>RUT</th><th>Nombre</th><th>Apellido</th><th>Rol</th><th>Acciones</th></tr></thead>
          <tbody>
          <?php while ($u = $users->fetch_assoc()): ?>
            <tr>
              <td><?=$u['id']?></td>
              <td><?=htmlspecialchars($u['rut'])?></td>
              <td><?=htmlspecialchars($u['nombre'])?></td>
              <td><?=htmlspecialchars($u['apellido'])?></td>
              <td><?=$u['rol']?></td>
              <td><button onclick="document.getElementById('edit-<?=$u['id']?>').style.display='block'">Editar</button></td>
            </tr>
            <tr id="edit-<?=$u['id']?>" style="display:none;">
              <td colspan="6">
                <form method="POST">
        <?= csrf_campo() ?>
                  <input type="hidden" name="update" value="1">
                  <input type="hidden" name="user_id" value="<?=$u['id']?>">
                  <label>Nombre:<input name="nombre" value="<?=htmlspecialchars($u['nombre'])?>"></label>
                  <label>Apellido:<input name="apellido" value="<?=htmlspecialchars($u['apellido'])?>"></label>
                  <label>Rol:
                    <select name="rol">
                      <?php foreach ($roles as $r): ?>
                        <option value="<?=$r?>"<?=$u['rol']==$r?' selected':''?>><?=$r?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <fieldset>
                    <legend>Permisos</legend>
                    <?php foreach ($modules as $mod): ?>
                      <label><input type="checkbox" name="perm[<?=h($mod)?>]" value="1"<?=isset($permisosPorUsuario[$u['id']][$mod])?' checked':''?>> <?=h(MODULOS[$mod])?></label>
                    <?php endforeach; ?>
                  </fieldset>
                  <button type="submit">Guardar Cambios</button>
                  <button type="button" onclick="this.closest('tr').style.display='none'">Cancelar</button>
                </form>
              </td>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </section>

  </main>
</body>
</html>
