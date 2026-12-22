<?php
include("../config/connection.php");
include("../assets/HTML/layout.php");

if ($isAdmin[0]["rol"] == 1) {
?>

<head>
    <title> Agregar clientes </title>

<body>
    <div class="container">
        <h1> Agregar cliente </h1>
        <br><br>

        <form id="newClientForm" method="post" action="">
            <div class="center_items">
                <label> Nombre</label>
                <input type="text" name="nombre" required>
                <label class="wrong_login" for="" id="wrongName" hidden></label>
                <!-- Peso de la pieza -->
                <label> RFC </label>
                <input type="text" name="rfc">
                <label class="wrong_login" for="" id="wrongRFC" hidden></label>
                <!-- RFC del cliente -->
                <label> Correo </label>
                <input type="text" name="correo" required>
                <label class="wrong_login" for="" id="wrongEmail" hidden></label>
                <label> Teléfono </label>
                <input type="text" name="telefono" required>
                <label class="wrong_login" for="" id="wrongPhone" hidden></label>
                <button class="button" type="submit"> Agregar </button>
            </div>
        </form>
    </div>
</body>

<script>
    const wrongPhone = document.getElementById('wrongPhone');
    const wrongEmail = document.getElementById('wrongEmail');
    const wrongRFC = document.getElementById('wrongRFC');
    const wrongName = document.getElementById('wrongName');

    document.getElementById("newClientForm").addEventListener("submit", async (e) => {
        wrongPhone.hidden = true;
        wrongEmail.hidden = true;
        wrongRFC.hidden = true;
        wrongName.hidden = true;
        e.preventDefault();
        formData = new FormData((e).target);

        const response = await fetch("../controllers/PHP/procesar_cliente.php", {
            method : "POST",
            body : formData
        });
        const result = await response.json();
        switch (result.RESULT) {
            case "name_in_use":
                wrongName.textContent = "Este nombre ya está en uso"
                wrongName.hidden = false;
                break;
            case "invalid_phone":
                wrongPhone.textContent = "Teléfono inválido"
                wrongPhone.hidden = false;
                break;
            case "invalid_rfc":
                wrongRFC.textContent = "RFC inválido"
                wrongRFC.hidden = false;
                break;
            case "invalid_email":
                wrongEmail.textContent = "Correo inválido"
                wrongEmail.hidden = false;
                break;
            case "error":
                alert("Algo salió mal.");
                console.log(result.log);
                break;
            case "success":
                alert("Cliente agregado correctamente.")
                window.location.href = "clientes.php";
                break;
        }
    });

</script>

<?php } else { ?>
    <head>
        <title> Agregar Clientes </title>
    </head>
    <div class="container">
        <div class="center_items">

            <head>
                <title> Sin acceso </title>
            </head>
                <div class="center_items">
                    <h2>No tienes permisos para entrar a esta página</h2>
                    <br>
                    <p><b>Consulta con el administrador o el personal de soporte para ayudarte.</b></p>
                </div>
        </div>
    </div>
<?php }?>