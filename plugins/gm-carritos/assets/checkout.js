/**
 * AIFEC — GM abandoned carts: coloca la casilla de permiso bajo el correo y manda cada cambio. No toca el pedido.
 */
(function () {
  'use strict';

  var box = document.querySelector('[data-gmc-consent]');
  var form = document.querySelector('[data-af-checkout-form]');
  if (!box || !form || !window.fetch || typeof FormData === 'undefined') {
    return;
  }
  var url = box.getAttribute('data-gmc-url');
  var controls = Array.prototype.slice.call(box.querySelectorAll('[data-gmc-channel]'));
  var sent = {};

  var contact = document.getElementById('af-co-contact');
  if (contact) {
    contact.appendChild(box);
  }
  box.hidden = false;

  function email() {
    var input = form.querySelector('input[name="email"]');
    var value = input ? input.value.trim() : '';
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? value : '';
  }

  function phone() {
    var inputs = form.querySelectorAll('input[name$="[phone]"]');
    for (var i = 0; i < inputs.length; i++) {
      if (!inputs[i].disabled && inputs[i].value.replace(/\D/g, '').length >= 9) {
        return inputs[i].value.trim();
      }
    }
    return '';
  }

  // Un sí necesita a quién escribir; un no solo se manda si antes hubo un sí.
  function sync(control) {
    var channel = control.getAttribute('data-gmc-channel');
    var granted = control.checked;
    var address = email();
    var number = phone();
    if (granted && (address === '' || (channel === 'whatsapp' && number === ''))) {
      return;
    }
    if (!granted && sent[channel] === undefined && !control.defaultChecked) {
      return;
    }
    var state = (granted ? '1' : '0') + '|' + address + '|' + number;
    if (sent[channel] === state) {
      return;
    }
    sent[channel] = state;
    var body = new FormData();
    body.append('channel', channel);
    body.append('granted', granted ? '1' : '0');
    body.append('email', address);
    body.append('phone', number);
    fetch(url, {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' }
    }).then(function (response) {
      if (!response.ok) {
        delete sent[channel];
      }
    }).catch(function () {
      delete sent[channel];
    });
  }

  // Marcar la casilla no cambia el pedido: el cambio no sube al formulario para que no se recalcule.
  box.addEventListener('change', function (event) {
    event.stopPropagation();
    if (event.target.getAttribute('data-gmc-channel')) {
      sync(event.target);
    }
  });

  // El correo o el teléfono pueden llegar después (escritos, dictados o rellenados de una vez).
  function recheck() {
    controls.forEach(function (control) {
      if (control.checked) {
        sync(control);
      }
    });
  }
  var timer = 0;
  function later() {
    window.clearTimeout(timer);
    timer = window.setTimeout(recheck, 400);
  }
  form.addEventListener('change', later);
  form.addEventListener('focusout', later);
})();
