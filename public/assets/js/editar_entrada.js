
/* ===== MÓDULO DE EDICIÓN DE ENTRADAS ===== */
(function () {
    const form = document.getElementById('form-editar-entrada');

    if (!form) return;

    const lista = document.getElementById('lista-productos');
    const btnAgregar = document.getElementById('btn-agregar-producto');
    const btnGuardar = document.getElementById('btn-registrar-entrada');
    const btnConfirmar = document.getElementById('btn-confirmar-entrada');
    const totalGeneral = document.getElementById('total-entrada');

    const modalElemento = document.getElementById('modal-confirmar-entrada');

    function formatoLempiras(valor) {
        return 'L ' + valor.toFixed(2);
    }

    function filas() {
        return Array.from(lista.querySelectorAll('.fila-producto'));
    }

    function actualizarBotones() {
        const todas = filas();

        todas.forEach(function (fila) {
            const btnQuitar = fila.querySelector('.btn-quitar');
            btnQuitar.disabled = todas.length === 1;
        });
    }

    function productoRepetido(selectActual) {
        const valor = selectActual.value;

        if (!valor) return false;

        return filas().some(function (fila) {
            const otroSelect = fila.querySelector('.producto-select');

            return otroSelect !== selectActual &&
                otroSelect.value === valor;
        });
    }

    function validarFila(fila) {
        const select = fila.querySelector('.producto-select');
        const cantidadInput = fila.querySelector('.cantidad-input');
        const precioInput = fila.querySelector('.precio-input');

        const cantidadTexto = cantidadInput.value.trim();
        const precioTexto = precioInput.value.trim();

        const cantidad = Number(cantidadTexto);
        const precio = Number(precioTexto);

        let valida = true;

        const productoValido =
            select.value !== '' &&
            !productoRepetido(select);

        select.classList.toggle('is-invalid', !productoValido);

        if (!productoValido) {
            valida = false;
        }

        const cantidadValida =
            cantidadTexto !== '' &&
            Number.isInteger(cantidad) &&
            cantidad >= 1;

        cantidadInput.classList.toggle(
            'is-invalid',
            !cantidadValida
        );

        if (!cantidadValida) {
            valida = false;
        }

        const precioValido =
            precioTexto !== '' &&
            Number.isFinite(precio) &&
            precio >= 0 &&
            precio <= 99999999.99 &&
            /^\d+(\.\d{1,2})?$/.test(precioTexto);

        precioInput.classList.toggle(
            'is-invalid',
            !precioValido
        );

        if (!precioValido) {
            valida = false;
        }

        const subtotal = valida
            ? cantidad * precio
            : 0;

        fila.querySelector('.subtotal').textContent =
            formatoLempiras(subtotal);

        return valida;
    }

    function validarFormulario() {
        let valido = true;
        let total = 0;

        filas().forEach(function (fila) {
            const filaValida = validarFila(fila);

            if (!filaValida) {
                valido = false;
            }

            const cantidad = Number(
                fila.querySelector('.cantidad-input').value
            );

            const precio = Number(
                fila.querySelector('.precio-input').value
            );

            if (
                filaValida &&
                Number.isFinite(cantidad * precio)
            ) {
                total += cantidad * precio;
            }
        });

        totalGeneral.textContent = formatoLempiras(total);

        return valido;
    }

    function agregarFila() {
        const original = filas()[0];
        const nueva = original.cloneNode(true);

        nueva.querySelector('.producto-select').value = '';
        nueva.querySelector('.cantidad-input').value = '';
        nueva.querySelector('.precio-input').value = '';

        nueva.querySelector('.subtotal').textContent = 'L 0.00';

        nueva.querySelectorAll('.is-invalid').forEach(function (campo) {
            campo.classList.remove('is-invalid');
        });

        lista.appendChild(nueva);

        actualizarBotones();
        validarFormulario();
    }

    // Agregar productos.
    btnAgregar.addEventListener('click', agregarFila);

    // Quitar productos.
    lista.addEventListener('click', function (evento) {
        const boton = evento.target.closest('.btn-quitar');

        if (!boton) return;

        if (filas().length > 1) {
            boton.closest('.fila-producto').remove();

            actualizarBotones();
            validarFormulario();
        }
    });

    // Detectar cambios en los productos.
    lista.addEventListener('change', function (evento) {
        if (evento.target.classList.contains('producto-select')) {
            const fila = evento.target.closest('.fila-producto');
            const opcion = evento.target.selectedOptions[0];

            const precio = fila.querySelector('.precio-input');

            if (
                evento.target.value &&
                opcion.dataset.precio !== undefined
            ) {
                precio.value = Number(opcion.dataset.precio).toFixed(2);
            }

            validarFormulario();
        }
    });

    // Recalcular cuando cambien cantidades o precios.
    lista.addEventListener('input', function () {
        validarFormulario();
    });

    // Validar y mostrar confirmación.
    form.addEventListener('submit', function (evento) {
        evento.preventDefault();

        if (!validarFormulario()) {
            alert('Revisa los productos, cantidades y precios antes de continuar.');
            return;
        }

        const proveedor = document.getElementById('proveedor_id');

        if (!proveedor.value) {
            alert('Debes seleccionar un proveedor.');
            return;
        }

        document.getElementById('confirmar-proveedor').textContent =
            proveedor.selectedOptions[0].textContent.trim();

        document.getElementById('confirmar-cantidad').textContent =
            filas().length;

        document.getElementById('confirmar-total').textContent =
            totalGeneral.textContent;

        btnConfirmar.disabled = false;

        bootstrap.Modal.getOrCreateInstance(modalElemento).show();
    });

    // Confirmar y enviar los cambios.
    btnConfirmar.addEventListener('click', function () {
        if (!validarFormulario()) return;

        btnConfirmar.disabled = true;
        btnGuardar.disabled = true;

        btnConfirmar.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';

        btnGuardar.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1"></span>Guardando...';

        form.submit();
    });

    actualizarBotones();
    validarFormulario();

})();
/* ===== FIN DEL MÓDULO DE EDICIÓN DE ENTRADAS ===== */
