/* ===== INICIO: Código hecho por Jenisse ===== */
// Ventana (modal) con el detalle de una operación de la bitácora.
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modal-bitacora');
    if (!modalEl) return;
    const contenido = document.getElementById('bitacora-contenido');

    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = (n) => 'L ' + Number(n).toLocaleString('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fila = (etiqueta, valor) => `<dt class="col-sm-3">${esc(etiqueta)}</dt><dd class="col-sm-9">${valor}</dd>`;

    document.addEventListener('click', function (ev) {
        const btn = ev.target.closest('.ver-bitacora');
        if (!btn) return;
        const d = btn.dataset;
        let detalle = {};
        try { detalle = JSON.parse(d.detalle || '{}'); } catch (e) { detalle = {}; }

        let html = '<dl class="row mb-3">' +
            fila('Fecha y hora', esc(d.fecha)) +
            fila('Usuario', esc(d.usuario)) +
            fila('Acción', `<span class="badge text-bg-primary">${esc(d.accion)}</span>`) +
            fila('Descripción', esc(d.descripcion));
        if (detalle.metodo_pago) {
            html += fila('Método de pago', esc(detalle.metodo_pago)) +
                    fila('Cliente', `${esc(detalle.cliente)} · RTN: ${esc(detalle.rtn)}`) +
                    fila('Total', `<strong>${dinero(detalle.total)}</strong>`);
            if (detalle.metodo_pago === 'Efectivo') {
                html += fila('Efectivo / cambio', `${dinero(detalle.efectivo)} / ${dinero(detalle.cambio)}`);
            }
        }
        if (detalle.tipo) html += fila('Tipo de retiro', esc(detalle.tipo));
        if (detalle.motivo) html += fila('Motivo', esc(detalle.motivo));
        html += '</dl>';

        const lineas = Array.isArray(detalle.lineas) ? detalle.lineas : [];
        if (lineas.length) {
            const conPrecio = lineas.some((l) => l.precio !== undefined);
            html += '<h3 class="fs-6">Productos afectados</h3><div class="table-responsive"><table class="table table-sm align-middle mb-0">' +
                '<thead class="table-light"><tr><th>Producto</th><th class="text-end">Cantidad</th>' +
                (conPrecio ? '<th class="text-end">Precio</th><th class="text-end">Subtotal</th>' : '') +
                '<th class="text-end">Stock antes → después</th></tr></thead><tbody>' +
                lineas.map((l) => `<tr><td>${esc(l.producto)}</td><td class="text-end">${esc(l.cantidad)}</td>` +
                    (conPrecio ? `<td class="text-end">${dinero(l.precio)}</td><td class="text-end">${dinero(l.subtotal)}</td>` : '') +
                    `<td class="text-end">${esc(l.stock_anterior)} → ${esc(l.stock_resultante)}</td></tr>`).join('') +
                '</tbody></table></div>';
        }

        contenido.innerHTML = html;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
});
/* ===== FIN: Código hecho por Jenisse ===== */
