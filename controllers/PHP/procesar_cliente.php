<?php
include("../../config/connection.php");
include('../../helpers/utils.php');
include("../../helpers/singleton_connection.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST)) {

    $fecha = ObtenerFecha();
    $nombre = isset($_POST['nombre']) ? trim($_POST['nombre']) : '';
    $rfc = isset($_POST['rfc']) ? trim($_POST['rfc']) : '';
    $correo = isset($_POST['correo']) ? trim($_POST['correo']) : '';
    $telefono = isset($_POST['telefono']) ? trim($_POST['telefono']) : '';
    $tipo_cliente = 'empresa';

    $db = Database::getDatabase();
    $verificarNombre = $db->doQuery("SELECT nombre FROM empresas WHERE nombre = ? LIMIT 1", [$nombre]);
    if (isset($verificarNombre[0]["nombre"])) {
        echo json_encode(["RESULT" => "name_in_use"]);
        exit();
    }

    $tieneArroba = false;    
    $terminaEnCom = str_ends_with($correo, ".com");

    for ($i = 0; $i < strlen($correo); $i++) {
        if ($correo[$i] == '@') {
            $tieneArroba = true;
            break;
        }
    }

    if (!$tieneArroba || !$terminaEnCom) {
        echo json_encode(["RESULT" => "invalid_email"]);
        exit();
    }
    $telefonoCorrecto = true;

    $telefonoCorrecto = ctype_digit($telefono); // Comprobar si todos los caracteres son digitos

    if (strlen($telefono) < 9 || strlen($telefono) > 15)
        $telefonoCorrecto = false;

    if (!$telefonoCorrecto) {
        echo json_encode(["RESULT" => "invalid_phone"]);
        exit();
    }
    if ((strlen($rfc) < 12 || strlen($rfc) > 13) && strlen($rfc) != 0) {
        echo json_encode(["RESULT" => "invalid_rfc"]);
        exit();
    }

    try {
        $stmt_clientes = $conexion->prepare(
            'INSERT INTO clientes(tipo_cliente, fecha)
    VALUES (?, ?)'
        );
        $stmt_clientes->bind_param("ss", $tipo_cliente, $fecha);
        $stmt_clientes->execute();

        $obtenerUltimoId = $conexion->query("SELECT id_cliente FROM clientes ORDER BY fecha DESC LIMIT 0,1");
        $IdCliente = $obtenerUltimoId->fetch_assoc();

        $stmt_empresa = $conexion->prepare(
            'INSERT INTO empresas(id_cliente, nombre, rfc, correo, telefono)
    VALUES (?, ?, ?, ?, ?)'
        );
        $stmt_empresa->bind_param("issss", $IdCliente['id_cliente'], $nombre, $rfc, $correo, $telefono);
        $stmt_empresa->execute();
        echo json_encode(["RESULT" => "success"]);
        exit();
    } catch (mysqli_sql_exception $e) {
        echo json_encode([
            "RESULT" => "error",
            "log" => $e->getMessage()
        ]);
        exit();
    }
} else
    header("Location: ../../HTML/clientes.php");
?>