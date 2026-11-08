/**
 * Contra reembolso con comisión
 * Muestra la comisión en el resumen del checkout al elegir la opción de pago.
 * Compatible con los temas Classic (1.7/8/9) y Hummingbird. Sin dependencias.
 * Convive con otros módulos de comisión (contra reembolso / PayPal): cada uno
 * deshace solo lo que ha aplicado y aplica en diferido.
 */
(function () {
  'use strict';

  var DATA_CLASS = 'josracodfee-data';
  var FEE_LINE_ID = 'cart-subtotal-josracodfee';
  var VALUE_SELECTOR = '.value, .cart-summary__value';
  var originals = [];
  var applied = false;

  function totalsContainers() {
    return document.querySelectorAll('.js-cart-summary-totals, .cart-summary-totals');
  }

  function saveOriginals() {
    originals = [];
    var containers = totalsContainers();
    for (var i = 0; i < containers.length; i++) {
      originals.push({ el: containers[i], html: containers[i].innerHTML });
    }
  }

  function restore() {
    if (!applied) {
      return;
    }
    for (var i = 0; i < originals.length; i++) {
      if (document.body.contains(originals[i].el)) {
        originals[i].el.innerHTML = originals[i].html;
      }
    }
    var lines = document.querySelectorAll('[id="' + FEE_LINE_ID + '"]');
    for (var j = 0; j < lines.length; j++) {
      lines[j].parentNode.removeChild(lines[j]);
    }
    applied = false;
  }

  function setValue(line, text) {
    var value = line ? line.querySelector(VALUE_SELECTOR) : null;
    if (value) {
      value.textContent = text;
    }
  }

  function apply(data) {
    restore();
    saveOriginals();

    var ships = document.querySelectorAll('[id="cart-subtotal-shipping"]');
    for (var i = 0; i < ships.length; i++) {
      var line = ships[i].cloneNode(true);
      line.id = FEE_LINE_ID;
      var label = line.querySelector('.label, .cart-summary__label');
      if (label) {
        label.textContent = data.label;
      }
      setValue(line, data.fee);
      var small = line.querySelector('small, .shipping-name');
      if (small) {
        small.parentNode.removeChild(small);
      }
      ships[i].parentNode.insertBefore(line, ships[i].nextSibling);
    }

    var containers = totalsContainers();
    for (var c = 0; c < containers.length; c++) {
      var rows = [];
      for (var k = 0; k < containers[c].children.length; k++) {
        if (containers[c].children[k].querySelector(VALUE_SELECTOR)) {
          rows.push(containers[c].children[k]);
        }
      }
      if (!rows.length) {
        continue;
      }
      if (data.mode === 'two' && rows.length >= 2) {
        setValue(rows[0], data.total_excl);
        setValue(rows[1], data.total_incl);
        if (rows[2]) {
          setValue(rows[2], data.tax);
        }
      } else {
        setValue(rows[0], data.total_one);
        if (rows[1]) {
          setValue(rows[1], data.tax);
        }
      }
    }
    applied = true;
  }

  function dataFor(input) {
    if (!input || !input.id) {
      return null;
    }
    var info = document.getElementById(input.id + '-additional-information');
    var holder = info ? info.querySelector('.' + DATA_CLASS) : null;
    if (!holder) {
      return null;
    }
    try {
      return JSON.parse(holder.getAttribute('data-summary'));
    } catch (e) {
      return null;
    }
  }

  function refresh() {
    // Primero se deshace (síncrono) y después se aplica (diferido), para no pisar a otros módulos
    restore();
    setTimeout(function () {
      var data = dataFor(document.querySelector('input[name="payment-option"]:checked'));
      if (data) {
        apply(data);
      }
    }, 0);
  }

  document.addEventListener('change', function (e) {
    if (e.target && e.target.name === 'payment-option') {
      refresh();
    }
  });

  function init() {
    refresh();
    if (typeof window.prestashop !== 'undefined' && typeof window.prestashop.on === 'function') {
      window.prestashop.on('updatedCart', function () {
        // El tema vuelve a pintar el resumen: lo aplicado ya no existe
        applied = false;
        originals = [];
        setTimeout(refresh, 50);
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
