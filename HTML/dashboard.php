<?php
include("../assets/HTML/layout.php");
include("../config/connection.php");
include("../controllers/PHP/control_paginas.php");

/* ------------------------------------------------------------------
 * Configuración
 * ------------------------------------------------------------------ */
// Kg en materiales por debajo de los cuales se muestra una alerta de stock bajo.
// Ajusta este valor según lo que consideren "poco aluminio" en la empresa.
$umbralAluminioBajo = 100;

// ¿El usuario es administrador? (mismo criterio que usuarios.php)
$esAdmin = isset($isAdmin[0]["rol"]) && $isAdmin[0]["rol"] == 1;

/* ------------------------------------------------------------------
 * Consultas visibles para todos los usuarios
 * ------------------------------------------------------------------ */

// Aluminio en fundición
$queryFundicion = $db->doQuery("SELECT cantidad FROM stock_fundicion_total ORDER BY id_stock_fundicion DESC LIMIT 1");
$stockFundicion = isset($queryFundicion[0]["cantidad"]) ? $queryFundicion[0]["cantidad"] : 0;

// Aluminio en materiales (cantidad_kg guarda la existencia después de cada movimiento)
$queryMateriales = $db->doQuery("SELECT cantidad_kg FROM stock_aluminio ORDER BY id_stock DESC LIMIT 1");
$stockMateriales = isset($queryMateriales[0]["cantidad_kg"]) ? $queryMateriales[0]["cantidad_kg"] : 0;
$stockBajo = $stockMateriales < $umbralAluminioBajo;

// Pedidos por etapa (de aquí también sale el total de pedidos pendientes)
$etapaFinal = "Completado";
$queryEtapas = $db->doQuery("SELECT etapa, COUNT(*) AS total FROM pedidos GROUP BY etapa ORDER BY total DESC");
$pedidosPendientes = 0;
$maxPedidosEtapa = 0;
foreach ($queryEtapas as $fila) {
    if ($fila["etapa"] != $etapaFinal) {
        $pedidosPendientes += $fila["total"];
    }
    if ($fila["total"] > $maxPedidosEtapa) {
        $maxPedidosEtapa = $fila["total"];
    }
}

// Pedidos pendientes que tienen alguna observación (por ejemplo "Faltan piezas")
$queryObservaciones = $db->doQuery(
    "SELECT COUNT(*) AS total FROM pedidos
     WHERE etapa != ? AND tipo_observacion IS NOT NULL AND tipo_observacion != ?",
    [$etapaFinal, "Ninguna"]
);
$pedidosConObservaciones = isset($queryObservaciones[0]["total"]) ? $queryObservaciones[0]["total"] : 0;

// Últimos movimientos de aluminio (entradas, salidas y retornos)
$ultimosMovimientos = $db->doQuery(
    "SELECT fecha, tipo, cantidad_kg, descripcion FROM stock_aluminio ORDER BY id_stock DESC LIMIT 5"
);

// Productos más pedidos
$topProductos = $db->doQuery(
    "SELECT pr.nombre_producto, SUM(dp.cantidad) AS total
     FROM detalles_pedidos dp
     INNER JOIN productos pr ON pr.id_producto = dp.id_producto
     GROUP BY pr.id_producto, pr.nombre_producto
     ORDER BY total DESC
     LIMIT 5"
);
$maxTopProducto = isset($topProductos[0]["total"]) ? $topProductos[0]["total"] : 0;

/* ------------------------------------------------------------------
 * Consultas solo para administradores
 * ------------------------------------------------------------------ */
$usuariosPendientes = [];
$ventasMes = 0;

