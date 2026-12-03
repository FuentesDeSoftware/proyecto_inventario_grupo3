/* ===== INICIO: Código hecho por Jenisse ===== */
// Validación en pantalla del formulario de salidas.
// El backend (app/core/Inventario.php) vuelve a validar todo: esto solo evita errores al usuario.
(function () {
    const form = document.getElementById('form-salida');
    if (!form) return;

    const selProducto = document.getElementById('producto_id');
    const selTipo = document.getElementById('tipo');
    const inpCantidad = document.getElementById('cantidad');
    const inpObs = document.getElementById('observacion');
    const btn = document.getElementById('btn-registrar');
    const infoStock = document.getElementById('info-stock');
    const errorCantidad = document.getElementById('error-cantidad');
    const aviso = document.getElementById('aviso-stock');

    function productoSeleccionado() {
        const op = selProducto.selectedOptions[0];
        if (!op || !op.value) return null;
        return {
            nombre: op.dataset.nombre,
            stock: parseInt(op.dataset.stock, 10),
            minimo: parseInt(op.dataset.minimo, 10),
        };
    }

    function mostrarAviso(texto) {
        aviso.textContent = texto;
        aviso.classList.toggle('d-none', !texto);
    }

    // Devuelve true si el formulario se puede enviar.
    function validar() {
        const p = productoSeleccionado();
        const texto = inpCantidad.value.trim();
        const cantidad = Number(texto);
        let error = '';

        if (p) {
            inpCantidad.max = p.stock;
            infoStock.textContent = `Disponible: ${p.stock} · Stock mínimo: ${p.minimo}`;
        } else {
            inpCantidad.removeAttribute('max');
            infoStock.textContent = 'Selecciona un producto para ver su stock.';
        }

        if (texto !== '') {
            if (!Number.isInteger(cantidad) || cantidad < 1) {
                error = 'La cantidad debe ser un número entero mayor que cero.';
            } else if (p && cantidad > p.stock) {
                error = `La salida no puede superar el stock actual (${p.stock} unidades).`;
            }
        }
        errorCantidad.textContent = error;
        inpCantidad.classList.toggle('is-invalid', error !== '');

        // Aviso (no bloquea) si el producto quedará en el mínimo o por debajo.
        mostrarAviso('');
        if (p && !error && texto !== '') {
            const restante = p.stock - cantidad;
            if (restante === 0) {
                mostrarAviso(`⚠ Con esta salida «${p.nombre}» quedará AGOTADO.`);
            } else if (restante < p.minimo) {
                mostrarAviso(`⚠ Con esta salida «${p.nombre}» quedará en ${restante}, por debajo del stock mínimo (${p.minimo}).`);
            } else if (restante === p.minimo) {
                mostrarAviso(`⚠ Con esta salida «${p.nombre}» quedará en ${restante}, justo en el stock mínimo.`);
            }
        }

        // El motivo del retiro siempre es obligatorio.
        if (inpObs.value.trim() !== '') inpObs.classList.remove('is-invalid');

        const completo = p !== null && texto !== '' && error === '';
        btn.disabled = !completo;
        return completo;
    }

    [selProducto, selTipo, inpCantidad, inpObs].forEach(function (el) {
        el.addEventListener('input', validar);
        el.addEventListener('change', validar);
    });

    // ---- Ventana de confirmación (modal de Bootstrap, sin confirm() del navegador) ----
    const modal = document.getElementById('modal-retiro');
    const btnConfirmar = document.getElementById('btn-confirmar-retiro');

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        const valido = validar();
        const faltaObs = inpObs.value.trim() === '';
        inpObs.classList.toggle('is-invalid', faltaObs);
        if (!valido || faltaObs) return;

        const p = productoSeleccionado();
        const cantidad = parseInt(inpCantidad.value, 10);
        document.getElementById('retiro-producto').textContent = p.nombre;
        document.getElementById('retiro-tipo').textContent = selTipo.selectedOptions[0].textContent.trim();
        document.getElementById('retiro-cantidad').textContent = cantidad;
        document.getElementById('retiro-stock').textContent = `${p.stock} → ${p.stock - cantidad}`;
        document.getElementById('retiro-motivo').textContent = inpObs.value.trim();
        const avisoModal = document.getElementById('retiro-aviso');
        avisoModal.textContent = aviso.textContent;
        avisoModal.classList.toggle('d-none', aviso.classList.contains('d-none'));
        btnConfirmar.disabled = false;
        btnConfirmar.innerHTML = '<i class="bi bi-check-lg me-1"></i>Confirmar retiro';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });

    btnConfirmar.addEventListener('click', function () {
        if (!validar()) {
            bootstrap.Modal.getOrCreateInstance(modal).hide();
            return;
        }
        // Evita registrar dos veces con doble clic.
        btnConfirmar.disabled = true;
        btnConfirmar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Registrando…';
        form.submit();
    });

    validar();
})();
/* ===== FIN: Código hecho por Jenisse ===== */
