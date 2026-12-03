/**
 * AIFEC — GM abandoned carts: la vista previa en vivo de los correos y el botón de copiar la cláusula legal.
 */
(function () {
  'use strict';

  var form = document.querySelector('form[data-gmc-form]');
  if (form && window.fetch && typeof FormData !== 'undefined') {
    preview(form);
  }

  function preview(form) {
    var url = form.getAttribute('data-gmc-preview');
    var frame = document.querySelector('iframe[data-gmc-frame]');
    if (!url || !frame) {
      return;
    }
    var timer = 0;
    var asked = 0;

    function value(selector) {
      var field = form.querySelector(selector);
      return field ? field.value : '';
    }

    // La etapa que se ve es la de la pestaña abierta.
    function step() {
      var tab = form.querySelector('[data-gmc-step][aria-selected="true"]') || document.querySelector('[data-gmc-step][aria-selected="true"]');
      return tab ? tab.getAttribute('data-gmc-step') : '8';
    }

    function render() {
      var current = step();
      var panel = document.querySelector('[data-gmc-panel="' + current + '"]');
      var body = new FormData();
      body.append('_token', value('input[name="_token"]'));
      body.append('lang', value('input[name="lang"]'));
      body.append('step', current);
      body.append('design', value('input[name="design"]:checked'));
      ['subject', 'preheader', 'headline', 'body', 'cta'].forEach(function (name) {
        var field = panel ? panel.querySelector('[data-gmc-field="' + name + '"]') : null;
        body.append(name, field ? field.value : '');
      });
      var mine = ++asked;
      fetch(url, {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'X-Requested-With': 'fetch' }
      }).then(function (response) {
        return response.ok ? response.text() : null;
      }).then(function (html) {
        // Solo vale la respuesta de la última petición.
        if (html !== null && mine === asked) {
          frame.srcdoc = html;
        }
      }).catch(function () {
        return null;
      });
    }

    function later() {
      window.clearTimeout(timer);
      timer = window.setTimeout(render, 350);
    }

    form.addEventListener('input', later);
    form.addEventListener('change', later);
    document.addEventListener('click', function (event) {
      if (event.target.closest && event.target.closest('[data-gmc-step]')) {
        later();
      }
    });
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('[data-gmc-copy]') : null;
    if (!button) {
      return;
    }
    var clause = document.querySelector('textarea[data-gmc-clause]');
    var note = document.querySelector('[data-gmc-copied]');
    if (!clause) {
      return;
    }
    function say(attribute) {
      if (note) {
        note.textContent = button.getAttribute(attribute) || '';
      }
    }
    // Sin portapapeles (página sin https), se selecciona el texto y se intenta la copia clásica.
    function classic() {
      clause.focus();
      clause.select();
      var done = false;
      try {
        done = document.execCommand('copy');
      } catch (error) {
        done = false;
      }
      say(done ? 'data-gmc-done' : 'data-gmc-fail');
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(clause.value).then(function () {
        say('data-gmc-done');
      }, classic);
    } else {
      classic();
    }
  });
})();
