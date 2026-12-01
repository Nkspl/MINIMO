<?php
require_once __DIR__ . '/auth.php';
require_login();
$enlacesMenu = [
    ['inventario', 'inventario.php', 'Inventario'], ['maestro', 'crear_codigo.php', 'Crear código'],
    ['maestro', 'revisar_codigo.php', 'Revisar códigos'], ['movimientos', 'movimientos.php', 'Movimientos de stock'],
    ['comparar', 'comparar.php', 'Comparar'], ['satisfaccion', 'satisfaccion_inventario.php', 'Satisfacción de inventario'],
    ['activos', 'activos.php', 'Activos'], ['usuarios', 'usuarios.php', 'Configuración de usuarios']
];
?>
<header class="topbar">
  <button id="menu-btn" aria-label="Abrir menú" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">☰</button>
  <a href="home.php" class="brand">MINIMO</a>
  <span class="user-info"><?= h($_SESSION['user']['nombre'] . ' ' . $_SESSION['user']['apellido']) ?></span>
  <a href="logout.php" class="logout-btn">Cerrar sesión</a>
</header>
<nav id="sidebar" class="sidebar collapsed" aria-label="Navegación principal"><ul>
<?php foreach ($enlacesMenu as [$permisoMenu, $rutaMenu, $textoMenu]): if (permitido($permisoMenu)): ?>
  <li><a href="<?= h($rutaMenu) ?>"><?= h($textoMenu) ?></a></li>
<?php endif; endforeach; ?>
</ul></nav>
