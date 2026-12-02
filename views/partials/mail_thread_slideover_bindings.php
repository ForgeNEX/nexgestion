<script>
(function () {
    if (window.__crmMailThreadSlideoverBound) {
        return;
    }
    window.__crmMailThreadSlideoverBound = true;

    document.addEventListener('click', function (event) {
        var trigger = event.target instanceof Element ? event.target.closest('[data-mail-thread-open="1"]') : null;
        if (!trigger) {
            return;
        }
        event.preventDefault();

        var url = String(trigger.getAttribute('data-mail-thread-url') || '').trim();
        var title = String(trigger.getAttribute('data-mail-thread-subject') || 'Hilo de correo').trim();
        if (!url || !window.CorePines || typeof window.CorePines.openSlideover !== 'function') {
            return;
        }

        window.CorePines.openSlideover({
            title: title,
            html: '<div class="rounded-2xl border border-secondary/10 bg-white/80 px-4 py-5 text-sm text-secondary">Cargando hilo...</div>'
        });

        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                window.CorePines.openSlideover({
                    title: title,
                    html: html
                });
            })
            .catch(function () {
                window.CorePines.openSlideover({
                    title: title,
                    html: '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-5 text-sm text-red-700">No se pudo cargar el hilo de correo.</div>'
                });
            });
    });

    document.addEventListener('submit', function (event) {
        var form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form) {
            return;
        }
        var isReplyForm = form.getAttribute('data-mail-thread-reply-form') === '1';
        var isAssignForm = form.getAttribute('data-mail-thread-assign-form') === '1';
        var isLinkForm = form.getAttribute('data-mail-thread-link-form') === '1';
        var isTicketForm = form.getAttribute('data-mail-thread-ticket-form') === '1';
        if (!isReplyForm && !isAssignForm && !isLinkForm && !isTicketForm) {
            return;
        }
        event.preventDefault();

        var title = String(form.getAttribute('data-mail-thread-title') || 'Hilo de correo').trim();
        var formData = new FormData(form);
        var loadingText = 'Procesando hilo...';
        var errorText = 'No se pudo procesar la acción del hilo.';

        if (isReplyForm) {
            loadingText = 'Enviando respuesta...';
            errorText = 'No se pudo enviar la respuesta del hilo.';
        } else if (isAssignForm) {
            loadingText = 'Actualizando responsable...';
            errorText = 'No se pudo actualizar el responsable del hilo.';
        } else if (isLinkForm) {
            loadingText = 'Enlazando entidad...';
            errorText = 'No se pudo enlazar la entidad al hilo.';
        } else if (isTicketForm) {
            loadingText = 'Creando ticket desde el hilo...';
            errorText = 'No se pudo convertir el hilo a ticket.';
        }

        window.CorePines.openSlideover({
            title: title,
            html: '<div class="rounded-2xl border border-secondary/10 bg-white/80 px-4 py-5 text-sm text-secondary">' + loadingText + '</div>'
        });

        fetch(form.action, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                window.CorePines.openSlideover({
                    title: title,
                    html: html
                });
            })
            .catch(function () {
                window.CorePines.openSlideover({
                    title: title,
                    html: '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-5 text-sm text-red-700">' + errorText + '</div>'
                });
            });
    });
})();
</script>
