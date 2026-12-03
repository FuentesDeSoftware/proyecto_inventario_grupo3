/* ===== INICIO: Código hecho por Jenisse ===== */
// Carrito de la pantalla de ventas. El backend (app/core/Ventas.php) vuelve a validar
// stock, cantidades, precios y efectivo: esto solo ayuda al usuario en pantalla.
(function () {
    const form = document.getElementById('form-venta');
    if (!form) return;

    const ISV = 0.15; // Honduras: ISV 15% incluido en el precio
    const inpBuscar = document.getElementById('buscar-producto');
    const listaSugerencias = document.getElementById('sugerencias');
    const inpCantidadAgregar = document.getElementById('cantidad-agregar');
    const btnAgregar = document.getElementById('btn-agregar');
    const errorAgregar = document.getElementById('error-agregar');
    const cuerpo = document.getElementById('carrito');
    const filaVacia = document.getElementById('carrito-vacio');
    const ocultos = document.getElementById('items-ocultos');
    const inpEfectivo = document.getElementById('efectivo');
    const inpRtn = document.getElementById('rtn');
    const inpCliente = document.getElementById('cliente');
    const errorEfectivo = document.getElementById('error-efectivo');
    const avisos = document.getElementById('avisos-stock');
    const btnCobrar = document.getElementById('btn-cobrar');

    // Catálogo de productos activos con stock (viene de ventas.php en data-catalogo).
    const catalogo = {};
    for (const p of JSON.parse(inpBuscar.dataset.catalogo || '[]')) {
        catalogo[String(p.id)] = { ...p, id: String(p.id) };
    }

    // carrito: { producto_id: cantidad }, en el orden en que se agregó
    const carrito = new Map();
    // Último cálculo de totales (lo usa la ventana de confirmación).
    let resumen = { total: 0, sinIsv: 0, isv: 0, conTarjeta: false, efectivo: 0, cambio: 0, mensajes: [] };
    const metodoPago = () => (form.querySelector('input[name="metodo_pago"]:checked') || {}).value || 'efectivo';

    const dinero = (n) => 'L ' + n.toLocaleString('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const escapar = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function agregar(id, cantidad) {
        errorAgregar.textContent = '';
        const p = catalogo[id];
        if (!p) {
            errorAgregar.textContent = 'Producto no encontrado o sin existencias.';
            return;
        }
        if (!Number.isInteger(cantidad) || cantidad < 1) {
            errorAgregar.textContent = 'La cantidad debe ser un número entero mayor que cero.';
            return;
        }
        const nueva = (carrito.get(id) || 0) + cantidad;
        if (nueva > p.stock) {
            errorAgregar.textContent = `No puedes agregar más: solo hay ${p.stock} unidades de «${p.nombre}» (en el carrito: ${carrito.get(id) || 0}).`;
            return;
        }
        carrito.set(id, nueva);
        dibujar();
    }

    function dibujar() {
        cuerpo.querySelectorAll('tr[data-id]').forEach((tr) => tr.remove());
        filaVacia.classList.toggle('d-none', carrito.size > 0);

        for (const [id, cantidad] of carrito) {
            const p = catalogo[id];
            const tr = document.createElement('tr');
            tr.dataset.id = id;
            tr.innerHTML = `
                <td class="codigo-barras small">${escapar(p.codigo)}</td>
                <td>${escapar(p.nombre)}<div class="small text-secondary">Disponible: ${p.stock}</div></td>
                <td class="text-end">${dinero(p.precio)}</td>
                <td>
                    <input type="number" class="form-control form-control-sm cantidad-linea" min="1" max="${p.stock}" step="1" value="${cantidad}">
                    <div class="invalid-feedback"></div>
                </td>
                <td class="text-end fw-semibold subtotal-linea"></td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger quitar" title="Quitar"><i class="bi bi-trash"></i></button></td>`;
            cuerpo.appendChild(tr);
        }
        recalcular();
    }

    // Recalcula subtotales, totales y validaciones; devuelve true si se puede cobrar.
    function recalcular() {
        let totalCentavos = 0;
        let hayErrores = false;
        const mensajes = [];
        ocultos.innerHTML = '';
        let i = 0;

        cuerpo.querySelectorAll('tr[data-id]').forEach((tr) => {
            const id = tr.dataset.id;
            const p = catalogo[id];
            const inp = tr.querySelector('.cantidad-linea');
            const fb = tr.querySelector('.invalid-feedback');
            const texto = inp.value.trim();
            const cantidad = Number(texto);
            let error = '';

            if (texto === '' || !Number.isInteger(cantidad) || cantidad < 1) {
                error = 'Cantidad entera mayor que cero.';
            } else if (cantidad > p.stock) {
                error = `Solo hay ${p.stock}.`;
            }
            inp.classList.toggle('is-invalid', error !== '');
            fb.textContent = error;

            if (error) {
                hayErrores = true;
                tr.querySelector('.subtotal-linea').textContent = '—';
                return;
            }
            carrito.set(id, cantidad);
            const subtotal = Math.round(p.precio * 100) * cantidad;
            totalCentavos += subtotal;
            tr.querySelector('.subtotal-linea').textContent = dinero(subtotal / 100);

            const restante = p.stock - cantidad;
            if (restante === 0) {
                mensajes.push(`«${p.nombre}» quedará AGOTADO.`);
            } else if (restante < p.minimo) {
                mensajes.push(`«${p.nombre}» quedará en ${restante}, por debajo del mínimo (${p.minimo}).`);
            } else if (restante === p.minimo) {
                mensajes.push(`«${p.nombre}» quedará en ${restante}, justo en el mínimo.`);
            }

            ocultos.insertAdjacentHTML('beforeend',
                `<input type="hidden" name="items[${i}][producto_id]" value="${escapar(id)}">` +
                `<input type="hidden" name="items[${i}][cantidad]" value="${cantidad}">`);
            i++;
        });

        const total = totalCentavos / 100;
        const sinIsv = Math.round(total / (1 + ISV) * 100) / 100;
        const isv = Math.round((total - sinIsv) * 100) / 100;
        document.getElementById('sin-isv').textContent = dinero(sinIsv);
        document.getElementById('isv').textContent = dinero(isv);
        document.getElementById('total').textContent = dinero(total);

        // Método de pago: con tarjeta se cobra el total exacto y no se pide efectivo.
        const conTarjeta = metodoPago() === 'tarjeta';
        document.querySelectorAll('.pago-efectivo').forEach((el) => el.classList.toggle('d-none', conTarjeta));
        document.querySelector('.pago-tarjeta').classList.toggle('d-none', !conTarjeta);
        document.getElementById('monto-tarjeta').textContent = dinero(total);
        inpEfectivo.required = !conTarjeta;

        // Efectivo y cambio
        const efectivoTexto = conTarjeta ? String(total) : inpEfectivo.value.trim();
        const efectivoCentavos = conTarjeta ? totalCentavos : Math.round(Number(efectivoTexto) * 100);
        let errorEf = '';
        if (!conTarjeta && carrito.size > 0 && efectivoTexto !== '' && (isNaN(efectivoCentavos) || efectivoCentavos < totalCentavos)) {
            errorEf = 'El efectivo no cubre el total.';
        }
        errorEfectivo.textContent = errorEf;
        inpEfectivo.classList.toggle('is-invalid', errorEf !== '');
        const cambio = efectivoTexto !== '' && !errorEf ? (efectivoCentavos - totalCentavos) / 100 : 0;
        document.getElementById('cambio').textContent = dinero(Math.max(cambio, 0));

        avisos.innerHTML = mensajes.length
            ? `<div class="alert alert-warning py-2 mb-0"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong>Alerta de stock:</strong><ul class="mb-0">${mensajes.map((m) => `<li>${escapar(m)}</li>`).join('')}</ul></div>`
            : '';

        const rtnValido = inpRtn.checkValidity();
        inpRtn.classList.toggle('is-invalid', !rtnValido);

        const puede = carrito.size > 0 && !hayErrores && efectivoTexto !== '' && !errorEf && totalCentavos > 0 && rtnValido;
        btnCobrar.disabled = !puede;
        resumen = { total, sinIsv, isv, conTarjeta, efectivo: efectivoCentavos / 100, cambio: Math.max(cambio, 0), mensajes };
        return puede;
    }

    // ---- Buscador de productos con sugerencias mientras se escribe ----
    let seleccionado = null;   // id del producto elegido en el buscador
    let resultados = [];       // productos que coinciden con lo escrito
    let indiceActivo = -1;     // sugerencia marcada con las flechas

    // Minúsculas y sin tildes, para que "raton" encuentre "Ratón".
    const normalizar = (t) => String(t).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    // Resalta lo escrito dentro del nombre.
    function resaltar(texto, termino) {
        const i = normalizar(texto).indexOf(termino);
        if (!termino || i < 0) return escapar(texto);
        return escapar(texto.slice(0, i)) + '<mark>' + escapar(texto.slice(i, i + termino.length)) + '</mark>' +
               escapar(texto.slice(i + termino.length));
    }

    function cerrarSugerencias() {
        listaSugerencias.classList.add('d-none');
        inpBuscar.setAttribute('aria-expanded', 'false');
        indiceActivo = -1;
    }

    function mostrarSugerencias() {
        const termino = normalizar(inpBuscar.value.trim());
        seleccionado = null;
        if (!termino) {
            cerrarSugerencias();
            return;
        }
        resultados = Object.values(catalogo)
            .filter((p) => normalizar(p.nombre).includes(termino) || normalizar(p.codigo).includes(termino))
            .slice(0, 8);
        indiceActivo = resultados.length ? 0 : -1;

        listaSugerencias.innerHTML = resultados.length
            ? resultados.map((p, i) => {
                const enCarrito = carrito.get(p.id) || 0;
                const disponible = p.stock - enCarrito;
                return `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2${i === 0 ? ' activa' : ''}"
                                data-id="${escapar(p.id)}" role="option" ${disponible <= 0 ? 'disabled' : ''}>
                            <span>
                                <span class="fw-semibold">${resaltar(p.nombre, termino)}</span>
                                <span class="d-block small text-secondary codigo-barras">${resaltar(p.codigo, termino)}</span>
                            </span>
                            <span class="text-end text-nowrap">
                                <span class="d-block fw-semibold">${dinero(p.precio)}</span>
                                <span class="small ${disponible <= p.minimo ? 'text-danger' : 'text-secondary'}">
                                    Disp. ${disponible}${enCarrito ? ` (en carrito: ${enCarrito})` : ''}
                                </span>
                            </span>
                        </button>`;
            }).join('')
            : '<div class="list-group-item text-secondary small">No hay productos disponibles que coincidan.</div>';

        listaSugerencias.classList.remove('d-none');
        inpBuscar.setAttribute('aria-expanded', 'true');
    }

    function marcar(indice) {
        const items = listaSugerencias.querySelectorAll('[data-id]');
        if (!items.length) return;
        indiceActivo = (indice + items.length) % items.length;
        items.forEach((el, i) => el.classList.toggle('activa', i === indiceActivo));
        items[indiceActivo].scrollIntoView({ block: 'nearest' });
    }

    // Elige un producto: queda escrito en el buscador y el cursor pasa a la cantidad.
    function elegir(id) {
        const p = catalogo[id];
        if (!p) return;
        seleccionado = id;
        inpBuscar.value = p.nombre;
        errorAgregar.textContent = '';
        cerrarSugerencias();
        inpCantidadAgregar.focus();
        inpCantidadAgregar.select();
    }

    function agregarSeleccionado() {
        let id = seleccionado;
        // Si no se eligió de la lista pero lo escrito coincide con un solo producto, se usa ese.
        if (!id && resultados.length === 1 && inpBuscar.value.trim()) id = resultados[0].id;
        if (!id) {
            errorAgregar.textContent = 'Escribe y elige un producto de la lista.';
            inpBuscar.focus();
            return;
        }
        agregar(id, Number(inpCantidadAgregar.value));
        if (!errorAgregar.textContent) {
            seleccionado = null;
            resultados = [];
            inpBuscar.value = '';
            inpCantidadAgregar.value = 1;
            inpBuscar.focus();
        }
    }

    inpBuscar.addEventListener('input', mostrarSugerencias);
    inpBuscar.addEventListener('focus', () => { if (inpBuscar.value.trim() && !seleccionado) mostrarSugerencias(); });

    inpBuscar.addEventListener('keydown', (ev) => {
        const abierta = !listaSugerencias.classList.contains('d-none');
        if (ev.key === 'ArrowDown' && abierta) { ev.preventDefault(); marcar(indiceActivo + 1); }
        else if (ev.key === 'ArrowUp' && abierta) { ev.preventDefault(); marcar(indiceActivo - 1); }
        else if (ev.key === 'Escape') { cerrarSugerencias(); }
        else if (ev.key === 'Enter') {
            ev.preventDefault();
            const texto = normalizar(inpBuscar.value.trim());
            if (!texto) return;
            // Lector de código de barras: si el código coincide exacto, se agrega directo.
            const exacto = Object.values(catalogo).find((p) => normalizar(p.codigo) === texto);
            if (exacto) {
                seleccionado = exacto.id;
                cerrarSugerencias();
                agregarSeleccionado();
                return;
            }
            if (seleccionado) { agregarSeleccionado(); return; }
            const items = listaSugerencias.querySelectorAll('[data-id]:not([disabled])');
            if (abierta && items.length) {
                elegir((listaSugerencias.querySelectorAll('[data-id]')[indiceActivo] || items[0]).dataset.id);
            } else {
                errorAgregar.textContent = `No hay un producto disponible que coincida con «${inpBuscar.value.trim()}».`;
            }
        }
    });

    // mousedown (no click) para que el buscador no pierda el foco antes de elegir.
    listaSugerencias.addEventListener('mousedown', (ev) => {
        const item = ev.target.closest('[data-id]');
        if (!item || item.disabled) return;
        ev.preventDefault();
        elegir(item.dataset.id);
    });

    document.addEventListener('click', (ev) => {
        if (!ev.target.closest('#sugerencias') && ev.target !== inpBuscar) cerrarSugerencias();
    });

    inpCantidadAgregar.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter') { ev.preventDefault(); agregarSeleccionado(); }
    });

    // ---- Eventos ----
    btnAgregar.addEventListener('click', agregarSeleccionado);

    cuerpo.addEventListener('input', (ev) => {
        if (ev.target.classList.contains('cantidad-linea')) recalcular();
    });
    cuerpo.addEventListener('click', (ev) => {
        const btn = ev.target.closest('.quitar');
        if (!btn) return;
        carrito.delete(btn.closest('tr').dataset.id);
        dibujar();
    });
    inpEfectivo.addEventListener('input', recalcular);
    form.querySelectorAll('input[name="metodo_pago"]').forEach((r) => r.addEventListener('change', () => {
        recalcular();
        if (metodoPago() === 'efectivo') inpEfectivo.focus();
    }));
    inpRtn.addEventListener('input', recalcular);

    // ---- Ventana de confirmación del cobro (modal de Bootstrap, sin confirm() del navegador) ----
    const modalCobro = document.getElementById('modal-cobro');
    const btnConfirmar = document.getElementById('btn-confirmar-cobro');

    function mostrarConfirmacion() {
        document.getElementById('cobro-cliente').textContent = inpCliente.value.trim() || 'Consumidor Final';
        const rtn = inpRtn.value.replace(/[\s-]/g, '');
        document.getElementById('cobro-rtn').textContent = rtn
            ? `${rtn.slice(0, 4)}-${rtn.slice(4, 8)}-${rtn.slice(8)}` : 'Consumidor Final';
        document.getElementById('cobro-lineas').innerHTML = [...carrito].map(([id, cantidad]) => {
            const p = catalogo[id];
            return `<tr><td>${escapar(p.nombre)}</td><td class="text-end">${cantidad}</td>` +
                   `<td class="text-end">${dinero(Math.round(p.precio * 100) * cantidad / 100)}</td></tr>`;
        }).join('');
        document.getElementById('cobro-sin-isv').textContent = dinero(resumen.sinIsv);
        document.getElementById('cobro-isv').textContent = dinero(resumen.isv);
        document.getElementById('cobro-total').textContent = dinero(resumen.total);
        document.getElementById('cobro-metodo').innerHTML = resumen.conTarjeta
            ? '<i class="bi bi-credit-card me-1"></i>Tarjeta' : '<i class="bi bi-cash-coin me-1"></i>Efectivo';
        document.querySelectorAll('.cobro-efectivo').forEach((el) => el.classList.toggle('d-none', resumen.conTarjeta));
        document.getElementById('cobro-efectivo').textContent = dinero(resumen.efectivo);
        document.getElementById('cobro-cambio').textContent = dinero(resumen.cambio);
        btnConfirmar.disabled = false;
        btnConfirmar.innerHTML = '<i class="bi bi-check-lg me-1"></i>Confirmar y generar ticket';
        bootstrap.Modal.getOrCreateInstance(modalCobro).show();
    }

    form.addEventListener('submit', (ev) => {
        ev.preventDefault();
        if (recalcular()) mostrarConfirmacion();
    });

    btnConfirmar.addEventListener('click', () => {
        if (!recalcular()) {
            bootstrap.Modal.getOrCreateInstance(modalCobro).hide();
            return;
        }
        // Evita cobrar dos veces con doble clic.
        btnConfirmar.disabled = true;
        btnConfirmar.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Procesando…';
        form.submit();
    });

    // Carrito inicial (si hubo un error al cobrar, o si se llegó desde Existencias).
    const inicial = JSON.parse(form.dataset.carrito || '{}');
    for (const [id, cantidad] of Object.entries(inicial)) {
        const p = catalogo[id];
        if (p) carrito.set(id, Math.min(cantidad, p.stock));
    }
    dibujar();
})();
/* ===== FIN: Código hecho por Jenisse ===== */
