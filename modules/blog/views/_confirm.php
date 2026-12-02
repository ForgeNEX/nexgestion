<?php
?>
<div id="bg-confirm-modal" data-core-pines-modal-root="1" data-core-pines-modal-dismissible="false"
     hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="alertdialog" aria-modal="true" aria-labelledby="bg-confirm-title"
                 aria-describedby="bg-confirm-message" tabindex="-1" data-core-pines-modal-dialog="1"
                 class="core-pines-modal__dialog max-w-md p-5">
            <h2 id="bg-confirm-title" class="text-lg font-display font-bold text-primary">Confirmar acción</h2>
            <p id="bg-confirm-message" class="mt-3 whitespace-pre-line text-sm text-secondary"></p>
            <footer class="mt-5 flex justify-end gap-2">
                <button type="button" data-nx-cancel data-core-pines-modal-close="1"
                        class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button>
                <button type="button" data-nx-ok data-primary-class="<?php echo s(ui_button_classes('primary', 'md')); ?>"
                        data-danger-class="<?php echo s(ui_button_classes('danger', 'md')); ?>"
                        class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'md')); ?>">Aceptar</button>
            </footer>
        </section>
    </div>
</div>
<script data-fragment-script="blog-confirm">
(function () {
  var root = document.getElementById('bg-confirm-modal');
  if (!root || !window.CorePines) return;
  window.CorePines.mountModals(root.parentNode || document);

  window.bgConfirm = function (message, options) {
    options = options || {};
    var modal = document.getElementById('bg-confirm-modal');
    if (!modal || !window.CorePines || typeof window.CorePines.openModal !== 'function') {
      return Promise.resolve(false);
    }
    var cancel = modal.querySelector('[data-nx-cancel]');
    var accept = modal.querySelector('[data-nx-ok]');
    var content = modal.querySelector('#bg-confirm-message');
    if (!cancel || !accept || !content) return Promise.resolve(false);

    content.textContent = String(message == null ? '' : message);
    cancel.textContent = options.cancelLabel || 'Cancelar';
    accept.textContent = options.okLabel || 'Aceptar';
    accept.className = (options.tone === 'danger' ? 'core-pines-modal__danger-action ' : 'core-pines-modal__primary-action ')
      + accept.getAttribute(options.tone === 'danger' ? 'data-danger-class' : 'data-primary-class');

    return new Promise(function (resolve) {
      var settled = false;
      var onEscape = function (event) {
        if (event.key !== 'Escape' || modal.hidden) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        finish(false);
      };
      var finish = function (confirmed) {
        if (settled) return;
        settled = true;
        document.removeEventListener('keydown', onEscape, true);
        window.CorePines.closeModal(modal);
        resolve(confirmed);
      };

      cancel.addEventListener('click', function () { finish(false); }, { once: true });
      accept.addEventListener('click', function () { finish(true); }, { once: true });
      document.addEventListener('keydown', onEscape, true);
      window.CorePines.openModal(modal, { initialFocus: '[data-nx-ok]' });
    });
  };
})();
</script>
