{**
 * Contra reembolso con comisión - página intermedia de confirmación
 *}
{extends file='page.tpl'}

{block name='page_title'}
  {l s='Confirmar pedido' mod='josracodfee'}
{/block}

{block name='page_content'}
  <section class="josracodfee-confirm">
    <h2 class="h4">{$josracodfee.title|escape:'html':'UTF-8'}</h2>

    {if $josracodfee.logo}
      <p><img src="{$josracodfee.logo|escape:'html':'UTF-8'}" alt="" class="josracodfee-confirm-logo"></p>
    {/if}

    {if $josracodfee.description}
      <div class="josracodfee-description">{$josracodfee.description nofilter}</div>
    {/if}

    <table class="josracodfee-breakdown">
      <tr>
        <td>{l s='Total del pedido' mod='josracodfee'}</td>
        <td class="josracodfee-amount">{$josracodfee.total_formatted|escape:'html':'UTF-8'}</td>
      </tr>
      {if $josracodfee.has_fee}
        <tr>
          <td>{l s='Comisión contra reembolso' mod='josracodfee'}{if $josracodfee.fee_tax_label} <small>({$josracodfee.fee_tax_label|escape:'html':'UTF-8'})</small>{/if}</td>
          <td class="josracodfee-amount">+ {$josracodfee.fee_formatted|escape:'html':'UTF-8'}</td>
        </tr>
      {/if}
      <tr class="josracodfee-total">
        <td>{if $josracodfee.is_pickup}{l s='A pagar al recoger' mod='josracodfee'}{else}{l s='A pagar en la entrega' mod='josracodfee'}{/if}</td>
        <td class="josracodfee-amount">{$josracodfee.total_with_fee_formatted|escape:'html':'UTF-8'}</td>
      </tr>
    </table>

    <form action="{$josracodfee.validation_url|escape:'html':'UTF-8'}" method="post" class="josracodfee-confirm-actions">
      <a href="{$josracodfee_order_url|escape:'html':'UTF-8'}" class="btn btn-outline-secondary btn-secondary">
        {l s='Elegir otro método de pago' mod='josracodfee'}
      </a>
      <button type="submit" class="btn btn-primary">
        {l s='Confirmar pedido' mod='josracodfee'}
      </button>
    </form>
  </section>
{/block}
