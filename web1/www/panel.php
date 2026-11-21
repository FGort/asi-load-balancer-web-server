<?php
require __DIR__ . '/config.php';
mysqli_report(MYSQLI_REPORT_OFF);
header('Content-Type: text/html; charset=utf-8');

function e($t): string {
    return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
}

// Prueba las bases en orden y devuelve la primera que responde.
function conectar(): array {
    foreach (DB_HOSTS as $host) {
        $c = mysqli_init();
        $c->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
        if (@$c->real_connect($host, DB_USER, DB_PASS, DB_NAME)) {
            $c->set_charset('utf8mb4');
            return [$c, $host];
        }
    }
    return [null, null];
}

function filas($db, string $sql): array {
    if (!$db) {
        return [];
    }
    $r = $db->query($sql);
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}

[$db, $host] = conectar();
$web = gethostname();
$ip_web = $_SERVER['SERVER_ADDR'] ?? '';

// Rol de la base usada: una base en solo lectura es la secundaria.
$solo_lectura = false;
if ($db) {
    $r = $db->query('SELECT @@read_only AS ro');
    if ($r && ($f = $r->fetch_assoc())) {
        $solo_lectura = ((int) $f['ro'] === 1);
    }
}
if (!$db) {
    $estado = 'caida';
    $rol = 'sin conexión';
} elseif ($solo_lectura) {
    $estado = 'secundaria';
    $rol = 'secundaria, solo lectura';
} else {
    $estado = 'principal';
    $rol = 'principal, acepta escritura';
}

// Registrar un pedido
$aviso = null;
$tipo = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cliente  = filter_input(INPUT_POST, 'cliente', FILTER_VALIDATE_INT);
    $producto = filter_input(INPUT_POST, 'producto', FILTER_VALIDATE_INT);
    $cantidad = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 100]]);

    if (!$db) {
        $aviso = 'No hay conexión con ninguna base de datos. El pedido no se guardó.';
        $tipo = 'error';
    } elseif (!$cliente || !$producto || !$cantidad) {
        $aviso = 'Elige un cliente, un producto y una cantidad entre 1 y 100.';
        $tipo = 'error';
    } elseif ($solo_lectura) {
        $aviso = 'La base activa es la secundaria y solo permite leer. Cuando vuelva la principal, o si se promueve la secundaria, podrás guardar pedidos.';
        $tipo = 'error';
    } else {
        $st = $db->prepare('INSERT INTO pedidos (cliente_id, producto_id, cantidad) VALUES (?, ?, ?)');
        if ($st && $st->bind_param('iii', $cliente, $producto, $cantidad) && $st->execute()) {
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?ok=1');
            exit;
        }
        $aviso = 'No se pudo guardar el pedido.';
        $tipo = 'error';
    }
}
if (isset($_GET['ok'])) {
    $aviso = 'Pedido guardado.';
    $tipo = 'ok';
}

$clientes  = filas($db, 'SELECT id, nombre, correo, ciudad FROM clientes ORDER BY id');
$productos = filas($db, 'SELECT id, nombre, precio, stock FROM productos ORDER BY id');
$pedidos   = filas($db, 'SELECT p.id, c.nombre AS cliente, pr.nombre AS producto, p.cantidad,
                                pr.precio * p.cantidad AS total, p.fecha
                           FROM pedidos p
                           JOIN clientes c ON c.id = p.cliente_id
                           JOIN productos pr ON pr.id = p.producto_id
                          ORDER BY p.id DESC LIMIT 15');
$auto = isset($_GET['auto']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if ($auto): ?><meta http-equiv="refresh" content="5"><?php endif; ?>
  <title>Tienda de prueba: respondió <?= e($web) ?></title>
  <link rel="stylesheet" href="estilos.css">
</head>
<body>
<div class="pagina">

  <header class="hero">
    <h1>Respondió <?= e($web) ?></h1>
    <p>Esta página la sirvió el servidor web <?= e($web) ?> y leyó sus datos de la base
       <?= $host ? e($host) : 'que no está disponible' ?>. Recarga para ver cómo el balanceador reparte las visitas.</p>

    <ol class="ruta" aria-label="Ruta de esta petición">
      <li class="nodo">
        <b>Tu navegador</b>
        <span>entra por el balanceador</span>
      </li>
      <li class="nodo principal">
        <b>Servidor web <?= e($web) ?></b>
        <span><?= e($ip_web) ?></span>
      </li>
      <li class="nodo <?= e($estado) ?>">
        <b>Base de datos <?= $host ? e($host) : '' ?></b>
        <span><?= e($rol) ?></span>
      </li>
    </ol>
  </header>

  <?php if ($aviso): ?>
    <p class="aviso <?= e($tipo) ?>" role="status"><?= e($aviso) ?></p>
  <?php endif; ?>

  <div class="rejilla">
    <section>
      <h2>Clientes</h2>
      <div class="tabla">
        <table>
          <thead><tr><th>Id</th><th>Nombre</th><th>Correo</th></tr></thead>
          <tbody>
          <?php foreach ($clientes as $c): ?>
            <tr><td><?= e($c['id']) ?></td><td><?= e($c['nombre']) ?></td><td><?= e($c['correo'] ?? 'Sin dato') ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$clientes): ?><tr><td colspan="3" class="vacio">No hay datos para mostrar.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section>
      <h2>Productos</h2>
      <div class="tabla">
        <table>
          <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Stock</th></tr></thead>
          <tbody>
          <?php foreach ($productos as $p): ?>
            <tr><td><?= e($p['nombre']) ?></td><td class="num">$<?= number_format((float) $p['precio'], 2) ?></td><td class="num"><?= e($p['stock']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$productos): ?><tr><td colspan="3" class="vacio">No hay datos para mostrar.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <section>
    <h2>Pedidos recientes</h2>
    <div class="tabla">
      <table>
        <thead><tr><th>Id</th><th>Cliente</th><th>Producto</th><th class="num">Cantidad</th><th class="num">Total</th><th>Fecha</th></tr></thead>
        <tbody>
        <?php foreach ($pedidos as $p): ?>
          <tr>
            <td><?= e($p['id']) ?></td><td><?= e($p['cliente']) ?></td><td><?= e($p['producto']) ?></td>
            <td class="num"><?= e($p['cantidad']) ?></td><td class="num">$<?= number_format((float) $p['total'], 2) ?></td><td><?= e($p['fecha']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pedidos): ?><tr><td colspan="6" class="vacio">Todavía no hay pedidos. Registra el primero abajo.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section>
    <h2>Registrar un pedido</h2>
    <form method="post" action="">
      <div>
        <label for="cliente">Cliente</label>
        <select id="cliente" name="cliente" required>
          <option value="">Elige un cliente</option>
          <?php foreach ($clientes as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['nombre']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="producto">Producto</label>
        <select id="producto" name="producto" required>
          <option value="">Elige un producto</option>
          <?php foreach ($productos as $p): ?><option value="<?= e($p['id']) ?>"><?= e($p['nombre']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="cantidad">Cantidad</label>
        <input id="cantidad" name="cantidad" type="number" min="1" max="100" value="1" required>
      </div>
      <div>
        <button type="submit" <?= $db ? '' : 'disabled' ?>>Guardar pedido</button>
      </div>
    </form>
  </section>

  <p class="pie">
    Hora del servidor: <?= e(date('d/m/Y H:i:s')) ?>.
    <?php if ($auto): ?><a href="?">Detener la actualización automática</a>
    <?php else: ?><a href="?auto=1">Actualizar cada 5 segundos</a><?php endif; ?>
  </p>

</div>
</body>
</html>
