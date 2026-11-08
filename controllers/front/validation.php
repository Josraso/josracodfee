<?php
/**
 * Contra reembolso con comisión - Creación del pedido
 *
 * @author    Jose
 * @license   Comercial
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosracodfeeValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    /** @var Josracodfee */
    public $module;

    public function postProcess()
    {
        $cart = $this->context->cart;

        if (!Validate::isLoadedObject($cart)
            || !$cart->id_customer
            || !$cart->id_address_delivery
            || !$cart->id_address_invoice
            || !$this->module->active
        ) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        // El módulo debe seguir disponible como método de pago (restricciones de país/grupo/transportista)
        $authorized = false;
        foreach (Module::getPaymentModules() as $module) {
            if ($module['name'] === $this->module->name) {
                $authorized = true;
                break;
            }
        }
        if (!$authorized || !$this->module->checkCurrency($cart)) {
            $this->redirectWithError($this->module->l('Este método de pago no está disponible.', 'validation'));
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect($this->context->link->getPageLink('order', true, null, ['step' => 1]));
        }

        // No se confía en el ID enviado: se vuelve a comprobar que la regla aplica al carrito
        $rule = JosraCodfeeService::getApplicableRule($cart, (int) Tools::getValue('rule'));
        if (!$rule) {
            $this->redirectWithError($this->module->l('El pago contra reembolso ya no está disponible para este pedido. Revisa el carrito o elige otro método de pago.', 'validation'));
        }

        $fee = JosraCodfeeService::computeFee($rule, $cart);

        try {
            $id_order = $this->module->placeOrder($cart, $rule, $fee, $customer);
        } catch (Exception $e) {
            PrestaShopLogger::addLog('josracodfee: ' . $e->getMessage(), 3, null, 'Cart', (int) $cart->id, true);
            $this->redirectWithError($this->module->l('No se ha podido crear el pedido. Inténtalo de nuevo.', 'validation'));
        }

        Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $cart->id,
            'id_module' => (int) $this->module->id,
            'id_order' => (int) $id_order,
            'key' => $customer->secure_key,
        ]));
    }

    private function redirectWithError($message)
    {
        $this->errors[] = $message;
        $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
    }
}
