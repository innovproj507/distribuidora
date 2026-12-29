<?php
/**
 * Aviso (nunca bloquea) "Ya existe algo parecido" al crear un producto. Incluir después del formulario.
 * $urlProducto: '/m/productos/' o '/inventario/'. $trasFila: poner la lista después del contenedor del campo.
 */
?>
<script>
(function () {
    const campo = document.querySelector('form input[name="nombre"]');
    if (!campo) return;
    const form = campo.form;
    const urlProducto = <?= json_encode($urlProducto) ?>;
    const caja = document.createElement('div');
    caja.style.cssText = 'display:none; background:#fffbeb; border:1px solid #fde68a; border-radius:12px; padding:10px 12px; margin:0 0 12px; font-size:13px';
    (<?= !empty($trasFila) ? 'campo.parentElement' : 'campo' ?>).insertAdjacentElement('afterend', caja);

    let revisado = null; // { nombre, lista }
    let ocupado = false;

    function pintar(lista) {
        caja.textContent = '';
        caja.style.display = lista.length ? 'block' : 'none';
        if (!lista.length) return;
        const titulo = document.createElement('p');
        titulo.style.cssText = 'font-weight:700; color:#92400e; margin-bottom:6px';
        titulo.textContent = 'Ya existe algo parecido. ¿Es uno de estos?';
        caja.appendChild(titulo);
        lista.forEach(function (p) {
            const a = document.createElement('a');
            a.href = urlProducto + Number(p.producto_id);
            a.target = '_blank';
            a.style.cssText = 'display:block; padding:4px 0; color:#0369a1; text-decoration:underline';
            a.textContent = p.nombre + ' · ' + p.codigo + ' · hay ' + Number(p.existencia).toLocaleString('en-US', { maximumFractionDigits: 2 });
            caja.appendChild(a);
        });
    }

    async function revisar() {
        const nombre = campo.value.trim();
        if (revisado && revisado.nombre === nombre) { pintar(revisado.lista); return revisado; }
        let lista = [];
        if (nombre) {
            const corte = new AbortController();
            const reloj = setTimeout(function () { corte.abort(); }, 6000);
            try {
                const r = await fetch('/api/inventario/parecidos?nombre=' + encodeURIComponent(nombre), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: corte.signal });
                if (!r.ok) throw new Error('sin respuesta');
                lista = (await r.json()).productos || [];
            } catch (e) {
                return { nombre: nombre, lista: [] }; // sin red o sin permiso: se deja crear
            } finally {
                clearTimeout(reloj);
            }
        }
        const r = { nombre: nombre, lista: lista };
        if (campo.value.trim() === nombre) { revisado = r; pintar(lista); }
        return r;
    }

    campo.addEventListener('blur', revisar);
    campo.addEventListener('input', function () {
        if (revisado && revisado.nombre !== campo.value.trim()) pintar([]);
    });

    // En captura y sobre document: corre antes que el onsubmit del formulario (aviso de costo)
    document.addEventListener('submit', async function (ev) {
        if (ev.target !== form) return;
        const nombre = campo.value.trim();
        if (form.dataset.parecidosOk === nombre) return;
        if (revisado && revisado.nombre === nombre && !revisado.lista.length) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        if (ocupado) return;
        ocupado = true;
        const boton = ev.submitter;
        const r = await revisar();
        const seguir = !r.lista.length || await Dialogo.confirmar('Ya existe algo parecido:\n\n'
            + r.lista.map(function (p) { return '• ' + p.nombre; }).join('\n') + '\n\n¿Crear uno nuevo de todos modos?', { ok: 'Sí, crear nuevo', peligro: false });
        ocupado = false;
        if (!seguir || campo.value.trim() !== nombre) return;
        form.dataset.parecidosOk = nombre;
        setTimeout(function () { form.requestSubmit(boton || undefined); }, 0);
    }, true);
})();
</script>
