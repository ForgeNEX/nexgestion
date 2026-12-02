(function () {
  if (window.CorePines) return;

  const TOAST_ROOT_ID = "core-pines-toast-root";
  const MAX_VISIBLE_TOASTS = 3;
  const SLIDEOVER_ROOT_ID = "core-pines-slideover-root";
  const CONTEXT_MENU_ROOT_ID = "core-pines-context-menu-root";
  const ASSIGNMENT_PICKER_ROOT_ID = "core-pines-assignment-picker-root";
  const HOVER_CARD_ROOT_ID = "core-pines-hover-card-root";
  const TOOLTIP_ROOT_ID = "core-pines-tooltip-root";
  const MODAL_SELECTOR = "[data-core-pines-modal-root='1']";
  const hoverCardCache = new Map();
  const modalOpenRoots = new Set();
  const modalReturnFocus = new WeakMap();
  const modalPortalState = new WeakMap();
  let hoverCardHideTimer = null;
  let tooltipHideTimer = null;
  let lastToastFingerprint = "";
  let lastToastAt = 0;
  let contextMenuReturnFocus = null;
  let contextMenuAnchor = null;
  let assignmentPickerReturnFocus = null;

  /*
   * SUPERFICIES FLOTANTES ANCLADAS: UNA SOLA REGLA DE CIERRE.
   *
   * Menú de acciones, selector de asignación, ficha flotante y globo de ayuda
   * son la misma figura: un panel que se coloca junto a un ancla y que vive
   * mientras el ancla siga donde estaba. Hasta aquí cada uno traía su propia
   * pareja de ayudantes -o ninguno-, y por eso el arreglo de uno no llegaba a
   * los otros: el selector aprendió a distinguir el desplazamiento que lo deja
   * huérfano del que provoca su propia apertura, y la ficha y el globo se
   * siguieron cerrando ante CUALQUIER clic y CUALQUIER desplazamiento.
   *
   * La regla, escrita una sola vez para las cuatro:
   *
   *   - se cierra si el evento nace FUERA del panel y de su ancla;
   *   - se cierra si el desplazamiento -o el cambio de tamaño- ha MOVIDO el
   *     ancla, porque entonces el panel queda flotando sobre nada;
   *   - NO se cierra por el evento que provoca la propia apertura, ni por lo
   *     que ocurre DENTRO del panel.
   *
   * Sin ancla registrada la respuesta es "sí, cierra": un menú contextual
   * abierto en un punto del documento no tiene nada a lo que seguir.
   */
  const FLOATING_SURFACES = {
    contextMenu: { rootId: CONTEXT_MENU_ROOT_ID, panel: '[data-core-pines-context-menu-panel="1"]' },
    assignmentPicker: { rootId: ASSIGNMENT_PICKER_ROOT_ID, panel: '[data-core-pines-assignment-picker-panel="1"]' },
    hoverCard: { rootId: HOVER_CARD_ROOT_ID, panel: '[data-core-pines-hover-panel="1"]' },
    tooltip: { rootId: TOOLTIP_ROOT_ID, panel: '[data-core-pines-tooltip-panel="1"]' }
  };
  const floatingAnchors = new Map();

  function floatingPanelOf(name) {
    const surface = FLOATING_SURFACES[name];
    if (!surface) return null;
    const root = document.getElementById(surface.rootId);
    return root ? root.querySelector(surface.panel) : null;
  }

  function anchorPointOf(anchor) {
    if (!(anchor instanceof HTMLElement) || !anchor.isConnected) return null;
    const rect = anchor.getBoundingClientRect();
    return { left: Math.round(rect.left), top: Math.round(rect.top) };
  }

  /*
   * La referencia del ancla se anota SINCRÓNICAMENTE al abrir, nunca dentro del
   * `requestAnimationFrame` que coloca el panel. Un `scroll` disparado ANTES de
   * abrir -el que provoca el navegador al enfocar el disparador para revelarlo
   * dentro del contenedor `overflow-x-auto` de la tabla- se entrega en el
   * siguiente repintado: DESPUÉS de que el panel esté abierto y ANTES de que
   * corra el fotograma. Si la referencia se anotara en el fotograma, ese evento
   * pendiente encontraría la superficie sin referencia y la cerraría.
   */
  function rememberFloatingAnchor(name, anchor) {
    if (!(anchor instanceof HTMLElement)) {
      floatingAnchors.delete(name);
      return;
    }
    floatingAnchors.set(name, { anchor: anchor, point: anchorPointOf(anchor) });
  }

  function forgetFloatingAnchor(name) {
    floatingAnchors.delete(name);
  }

  function isEventInsideFloatingPanel(name, event) {
    const panel = floatingPanelOf(name);
    const target = event && event.target;
    return !!(panel && target && panel.contains(target));
  }

  function isEventOnFloatingAnchor(name, event) {
    const entry = floatingAnchors.get(name);
    const anchor = entry ? entry.anchor : null;
    const target = event && event.target;
    return !!(anchor instanceof HTMLElement && target && (anchor === target || anchor.contains(target)));
  }

  function floatingAnchorMoved(name) {
    const entry = floatingAnchors.get(name);
    if (!entry || !(entry.anchor instanceof HTMLElement) || !entry.anchor.isConnected) return true;
    const current = anchorPointOf(entry.anchor);
    if (!entry.point || !current) return true;
    return Math.abs(current.left - entry.point.left) > 1 || Math.abs(current.top - entry.point.top) > 1;
  }

  // ¿Este desplazamiento deja huérfano al panel? Sólo si no nace dentro de él
  // -desplazar la lista de un menú largo no es marcharse de él- y ha movido el
  // ancla de verdad.
  function scrollOrphansFloating(name, event) {
    return !isEventInsideFloatingPanel(name, event) && floatingAnchorMoved(name);
  }

  // ¿Este clic nace fuera de la superficie? El ancla cuenta como "dentro":
  // pulsarla es lo que ABRE, y cerrar ahí en fase de captura para volver a
  // abrir en fase de destino es el parpadeo que se reportó.
  function clickLeavesFloating(name, event) {
    return !isEventInsideFloatingPanel(name, event) && !isEventOnFloatingAnchor(name, event);
  }

  function ensureToastRoot() {
    let root = document.getElementById(TOAST_ROOT_ID);
    if (root) return root;
    root = document.createElement("div");
    root.id = TOAST_ROOT_ID;
    root.className = "core-pines-toast-root";
    document.body.appendChild(root);
    return root;
  }

  function toast(options) {
    const cfg = options && typeof options === "object" ? options : { message: String(options || "") };
    const message = String(cfg.message || "").trim();
    if (message === "") return;
    const type = String(cfg.type || "info").toLowerCase();
    const duration = Number.isFinite(Number(cfg.duration)) ? Math.max(800, Number(cfg.duration)) : 2200;
    const actorName = String(cfg.actorName || (window.CRMCurrentUser && window.CRMCurrentUser.name) || "").trim();
    const actorAvatar = String(cfg.avatarUrl || (window.CRMCurrentUser && window.CRMCurrentUser.avatarUrl) || "").trim();
    const actorInitials = String(cfg.actorInitials || (window.CRMCurrentUser && window.CRMCurrentUser.initials) || "").trim();
    const fingerprint = type + "::" + message;
    const now = Date.now();
    if (fingerprint === lastToastFingerprint && (now - lastToastAt) < 900) {
      return;
    }
    lastToastFingerprint = fingerprint;
    lastToastAt = now;

    const root = ensureToastRoot();
    const node = document.createElement("div");
    node.className = "core-pines-toast core-pines-toast--" + (["success", "error", "warning", "info"].includes(type) ? type : "info");
    node.setAttribute("role", "status");
    node.innerHTML = [
      '<span class="core-pines-toast__actor" data-core-pines-toast-actor="1"></span>',
      '<span class="core-pines-toast__msg-wrap">',
      '  <span class="core-pines-toast__actor-name" data-core-pines-toast-actor-name="1"></span>',
      '  <span class="core-pines-toast__msg"></span>',
      '</span>',
      '<button type="button" class="core-pines-toast__close" aria-label="Cerrar">×</button>'
    ].join("");
    node.querySelector(".core-pines-toast__msg").textContent = message;
    const actorNode = node.querySelector('[data-core-pines-toast-actor="1"]');
    const actorNameNode = node.querySelector('[data-core-pines-toast-actor-name="1"]');
    if (actorNameNode) {
      actorNameNode.textContent = actorName;
      actorNameNode.classList.toggle("hidden", actorName === "");
    }
    if (actorNode) {
      if (actorAvatar !== "") {
        actorNode.innerHTML = '<img alt="" class="core-pines-toast__actor-img">';
        const img = actorNode.querySelector(".core-pines-toast__actor-img");
        if (img) img.src = actorAvatar;
      } else if (actorInitials !== "") {
        actorNode.textContent = actorInitials.slice(0, 3).toUpperCase();
      } else {
        actorNode.classList.add("hidden");
      }
    }
    root.appendChild(node);
    while (root.children.length > MAX_VISIBLE_TOASTS) {
      root.firstElementChild.remove();
    }

    const close = function () {
      if (!node.parentNode) return;
      node.classList.add("is-leaving");
      window.setTimeout(function () {
        if (node.parentNode) node.parentNode.removeChild(node);
      }, 180);
    };

    node.querySelector(".core-pines-toast__close").addEventListener("click", close);
    window.setTimeout(close, duration);
  }

  function fallbackCopyText(value) {
    return new Promise(function (resolve) {
      const previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      const area = document.createElement("textarea");
      area.value = value;
      area.setAttribute("readonly", "readonly");
      area.setAttribute("aria-hidden", "true");
      area.tabIndex = -1;
      area.style.position = "fixed";
      area.style.top = "-9999px";
      area.style.left = "-9999px";
      area.style.width = "1px";
      area.style.height = "1px";
      area.style.opacity = "0";
      document.body.appendChild(area);
      try {
        area.focus({ preventScroll: true });
      } catch (_error) {
        area.focus();
      }
      area.select();
      let copied = false;
      try {
        copied = typeof document.execCommand === "function" && document.execCommand("copy") !== false;
      } catch (_error) {
        copied = false;
      }
      if (area.parentNode) area.parentNode.removeChild(area);
      if (previousFocus && typeof previousFocus.focus === "function") {
        try {
          previousFocus.focus({ preventScroll: true });
        } catch (_error) {
          previousFocus.focus();
        }
      }
      resolve(copied);
    });
  }

  function copyText(options) {
    const cfg = options && typeof options === "object" ? options : { value: options };
    const rawValue = cfg.value != null ? cfg.value : cfg.text;
    const value = String(rawValue == null ? "" : rawValue);
    const successMessage = cfg.successMessage === false
      ? ""
      : String(cfg.successMessage || "Copiado al portapapeles.");
    const errorMessage = cfg.errorMessage === false
      ? ""
      : String(cfg.errorMessage || "No se pudo copiar.");
    if (value === "") {
      if (errorMessage) toast({ type: "error", message: errorMessage });
      return Promise.resolve(false);
    }

    const notifySuccess = function () {
      if (successMessage) toast({ type: "success", message: successMessage });
      return true;
    };
    const notifyError = function () {
      if (errorMessage) toast({ type: "error", message: errorMessage });
      return false;
    };
    const clipboard = window.navigator && window.navigator.clipboard;
    if (clipboard && typeof clipboard.writeText === "function") {
      return Promise.resolve()
        .then(function () { return clipboard.writeText(value); })
        .then(notifySuccess)
        .catch(function () {
          return fallbackCopyText(value).then(function (copied) {
            return copied ? notifySuccess() : notifyError();
          });
        });
    }
    return fallbackCopyText(value).then(function (copied) {
      return copied ? notifySuccess() : notifyError();
    });
  }

  function applyRatingGroupState(group, value) {
    if (!(group instanceof HTMLElement)) return;
    const selected = Math.max(0, Math.min(5, parseInt(String(value || "0"), 10) || 0));
    group.dataset.ratingValue = String(selected);
    group.querySelectorAll("[data-star-value]").forEach(function (btn) {
      const current = parseInt(String(btn.getAttribute("data-star-value") || "0"), 10) || 0;
      const active = current <= selected;
      // El estado es el ATRIBUTO y nada mas: `is-active` era una copia del
      // mismo dato que ya expresa `aria-pressed`, y era la que accionaba la
      // piel en `assets/css/core-pines.css`. Con la piel accionada por
      // atributo, el servidor puede entregar la valoracion ya marcada.
      btn.setAttribute("aria-pressed", active ? "true" : "false");
    });
  }

  function mountRatings(scope) {
    const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
    root.querySelectorAll("[data-pines-rating-group='1']").forEach(function (group) {
      const value = parseInt(String(group.dataset.ratingValue || "0"), 10) || 0;
      applyRatingGroupState(group, value);
      if (group.dataset.ratingBound === "1") return;
      group.dataset.ratingBound = "1";
      const entityType = String(group.getAttribute("data-rating-entity-type") || "").trim().toLowerCase();
      const entityId = parseInt(String(group.getAttribute("data-rating-entity-id") || "0"), 10) || 0;
      if (!entityType || entityId <= 0) return;
      group.querySelectorAll("[data-star-value]").forEach(function (btn) {
        btn.addEventListener("click", function (event) {
          event.preventDefault();
          event.stopPropagation();
          const nextValue = parseInt(String(btn.getAttribute("data-star-value") || "0"), 10) || 0;
          saveHoverRating(entityType, entityId, nextValue).then(function () {
            applyRatingGroupState(group, nextValue);
            toast({ type: "success", message: "Valoración actualizada." });
          }).catch(function (error) {
            toast({ type: "error", message: error instanceof Error ? error.message : "No se pudo guardar la valoración." });
          });
        });
      });
    });
  }

  function initGlobalHooks() {
    document.body.addEventListener("htmx:afterSwap", function (event) {
      mountAll(event && event.target ? event.target : document);
    });
    document.body.addEventListener("htmx:afterSettle", function (event) {
      mountAll(event && event.target ? event.target : document);
    });
    document.body.addEventListener("htmx:beforeSwap", function (event) {
      closeModalsForSwap(event && event.target ? event.target : null);
    });
    document.addEventListener("crm:toast", function (event) {
      if (!event || !event.detail) return;
      toast(event.detail);
    });
  }

  function activateTab(trigger) {
    if (!(trigger instanceof HTMLElement)) return;
    const root = trigger.closest('[data-core-pines-tabs="1"]');
    if (!root) return;
    const triggers = Array.from(root.querySelectorAll('[data-core-pines-tab-trigger="1"]')).filter(function (item) {
      return item.closest('[data-core-pines-tabs="1"]') === root;
    });
    triggers.forEach(function (item) {
      const active = item === trigger;
      item.classList.toggle("is-active", active);
      item.setAttribute("aria-selected", active ? "true" : "false");
      item.setAttribute("tabindex", active ? "0" : "-1");
    });

    if (trigger.tagName !== "BUTTON") return;
    const panelId = String(trigger.getAttribute("aria-controls") || "").trim();
    if (!panelId) return;
    Array.from(root.querySelectorAll('[data-core-pines-tabs-panel="1"]')).filter(function (panel) {
      return panel.closest('[data-core-pines-tabs="1"]') === root;
    }).forEach(function (panel) {
      panel.hidden = panel.id !== panelId;
    });
  }

  function mountTabs(scope) {
    const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
    const tabRoots = [];
    if (root instanceof HTMLElement && root.matches('[data-core-pines-tabs="1"]')) {
      tabRoots.push(root);
    }
    root.querySelectorAll('[data-core-pines-tabs="1"]').forEach(function (tabRoot) {
      tabRoots.push(tabRoot);
    });
    tabRoots.forEach(function (tabRoot) {
      if (!(tabRoot instanceof HTMLElement) || tabRoot.dataset.corePinesTabsBound === "1") return;
      tabRoot.dataset.corePinesTabsBound = "1";
      const triggers = Array.from(tabRoot.querySelectorAll('[data-core-pines-tab-trigger="1"]')).filter(function (item) {
        return item.closest('[data-core-pines-tabs="1"]') === tabRoot;
      });
      if (triggers.length === 0) return;

      triggers.forEach(function (trigger, index) {
        if (!(trigger instanceof HTMLElement)) return;
        trigger.addEventListener("click", function () {
          activateTab(trigger);
        });
        trigger.addEventListener("keydown", function (event) {
          if (!["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) return;
          event.preventDefault();
          const offset = event.key === "ArrowLeft" ? -1 : event.key === "ArrowRight" ? 1 : 0;
          const nextIndex = event.key === "Home"
            ? 0
            : event.key === "End"
              ? triggers.length - 1
              : (index + offset + triggers.length) % triggers.length;
          const next = triggers[nextIndex];
          if (next instanceof HTMLElement) next.focus();
        });
      });
    });
  }

  function mountAll(scope) {
    const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
    mountRatings(root);
    mountHoverCards(root);
    mountTooltips(root);
    mountTabs(root);
    mountModals(root);
    if (window.CoreSelect && typeof window.CoreSelect.mount === "function") {
      window.CoreSelect.mount(root);
    }
    if (window.CoreList && typeof window.CoreList.mount === "function") {
      window.CoreList.mount(root);
    }
    return root;
  }

  function resolveModalRoot(target) {
    if (typeof target === "string") {
      const value = String(target || "").trim();
      if (!value) return null;
      const byId = document.getElementById(value.replace(/^#/, ""));
      if (byId instanceof HTMLElement && byId.matches(MODAL_SELECTOR)) return byId;
      try {
        const bySelector = document.querySelector(value);
        if (bySelector instanceof HTMLElement && bySelector.matches(MODAL_SELECTOR)) return bySelector;
      } catch (_error) {}
      return null;
    }
    if (!(target instanceof HTMLElement)) return null;
    if (target.matches(MODAL_SELECTOR)) return target;
    const closest = target.closest(MODAL_SELECTOR);
    return closest instanceof HTMLElement ? closest : null;
  }

  function modalFocusableNodes(root) {
    if (!(root instanceof HTMLElement)) return [];
    return Array.from(root.querySelectorAll([
      "a[href]",
      "area[href]",
      "button:not([disabled])",
      "input:not([disabled])",
      "select:not([disabled])",
      "textarea:not([disabled])",
      "iframe",
      "object",
      "embed",
      "[contenteditable='true']",
      "[tabindex]:not([tabindex='-1'])"
    ].join(","))).filter(function (node) {
      return node instanceof HTMLElement && !node.hidden && node.getAttribute("aria-hidden") !== "true";
    });
  }

  function focusModalInitialNode(root, requested) {
    if (!(root instanceof HTMLElement)) return;
    let target = requested instanceof HTMLElement && root.contains(requested) ? requested : null;
    if (!target && typeof requested === "string") {
      try {
        const candidate = root.querySelector(requested);
        if (candidate instanceof HTMLElement) target = candidate;
      } catch (_error) {}
    }
    if (!target) target = modalFocusableNodes(root)[0] || root.querySelector('[data-core-pines-modal-dialog="1"]');
    if (target instanceof HTMLElement && typeof target.focus === "function") {
      target.focus({ preventScroll: true });
    }
  }

  function closeModal(target) {
    const root = resolveModalRoot(target);
    if (!root) return;
    modalOpenRoots.delete(root);
    root.hidden = true;
    root.classList.remove("is-open");
    root.setAttribute("aria-hidden", "true");
    if (modalOpenRoots.size === 0) document.body.classList.remove("core-pines-modal-open");
    restoreModalRoot(root);
    const returnFocus = modalReturnFocus.get(root);
    modalReturnFocus.delete(root);
    if (returnFocus instanceof HTMLElement && returnFocus.isConnected && typeof returnFocus.focus === "function") {
      returnFocus.focus({ preventScroll: true });
    }
  }

  function closeTopmostModal() {
    const roots = Array.from(modalOpenRoots);
    const root = roots[roots.length - 1];
    if (!(root instanceof HTMLElement)) return false;
    closeModal(root);
    return true;
  }

  /**
   * UN MODAL NO SE DESCARTA HACIENDO CLIC FUERA.
   *
   * Lo hacia -clic en el backdrop o en el viewport portalizado- y era la
   * fuente de cierres por error mas comun del CRM: media pantalla de un modal
   * es fondo, y cualquier clic perdido borraba un formulario a medio
   * rellenar. Se cierra con sus botones -la X, Cancelar, Cerrar- o con
   * Escape, que son gestos deliberados. `data-core-pines-modal-dismissible`
   * sigue gobernando Escape: un modal marcado `false` no se cierra ni con
   * Escape y exige su boton.
   */
  function canDismissModal(root) {
    return root instanceof HTMLElement && root.dataset.corePinesModalDismissible !== "false";
  }

  function openModal(target, options) {
    const root = resolveModalRoot(target);
    if (!root) return;
    const cfg = options && typeof options === "object" ? options : {};
    mountModals(root);
    const active = document.activeElement;
    if (active instanceof HTMLElement && !root.contains(active)) modalReturnFocus.set(root, active);
    portalModalRoot(root);
    modalOpenRoots.add(root);
    root.hidden = false;
    root.classList.add("is-open");
    root.setAttribute("aria-hidden", "false");
    document.body.classList.add("core-pines-modal-open");
    const focus = function () { focusModalInitialNode(root, cfg.initialFocus); };
    if (typeof window.requestAnimationFrame === "function") window.requestAnimationFrame(focus);
    else window.setTimeout(focus, 0);
  }

  function isCompatibleNativeFormControl(control) {
    if (!(control instanceof HTMLElement)) return false;
    if (control.matches("select, textarea")) return true;
    if (!control.matches("input")) return false;
    const type = String(control.getAttribute("type") || "text").toLowerCase();
    return !["hidden", "checkbox", "radio", "file", "button", "submit", "reset", "image", "range", "color"].includes(type);
  }

  function isFormCompatibilityExcluded(control) {
    return Boolean(control.closest("[data-core-form-compat='off'], [data-core-tagify], .tagify, [data-core-rich-editor], .core-pines-modal__editor, .filepond--root"));
  }

  function mountChoiceCompatibility(modal) {
    if (!(modal instanceof HTMLElement)) return;
    modal.querySelectorAll(".core-pines-modal__body input:is([type='checkbox'], [type='radio'])").forEach(function (control) {
      if (isFormCompatibilityExcluded(control)) return;
      if (control.closest(".core-form-choice, .core-pines-choice, .core-pines-modal__choice-list, .core-pines-modal__scope-list")) return;
      const choice = control.closest("label");
      if (!(choice instanceof HTMLElement) || !choice.closest(".core-pines-modal__body")) return;
      choice.dataset.coreFormChoiceCompat = "compact";
    });
  }

  function mountFormCompatibility(modal) {
    if (!(modal instanceof HTMLElement)) return;
    modal.querySelectorAll(".core-pines-modal__body input, .core-pines-modal__body select, .core-pines-modal__body textarea").forEach(function (control) {
      if (!isCompatibleNativeFormControl(control) || isFormCompatibilityExcluded(control)) return;
      if (control.matches(".core-form-control, .core-pines-modal__input")) return;

      control.dataset.coreFormCompatControl = "1";
      const field = control.closest("label");
      if (!(field instanceof HTMLElement) || !field.closest(".core-pines-modal__body")) return;
      field.dataset.coreFormCompatField = "1";

      let hasSeenControl = false;
      Array.from(field.children).forEach(function (child) {
        if (child === control) {
          hasSeenControl = true;
          return;
        }
        if (hasSeenControl && child.matches("span, p, small")) child.dataset.coreFormCompatHelp = "1";
      });
    });
  }

  function mountModals(scope) {
    const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
    const nodes = [];
    if (root instanceof HTMLElement && root.matches(MODAL_SELECTOR)) nodes.push(root);
    root.querySelectorAll(MODAL_SELECTOR).forEach(function (modal) { nodes.push(modal); });
    nodes.forEach(function (modal) {
      mountChoiceCompatibility(modal);
      mountFormCompatibility(modal);
      if (!(modal instanceof HTMLElement) || modal.dataset.corePinesModalBound === "1") return;
      modal.dataset.corePinesModalBound = "1";
      modal.setAttribute("aria-hidden", modal.hidden ? "true" : "false");
      modal.querySelectorAll('[data-core-pines-modal-close="1"]').forEach(function (button) {
        button.addEventListener("click", function () { closeModal(modal); });
      });
      // Ni el backdrop ni el viewport cierran: ver `canDismissModal`.
      modal.addEventListener("keydown", function (event) {
        if (event.key !== "Tab") return;
        const focusable = modalFocusableNodes(modal);
        if (focusable.length === 0) {
          event.preventDefault();
          const dialog = modal.querySelector('[data-core-pines-modal-dialog="1"]');
          if (dialog instanceof HTMLElement) dialog.focus({ preventScroll: true });
          return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus({ preventScroll: true });
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus({ preventScroll: true });
        }
      });
    });
  }

  function portalModalRoot(root) {
    if (!(root instanceof HTMLElement) || root.parentNode === document.body || modalPortalState.has(root)) return;
    const parent = root.parentNode;
    if (!parent) return;
    modalPortalState.set(root, { parent: parent, nextSibling: root.nextSibling });
    document.body.appendChild(root);
  }

  function restoreModalRoot(root) {
    const state = modalPortalState.get(root);
    if (!state) return;
    modalPortalState.delete(root);
    if (state.parent && state.parent.isConnected) {
      if (state.nextSibling && state.nextSibling.parentNode === state.parent) {
        state.parent.insertBefore(root, state.nextSibling);
      } else {
        state.parent.appendChild(root);
      }
    } else if (root.parentNode === document.body) {
      root.remove();
    }
  }

  function closeModalsForSwap(target) {
    if (!(target instanceof HTMLElement)) return;
    Array.from(modalOpenRoots).forEach(function (root) {
      const state = modalPortalState.get(root);
      const originalParent = state && state.parent instanceof HTMLElement ? state.parent : null;
      if (target === root || target.contains(root) || target === originalParent || (originalParent && target.contains(originalParent))) {
        closeModal(root);
      }
    });
  }

  function ensureTooltipRoot() {
    let root = document.getElementById(TOOLTIP_ROOT_ID);
    if (root) return root;
    root = document.createElement("div");
    root.id = TOOLTIP_ROOT_ID;
    root.className = "core-pines-tooltip hidden";
    root.innerHTML = '<div class="core-pines-tooltip__panel" data-core-pines-tooltip-panel="1" role="tooltip"></div>';
    document.body.appendChild(root);
    root.addEventListener("mouseenter", function () {
      if (tooltipHideTimer) {
        window.clearTimeout(tooltipHideTimer);
        tooltipHideTimer = null;
      }
    });
    root.addEventListener("mouseleave", function () {
      scheduleCloseTooltip();
    });
    return root;
  }

  function closeTooltip() {
    const root = document.getElementById(TOOLTIP_ROOT_ID);
    if (!root) return;
    forgetFloatingAnchor("tooltip");
    root.classList.add("hidden");
    root.removeAttribute("data-core-pines-tooltip-variant");
    const panel = root.querySelector('[data-core-pines-tooltip-panel="1"]');
    if (panel) {
      panel.textContent = "";
      panel.style.left = "0px";
      panel.style.top = "0px";
    }
  }

  function scheduleCloseTooltip() {
    if (tooltipHideTimer) {
      window.clearTimeout(tooltipHideTimer);
    }
    tooltipHideTimer = window.setTimeout(function () {
      closeTooltip();
    }, 120);
  }

  function openTooltip(anchor, options) {
    const cfg = options && typeof options === "object" ? options : {};
    const message = String(cfg.message || "").trim();
    const title = String(cfg.title || "").trim();
    if (!(anchor instanceof HTMLElement) || (message === "" && title === "")) return;
    if (tooltipHideTimer) {
      window.clearTimeout(tooltipHideTimer);
      tooltipHideTimer = null;
    }
    const placement = String(cfg.placement || "top").trim().toLowerCase();
    const root = ensureTooltipRoot();
    const panel = root.querySelector('[data-core-pines-tooltip-panel="1"]');
    if (!panel) return;
    const variant = cfg.variant === "navigation" ? "navigation" : "default";
    root.dataset.corePinesTooltipVariant = variant;
    if (title !== "") {
      const heading = document.createElement("strong");
      heading.className = "core-pines-tooltip__title";
      heading.textContent = title;
      panel.replaceChildren(heading);
      if (message !== "") {
        const detail = document.createElement("span");
        detail.className = "core-pines-tooltip__detail";
        detail.textContent = message;
        panel.appendChild(detail);
      }
    } else {
      panel.textContent = message;
    }
    root.classList.remove("hidden");
    rememberFloatingAnchor("tooltip", anchor);
    const rect = anchor.getBoundingClientRect();
    panel.style.left = "0px";
    panel.style.top = "0px";
    window.requestAnimationFrame(function () {
      const pRect = panel.getBoundingClientRect();
      let nextX;
      let nextY;
      if (placement === "right" || placement === "left") {
        nextX = placement === "right"
          ? Math.round(rect.right + 10)
          : Math.round(rect.left - pRect.width - 10);
        nextY = Math.round(rect.top + (rect.height - pRect.height) / 2);
        if (placement === "right" && nextX + pRect.width > window.innerWidth - 8) {
          nextX = Math.round(rect.left - pRect.width - 10);
        } else if (placement === "left" && nextX < 8) {
          nextX = Math.round(rect.right + 10);
        }
      } else {
        nextX = Math.round(rect.left + (rect.width / 2) - (pRect.width / 2));
        nextY = placement === "bottom"
          ? Math.round(rect.bottom + 10)
          : Math.round(rect.top - pRect.height - 10);
        if (nextY < 8) nextY = Math.round(rect.bottom + 10);
        if (nextY + pRect.height > window.innerHeight - 8) {
          nextY = Math.round(rect.top - pRect.height - 10);
        }
      }
      const maxX = Math.max(8, window.innerWidth - pRect.width - 8);
      if (nextX > maxX) nextX = maxX;
      if (nextX < 8) nextX = 8;
      const maxY = Math.max(8, window.innerHeight - pRect.height - 8);
      if (nextY > maxY) nextY = maxY;
      if (nextY < 8) nextY = 8;
      panel.style.left = String(nextX) + "px";
      panel.style.top = String(nextY) + "px";
    });
  }

  function mountTooltips(scope) {
    const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
    root.querySelectorAll("[data-core-pines-tooltip='1']").forEach(function (node) {
      if (!(node instanceof HTMLElement)) return;
      if (node.dataset.corePinesTooltipBound === "1") return;
      node.dataset.corePinesTooltipBound = "1";
      const open = function () {
        openTooltip(node, {
          message: node.getAttribute("data-tooltip-content") || node.getAttribute("aria-label") || node.getAttribute("title") || "",
          title: node.getAttribute("data-tooltip-title") || "",
          placement: node.getAttribute("data-tooltip-placement") || "top",
          variant: node.getAttribute("data-tooltip-variant") || "default"
        });
      };
      node.addEventListener("mouseenter", open);
      node.addEventListener("focus", open);
      node.addEventListener("click", function (event) {
        if (node.getAttribute("data-tooltip-click") === "passthrough") {
          closeTooltip();
          return;
        }
        event.preventDefault();
        event.stopPropagation();
        open();
      });
      node.addEventListener("mouseleave", scheduleCloseTooltip);
      node.addEventListener("blur", scheduleCloseTooltip);
    });
  }

  function ensureHoverCardRoot() {
    let root = document.getElementById(HOVER_CARD_ROOT_ID);
    if (root) return root;
    root = document.createElement("div");
    root.id = HOVER_CARD_ROOT_ID;
    root.className = "core-pines-hover-card hidden";
    root.innerHTML = '<div class="core-pines-hover-card__panel" data-core-pines-hover-panel="1"></div>';
    document.body.appendChild(root);
    root.addEventListener("mouseenter", function () {
      if (hoverCardHideTimer) {
        window.clearTimeout(hoverCardHideTimer);
        hoverCardHideTimer = null;
      }
    });
    root.addEventListener("mouseleave", function () {
      scheduleCloseHoverCard();
    });
    return root;
  }

  function closeHoverCard() {
    const root = document.getElementById(HOVER_CARD_ROOT_ID);
    if (!root) return;
    forgetFloatingAnchor("hoverCard");
    root.classList.add("hidden");
    const panel = root.querySelector('[data-core-pines-hover-panel="1"]');
    if (panel) {
      panel.innerHTML = "";
      panel.style.left = "0px";
      panel.style.top = "0px";
    }
  }

  function scheduleCloseHoverCard() {
    if (hoverCardHideTimer) {
      window.clearTimeout(hoverCardHideTimer);
    }
    hoverCardHideTimer = window.setTimeout(function () {
      closeHoverCard();
    }, 140);
  }

  function fetchHoverCardHtml(entityType, entityId) {
    const key = String(entityType) + ":" + String(entityId);
    if (hoverCardCache.has(key)) {
      return Promise.resolve(hoverCardCache.get(key));
    }
    const url = "router.php?view=hover_card&entity_type=" + encodeURIComponent(String(entityType)) + "&entity_id=" + encodeURIComponent(String(entityId));
    return fetch(url, {
      method: "GET",
      credentials: "same-origin",
      headers: { "X-Requested-With": "XMLHttpRequest" }
    }).then(function (response) {
      return response.text().then(function (html) {
        if (!response.ok) {
          throw new Error(html || "No se pudo cargar la ficha.");
        }
        const safeHtml = String(html || "");
        hoverCardCache.set(key, safeHtml);
        return safeHtml;
      });
    });
  }

  function saveHoverRating(entityType, entityId, ratingValue) {
    const body = new URLSearchParams();
    body.set("entity_type", String(entityType || ""));
    body.set("entity_id", String(entityId || "0"));
    body.set("rating", String(ratingValue || "0"));
    return fetch("router.php?view=hover_card&action=save_rating", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        "X-Requested-With": "XMLHttpRequest"
      },
      body: body.toString()
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (payload) {
        if (!response.ok || !payload || payload.ok !== true) {
          throw new Error(payload && payload.error ? String(payload.error) : "No se pudo guardar la valoración.");
        }
        return payload;
      });
    });
  }

  function openHoverCard(anchor, options) {
    const cfg = options && typeof options === "object" ? options : {};
    const entityType = String(cfg.entityType || "").trim().toLowerCase();
    const entityId = parseInt(String(cfg.entityId || "0"), 10) || 0;
    if (!(anchor instanceof HTMLElement) || entityId <= 0 || !["client", "prospect", "user"].includes(entityType)) return;
    if (hoverCardHideTimer) {
      window.clearTimeout(hoverCardHideTimer);
      hoverCardHideTimer = null;
    }
    const root = ensureHoverCardRoot();
    const panel = root.querySelector('[data-core-pines-hover-panel="1"]');
    if (!panel) return;
    panel.innerHTML = '<div class="core-pines-hover-card-loading">Cargando...</div>';
    root.classList.remove("hidden");
    rememberFloatingAnchor("hoverCard", anchor);
    const rect = anchor.getBoundingClientRect();
    panel.style.left = "0px";
    panel.style.top = "0px";
    window.requestAnimationFrame(function () {
      const pRect = panel.getBoundingClientRect();
      let nextX = Math.round(rect.left + (rect.width / 2) - (pRect.width / 2));
      let nextY = Math.round(rect.bottom + 8);
      const maxX = Math.max(8, window.innerWidth - pRect.width - 8);
      if (nextX > maxX) nextX = maxX;
      if (nextX < 8) nextX = 8;
      if (nextY + pRect.height > window.innerHeight - 8) {
        nextY = Math.max(8, Math.round(rect.top - pRect.height - 8));
      }
      panel.style.left = String(nextX) + "px";
      panel.style.top = String(nextY) + "px";
    });
    fetchHoverCardHtml(entityType, entityId).then(function (html) {
      panel.innerHTML = html;
      mountRatings(panel);
      panel.querySelectorAll("[data-copy-value]").forEach(function (btn) {
        btn.addEventListener("click", function (event) {
          event.preventDefault();
          event.stopPropagation();
          const value = String(btn.getAttribute("data-copy-value") || "").trim();
          copyText({ value: value });
        });
      });
      panel.querySelectorAll("[data-hover-open-url]").forEach(function (btn) {
        btn.addEventListener("click", function () {
          const href = String(btn.getAttribute("data-hover-open-url") || "").trim();
          if (!href) return;
          closeHoverCard();
          if (typeof window.crmOpenView === "function") {
            window.crmOpenView(href, { target: "#main-content", swap: "innerHTML" });
          } else if (window.htmx && typeof window.htmx.ajax === "function") {
            window.htmx.ajax("GET", href, { target: "#main-content", swap: "innerHTML" });
          } else {
            window.location.href = href.replace("router.php?", "admin.php?");
          }
        });
      });
    }).catch(function () {
      panel.innerHTML = '<div class="core-pines-hover-card-error">No se pudo cargar la ficha.</div>';
    });
  }

  function mountHoverCards(scope) {
    const root = scope instanceof HTMLElement || scope instanceof Document ? scope : document;
    root.querySelectorAll("[data-core-hover-card='1']").forEach(function (node) {
      if (!(node instanceof HTMLElement)) return;
      if (node.dataset.hoverCardBound === "1") return;
      node.dataset.hoverCardBound = "1";
      const open = function () {
        openHoverCard(node, {
          entityType: node.getAttribute("data-hover-entity-type") || "",
          entityId: node.getAttribute("data-hover-entity-id") || "0"
        });
      };
      node.addEventListener("mouseenter", open);
      node.addEventListener("focus", open);
      node.addEventListener("mouseleave", scheduleCloseHoverCard);
      node.addEventListener("blur", scheduleCloseHoverCard);
    });
  }

  function ensureSlideoverRoot() {
    let root = document.getElementById(SLIDEOVER_ROOT_ID);
    if (root) return root;
    root = document.createElement("div");
    root.id = SLIDEOVER_ROOT_ID;
    root.className = "hidden fixed inset-0";
    root.style.zIndex = "260";
    root.innerHTML = [
      '<div data-core-pines-slideover-backdrop="1" class="absolute inset-0 bg-black/40"></div>',
      '<aside data-core-pines-slideover-panel="1" class="absolute top-0 right-0 h-full w-full max-w-3xl bg-surface border-l border-secondary/20 shadow-2xl translate-x-full transition-transform duration-200">',
      '  <div class="h-full flex flex-col">',
      '    <header class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">',
      '      <h3 data-core-pines-slideover-title="1" class="font-display font-bold text-primary uppercase tracking-tight">Detalle</h3>',
      '      <button type="button" data-core-pines-slideover-close="1" class="px-2 py-1 rounded-md border border-secondary/20 text-secondary hover:text-primary">Cerrar</button>',
      '    </header>',
      '    <div data-core-pines-slideover-body="1" class="flex-1 overflow-auto p-4"></div>',
      '  </div>',
      '</aside>'
    ].join("");
    document.body.appendChild(root);

    // El backdrop del slideover tampoco cierra, por el mismo motivo que el del
    // modal: el panel tiene su boton "Cerrar" en la cabecera.
    const close = function () { closeSlideover(); };
    root.querySelector('[data-core-pines-slideover-close="1"]').addEventListener("click", close);
    return root;
  }

  function openSlideover(options) {
    const cfg = options && typeof options === "object" ? options : {};
    const root = ensureSlideoverRoot();
    const panel = root.querySelector('[data-core-pines-slideover-panel="1"]');
    const titleNode = root.querySelector('[data-core-pines-slideover-title="1"]');
    const bodyNode = root.querySelector('[data-core-pines-slideover-body="1"]');
    if (titleNode) titleNode.textContent = String(cfg.title || "Detalle");
    if (bodyNode) {
      if (cfg.html != null) {
        bodyNode.innerHTML = String(cfg.html);
      } else if (cfg.node instanceof HTMLElement) {
        bodyNode.innerHTML = "";
        bodyNode.appendChild(cfg.node);
      } else {
        bodyNode.innerHTML = "";
      }
    }
    root.classList.remove("hidden");
    document.body.classList.add("crm-overlay-active");
    window.requestAnimationFrame(function () {
      panel && panel.classList.remove("translate-x-full");
    });
  }

  function closeSlideover() {
    const root = document.getElementById(SLIDEOVER_ROOT_ID);
    if (!root) return;
    const panel = root.querySelector('[data-core-pines-slideover-panel="1"]');
    if (panel) panel.classList.add("translate-x-full");
    window.setTimeout(function () {
      root.classList.add("hidden");
      document.body.classList.remove("crm-overlay-active");
    }, 190);
  }

  function ensureContextMenuRoot() {
    let root = document.getElementById(CONTEXT_MENU_ROOT_ID);
    const mountHost = (document.fullscreenElement instanceof HTMLElement) ? document.fullscreenElement : document.body;
    if (root) {
      if (root.parentNode !== mountHost) {
        try { mountHost.appendChild(root); } catch (_err) {}
      }
      return root;
    }
    root = document.createElement("div");
    root.id = CONTEXT_MENU_ROOT_ID;
    root.className = "core-pines-context-menu hidden";
    root.innerHTML = '<div class="core-pines-context-menu__panel" data-core-pines-context-menu-panel="1"></div>';
    mountHost.appendChild(root);
    return root;
  }

  function closeContextMenu(options) {
    const root = document.getElementById(CONTEXT_MENU_ROOT_ID);
    if (!root) return false;
    const wasOpen = !root.classList.contains("hidden");
    const cfg = options && typeof options === "object" ? options : {};
    const restoreFocus = cfg.restoreFocus === true;
    const trigger = contextMenuReturnFocus;
    if (contextMenuAnchor instanceof HTMLElement && contextMenuAnchor.isConnected) {
      contextMenuAnchor.setAttribute("aria-expanded", "false");
    }
    root.classList.add("hidden");
    root.removeAttribute("data-core-pines-context-menu-mode");
    const panel = root.querySelector('[data-core-pines-context-menu-panel="1"]');
    if (panel) {
      panel.replaceChildren();
      panel.onkeydown = null;
    }
    contextMenuReturnFocus = null;
    contextMenuAnchor = null;
    forgetFloatingAnchor("contextMenu");
    if (restoreFocus && trigger instanceof HTMLElement && trigger.isConnected) {
      trigger.focus();
    }
    return wasOpen;
  }

  /*
   * EL FOCO DE APERTURA NO PUEDE DESPLAZAR NADA.
   *
   * `focus()` pide al navegador que traiga el elemento a la vista, y para eso
   * DESPLAZA todos sus contenedores con scroll. Un panel flotante ya se ha
   * colocado él mismo dentro del viewport -es `position: fixed`-, así que ese
   * desplazamiento no hace falta; y sí hace daño, porque el navegador emite un
   * evento `scroll` en el contenedor del ANCLA -la tabla, que en el CRM tiene
   * `overflow-x-auto`- aunque la posición no cambie ni un píxel. El oyente de
   * scroll en fase de captura ve un evento que no viene del panel y cierra: el
   * menú nace y muere en el mismo fotograma, que es el "sale y se oculta en
   * menos de 1ms, como si naciera por detrás" que se reportó.
   *
   * `preventScroll: true` sólo se usa al ABRIR. En la navegación con flechas SÍ
   * se quiere desplazar, porque ahí el elemento enfocado puede estar fuera de
   * la lista visible del propio panel.
   */
  function focusFloatingItem(element) {
    if (!(element instanceof HTMLElement)) return;
    try {
      element.focus({ preventScroll: true });
    } catch (error) {
      element.focus();
    }
  }

  function focusContextMenuItem(panel, direction, preventScroll) {
    const items = Array.from(panel.querySelectorAll('[data-core-pines-context-menu-item="1"]:not(:disabled)'));
    if (items.length === 0) return;
    const currentIndex = items.indexOf(document.activeElement);
    const nextIndex = direction === "first" ? 0
      : direction === "last" ? items.length - 1
        : (currentIndex + direction + items.length) % items.length;
    if (preventScroll === true) focusFloatingItem(items[nextIndex]);
    else items[nextIndex].focus();
  }

  function renderActionMenuItems(panel, items) {
    panel.replaceChildren();
    panel.setAttribute("role", "menu");
    items.forEach(function (item) {
      if (!item || item.separator) {
        const sep = document.createElement("div");
        sep.className = "core-pines-context-menu__separator";
        sep.setAttribute("role", "separator");
        panel.appendChild(sep);
        return;
      }
      const btn = document.createElement("button");
      const disabled = item.disabled === true;
      btn.type = "button";
      btn.className = "core-pines-context-menu__item";
      btn.dataset.corePinesContextMenuItem = "1";
      btn.setAttribute("role", "menuitem");
      btn.tabIndex = -1;
      btn.disabled = disabled;
      if (disabled) btn.setAttribute("aria-disabled", "true");
      if (item.danger) btn.classList.add("is-danger");
      btn.textContent = String(item.label || "Acción");
      btn.addEventListener("click", function () {
        if (disabled) return;
        closeContextMenu({ restoreFocus: false });
        if (typeof item.onClick === "function") item.onClick();
      });
      panel.appendChild(btn);
    });
    panel.onkeydown = function (event) {
      if (event.key === "ArrowDown") {
        event.preventDefault();
        focusContextMenuItem(panel, 1);
      } else if (event.key === "ArrowUp") {
        event.preventDefault();
        focusContextMenuItem(panel, -1);
      } else if (event.key === "Home") {
        event.preventDefault();
        focusContextMenuItem(panel, "first");
      } else if (event.key === "End") {
        event.preventDefault();
        focusContextMenuItem(panel, "last");
      } else if (event.key === "Escape") {
        if (closeContextMenu({ restoreFocus: true })) event.preventDefault();
      }
    };
  }

  function positionContextMenuPanel(root, panel, x, y) {
    root.classList.remove("hidden");
    root.style.left = "0px";
    root.style.top = "0px";
    panel.style.left = "0px";
    panel.style.top = "0px";
    window.requestAnimationFrame(function () {
      if (root.classList.contains("hidden")) return;
      const rect = panel.getBoundingClientRect();
      const maxX = Math.max(8, window.innerWidth - rect.width - 8);
      const maxY = Math.max(8, window.innerHeight - rect.height - 8);
      const nextX = Math.max(8, Math.min(x, maxX));
      const nextY = Math.max(8, Math.min(y, maxY));
      panel.style.left = String(nextX) + "px";
      panel.style.top = String(nextY) + "px";
    });
  }

  function positionDropdownMenuPanel(root, panel, anchor, placement) {
    root.classList.remove("hidden");
    root.style.left = "0px";
    root.style.top = "0px";
    panel.style.left = "0px";
    panel.style.top = "0px";
    window.requestAnimationFrame(function () {
      if (root.classList.contains("hidden") || !anchor.isConnected) return;
      const anchorRect = anchor.getBoundingClientRect();
      const panelRect = panel.getBoundingClientRect();
      const alignEnd = String(placement || "bottom-start").endsWith("end");
      const preferTop = String(placement || "bottom-start").startsWith("top");
      const maxX = Math.max(8, window.innerWidth - panelRect.width - 8);
      const maxY = Math.max(8, window.innerHeight - panelRect.height - 8);
      let nextX = alignEnd ? anchorRect.right - panelRect.width : anchorRect.left;
      let nextY = preferTop ? anchorRect.top - panelRect.height - 8 : anchorRect.bottom + 8;
      if (!preferTop && nextY > maxY && anchorRect.top - panelRect.height - 8 >= 8) {
        nextY = anchorRect.top - panelRect.height - 8;
      } else if (preferTop && nextY < 8) {
        nextY = anchorRect.bottom + 8;
      }
      nextX = Math.max(8, Math.min(nextX, maxX));
      nextY = Math.max(8, Math.min(nextY, maxY));
      panel.style.left = String(nextX) + "px";
      panel.style.top = String(nextY) + "px";
      focusContextMenuItem(panel, "first", true);
    });
  }

  function ensureAssignmentPickerRoot() {
    let root = document.getElementById(ASSIGNMENT_PICKER_ROOT_ID);
    const mountHost = (document.fullscreenElement instanceof HTMLElement) ? document.fullscreenElement : document.body;
    if (root) {
      if (root.parentNode !== mountHost) {
        try { mountHost.appendChild(root); } catch (_err) {}
      }
      return root;
    }
    root = document.createElement("div");
    root.id = ASSIGNMENT_PICKER_ROOT_ID;
    root.className = "core-pines-assignment-picker hidden";
    root.innerHTML = '<section class="core-pines-assignment-picker__panel" data-core-pines-assignment-picker-panel="1" aria-label="Selector de asignación"></section>';
    mountHost.appendChild(root);
    return root;
  }

  function closeAssignmentPicker(options) {
    const root = document.getElementById(ASSIGNMENT_PICKER_ROOT_ID);
    if (!root || root.classList.contains("hidden")) return false;
    const cfg = options && typeof options === "object" ? options : {};
    const restoreFocus = cfg.restoreFocus !== false;
    root.classList.add("hidden");
    root.removeAttribute("aria-busy");
    const panel = root.querySelector('[data-core-pines-assignment-picker-panel="1"]');
    if (panel) panel.replaceChildren();
    const trigger = assignmentPickerReturnFocus;
    assignmentPickerReturnFocus = null;
    forgetFloatingAnchor("assignmentPicker");
    if (restoreFocus && trigger instanceof HTMLElement && trigger.isConnected) {
      trigger.focus();
    }
    return true;
  }

  function isSafeAssignmentPickerColor(value) {
    return /^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i.test(String(value || "").trim());
  }

  function focusAssignmentPickerItem(panel, direction) {
    const items = Array.from(panel.querySelectorAll('[data-core-pines-assignment-picker-item="1"]:not(:disabled)'));
    if (items.length === 0) return;
    const currentIndex = items.indexOf(document.activeElement);
    const nextIndex = direction === "first" ? 0
      : direction === "last" ? items.length - 1
        : (currentIndex + direction + items.length) % items.length;
    items[nextIndex].focus();
  }

  function openAssignmentPicker(options) {
    const cfg = options && typeof options === "object" ? options : {};
    const anchor = cfg.anchor instanceof HTMLElement ? cfg.anchor : null;
    const items = Array.isArray(cfg.items) ? cfg.items : [];
    /*
     * UN SELECTOR CON ANCLA SIEMPRE ABRE.
     *
     * Hasta aquí la condición era `!anchor || (items.length === 0 &&
     * cfg.emptyMessage == null)`: con el catálogo vacío, quien llamaba sin
     * `emptyMessage` obtenía un cierre EN SILENCIO. En pantalla eso se ve como
     * un botón que responde al clic y no levanta nada -sin error, sin aviso y
     * sin rastro en el DOM-, que es justo lo que se reportó del botón de
     * etiquetas de la tabla de Clientes en un inquilino sin etiquetas creadas.
     *
     * El vacío es un ESTADO del selector, no un motivo para no existir: el
     * anclaje ya prometió un panel al usuario. `emptyMessage` vuelve a ser lo
     * que decía su nombre -personalización del rótulo-, no el requisito para
     * que la primitiva no desaparezca. La rama de vacío de más abajo ya sabía
     * pintar el mensaje por defecto; lo único que sobraba era esta puerta.
     *
     * No se toca `openContextMenu` ni `openDropdownMenu`, que conservan su
     * cierre con lista vacía. La diferencia no es el anclaje sino el ORIGEN de
     * los elementos: un menú de acciones lo compone la vista en el propio
     * manejador -su lista es código, no datos-, así que "vacío" significa
     * "ninguna acción aplica", que es una respuesta legítima; medido sobre el
     * árbol, sus siete llamadas construyen listas fijas y no pueden quedar en
     * cero. Un selector de asignación, en cambio, se llena con el catálogo del
     * inquilino, que legítimamente puede estar vacío el primer día.
     */
    if (!anchor) {
      closeAssignmentPicker();
      return;
    }
    closeAssignmentPicker({ restoreFocus: false });
    const root = ensureAssignmentPickerRoot();
    const panel = root.querySelector('[data-core-pines-assignment-picker-panel="1"]');
    if (!panel) return;
    assignmentPickerReturnFocus = anchor;
    // Referencia síncrona: ver `rememberFloatingAnchor()`.
    rememberFloatingAnchor("assignmentPicker", anchor);
    panel.replaceChildren();

    const title = document.createElement("p");
    title.className = "core-pines-assignment-picker__title";
    title.textContent = String(cfg.title || "Asignar");
    panel.appendChild(title);

    const list = document.createElement("div");
    list.className = "core-pines-assignment-picker__list";
    list.setAttribute("role", "group");
    list.setAttribute("aria-label", String(cfg.title || "Asignar"));
    let busy = false;
    const setBusy = function (nextBusy) {
      busy = nextBusy;
      if (busy) root.setAttribute("aria-busy", "true");
      else root.removeAttribute("aria-busy");
      list.querySelectorAll('[data-core-pines-assignment-picker-item="1"]').forEach(function (item) {
        item.disabled = busy;
      });
    };

    items.forEach(function (item, index) {
      if (!item || item.id == null || String(item.id).trim() === "") return;
      let selected = item.selected === true;
      const button = document.createElement("button");
      button.type = "button";
      button.className = "core-pines-assignment-picker__item";
      button.dataset.corePinesAssignmentPickerItem = "1";
      button.dataset.assignmentPickerItemId = String(item.id);
      button.setAttribute("aria-pressed", selected ? "true" : "false");
      if (selected) button.classList.add("is-selected");
      button.tabIndex = index === 0 ? 0 : -1;

      const identity = document.createElement("span");
      identity.className = "core-pines-assignment-picker__identity";
      const dot = document.createElement("span");
      dot.className = "core-pines-assignment-picker__dot";
      if (isSafeAssignmentPickerColor(item.color)) {
        dot.style.setProperty("--core-pines-assignment-picker-item-color", String(item.color).trim());
      }
      const label = document.createElement("span");
      label.className = "core-pines-assignment-picker__label";
      label.textContent = String(item.label || "Elemento");
      identity.append(dot, label);
      const state = document.createElement("span");
      state.className = "core-pines-assignment-picker__state";
      state.textContent = selected ? "✓" : "+";
      button.append(identity, state);
      button.addEventListener("click", async function () {
        if (busy || typeof cfg.onToggle !== "function") return;
        setBusy(true);
        try {
          await cfg.onToggle(item, !selected);
          if (cfg.closeOnToggle === false) {
            selected = !selected;
            item.selected = selected;
            button.classList.toggle("is-selected", selected);
            button.setAttribute("aria-pressed", selected ? "true" : "false");
            state.textContent = selected ? "✓" : "+";
            setBusy(false);
            button.focus();
          } else {
            closeAssignmentPicker();
          }
        } catch (_error) {
          setBusy(false);
        }
      });
      list.appendChild(button);
    });

    if (!list.childElementCount) {
      const empty = document.createElement("p");
      empty.className = "core-pines-assignment-picker__empty";
      empty.textContent = String(cfg.emptyMessage || "No hay elementos disponibles.");
      panel.appendChild(empty);
      /*
       * SALIDA DEL VACÍO. Un rótulo deja al usuario sin siguiente paso: desde
       * este menú no había forma de crear la primera etiqueta y el gestor vive
       * en otro botón de la barra. `emptyAction` es opcional y la aporta el
       * dominio, que es quien sabe abrir su propio gestor.
       */
      const emptyAction = cfg.emptyAction && typeof cfg.emptyAction === "object" ? cfg.emptyAction : null;
      if (emptyAction && typeof emptyAction.onSelect === "function") {
        const emptyButton = document.createElement("button");
        emptyButton.type = "button";
        emptyButton.className = "core-pines-assignment-picker__empty-action";
        emptyButton.dataset.corePinesAssignmentPickerEmptyAction = "1";
        emptyButton.textContent = String(emptyAction.label || "Crear el primero");
        emptyButton.addEventListener("click", function () {
          closeAssignmentPicker({ restoreFocus: false });
          emptyAction.onSelect();
        });
        panel.appendChild(emptyButton);
      }
      // El panel vacío recibe el foco para que Escape y los lectores de
      // pantalla encuentren el estado, ya que no hay opción que enfocar.
      panel.tabIndex = -1;
    } else {
      list.addEventListener("keydown", function (event) {
        if (event.key === "ArrowDown") {
          event.preventDefault();
          focusAssignmentPickerItem(panel, 1);
        } else if (event.key === "ArrowUp") {
          event.preventDefault();
          focusAssignmentPickerItem(panel, -1);
        } else if (event.key === "Home") {
          event.preventDefault();
          focusAssignmentPickerItem(panel, "first");
        } else if (event.key === "End") {
          event.preventDefault();
          focusAssignmentPickerItem(panel, "last");
        }
      });
      panel.appendChild(list);
    }

    root.classList.remove("hidden");
    root.style.left = "0px";
    root.style.top = "0px";
    panel.style.left = "0px";
    panel.style.top = "0px";
    window.requestAnimationFrame(function () {
      if (root.classList.contains("hidden")) return;
      const anchorRect = anchor.getBoundingClientRect();
      const panelRect = panel.getBoundingClientRect();
      const maxX = Math.max(8, window.innerWidth - panelRect.width - 8);
      const maxY = Math.max(8, window.innerHeight - panelRect.height - 8);
      const nextX = Math.max(8, Math.min(anchorRect.left, maxX));
      const nextY = Math.max(8, Math.min(anchorRect.bottom + 8, maxY));
      panel.style.left = String(nextX) + "px";
      panel.style.top = String(nextY) + "px";
      const firstItem = panel.querySelector('[data-core-pines-assignment-picker-item="1"], [data-core-pines-assignment-picker-empty-action="1"]');
      // Sin `preventScroll` este foco desplaza el contenedor del ancla -la tabla
      // con `overflow-x-auto`- y el propio selector se cierra en el mismo
      // fotograma. Ver `focusFloatingItem()`.
      focusFloatingItem(firstItem instanceof HTMLElement ? firstItem : panel);
      // El ancla ya no puede moverse por culpa de la apertura: se reanota su
      // posición DESPUÉS de enfocar, que es la referencia contra la que se
      // decide si el desplazamiento la ha dejado huérfana.
      rememberFloatingAnchor("assignmentPicker", anchor);
    });
  }

  function openContextMenu(options) {
    const cfg = options && typeof options === "object" ? options : {};
    const items = Array.isArray(cfg.items) ? cfg.items : [];
    if (items.length === 0) {
      closeContextMenu();
      return;
    }
    const x = Number.isFinite(Number(cfg.x)) ? Number(cfg.x) : 0;
    const y = Number.isFinite(Number(cfg.y)) ? Number(cfg.y) : 0;
    closeContextMenu({ restoreFocus: false });
    contextMenuReturnFocus = null;
    contextMenuAnchor = null;
    // Un menú abierto en un punto del documento no tiene ancla a la que seguir:
    // sin referencia, cualquier desplazamiento lo deja huérfano y lo cierra.
    forgetFloatingAnchor("contextMenu");
    const root = ensureContextMenuRoot();
    const panel = root.querySelector('[data-core-pines-context-menu-panel="1"]');
    if (!panel) return;
    renderActionMenuItems(panel, items);
    root.dataset.corePinesContextMenuMode = "context";
    positionContextMenuPanel(root, panel, x, y);
  }

  function openDropdownMenu(options) {
    const cfg = options && typeof options === "object" ? options : {};
    const anchor = cfg.anchor instanceof HTMLElement ? cfg.anchor : null;
    const items = Array.isArray(cfg.items) ? cfg.items : [];
    if (!anchor || items.length === 0) {
      closeContextMenu();
      return;
    }
    closeContextMenu({ restoreFocus: false });
    const root = ensureContextMenuRoot();
    const panel = root.querySelector('[data-core-pines-context-menu-panel="1"]');
    if (!panel) return;
    contextMenuReturnFocus = anchor;
    contextMenuAnchor = anchor;
    rememberFloatingAnchor("contextMenu", anchor);
    anchor.setAttribute("aria-haspopup", "menu");
    anchor.setAttribute("aria-expanded", "true");
    renderActionMenuItems(panel, items);
    root.dataset.corePinesContextMenuMode = "dropdown";
    positionDropdownMenuPanel(root, panel, anchor, cfg.placement || "bottom-start");
  }

  function initContextMenuHooks() {
    document.addEventListener("click", function (event) {
      // Las acciones del menú se cierran desde su propio listener. Cerrarlo aquí,
      // en fase de captura, eliminaba el botón antes de que su acción se ejecutara.
      // El root cubre todo el viewport para situar el panel, así que la pregunta
      // es por el PANEL, no por el root: comprobar root.contains() mantenía
      // activo el overlay al pulsar fuera del menú.
      if (clickLeavesFloating("contextMenu", event)) closeContextMenu({ restoreFocus: false });
    }, true);
    document.addEventListener("click", function (event) {
      if (clickLeavesFloating("assignmentPicker", event)) closeAssignmentPicker();
    }, true);
    /*
     * LA FICHA FLOTANTE ES UNA SUPERFICIE, NO UN AVISO.
     *
     * Trae enlaces, botones de copiar y la valoración, y su panel es
     * `pointer-events: auto` y desplazable. Cerrarla ante CUALQUIER clic la
     * mataba justo cuando se iba a usar -y `closeHoverCard()` vacía el panel,
     * así que el botón desaparecía bajo el dedo-. Se cierra igual que el
     * selector: cuando el clic nace fuera de ella y de su ancla.
     */
    document.addEventListener("click", function (event) {
      if (clickLeavesFloating("hoverCard", event)) closeHoverCard();
    }, true);
    /*
     * EL GLOBO DE AYUDA NO ES UN MENÚ, Y POR ESO NO HEREDA TODA LA REGLA.
     *
     * Su vida la gobiernan el puntero y el foco: nace en `mouseenter`/`focus` y
     * muere en `mouseleave`/`blur` con su propio retardo, que es lo que deja
     * llevar el ratón hasta él. Un "clic fuera cierra" es por tanto redundante
     * -al salir del disparador ya se ha ido- y hacía daño en dos sitios: el
     * clic sobre el disparador es el que lo ABRE en pantallas táctiles
     * (`mountTooltips` lo enlaza), y cerrarlo en fase de captura para que el
     * destino lo reabra es exactamente el parpadeo reportado; y un clic dentro
     * del propio globo -que es `pointer-events: auto`, se puede seleccionar su
     * texto- lo borraba. Queda sólo el cierre que sigue teniendo sentido: un
     * clic que nace fuera del globo y fuera de lo que el globo describe.
     */
    document.addEventListener("click", function (event) {
      if (clickLeavesFloating("tooltip", event)) closeTooltip();
    }, true);
    // Las cuatro superficies ancladas comparten la misma pregunta -"¿este
    // desplazamiento me ha dejado huérfano?"-, así que comparten el mismo
    // ayudante. Ver `scrollOrphansFloating()`.
    document.addEventListener("scroll", function (event) {
      if (scrollOrphansFloating("contextMenu", event)) closeContextMenu({ restoreFocus: false });
      if (scrollOrphansFloating("assignmentPicker", event)) closeAssignmentPicker({ restoreFocus: false });
      if (scrollOrphansFloating("hoverCard", event)) closeHoverCard();
      if (scrollOrphansFloating("tooltip", event)) closeTooltip();
    }, true);
    /*
     * El cambio de tamaño se mide igual que el desplazamiento. No todo `resize`
     * mueve el ancla -la barra de direcciones del móvil al ocultarse, el teclado
     * en pantalla al abrirse, o el propio navegador al preparar una captura
     * emiten uno sin que la página se recoloque-, y cerrar ante cualquiera de
     * ellos hacía desaparecer un panel que seguía perfectamente colocado.
     */
    window.addEventListener("resize", function () {
      if (floatingAnchorMoved("contextMenu")) closeContextMenu({ restoreFocus: false });
      if (floatingAnchorMoved("assignmentPicker")) closeAssignmentPicker({ restoreFocus: false });
      if (floatingAnchorMoved("hoverCard")) closeHoverCard();
      if (floatingAnchorMoved("tooltip")) closeTooltip();
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape") {
        if (closeAssignmentPicker()) {
          event.preventDefault();
          return;
        }
        if (closeContextMenu({ restoreFocus: true })) {
          event.preventDefault();
          return;
        }
        closeHoverCard();
        closeTooltip();
        const roots = Array.from(modalOpenRoots);
        const topmostModal = roots[roots.length - 1];
        if (canDismissModal(topmostModal)) closeTopmostModal();
      }
    });
    document.addEventListener("fullscreenchange", function () {
      ensureContextMenuRoot();
      closeContextMenu({ restoreFocus: false });
      ensureAssignmentPickerRoot();
      closeAssignmentPicker({ restoreFocus: false });
    });
  }

  initGlobalHooks();
  initContextMenuHooks();
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function () { mountAll(document); });
  } else {
    mountAll(document);
  }

  window.CorePines = {
    toast: toast,
    mountSelect: function (root) {
      return window.CoreSelect && typeof window.CoreSelect.mount === 'function'
        ? window.CoreSelect.mount(root || document)
        : Promise.resolve([]);
    },
    mountRatings: mountRatings,
    setRatingGroup: applyRatingGroupState,
    openSlideover: openSlideover,
    closeSlideover: closeSlideover,
    openModal: openModal,
    closeModal: closeModal,
    closeTopmostModal: closeTopmostModal,
    mountModals: mountModals,
    copyText: copyText,
    openContextMenu: openContextMenu,
    openDropdownMenu: openDropdownMenu,
    closeContextMenu: closeContextMenu,
    openAssignmentPicker: openAssignmentPicker,
    closeAssignmentPicker: closeAssignmentPicker,
    mountHoverCards: mountHoverCards,
    openHoverCard: openHoverCard,
    closeHoverCard: closeHoverCard,
    mountTooltips: mountTooltips,
    openTooltip: openTooltip,
    closeTooltip: closeTooltip,
    mountAll: mountAll,
    mountTabs: mountTabs,
    activateTab: activateTab
  };
  window.crmNotify = function (message, type, extra) {
    const payload = Object.assign({}, (extra && typeof extra === "object") ? extra : {}, {
      message: String(message || ""),
      type: String(type || "info")
    });
    toast(payload);
  };
})();
