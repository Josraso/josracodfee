{**
 * Contra reembolso con comisión - bloque en el pedido del back office
 *}
{if $josracodfee_admin.new_layout}
<div class="card mt-2" id="josracodfee-admin-order">
  <div class="card-header">
    <h3 class="card-header-title">
      <i class="material-icons">payments</i>
      {if $josracodfee_admin.is_pickup}{l s='Pago al recoger' mod='josracodfee'}{else}{l s='Contra reembolso' mod='josracodfee'}{/if}
    </h3>
  </div>
  <div class="card-body">
{else}
<div class="panel" id="josracodfee-admin-order">
  <div class="panel-heading">
    <i class="icon-money"></i>
    {if $josracodfee_admin.is_pickup}{l s='Pago al recoger' mod='josracodfee'}{else}{l s='Contra reembolso' mod='josracodfee'}{/if}
  </div>
  <div>
{/if}
    <p class="mb-1">{l s='Regla aplicada:' mod='josracodfee'} <strong>{$josracodfee_admin.rule|escape:'html':'UTF-8'}</strong></p>
    {if $josracodfee_admin.has_fee}
      <p class="mb-1">
        {l s='Comisión:' mod='josracodfee'}
        <strong>{$josracodfee_admin.fee_incl|escape:'html':'UTF-8'}</strong>
        ({$josracodfee_admin.fee_excl|escape:'html':'UTF-8'} {l s='sin impuestos' mod='josracodfee'}{if $josracodfee_admin.tax_rate}, {$josracodfee_admin.tax_rate|escape:'html':'UTF-8'}{/if})
      </p>
      <p class="mb-0 text-muted">
        {l s='La comisión está incluida en los gastos de envío. Envío sin comisión:' mod='josracodfee'}
        {$josracodfee_admin.shipping|escape:'html':'UTF-8'}
      </p>
    {else}
      <p class="mb-0 text-muted">{l s='Sin comisión.' mod='josracodfee'}</p>
    {/if}
  </div>
</div>
