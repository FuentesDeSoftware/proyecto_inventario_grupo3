
/* ===== MÓDULO DE ENTRADAS ===== */
(function () {
    const form = document.getElementById('form-entrada');
    if (!form) return;

    const lista = document.getElementById('lista-productos');
    const btnAgregar = document.getElementById('btn-agregar-producto');
    const btnRegistrar = document.getElementById('btn-registrar-entrada');
    const totalGeneral = document.getElementById('total-entrada');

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

        select.classList.toggle(
            'is-invalid',
            !select.value || productoRepetido(select)
        );

        if (!select.value || productoRepetido(select)) {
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

        if (!cantidadValida) valida = false;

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

        if (!precioValido) valida = false;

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

    btnAgregar.addEventListener('click', agregarFila);

    lista.addEventListener('click', function (evento) {
        const boton = evento.target.closest('.btn-quitar');

        if (!boton) return;

        if (filas().length > 1) {
            boton.closest('.fila-producto').remove();
            actualizarBotones();
            validarFormulario();
        }
    });

    lista.addEventListener('change', function (evento) {
        if (evento.target.classList.contains('producto-select')) {
            const fila = evento.target.closest('.fila-producto');
            const opcion = evento.target.selectedOptions[0];
            const precio = fila.querySelector('.precio-input');

            if (evento.target.value && opcion.dataset.precio !== undefined) {
                precio.value = Number(opcion.dataset.precio).toFixed(2);
            }

            validarFormulario();
        }
    });

    lista.addEventListener('input', function () {
        validarFormulario();
    });

    form.addEventListener('submit', function (evento) {
        if (!validarFormulario()) {
            evento.preventDefault();
            alert('Revisa los productos, cantidades y precios antes de continuar.');
            return;
        }

        if (!document.getElementById('proveedor_id').value) {
            evento.preventDefault();
            alert('Debes seleccionar un proveedor.');
            return;
        }

evento.preventDefault();

const proveedor = document.getElementById('proveedor_id');
const modal = document.getElementById('modal-confirmar-entrada');

document.getElementById('confirmar-proveedor').textContent =
    proveedor.selectedOptions[0].textContent.trim();

document.getElementById('confirmar-cantidad').textContent =
    filas().length;

document.getElementById('confirmar-total').textContent =
    totalGeneral.textContent;

const btnConfirmar = document.getElementById('btn-confirmar-entrada');

btnConfirmar.disabled = false;

bootstrap.Modal.getOrCreateInstance(modal).show();

        btnRegistrar.disabled = true;
        btnRegistrar.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1"></span>Registrando...';
    });
const btnConfirmar = document.getElementById('btn-confirmar-entrada');

btnConfirmar.addEventListener('click', function () {
    if (!validarFormulario()) return;

    btnConfirmar.disabled = true;
    btnConfirmar.innerHTML =
        '<span class="spinner-border spinner-border-sm me-1"></span>Registrando...';

    form.submit();
});
    actualizarBotones();
    validarFormulario();
})();
/* ===== FIN DEL MÓDULO DE ENTRADAS ===== */
/*hecho por Gerson Montes*/
