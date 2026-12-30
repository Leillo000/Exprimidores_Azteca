<?php
// Se inicia una sesion con la URL del usuario
include("../config/connection.php");
include("../helpers/singleton_connection.php");
include("../helpers/utils.php");
include("../controllers/PHP/control_paginas.php");

$db = Database::getDatabase();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST)) {

    $accion = $_POST['accion'] ?? '';

    switch ($accion) {
        case "agregar_producto":
            $cantidadPedida = isset($_POST['cantidad']) ? intval($_POST['cantidad']) : 0;
            $producto = isset($_POST['id_producto']) ? intval($_POST['id_producto']) : 0;
            if (!$cantidadPedida) {
                echo "<script>
            alert('Debes de seleccionar la cantidad.');
            window.location.href = '../HTML/tomar_pedido.php';
          </script>";
                exit();
            }
            $queryCarrito = $db->doQuery("SELECT id_producto, cantidad FROM carrito WHERE id_producto = ?", [$producto]);

            // Verificar si existe un producto ya un producto agregado en el carrito para poder acumularlo
            if (isset($queryCarrito[0]["cantidad"])) {
                $nuevaCantidad = intval($queryCarrito[0]['cantidad'] + $cantidadPedida);
                $db->doQuery("UPDATE carrito SET cantidad = ? WHERE id_producto = ?", [$nuevaCantidad, $producto]);
            } else {
                $db->doQuery("INSERT INTO carrito(id_producto, cantidad) VALUES (?, ?)", [$producto, $cantidadPedida]);
            }
            echo "<script>
            alert('Producto agregado.');
            window.location.href = '../HTML/tomar_pedido.php';
          </script>";
            exit();
            break;
        case "eliminar":
            $db->doQuery("DELETE FROM carrito WHERE id_carrito= ?", [$_POST['id_carrito']]);
            echo "<script>
            window.location.href = '../HTML/carrito.php';
          </script>";
            exit();
            break;
        case "finalizar":

            $cliente = isset($_POST['id_cliente']) ? intval($_POST['id_cliente']) : 0;
            $usarAluminioFundicion = isset($_POST['usarAluminio'])
                ? ($_POST['usarAluminio'] === 'on' ? 1 : intval($_POST['usarAluminio']))
                : 0;
            $fecha = ObtenerFecha();
            $etapa = 'Fundición';
            $tipo_observacion = 'Ninguna';
            $aluminioFundicion = $db->doQuery("SELECT cantidad FROM stock_fundicion_total ORDER BY id_stock_fundicion DESC LIMIT 1");

            if ($usarAluminioFundicion != 1 && $usarAluminioFundicion != 0) {
                echo "<script>
            alert('Error de parámetros');
            window.location.href = '../HTML/tomar_pedido.php';
          </script>";
                exit();
            } else if ($usarAluminioFundicion == 1 && !isset($aluminioFundicion[0]["cantidad"])) {
                echo json_encode(["RESULT" => "not_registers_foundry"]);
                exit();
            }

            $verificarCarrito = $db->doQuery("SELECT id_carrito FROM carrito LIMIT 1");
            if (!isset($verificarCarrito[0]["id_carrito"])) {
                echo json_encode(["RESULT" => "not_products_selected"]);
                exit();
            }

            //===== VERIFICAR SI HAY SUFICIENTE ALUMINIO =====

            // 1) Se obtiene el total de aluminio que se requiere para concretar el pedido

            $verificar_aluminio = $conexion->query('SELECT id_producto, cantidad FROM carrito');
            $total_aluminio_pedido_kg = 0;
            while ($productos = $verificar_aluminio->fetch_assoc()) {

                $stmt = $conexion->prepare('SELECT peso FROM productos WHERE id_producto= ?');
                $stmt->bind_param('i', $productos['id_producto']);
                $stmt->execute();
                $res_peso = $stmt->get_result();
                $peso_u = $res_peso->fetch_assoc();
                $stmt->reset();
                // Obtiene el total de aluminio del pedido, multiplicando el peso unitario por la cantidad del producto pedido
                $total_aluminio_pedido_kg += (intval($peso_u['peso']) * intval($productos['cantidad'])) / 1000;
            }

            // Se considera la merma de aluminio
            $total_aluminio_pedido_kg += ($total_aluminio_pedido_kg * 0.1);

            // 2) Se obtiene el ultimo registro de aluminio, es decir, el aluminio actual
            $stockActual = $db->doQuery("SELECT cantidad_kg FROM stock_aluminio ORDER BY id_stock DESC LIMIT 1"); // Es más eficiente ordenar por su índice

            // 3) VERIFICAR si hay stock necesario para poder realizar el pedido

            if (isset($stockActual[0]["cantidad_kg"])) { // Asegurarse de que almenos haya un registro de aluminio
                if ($stockActual[0]["cantidad_kg"] < $total_aluminio_pedido_kg) {
                    echo json_encode(["RESULT" => "not_enough_aluminum"]);
                    exit();
                }
                $resultado_aluminio = $stockActual[0]["cantidad_kg"] - $total_aluminio_pedido_kg;
            } else {
                echo json_encode(["RESULT" => "not_registers_aluminum"]);
                exit();
            }

            // ===== SI EL PEDIDO CUMPLE CON LAS ANTERIORES CONDICIONES, ENTONCES EL PEDIDO PUEDE PROCEDER Y REALIZARSE =====
            $db->doQuery("INSERT INTO pedidos(id_cliente, fecha, etapa, tipo_observacion, pesaje_total)
            VALUES (?, ?, ?, ?, ?)", [$cliente, $fecha, $etapa, $tipo_observacion, $total_aluminio_pedido_kg]);

            // Se obtiene el ID del último pedido para introducirlo en detalles_pedido
            $pedidoData = $db->doQuery("SELECT id_pedido FROM pedidos ORDER BY id_pedido DESC LIMIT 1");
            if ($pedidoData)
                $pedido = $pedidoData[0]["id_pedido"];
            else {
                echo json_encode(["RESULT" => "error"]);
                exit();
            }

            // Se prepara la inserción a la base de datos de detalles pedido
            $stmt_4 = $conexion->prepare('INSERT INTO detalles_pedidos(id_pedido, id_producto, cantidad, subtotal) 
            VALUES (?, ?, ?, ?)');


            // Se crea una consulta para pasar los datos del carrito a detalles_pedido
            $procesarCarrito = $conexion->query('SELECT id_producto, cantidad FROM carrito');

            while ($carrito = $procesarCarrito->fetch_assoc()) {

                // Se obtiene el precio unitario de cada pedido para saber el subtotal de cada producto
                $stmt_1 = $conexion->prepare('SELECT precio_unitario FROM productos WHERE id_producto = ?');
                $stmt_1->bind_param('i', $carrito['id_producto']);
                $stmt_1->execute();

                $resultado_precio_u = $stmt_1->get_result();
                $precio_unitario = $resultado_precio_u->fetch_assoc();
                $subtotal = intval($carrito['cantidad']) * floatval($precio_unitario['precio_unitario']);
                // Agregar los productos a detalles del producto
                $stmt_4->bind_param
                (
                    'iiid',
                    $pedido,
                    $carrito['id_producto'],
                    $carrito['cantidad'],
                    $subtotal
                );
                $stmt_4->execute();
                $stmt_4->reset(); // Limpia los parámetros de bindparam
            }
            $obtenerCliente = $db->doQuery("SELECT nombre FROM empresas WHERE id_cliente = ?", [$cliente]);

            $tipo = "Salida";
            $descripcion = "Salida de " . (string) $total_aluminio_pedido_kg . "kg de aluminio en el pedido No. " . (string) $pedidoData[0]['id_pedido'] . " del cliente " . $obtenerCliente[0]['nombre'];
            // ===== RESTAR EL STOCK DE ALUMINIO =====
            $db->doQuery("INSERT INTO stock_aluminio(cantidad_kg, fecha, tipo, descripcion) VALUES(?, ?, ?, ?)", [$resultado_aluminio, $fecha, $tipo, $descripcion]);

            /* 
            El aluminio de salida es el aluminio que se le va a restar al de fundición. Si el aluminio que está
            en fundición es menor o igual al pedido, entonces es igual al aluminio que está en fundición para así
            obtener 0kg y no un número negativo.
            */
            $aluminioSalida = 0;
            // Registrar el movimiento en el stock del aluminio en fundicion
            if ($usarAluminioFundicion == 1) {

                // El aluminio de salida es igual al requerido si supera o es igual que el total que está en el carrito
                $aluminioSalida = $aluminioFundicion[0]["cantidad"] <= $total_aluminio_pedido_kg ? $aluminioFundicion[0]["cantidad"] : $total_aluminio_pedido_kg;

                // Diferencia entre el aluminio pedido y el stock en fundicion
                $aluminioFundicion[0]["cantidad"] -= $total_aluminio_pedido_kg;
                $aluminioFundicion[0]["cantidad"] = $aluminioFundicion[0]["cantidad"] < 0 ? 0 : $aluminioFundicion[0]["cantidad"];
                /*
                El registro solo se verá reflejado dentro de una tabla de registros en fundición. El registro global se ve dentro
                de los movimientos del aluminio global.
                */
                $descripcion = "Salida de " . (string) $aluminioSalida . "kg del carrito, del pedido No." . (string) $pedidoData[0]['id_pedido'];
                $db->doQuery("INSERT INTO stock_fundicion(id_pedido, tipo, descripcion, fecha, cantidad) VALUES(?, ?, ?, ?, ?)", [$pedidoData[0]['id_pedido'], "Salida", $descripcion, $fecha, $aluminioSalida]);
                $idFundicion = $db->doQuery("SELECT id_fundicion FROM stock_fundicion ORDER BY id_fundicion DESC LIMIT 1");
                $db->doQuery("INSERT INTO stock_fundicion_total(id_fundicion, cantidad) VALUES(?, ?)", [$idFundicion[0]["id_fundicion"], $aluminioFundicion[0]["cantidad"]]);
            }
            $borrar_carrito = $conexion->query('DELETE FROM carrito');
            echo json_encode(["RESULT" => "success_request"]);
            // Agregar un mensaje de finalizado que lo mande de nuevo a tomar_pedido.php que confirme este
            exit();
            break;
        default:
            echo json_encode(["RESULT" => "invalid_action"]);
            break;
    }
} else {
    echo json_encode(["RESULT" => "invalid_method"]);
}
?>