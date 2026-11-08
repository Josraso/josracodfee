/**
 * Contra reembolso con comisión - configuración
 */
(function ($) {
  'use strict';

  function toggleFields() {
    var type = parseInt($('select[name="fee_type"]').val(), 10);
    var taxMode = parseInt($('select[name="tax_mode"]').val(), 10);
    var hasFee = type !== 3;

    $('.josracodfee-fee').toggle(hasFee);
    $('.josracodfee-fixed').toggle(type === 0 || type === 2);
    $('.josracodfee-percent').toggle(type === 1 || type === 2);
    $('.josracodfee-taxrule').toggle(hasFee && taxMode === 1);
  }

  $(function () {
    if (!$('select[name="fee_type"]').length) {
      return;
    }

    $(document).on('change', 'select[name="fee_type"], select[name="tax_mode"]', toggleFields);
    toggleFields();

    if ($.fn.chosen) {
      $('select.josracodfee-chosen').chosen({
        width: '100%',
        placeholder_text_multiple: ' ',
        search_contains: true
      });
    }
  });
})(jQuery);
