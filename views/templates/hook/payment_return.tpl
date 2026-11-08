{**
 * Contra reembolso con comisión - página de confirmación de pedido
 *}
<div class="josracodfee-return">
  <p>
    {l s='Tu pedido %s se ha registrado correctamente.' sprintf=[$josracodfee_return.reference] mod='josracodfee'}
  </p>
  <p>
    {if $josracodfee_return.is_pickup}
      {l s='Importe a pagar al recoger el pedido:' mod='josracodfee'}
    {else}
      {l s='Importe a pagar en efectivo al transportista:' mod='josracodfee'}
    {/if}
    <strong>{$josracodfee_return.total|escape:'html':'UTF-8'}</strong>
    {if $josracodfee_return.fee}
      <br><small>{l s='Incluye una comisión de contra reembolso de %s.' sprintf=[$josracodfee_return.fee] mod='josracodfee'}</small>
    {/if}
  </p>
</div>
