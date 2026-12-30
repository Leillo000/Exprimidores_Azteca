// Abrir cuadro de dialogo

const btnOpenDialog = document.querySelector('#btnOpenDialog');
const Dialog = document.querySelector('Dialog');
const btnCloseDialog = document.querySelector('#btnCloseDialog');

// Agregamos un evento al darle click a esta parte del documento
btnOpenDialog.addEventListener('click', () => {
    Dialog.showModal();
})

btnCloseDialog.addEventListener('click', () => {
    Dialog.close();
})

async function confirmarPedido() {
    const respuesta = await fetch("../controllers/PHP/aluminio.php", {
        method:"GET"
    });
    if (respuesta.ok) {
        const data = await respuesta.json();
        if(data.RESULT === "error") {
            alert("No existen registros de aluminio");
            return false;
        }
        if (data.amount < 100) {
            if (!confirm("La cantidad de aluminio en stock es menor a 100 kg, ¿desea continuar?\nCuenta con " + data.amount + " kg de aluminio"
            )) return false;
        }
        console.log(data.RESULT);
        return true;
    } else {
        alert('¡Algo salió mal!, revisa si el servidor está activo');
        return false;
    }
}

document.getElementById('formFinalizarPedido').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formulario = e.target;
    if (!(await confirmarPedido())) return

    const form = new FormData(formulario);
    const peticion = await fetch("../controllers/procesar_carrito.php", {
        method: "POST",
        body: form
    });
    
    const respuesta = await peticion.json();
    switch (respuesta.RESULT){
        case "success_request":
            alert("Pedido realizado con éxito.");
            window.location.href = "pedidos.php"
            break;
        case "not_products_selected":
            alert("Debes seleccionar al menos 1 producto.");
            break;
        case "not_registers_aluminum":
            alert("No existen registros de aluminio en stock.");
            break;
        case "not_registers_foundry":
            alert("No existen registros de fundición.");
            break;
        case "not_enough_aluminum":
            alert("No cuenta con suficiente aluminio.");
            break;
        case "error":
            alert("Algo salió mal en la realización del pedido.");
            break;
    }
})
