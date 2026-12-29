<?php // Aviso (no bloquea) cuando el costo por unidad es mayor que el precio de venta. Incluir solo con ver_costos(). ?>
<script>
// onsubmit="return avisoCostoMayor(event, costo, precio)": pregunta y, si acepta, reenvía una sola vez con el mismo botón
function avisoCostoMayor(ev, costo, precio) {
    const form = ev.target;
    if (form.dataset.costoOk === '1') return true;
    costo = parseFloat(costo) || 0;
    precio = parseFloat(precio) || 0;
    if (!(costo > 0 && precio > 0 && costo > precio)) return true;
    ev.preventDefault();
    const boton = ev.submitter;
    const din = n => '$' + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 4});
    Dialogo.confirmar('El costo (' + din(costo) + ') es mayor que el precio de venta (' + din(precio) + '). ¿Escribiste el costo de la caja o bulto en vez del de la unidad?\n\n¿Guardar así de todos modos?').then(si => {
        if (!si) return;
        form.dataset.costoOk = '1';
        form.requestSubmit(boton);
        form.dataset.costoOk = '';
    });
    return false;
}
</script>
