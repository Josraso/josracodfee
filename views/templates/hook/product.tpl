{**
 * Contra reembolso con comisión - aviso en la ficha de producto
 *}
<div class="josracodfee-product">
  <svg class="josracodfee-product-icon" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
    <path fill="currentColor" d="M2 6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6zm2 0v2a2 2 0 0 0 2-2H4zm14 0a2 2 0 0 0 2 2V6h-2zm2 10a2 2 0 0 0-2 2h2v-2zM6 18a2 2 0 0 0-2-2v2h2zm6-9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/>
  </svg>
  <span>
    {if $josracodfee_product.cod && $josracodfee_product.pickup}
      {l s='Disponible pago contra reembolso y pago al recoger' mod='josracodfee'}
    {elseif $josracodfee_product.pickup}
      {l s='Disponible pago al recoger' mod='josracodfee'}
    {else}
      {l s='Disponible pago contra reembolso' mod='josracodfee'}
    {/if}
  </span>
</div>