if ($esAdmin) {
    // Usuarios sin verificar (access = 0). Se excluye a los administradores.
    $usuariosPendientes = $db->doQuery(
        "SELECT user_id, email FROM usuarios WHERE access = ? AND rol != ? ORDER BY user_id DESC",
        [0, 1]
    );

    // Ventas del mes en curso
    $inicioMes = date("Y-m-01 00:00:00");
    $inicioMesSiguiente = date("Y-m-01 00:00:00", strtotime("first day of next month"));
    $queryVentas = $db->doQuery(
        "SELECT COALESCE(SUM(dp.subtotal), 0) AS total
         FROM detalles_pedidos dp
         INNER JOIN pedidos p ON p.id_pedido = dp.id_pedido
         WHERE p.fecha >= ? AND p.fecha < ?",
        [$inicioMes, $inicioMesSiguiente]
    );
    $ventasMes = isset($queryVentas[0]["total"]) ? $queryVentas[0]["total"] : 0;
}
$totalUsuariosPendientes = count($usuariosPendientes);
?>

<head>
    <title> Dashboard </title>
</head>

<body>
    <div class="container">
        <div class="center_items">
            <h2>Dashboard</h2>
        </div>
        <br>

        <!-- Indicadores principales -->
        <div class="dash_grid">
            <div class="dash_card">
                <p class="dash_label">Aluminio en fundición</p>
                <p class="dash_value"><?php echo number_format($stockFundicion, 2); ?> <span class="dash_unit">kg</span>
                </p>
            </div>

            <div class="dash_card <?php echo $stockBajo ? 'dash_danger' : ''; ?>">
                <p class="dash_label">Aluminio en materiales</p>
                <p class="dash_value"><?php echo number_format($stockMateriales, 2); ?> <span
                        class="dash_unit">kg</span></p>
                <?php if ($stockBajo) { ?>
                    <p class="dash_note">Existencia baja (menos de <?php echo number_format($umbralAluminioBajo); ?> kg)</p>
                <?php } ?>
            </div>

            <div class="dash_card">
                <p class="dash_label">Pedidos pendientes</p>
                <p class="dash_value"><?php echo (int) $pedidosPendientes; ?></p>
                <p class="dash_note">Pedidos que aún no están en "<?php echo htmlspecialchars($etapaFinal); ?>"</p>
            </div>

            <div class="dash_card <?php echo $pedidosConObservaciones > 0 ? 'dash_warning' : ''; ?>">
                <p class="dash_label">Pedidos con observaciones</p>
                <p class="dash_value"><?php echo (int) $pedidosConObservaciones; ?></p>
                <p class="dash_note">Pendientes con algún problema, como piezas faltantes</p>
            </div>

            <?php if ($esAdmin) { ?>
                <!-- Solo administradores -->
                <div class="dash_card <?php echo $totalUsuariosPendientes > 0 ? 'dash_warning' : ''; ?>">
                    <p class="dash_label">Usuarios pendientes por verificar</p>
                    <p class="dash_value"><?php echo $totalUsuariosPendientes; ?></p>
                </div>

                <div class="dash_card">
                    <p class="dash_label">Ventas de <?php echo date("m/Y"); ?></p>
                    <p class="dash_value">$<?php echo number_format($ventasMes, 2); ?></p>
                    <p class="dash_note">Suma de los subtotales de los pedidos del mes</p>
                </div>
            <?php } ?>
        </div>
        <br>

        <!-- Paneles de detalle -->
        <div class="dash_grid_panels">

            <!-- Pedidos por etapa -->
            <div class="dash_card">
                <h3 class="dash_panel_title">Pedidos por etapa</h3>
                <?php if (empty($queryEtapas)) { ?>
                    <p class="dash_empty">Aún no hay pedidos registrados.</p>
                <?php } else {
                    foreach ($queryEtapas as $fila) {
                        $nombreEtapa = $fila["etapa"] != "" ? $fila["etapa"] : "Sin etapa";
                        $ancho = $maxPedidosEtapa > 0 ? round(($fila["total"] / $maxPedidosEtapa) * 100) : 0;
                        ?>
                        <div class="dash_bar_row">
                            <div class="dash_bar_header">
                                <span><?php echo htmlspecialchars($nombreEtapa); ?></span>
                                <b><?php echo (int) $fila["total"]; ?></b>
                            </div>
                            <div class="dash_bar_track">
                                <div class="dash_bar_fill <?php echo $fila["etapa"] == $etapaFinal ? 'dash_done' : ''; ?>"
                                    style="width: <?php echo $ancho; ?>%"></div>
                            </div>
                        </div>
                    <?php }
                } ?>
            </div>

            <!-- Productos más pedidos -->
            <div class="dash_card">
                <h3 class="dash_panel_title">Productos más pedidos</h3>
                <?php if (empty($topProductos)) { ?>
                    <p class="dash_empty">Aún no hay productos pedidos.</p>
                <?php } else {
                    foreach ($topProductos as $fila) {
                        $ancho = $maxTopProducto > 0 ? round(($fila["total"] / $maxTopProducto) * 100) : 0;
                        ?>
                        <div class="dash_bar_row">
                            <div class="dash_bar_header">
                                <span><?php echo htmlspecialchars($fila["nombre_producto"]); ?></span>
                                <b><?php echo (int) $fila["total"]; ?> pzas.</b>
                            </div>
                            <div class="dash_bar_track">
                                <div class="dash_bar_fill" style="width: <?php echo $ancho; ?>%"></div>
                            </div>
                        </div>
                    <?php }
                } ?>
            </div>

            <?php if ($esAdmin) { ?>
                <!-- Usuarios por verificar (solo administradores) -->
                <div class="dash_card <?php echo $totalUsuariosPendientes > 0 ? 'dash_warning' : ''; ?>">
                    <h3 class="dash_panel_title">Usuarios por verificar</h3>
                    <?php if ($totalUsuariosPendientes == 0) { ?>
                        <p class="dash_empty">Todos los usuarios están verificados.</p>
                    <?php } else { ?>
                        <ul class="dash_list">
                            <?php foreach (array_slice($usuariosPendientes, 0, 5) as $fila) { ?>
                                <li><?php echo htmlspecialchars($fila["email"]); ?></li>
                            <?php } ?>
                        </ul>
                        <?php if ($totalUsuariosPendientes > 5) { ?>
                            <p class="dash_note">Y <?php echo $totalUsuariosPendientes - 5; ?> más...</p>
                        <?php } ?>
                        <a class="dash_link" href="usuarios.php">Ir a verificar usuarios</a>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
        <br>

        <!-- Últimos movimientos de aluminio -->
        <div class="dash_card">
            <h3 class="dash_panel_title">Últimos movimientos de aluminio</h3>
            <?php if (empty($ultimosMovimientos)) { ?>
                <p class="dash_empty">Aún no hay movimientos registrados.</p>
            <?php } else { ?>
                <div class="dash_table_wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th class="columnas">Fecha</th>
                                <th class="columnas">Tipo</th>
                                <th class="columnas">Existencia (kg)</th>
                                <th class="columnas">Descripción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ultimosMovimientos as $fila) {
                                ?>
                                <tr>
                                    <td><?php echo date("d/m/Y H:i", strtotime($fila["fecha"])); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($fila["tipo"]); ?>
                                    </td>
                                    <td><?php echo number_format($fila["cantidad_kg"], 2); ?></td>
                                    <td><?php echo htmlspecialchars(mb_strimwidth($fila["descripcion"], 0, 90, "...")); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>
</body>
<script>
    function pintarTipo() {
        const filas = document.querySelectorAll("table tr");
        filas.forEach(fila => {
            const celdas = fila.querySelectorAll("td");
            celdas.forEach(celda => {
                if (celda.textContent.trim() === "Entrada") {
                    celda.style.backgroundColor = "#2F6842";
                    celda.style.color = "white";
                } else if (celda.textContent.trim() === "Salida") {
                    celda.style.backgroundColor = "#c0392b";
                    celda.style.color = "white";
                } else if (celda.textContent.trim() === "Retorno") {
                    celda.style.backgroundColor = "#2874a6";
                    celda.style.color = "white";
                }
            });
        });
    }

    pintarTipo();
</script>