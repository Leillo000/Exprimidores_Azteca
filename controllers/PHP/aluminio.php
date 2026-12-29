<?php
include("../../helpers/singleton_connection.php");
$db = Database::getDatabase();

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $aluminio = $db->doQuery("SELECT cantidad_kg FROM stock_aluminio ORDER BY id_stock DESC LIMIT 1", []);
    if(empty($aluminio[0]["cantidad_kg"])) {
        echo json_encode(["RESULT" => "error", "amount" => 0]);
        http_response_code(404);
        exit();
    }
    echo json_encode(["RESULT" => "success", "amount" => $aluminio[0]["cantidad_kg"]]);
    exit();
}

?>