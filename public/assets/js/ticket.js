/* ===== INICIO: Código hecho por Jenisse ===== */
// Ventana (modal) del ticket de venta: lo carga desde ticket.php y lo imprime.
// Se abre sola después de cobrar (ventas.php?imprimir=N) y con los botones "Ver ticket" del historial.
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modal-ticket');
    if (!modalEl) return;

    const contenido = document.getElementById('ticket-contenido');
    const titulo = document.getElementById('modal-ticket-titulo');
    const btnImprimir = document.getElementById('btn-imprimir-ticket');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    // Contenedor fuera de la pantalla: al imprimir solo se ve esto (ver ventas.css).
    let area = document.getElementById('area-impresion');
    if (!area) {
        area = document.createElement('div');
        area.id = 'area-impresion';
        document.body.appendChild(area);
    }

    async function abrirTicket(id) {
        btnImprimir.disabled = true;
        titulo.innerHTML = '<i class="bi bi-receipt me-2"></i>Ticket de venta';
        contenido.innerHTML = '<div class="text-center text-secondary py-5"><span class="spinner-border spinner-border-sm me-2"></span>Cargando ticket…</div>';
        modal.show();
        try {
            const resp = await fetch('ticket.php?id=' + encodeURIComponent(id), { credentials: 'same-origin' });
            const html = await resp.text();
            if (!resp.ok) throw new Error(html);
            contenido.innerHTML = html;
            const ticket = contenido.querySelector('.ticket');
            titulo.innerHTML = `<i class="bi bi-receipt me-2"></i>Ticket #${ticket.dataset.numero}`;
            btnImprimir.disabled = false;
        } catch (err) {
            contenido.innerHTML = '<div class="text-danger text-center py-4"><i class="bi bi-x-circle me-1"></i>' +
                (err.message || 'No se pudo cargar el ticket.').replace(/[&<>"']/g, '') + '</div>';
        }
    }

    btnImprimir.addEventListener('click', function () {
        const ticket = contenido.querySelector('.ticket');
        if (!ticket) return;
        area.innerHTML = ticket.outerHTML;
        window.print();
    });
    window.addEventListener('afterprint', function () { area.innerHTML = ''; });

    // Botones "Ver ticket" del historial
    document.addEventListener('click', function (ev) {
        const btn = ev.target.closest('.ver-ticket');
        if (btn) abrirTicket(btn.dataset.ticket);
    });

    // Recién cobrada la venta: abrir el ticket y quitar ?imprimir=N de la URL para que no se repita al recargar.
    const nuevo = parseInt(modalEl.dataset.abrir, 10);
    if (nuevo > 0) {
        abrirTicket(nuevo);
        history.replaceState(null, '', location.pathname);
    }
});
/* ===== FIN: Código hecho por Jenisse ===== */
