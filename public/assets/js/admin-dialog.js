/**
 * Admin-styled confirm / alert (replaces window.confirm / window.alert).
 */
(function () {
  let root = null;
  let titleEl = null;
  let messageEl = null;
  let okBtn = null;
  let altBtn = null;
  let cancelBtn = null;
  let pendingResolve = null;
  let pendingMode = 'confirm';

  function ensureDialog() {
    if (root) {
      return;
    }
    root = document.createElement('div');
    root.className = 'modal admin-dialog';
    root.id = 'admin-dialog';
    root.setAttribute('aria-hidden', 'true');
    root.innerHTML = (
      '<div class="modal-backdrop" data-admin-dialog-close></div>'
      + '<div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title">'
      + '<h2 id="admin-dialog-title"></h2>'
      + '<p class="admin-dialog-message" id="admin-dialog-message"></p>'
      + '<div class="modal-actions">'
      + '<button type="button" class="btn btn-ghost" data-admin-dialog-cancel>Cancel</button>'
      + '<button type="button" class="btn btn-primary" data-admin-dialog-ok>OK</button>'
      + '<button type="button" class="btn btn-danger" data-admin-dialog-alt hidden>Remove access</button>'
      + '</div></div>'
    );
    document.body.appendChild(root);
    titleEl = root.querySelector('#admin-dialog-title');
    messageEl = root.querySelector('#admin-dialog-message');
    okBtn = root.querySelector('[data-admin-dialog-ok]');
    altBtn = root.querySelector('[data-admin-dialog-alt]');
    cancelBtn = root.querySelector('[data-admin-dialog-cancel]');

    root.querySelector('[data-admin-dialog-close]')?.addEventListener('click', () => close(false));
    cancelBtn?.addEventListener('click', () => close(false));
    okBtn?.addEventListener('click', () => close(pendingMode === 'choice' ? 'keep' : true));
    altBtn?.addEventListener('click', () => close('remove'));

    document.addEventListener('keydown', (e) => {
      if (!root.classList.contains('is-open')) {
        return;
      }
      if (e.key === 'Escape') {
        e.preventDefault();
        close(false);
      }
    });
  }

  function close(result) {
    if (!root) {
      return;
    }
    root.classList.remove('is-open');
    root.setAttribute('aria-hidden', 'true');
    const resolve = pendingResolve;
    pendingResolve = null;
    if (resolve) {
      if (pendingMode === 'alert') {
        resolve();
      } else if (pendingMode === 'choice') {
        resolve(result === 'keep' || result === 'remove' ? result : false);
      } else {
        resolve(!!result);
      }
    }
  }

  function open(opts) {
    ensureDialog();
    const o = opts || {};
    const mode = o.mode === 'alert' ? 'alert' : (o.mode === 'choice' ? 'choice' : 'confirm');
    pendingMode = mode;

    if (titleEl) {
      titleEl.textContent = o.title || (mode === 'alert' ? 'Notice' : 'Confirm action');
    }
    if (messageEl) {
      messageEl.textContent = o.message || '';
    }
    if (okBtn) {
      okBtn.textContent = o.confirmLabel || (mode === 'alert' ? 'OK' : (mode === 'choice' ? 'Keep access' : 'Confirm'));
      okBtn.className = 'btn ' + (o.danger && mode !== 'choice' ? 'btn-danger' : 'btn-primary');
    }
    if (altBtn) {
      altBtn.hidden = mode !== 'choice';
      altBtn.textContent = o.removeLabel || 'Remove access';
    }
    if (cancelBtn) {
      cancelBtn.style.display = mode === 'alert' ? 'none' : '';
      cancelBtn.textContent = o.cancelLabel || 'Cancel';
    }

    root.classList.add('is-open');
    root.setAttribute('aria-hidden', 'false');
    window.setTimeout(() => okBtn?.focus(), 0);

    return new Promise((resolve) => {
      pendingResolve = resolve;
    });
  }

  window.wwmAdminChoice = function (opts) {
    return open(Object.assign({ mode: 'choice' }, opts || {}));
  };

  window.wwmAdminConfirm = function (opts) {
    return open(Object.assign({ mode: 'confirm' }, opts || {}));
  };

  window.wwmAdminAlert = function (opts) {
    if (typeof opts === 'string') {
      return open({ mode: 'alert', message: opts });
    }
    return open(Object.assign({ mode: 'alert' }, opts || {}));
  };

  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) {
      return;
    }
    if (form.dataset.confirmBypass === '1') {
      return;
    }
    if (form.hasAttribute('data-refund-choice')) {
      e.preventDefault();
      const course = form.getAttribute('data-course-label') || 'this course';
      wwmAdminChoice({
        title: 'Mark this payment as refunded?',
        message: 'The amount drops out of dashboard revenue. Keep paid access to ' + course + ', or remove it?',
        confirmLabel: 'Keep access',
        removeLabel: 'Remove access',
      }).then((choice) => {
        if (choice !== 'keep' && choice !== 'remove') {
          return;
        }
        const input = form.querySelector('input[name="revoke_access"]');
        if (input) {
          input.value = choice === 'remove' ? '1' : '0';
        }
        form.dataset.confirmBypass = '1';
        form.requestSubmit();
        delete form.dataset.confirmBypass;
      });
      return;
    }
    const msg = form.getAttribute('data-confirm');
    if (!msg) {
      return;
    }
    e.preventDefault();
    wwmAdminConfirm({
      title: form.getAttribute('data-confirm-title') || 'Confirm action',
      message: msg,
      danger: form.hasAttribute('data-confirm-danger'),
      confirmLabel: form.getAttribute('data-confirm-ok') || 'Confirm',
    }).then((ok) => {
      if (!ok) {
        return;
      }
      form.dataset.confirmBypass = '1';
      form.requestSubmit();
      delete form.dataset.confirmBypass;
    });
  }, true);
})();
