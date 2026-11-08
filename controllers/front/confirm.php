<?php
/**
 * Contra reembolso con comisión - Página de confirmación (opcional)
 *
 * @author    Jose
 * @license   Comercial
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosracodfeeConfirmModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var Josracodfee */
    public $module;

    public function initContent()
    {
        parent::initContent();

        $cart = $this->context->cart;
        if (!Validate::isLoadedObject($cart) || !$cart->id_customer || !$cart->id_address_delivery || !$this->module->active) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        $rule = JosraCodfeeService::getApplicableRule($cart, (int) Tools::getValue('rule'));
        if (!$rule) {
            $this->errors[] = $this->module->l('El pago contra reembolso ya no está disponible para este pedido.', 'confirm');
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
        }

        $fee = JosraCodfeeService::computeFee($rule, $cart);
        $vars = $this->module->getDisplayVars($cart, $rule, $fee);

        $this->context->smarty->assign([
            'josracodfee' => $vars,
            'josracodfee_products' => (int) $cart->nbProducts(),
            'josracodfee_order_url' => $this->context->link->getPageLink('order', true),
        ]);

        $this->setTemplate('module:josracodfee/views/templates/front/confirm.tpl');
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->module->l('Confirmar pedido', 'confirm'),
            'url' => '',
        ];

        return $breadcrumb;
    }
}
