{**
 * Contra reembolso con comisión - información de la opción de pago
 *}
<div class="josracodfee-info">
  {if $josracodfee.description}
    <div class="josracodfee-description">{$josracodfee.description nofilter}</div>
  {/if}

  {if $josracodfee.has_fee}
    <table class="josracodfee-breakdown">
      <tr>
        <td>{l s='Total del pedido' mod='josracodfee'}</td>
        <td class="josracodfee-amount">{$josracodfee.total_formatted|escape:'html':'UTF-8'}</td>
      </tr>
      <tr>
        <td>{l s='Comisión contra reembolso' mod='josracodfee'}{if $josracodfee.fee_tax_label} <small>({$josracodfee.fee_tax_label|escape:'html':'UTF-8'})</small>{/if}</td>
        <td class="josracodfee-amount">+ {$josracodfee.fee_formatted|escape:'html':'UTF-8'}</td>
      </tr>
      <tr class="josracodfee-total">
        <td>{if $josracodfee.is_pickup}{l s='A pagar al recoger' mod='josracodfee'}{else}{l s='A pagar en la entrega' mod='josracodfee'}{/if}</td>
        <td class="josracodfee-amount">{$josracodfee.total_with_fee_formatted|escape:'html':'UTF-8'}</td>
      </tr>
    </table>
  {elseif !$josracodfee.description}
    <p>
      {if $josracodfee.is_pickup}
        {l s='Pagarás %s al recoger tu pedido.' sprintf=[$josracodfee.total_formatted] mod='josracodfee'}
      {else}
        {l s='Pagarás %s en efectivo al recibir tu pedido.' sprintf=[$josracodfee.total_formatted] mod='josracodfee'}
      {/if}
    </p>
  {/if}

  {if $josracodfee.summary_json}
    <span class="josracodfee-data" data-summary="{$josracodfee.summary_json|escape:'html':'UTF-8'}" hidden></span>
  {/if}
</div>
