<?php
/**
 * Contra reembolso con comisión
 *
 * Pago contra reembolso (y pago al recoger) con comisión configurable por reglas:
 * transportista, país, zona, grupo, cliente, categorías, fabricantes, proveedores,
 * productos, importe, peso, historial del cliente...
 *
 * Compatible con PrestaShop 1.7.x, 8.x y 9.x
 *
 * @author    Jose
 * @license   Comercial
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JosraCodfeeRule.php';
require_once dirname(__FILE__) . '/classes/JosraCodfeeService.php';
require_once dirname(__FILE__) . '/classes/JosracodfeeUpdater.php';

class Josracodfee extends PaymentModule
{
    const CFG_BO_ORDERS = 'JOSRACODFEE_BO_ORDERS';
    const CFG_SUMMARY = 'JOSRACODFEE_SUMMARY_LINE';
    const CFG_PDF = 'JOSRACODFEE_PDF_NOTE';

    const TABLE = 'josracodfee_rule';

    /** @var array Comisiones pendientes de aplicar, por id_cart */
    private static $pending = [];

    /** @var array Carritos a los que ya se aplicó la comisión en esta petición */
    private static $appliedCarts = [];

    /** @var bool Evita reentradas en los hooks de actualización */
    private static $applying = false;

    public function __construct()
    {
        $this->name = 'josracodfee';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.2';
        $this->author = 'Jose';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->controllers = ['validation', 'confirm'];
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->l('Contra reembolso con comisión');
        $this->description = $this->l('Pago contra reembolso y pago al recoger con comisión configurable por reglas (transportista, país, grupo, categorías, importe, peso...).');
        $this->confirmUninstall = $this->l('Se borrarán las reglas y el registro de comisiones de los pedidos. ¿Continuar?');
    }

    public function getUpdater()
    {
        return new JosracodfeeUpdater($this);
    }

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* ==================================================================
     * Instalación
     * ================================================================== */

    public function install()
    {
        if (!parent::install()
            || !$this->installDb()
            || !$this->registerHook([
                'paymentOptions',
                'displayPaymentReturn',
                'actionValidateOrder',
                'actionObjectOrderUpdateBefore',
                'actionObjectOrderInvoiceUpdateBefore',
                'displayOrderDetail',
                'displayAdminOrder',
                'displayPDFInvoice',
                'displayProductAdditionalInfo',
                'actionFrontControllerSetMedia',
            ])
            || !$this->getUpdater()->registerHooks()
        ) {
            return false;
        }

        Configuration::updateValue(self::CFG_BO_ORDERS, 0);
        Configuration::updateValue(self::CFG_SUMMARY, 1);
        Configuration::updateValue(self::CFG_PDF, 1);

        if (!is_dir(JosraCodfeeRule::getLogoDir())) {
            @mkdir(JosraCodfeeRule::getLogoDir(), 0755, true);
        }

        $this->createExampleRule();

        return true;
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();
        Configuration::deleteByName('JOSRACODFEE_UPD_TS');
        Configuration::deleteByName('JOSRACODFEE_UPD_INFO');
        Configuration::deleteByName('JOSRACODFEE_UPD_SU');
        Configuration::deleteByName('JOSRACODFEE_UPD_LT');
        $this->uninstallDb();
        Configuration::deleteByName(self::CFG_BO_ORDERS);
        Configuration::deleteByName(self::CFG_SUMMARY);
        Configuration::deleteByName(self::CFG_PDF);

        $dir = JosraCodfeeRule::getLogoDir();
        if (is_dir($dir)) {
            foreach ((array) glob($dir . '*.png') as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }

        return parent::uninstall();
    }

    private function installDb()
    {
        $engine = _MYSQL_ENGINE_;
        $p = _DB_PREFIX_;
        $sql = [];

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . $p . 'josracodfee_rule` (
            `id_josracodfee_rule` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT(10) UNSIGNED NOT NULL DEFAULT 1,
            `name` VARCHAR(128) NOT NULL,
            `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            `position` INT(10) NOT NULL DEFAULT 0,
            `fee_type` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `fee_fixed` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `fee_percent` DECIMAL(10,4) NOT NULL DEFAULT 0,
            `fee_base` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `fee_min` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `fee_max` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `fee_tax_incl` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            `tax_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `id_tax_rules_group` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `free_from` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `free_on_free_shipping` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `round_total` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `order_min` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `order_max` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `weight_min` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `weight_max` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `min_previous_orders` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `block_states` TEXT NULL,
            `only_in_stock` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `hide_customized` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `groups` TEXT NULL,
            `customers` TEXT NULL,
            `customers_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            `carriers` TEXT NULL,
            `countries` TEXT NULL,
            `zones` TEXT NULL,
            `categories` TEXT NULL,
            `categories_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `manufacturers` TEXT NULL,
            `manufacturers_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `suppliers` TEXT NULL,
            `suppliers_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `products` TEXT NULL,
            `products_mode` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            `id_order_state` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `show_confirmation_page` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `show_on_product` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `payment_label` VARCHAR(128) NULL,
            `date_add` DATETIME NULL,
            `date_upd` DATETIME NULL,
            PRIMARY KEY (`id_josracodfee_rule`),
            KEY `id_shop_active` (`id_shop`, `active`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4';

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . $p . 'josracodfee_rule_lang` (
            `id_josracodfee_rule` INT(10) UNSIGNED NOT NULL,
            `id_lang` INT(10) UNSIGNED NOT NULL,
            `title` VARCHAR(255) NULL,
            `description` TEXT NULL,
            PRIMARY KEY (`id_josracodfee_rule`, `id_lang`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4';

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . $p . 'josracodfee_order` (
            `id_order` INT(10) UNSIGNED NOT NULL,
            `id_cart` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `id_josracodfee_rule` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `rule_name` VARCHAR(128) NULL,
            `fee_type` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            `fee_tax_incl` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `fee_tax_excl` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `tax_rate` DECIMAL(10,3) NOT NULL DEFAULT 0,
            `shipping_with_fee` DECIMAL(20,6) NOT NULL DEFAULT 0,
            `date_add` DATETIME NULL,
            PRIMARY KEY (`id_order`),
            KEY `id_cart` (`id_cart`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4';

        foreach ($sql as $q) {
            if (!Db::getInstance()->execute($q)) {
                // Servidores MySQL antiguos sin utf8mb4
                if (!Db::getInstance()->execute(str_replace('utf8mb4', 'utf8', $q))) {
                    return false;
                }
            }
        }

        return true;
    }

    private function uninstallDb()
    {
        $p = _DB_PREFIX_;

        return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . $p . 'josracodfee_rule`, `'
            . $p . 'josracodfee_rule_lang`, `' . $p . 'josracodfee_order`');
    }

    private function createExampleRule()
    {
        $rule = new JosraCodfeeRule();
        $rule->name = $this->l('Contra reembolso (ejemplo)');
        $rule->active = 0;
        $rule->position = 1;
        $rule->fee_type = JosraCodfeeRule::TYPE_FIXED;
        $rule->fee_fixed = 3;
        $rule->fee_tax_incl = 1;
        $rule->tax_mode = JosraCodfeeRule::TAX_CARRIER;
        $rule->id_order_state = (int) Configuration::get('PS_OS_COD_VALIDATION');
        $rule->payment_label = $this->l('Contra reembolso');
        foreach (Language::getLanguages(false) as $lang) {
            $rule->title[(int) $lang['id_lang']] = $this->l('Pago contra reembolso (+{fee} de comisión)');
            $rule->description[(int) $lang['id_lang']] = '<p>' . $this->l('Pagarás en efectivo al transportista en el momento de la entrega.') . '</p>';
        }

        return $rule->add();
    }

    /* ==================================================================
     * Front: opciones de pago
     * ================================================================== */

    public function hookPaymentOptions($params)
    {
        if (!$this->active || empty($params['cart'])) {
            return [];
        }

        /** @var Cart $cart */
        $cart = $params['cart'];
        if (!$this->checkCurrency($cart)) {
            return [];
        }

        $options = [];
        foreach (JosraCodfeeService::getApplicableRules($cart) as $rule) {
            $fee = JosraCodfeeService::computeFee($rule, $cart);
            $vars = $this->getDisplayVars($cart, $rule, $fee);

            $this->context->smarty->assign(['josracodfee' => $vars]);

            $option = new \PrestaShop\PrestaShop\Core\Payment\PaymentOption();
            $option->setModuleName($this->name)
                ->setCallToActionText($vars['title'])
                ->setAction($vars['action'])
                ->setAdditionalInformation($this->fetch('module:' . $this->name . '/views/templates/hook/payment_info.tpl'));

            if ($vars['logo']) {
                $option->setLogo($vars['logo']);
            }

            $options[] = $option;
        }

        return $options;
    }

    public function checkCurrency(Cart $cart)
    {
        $currency_order = new Currency((int) $cart->id_currency);
        $currencies_module = $this->getCurrency((int) $cart->id_currency);
        if (is_array($currencies_module)) {
            foreach ($currencies_module as $currency_module) {
                if ((int) $currency_order->id === (int) $currency_module['id_currency']) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Datos de presentación de una regla para un carrito (checkout y página de confirmación).
     */
    public function getDisplayVars(Cart $cart, array $rule, array $fee)
    {
        $currency = new Currency((int) $cart->id_currency);
        $is_pickup = (int) $rule['fee_type'] === JosraCodfeeRule::TYPE_PICKUP;

        $total_incl = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $total_excl = (float) $cart->getOrderTotal(false, Cart::BOTH);
        $fee_incl = (float) $fee['tax_incl'];
        $fee_excl = (float) $fee['tax_excl'];

        $taxes_enabled = (bool) Configuration::get('PS_TAX');
        $display_incl = (int) Product::getTaxCalculationMethod((int) $cart->id_customer) !== (int) PS_TAX_EXC;
        $fee_display = ($display_incl || !$taxes_enabled) ? $fee_incl : $fee_excl;

        $f = function ($amount) use ($currency) {
            return JosraCodfeeService::formatPrice($amount, $currency);
        };

        $replace = [
            '{fee}' => $f($fee_incl),
            '{fee_wt}' => $f($fee_excl),
            '{total_without_fee}' => $f($total_incl),
            '{total_with_fee}' => $f($total_incl + $fee_incl),
        ];

        $title = trim((string) $rule['title']);
        if ($title === '') {
            if ($is_pickup) {
                $title = $this->l('Pagar al recoger el pedido');
            } elseif ($fee_incl > 0) {
                $title = $this->l('Pago contra reembolso (+{fee} de comisión)');
            } else {
                $title = $this->l('Pago contra reembolso');
            }
        }
        if ($fee_incl <= 0) {
            // Evita textos tipo "(+0,00 € de comisión)"
            $title = preg_replace('/\s*\(\s*\+?\s*\{fee(_wt)?\}[^)]*\)/u', '', $title);
        }
        $title = strtr($title, $replace);

        $id_rule = (int) $rule['id_josracodfee_rule'];
        $controller = (int) $rule['show_confirmation_page'] ? 'confirm' : 'validation';

        $summary = null;
        if ($fee_incl > 0 && Configuration::get(self::CFG_SUMMARY)) {
            $summary = [
                'label' => $this->l('Comisión contra reembolso'),
                'fee' => $f($fee_display),
                'mode' => ($taxes_enabled && !$display_incl) ? 'two' : 'one',
                'total_one' => $f(($display_incl || !$taxes_enabled) ? $total_incl + $fee_incl : $total_excl + $fee_excl),
                'total_excl' => $f($total_excl + $fee_excl),
                'total_incl' => $f($total_incl + $fee_incl),
                'tax' => $f(($total_incl - $total_excl) + ($fee_incl - $fee_excl)),
            ];
        }

        return [
            'id_rule' => $id_rule,
            'title' => $title,
            'description' => strtr((string) $rule['description'], $replace),
            'is_pickup' => $is_pickup,
            'has_fee' => $fee_incl > 0,
            'fee_incl' => $fee_incl,
            'fee_excl' => $fee_excl,
            'fee_formatted' => $f($fee_display),
            'fee_tax_label' => $taxes_enabled ? ($display_incl ? $this->l('IVA incl.') : $this->l('sin IVA')) : '',
            'total_formatted' => $f($total_incl),
            'total_with_fee_formatted' => $f($total_incl + $fee_incl),
            'summary_json' => $summary ? json_encode($summary) : '',
            'logo' => JosraCodfeeRule::getLogoUrl($id_rule),
            'action' => $this->context->link->getModuleLink($this->name, $controller, ['rule' => $id_rule], true),
            'validation_url' => $this->context->link->getModuleLink($this->name, 'validation', ['rule' => $id_rule], true),
        ];
    }

    /**
     * Crea el pedido aplicando la comisión. Lo llaman los controladores front.
     *
     * @return int id_order
     */
    public function placeOrder(Cart $cart, array $rule, array $fee, Customer $customer)
    {
        self::$pending[(int) $cart->id] = ['rule' => $rule, 'fee' => $fee];

        $id_state = (int) $rule['id_order_state'];
        if (!$id_state || !Validate::isLoadedObject(new OrderState($id_state))) {
            $id_state = (int) Configuration::get('PS_OS_COD_VALIDATION');
        }
        if (!$id_state) {
            $id_state = (int) Configuration::get('PS_OS_PREPARATION');
        }

        $label = trim((string) $rule['payment_label']);
        if ($label === '') {
            $label = (int) $rule['fee_type'] === JosraCodfeeRule::TYPE_PICKUP
                ? $this->l('Pago al recoger')
                : $this->l('Contra reembolso');
        }

        $currency = new Currency((int) $cart->id_currency);
        $extra_vars = [
            '{codfee}' => JosraCodfeeService::formatPrice($fee['tax_incl'], $currency),
            '{codfee_tax_excl}' => JosraCodfeeService::formatPrice($fee['tax_excl'], $currency),
        ];

        // El importe "pagado" es el total del carrito sin comisión; la comisión se suma
        // al pedido en hookActionValidateOrder (antes de enviar el email y de generar la factura).
        $amount = JosraCodfeeService::round($cart->getOrderTotal(true, Cart::BOTH));

        $this->validateOrder(
            (int) $cart->id,
            $id_state,
            $amount,
            $label,
            null,
            $extra_vars,
            (int) $cart->id_currency,
            false,
            $customer->secure_key
        );

        return (int) $this->currentOrder;
    }

    /* ==================================================================
     * Aplicación de la comisión al pedido
     * ================================================================== */

    public function hookActionValidateOrder($params)
    {
        if (empty($params['order'])) {
            return;
        }

        /** @var Order $order */
        $order = $params['order'];
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return;
        }

        $id_cart = (int) $order->id_cart;

        // Carrito dividido en varios pedidos: la comisión solo va en el primero
        if (isset(self::$appliedCarts[$id_cart]) || JosraCodfeeService::getOrderFee($order->id)) {
            return;
        }

        if (isset(self::$pending[$id_cart])) {
            $data = self::$pending[$id_cart];
        } elseif (Configuration::get(self::CFG_BO_ORDERS) && $this->isAdminContext()) {
            // Pedido creado desde el back office
            $cart = (isset($params['cart']) && $params['cart'] instanceof Cart) ? $params['cart'] : new Cart($id_cart);
            $rules = JosraCodfeeService::getApplicableRules($cart);
            if (!$rules) {
                return;
            }
            $data = ['rule' => $rules[0], 'fee' => JosraCodfeeService::computeFee($rules[0], $cart)];
        } else {
            return;
        }

        self::$appliedCarts[$id_cart] = true;
        unset(self::$pending[$id_cart]);

        $this->applyFeeToOrder($order, $data['rule'], $data['fee']);
    }

    private function applyFeeToOrder(Order $order, array $rule, array $fee)
    {
        $incl = JosraCodfeeService::round($fee['tax_incl']);
        $excl = JosraCodfeeService::round($fee['tax_excl']);

        if ($incl > 0) {
            self::$applying = true;

            try {
                $order->total_shipping_tax_incl = JosraCodfeeService::round($order->total_shipping_tax_incl + $incl);
                $order->total_shipping_tax_excl = JosraCodfeeService::round($order->total_shipping_tax_excl + $excl);
                $order->total_shipping = $order->total_shipping_tax_incl;
                $order->total_paid_tax_incl = JosraCodfeeService::round($order->total_paid_tax_incl + $incl);
                $order->total_paid_tax_excl = JosraCodfeeService::round($order->total_paid_tax_excl + $excl);
                $order->total_paid = $order->total_paid_tax_incl;
                if ((float) $order->total_paid_real > 0) {
                    $order->total_paid_real = JosraCodfeeService::round($order->total_paid_real + $incl);
                }
                $order->update();

                $this->addFeeToOrderCarrier($order, $incl, $excl);

                // Si el estado inicial registra el pago, se ajusta su importe
                $payments = OrderPayment::getByOrderReference($order->reference);
                if (is_array($payments) && count($payments)) {
                    $payment = reset($payments);
                    $payment->amount = JosraCodfeeService::round($payment->amount + $incl);
                    $payment->update();
                }
            } catch (Exception $e) {
                PrestaShopLogger::addLog('josracodfee: ' . $e->getMessage(), 3, null, 'Order', (int) $order->id, true);
            }

            self::$applying = false;
        }

        Db::getInstance()->insert('josracodfee_order', [
            'id_order' => (int) $order->id,
            'id_cart' => (int) $order->id_cart,
            'id_josracodfee_rule' => (int) $rule['id_josracodfee_rule'],
            'rule_name' => pSQL($rule['name']),
            'fee_type' => (int) $rule['fee_type'],
            'fee_tax_incl' => (float) $incl,
            'fee_tax_excl' => (float) $excl,
            'tax_rate' => (float) $fee['rate'],
            'shipping_with_fee' => (float) $order->total_shipping_tax_incl,
            'date_add' => date('Y-m-d H:i:s'),
        ], false, true, Db::REPLACE);
    }

    private function addFeeToOrderCarrier(Order $order, $incl, $excl)
    {
        $id_order_carrier = (int) Db::getInstance()->getValue(
            'SELECT `id_order_carrier` FROM `' . _DB_PREFIX_ . 'order_carrier`
            WHERE `id_order` = ' . (int) $order->id . ' ORDER BY `id_order_carrier` ASC'
        );
        if (!$id_order_carrier) {
            return;
        }

        $order_carrier = new OrderCarrier($id_order_carrier);
        if (Validate::isLoadedObject($order_carrier)) {
            $order_carrier->shipping_cost_tax_incl = JosraCodfeeService::round($order_carrier->shipping_cost_tax_incl + $incl);
            $order_carrier->shipping_cost_tax_excl = JosraCodfeeService::round($order_carrier->shipping_cost_tax_excl + $excl);
            $order_carrier->update();
        }
    }

    /**
     * Al editar un pedido en el back office con "Recalcular gastos de envío" activo,
     * PrestaShop recalcula el envío desde el transportista y la comisión se perdería.
     * Aquí se detecta y se vuelve a sumar.
     */
    public function hookActionObjectOrderUpdateBefore($params)
    {
        if (self::$applying || !$this->isAdminContext() || empty($params['object'])) {
            return;
        }

        $order = $params['object'];
        if (!$order instanceof Order || !(int) $order->id || $order->module !== $this->name) {
            return;
        }

        $row = JosraCodfeeService::getOrderFee($order->id);
        if (!$row || (float) $row['fee_tax_incl'] <= 0) {
            return;
        }

        $db = Db::getInstance()->getRow(
            'SELECT `total_shipping_tax_incl` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int) $order->id
        );
        if (!$db) {
            return;
        }

        $old = (float) $db['total_shipping_tax_incl'];
        $new = (float) $order->total_shipping_tax_incl;

        // Solo si el envío guardado incluía la comisión y ahora ha sido recalculado
        if (abs($old - (float) $row['shipping_with_fee']) > 0.011 || abs($new - $old) < 0.011) {
            return;
        }

        $incl = (float) $row['fee_tax_incl'];
        $excl = (float) $row['fee_tax_excl'];

        $order->total_shipping_tax_incl = JosraCodfeeService::round($order->total_shipping_tax_incl + $incl);
        $order->total_shipping_tax_excl = JosraCodfeeService::round($order->total_shipping_tax_excl + $excl);
        $order->total_shipping = $order->total_shipping_tax_incl;
        $order->total_paid_tax_incl = JosraCodfeeService::round($order->total_paid_tax_incl + $incl);
        $order->total_paid_tax_excl = JosraCodfeeService::round($order->total_paid_tax_excl + $excl);
        $order->total_paid = $order->total_paid_tax_incl;

        self::$applying = true;
        try {
            $id_order_carrier = (int) Db::getInstance()->getValue(
                'SELECT `id_order_carrier` FROM `' . _DB_PREFIX_ . 'order_carrier`
                WHERE `id_order` = ' . (int) $order->id . ' ORDER BY `id_order_carrier` ASC'
            );
            if ($id_order_carrier) {
                $order_carrier = new OrderCarrier($id_order_carrier);
                $order_carrier->shipping_cost_tax_incl = $order->total_shipping_tax_incl;
                $order_carrier->shipping_cost_tax_excl = $order->total_shipping_tax_excl;
                $order_carrier->update();
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog('josracodfee: ' . $e->getMessage(), 3, null, 'Order', (int) $order->id, true);
        }
        self::$applying = false;

        Db::getInstance()->update(
            'josracodfee_order',
            ['shipping_with_fee' => (float) $order->total_shipping_tax_incl],
            '`id_order` = ' . (int) $order->id
        );
    }

    /**
     * Igual que el anterior, para la factura (PrestaShop 1.7.7+ recalcula también las facturas).
     */
    public function hookActionObjectOrderInvoiceUpdateBefore($params)
    {
        if (self::$applying || !$this->isAdminContext() || empty($params['object'])) {
            return;
        }

        $invoice = $params['object'];
        if (!$invoice instanceof OrderInvoice || !(int) $invoice->id) {
            return;
        }

        $order = new Order((int) $invoice->id_order);
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return;
        }

        $row = JosraCodfeeService::getOrderFee($order->id);
        if (!$row || (float) $row['fee_tax_incl'] <= 0) {
            return;
        }

        $nb_invoices = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_invoice` WHERE `id_order` = ' . (int) $order->id
        );
        if ($nb_invoices !== 1) {
            return;
        }

        $old = (float) Db::getInstance()->getValue(
            'SELECT `total_shipping_tax_incl` FROM `' . _DB_PREFIX_ . 'order_invoice`
            WHERE `id_order_invoice` = ' . (int) $invoice->id
        );
        $new = (float) $invoice->total_shipping_tax_incl;
        $incl = (float) $row['fee_tax_incl'];
        $excl = (float) $row['fee_tax_excl'];

        if (abs($new - $old) < 0.011 || abs(($new + $incl) - (float) $order->total_shipping_tax_incl) > 0.011) {
            return;
        }

        $invoice->total_shipping_tax_incl = JosraCodfeeService::round($invoice->total_shipping_tax_incl + $incl);
        $invoice->total_shipping_tax_excl = JosraCodfeeService::round($invoice->total_shipping_tax_excl + $excl);
        $invoice->total_paid_tax_incl = JosraCodfeeService::round($invoice->total_paid_tax_incl + $incl);
        $invoice->total_paid_tax_excl = JosraCodfeeService::round($invoice->total_paid_tax_excl + $excl);
    }

    private function isAdminContext()
    {
        if (defined('_PS_ADMIN_DIR_')) {
            return true;
        }
        $controller = $this->context->controller;

        return $controller && isset($controller->controller_type) && $controller->controller_type === 'admin';
    }

    /* ==================================================================
     * Hooks de visualización
     * ================================================================== */

    public function hookActionFrontControllerSetMedia()
    {
        $controller = $this->context->controller;
        if (!$controller || !method_exists($controller, 'registerJavascript')) {
            return;
        }

        $page = isset($controller->php_self) ? $controller->php_self : '';
        $is_module_page = $controller instanceof ModuleFrontController && isset($controller->module) && $controller->module->name === $this->name;

        if ($page === 'order' || $page === 'product' || $page === 'order-confirmation' || $is_module_page) {
            $controller->registerStylesheet(
                'module-josracodfee-front',
                'modules/' . $this->name . '/views/css/front.css',
                ['media' => 'all', 'priority' => 150]
            );
        }

        if ($page === 'order' && Configuration::get(self::CFG_SUMMARY)) {
            $controller->registerJavascript(
                'module-josracodfee-front',
                'modules/' . $this->name . '/views/js/front.js',
                ['position' => 'bottom', 'priority' => 200]
            );
        }
    }

    public function hookDisplayPaymentReturn($params)
    {
        if (!$this->active || empty($params['order'])) {
            return '';
        }

        $order = $params['order'];
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return '';
        }

        $row = JosraCodfeeService::getOrderFee($order->id);
        $currency = new Currency((int) $order->id_currency);

        $this->context->smarty->assign([
            'josracodfee_return' => [
                'reference' => $order->reference,
                'total' => JosraCodfeeService::formatPrice($order->total_paid_tax_incl, $currency),
                'fee' => ($row && (float) $row['fee_tax_incl'] > 0) ? JosraCodfeeService::formatPrice($row['fee_tax_incl'], $currency) : '',
                'is_pickup' => $row && (int) $row['fee_type'] === JosraCodfeeRule::TYPE_PICKUP,
            ],
        ]);

        return $this->fetch('module:' . $this->name . '/views/templates/hook/payment_return.tpl');
    }

    public function hookDisplayOrderDetail($params)
    {
        if (empty($params['order'])) {
            return '';
        }

        $order = $params['order'];
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return '';
        }

        $row = JosraCodfeeService::getOrderFee($order->id);
        if (!$row || (float) $row['fee_tax_incl'] <= 0) {
            return '';
        }

        $currency = new Currency((int) $order->id_currency);
        $this->context->smarty->assign([
            'josracodfee_fee' => JosraCodfeeService::formatPrice($row['fee_tax_incl'], $currency),
        ]);

        return $this->fetch('module:' . $this->name . '/views/templates/hook/order_detail.tpl');
    }

    public function hookDisplayAdminOrder($params)
    {
        $id_order = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        if (!$id_order) {
            return '';
        }

        $order = new Order($id_order);
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return '';
        }

        $row = JosraCodfeeService::getOrderFee($order->id);
        if (!$row) {
            return '';
        }

        $currency = new Currency((int) $order->id_currency);
        $this->context->smarty->assign([
            'josracodfee_admin' => [
                'rule' => $row['rule_name'],
                'is_pickup' => (int) $row['fee_type'] === JosraCodfeeRule::TYPE_PICKUP,
                'fee_incl' => JosraCodfeeService::formatPrice($row['fee_tax_incl'], $currency),
                'fee_excl' => JosraCodfeeService::formatPrice($row['fee_tax_excl'], $currency),
                'has_fee' => (float) $row['fee_tax_incl'] > 0,
                'tax_rate' => (float) $row['tax_rate'] > 0 ? rtrim(rtrim(number_format((float) $row['tax_rate'], 2, ',', ''), '0'), ',') . ' %' : '',
                'shipping' => JosraCodfeeService::formatPrice($order->total_shipping_tax_incl - (float) $row['fee_tax_incl'], $currency),
                'new_layout' => version_compare(_PS_VERSION_, '1.7.7.0', '>='),
            ],
        ]);

        return $this->display(__FILE__, 'views/templates/admin/admin_order.tpl');
    }

    public function hookDisplayPDFInvoice($params)
    {
        if (!Configuration::get(self::CFG_PDF) || empty($params['object'])) {
            return '';
        }

        $invoice = $params['object'];
        if (!$invoice instanceof OrderInvoice) {
            return '';
        }

        $order = new Order((int) $invoice->id_order);
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name) {
            return '';
        }

        $row = JosraCodfeeService::getOrderFee($order->id);
        if (!$row || (float) $row['fee_tax_incl'] <= 0) {
            return '';
        }

        $currency = new Currency((int) $order->id_currency);
        $text = sprintf(
            $this->l('Los gastos de envío incluyen una comisión de contra reembolso de %s'),
            JosraCodfeeService::formatPrice($row['fee_tax_incl'], $currency)
        );
        if (Configuration::get('PS_TAX') && (float) $row['fee_tax_incl'] > (float) $row['fee_tax_excl']) {
            $text .= ' ' . sprintf(
                $this->l('(%s sin impuestos)'),
                JosraCodfeeService::formatPrice($row['fee_tax_excl'], $currency)
            );
        }

        return '<p>' . Tools::safeOutput($text) . '</p>';
    }

    public function hookDisplayProductAdditionalInfo($params)
    {
        if (!$this->active) {
            return '';
        }

        $controller = $this->context->controller;
        if (!$controller || !isset($controller->php_self) || $controller->php_self !== 'product') {
            return '';
        }

        $id_product = 0;
        $id_product_attribute = 0;
        if (!empty($params['product'])) {
            $p = $params['product'];
            $id_product = (int) (is_object($p) && !($p instanceof ArrayAccess) ? $p->id : $p['id_product']);
            $id_product_attribute = (int) (is_object($p) && !($p instanceof ArrayAccess) ? 0 : (isset($p['id_product_attribute']) ? $p['id_product_attribute'] : 0));
        }
        if (!$id_product) {
            $id_product = (int) Tools::getValue('id_product');
        }

        $product = new Product($id_product, false, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($product)) {
            return '';
        }

        $rules = JosraCodfeeRule::getActiveRules((int) $this->context->shop->id, (int) $this->context->language->id);
        $show_cod = false;
        $show_pickup = false;
        foreach ($rules as $rule) {
            if (!(int) $rule['show_on_product'] || !JosraCodfeeService::productIsEligible($rule, $product, $id_product_attribute)) {
                continue;
            }
            if ((int) $rule['fee_type'] === JosraCodfeeRule::TYPE_PICKUP) {
                $show_pickup = true;
            } else {
                $show_cod = true;
            }
        }

        if (!$show_cod && !$show_pickup) {
            return '';
        }

        $this->context->smarty->assign([
            'josracodfee_product' => ['cod' => $show_cod, 'pickup' => $show_pickup],
        ]);

        return $this->fetch('module:' . $this->name . '/views/templates/hook/product.tpl');
    }

    /* ==================================================================
     * Configuración (Módulos > Configurar)
     * ================================================================== */

    public function getContent()
    {
        // Servidor de actualizaciones: botones del panel, hooks y upgrades pendientes
        $updater = $this->getUpdater();
        $output = $updater->processRequest();
        $table = self::TABLE;
        $id_rule = (int) Tools::getValue('id_josracodfee_rule');

        $this->context->controller->addJS($this->_path . 'views/js/back.js');
        $this->context->controller->addCSS($this->_path . 'views/css/back.css');

        if (Tools::isSubmit('submitJosracodfeeSettings')) {
            Configuration::updateValue(self::CFG_BO_ORDERS, (int) Tools::getValue(self::CFG_BO_ORDERS));
            Configuration::updateValue(self::CFG_SUMMARY, (int) Tools::getValue(self::CFG_SUMMARY));
            Configuration::updateValue(self::CFG_PDF, (int) Tools::getValue(self::CFG_PDF));
            $output .= $this->displayConfirmation($this->l('Ajustes guardados.'));
        }

        if (Tools::isSubmit('submitJosracodfeeImport')) {
            $n = $this->importFromCodfee();
            $output .= $n > 0
                ? $this->displayConfirmation(sprintf($this->l('Reglas importadas: %d. Revísalas y actívalas cuando estén listas.'), $n))
                : $this->displayWarning($this->l('No se encontraron reglas que importar.'));
        }

        if (Tools::isSubmit('status' . $table) && $id_rule) {
            $rule = new JosraCodfeeRule($id_rule);
            if (Validate::isLoadedObject($rule)) {
                $rule->active = !(int) $rule->active;
                $rule->update();
                $output .= $this->displayConfirmation($this->l('Estado actualizado.'));
            }
        }

        if (Tools::isSubmit('delete' . $table) && $id_rule) {
            $rule = new JosraCodfeeRule($id_rule);
            if (Validate::isLoadedObject($rule) && $rule->delete()) {
                $output .= $this->displayConfirmation($this->l('Regla eliminada.'));
            }
        }

        if (Tools::isSubmit('duplicate' . $table) && $id_rule) {
            if ($this->duplicateRule($id_rule)) {
                $output .= $this->displayConfirmation($this->l('Regla duplicada (desactivada).'));
            }
        }

        if (Tools::isSubmit('deleteLogo') && $id_rule) {
            JosraCodfeeRule::deleteLogo($id_rule);
            $output .= $this->displayConfirmation($this->l('Logo eliminado.'));

            return $output . $this->renderRuleForm($id_rule);
        }

        if (Tools::isSubmit('submitJosracodfeeRule') || Tools::isSubmit('submitJosracodfeeRuleStay')) {
            $errors = [];
            $saved_id = $this->saveRule($id_rule, $errors);
            if ($errors) {
                return $output . $this->displayError(implode('<br>', $errors)) . $this->renderRuleForm($id_rule, true);
            }
            $output .= $this->displayConfirmation($this->l('Regla guardada.'));
            if (Tools::isSubmit('submitJosracodfeeRuleStay')) {
                return $output . $this->renderRuleForm($saved_id);
            }
        }

        if (Tools::isSubmit('add' . $table) || (Tools::isSubmit('update' . $table) && $id_rule)) {
            return $output . $this->renderRuleForm(Tools::isSubmit('add' . $table) ? 0 : $id_rule);
        }

        $forms = $this->renderRulesList() . $this->renderSettingsForm() . $this->renderImportForm();

        // Panel de actualizaciones: arriba si hay versión nueva, abajo si no
        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $forms
            : $output . $forms . $panel;
    }

    private function getConfigUrl($extra = '')
    {
        return $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name . $extra;
    }

    private function getFeeTypes()
    {
        return [
            JosraCodfeeRule::TYPE_FIXED => $this->l('Importe fijo'),
            JosraCodfeeRule::TYPE_PERCENT => $this->l('Porcentaje'),
            JosraCodfeeRule::TYPE_FIXED_PERCENT => $this->l('Fijo + porcentaje'),
            JosraCodfeeRule::TYPE_PICKUP => $this->l('Sin comisión (pago al recoger)'),
        ];
    }

    private function renderRulesList()
    {
        $id_lang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `id_shop` = ' . (int) $this->context->shop->id . '
            ORDER BY `position` ASC, `id_josracodfee_rule` ASC'
        );
        $rows = is_array($rows) ? $rows : [];

        $currency = Currency::getDefaultCurrency();
        $types = $this->getFeeTypes();
        $carrier_names = [];
        foreach (Carrier::getCarriers($id_lang, false, false, false, null, Carrier::ALL_CARRIERS) as $c) {
            $carrier_names[(int) $c['id_reference']] = $c['name'] === '0' ? Configuration::get('PS_SHOP_NAME') : $c['name'];
        }

        $list = [];
        foreach ($rows as $row) {
            $type = (int) $row['fee_type'];
            $fee = '';
            if ($type === JosraCodfeeRule::TYPE_FIXED) {
                $fee = JosraCodfeeService::formatPrice($row['fee_fixed'], $currency);
            } elseif ($type === JosraCodfeeRule::TYPE_PERCENT) {
                $fee = (float) $row['fee_percent'] . ' %';
            } elseif ($type === JosraCodfeeRule::TYPE_FIXED_PERCENT) {
                $fee = JosraCodfeeService::formatPrice($row['fee_fixed'], $currency) . ' + ' . (float) $row['fee_percent'] . ' %';
            } else {
                $fee = '—';
            }
            if ($type !== JosraCodfeeRule::TYPE_PICKUP) {
                $fee .= ' ' . ((int) $row['fee_tax_incl'] ? $this->l('(IVA incl.)') : $this->l('(sin IVA)'));
            }

            $carriers = [];
            foreach (JosraCodfeeRule::toIds($row['carriers']) as $ref) {
                $carriers[] = isset($carrier_names[$ref]) ? $carrier_names[$ref] : '#' . $ref;
            }

            $list[] = [
                'id_josracodfee_rule' => (int) $row['id_josracodfee_rule'],
                'name' => $row['name'],
                'fee_type' => $types[$type],
                'fee' => $fee,
                'carriers' => $carriers ? implode(', ', $carriers) : $this->l('Todos'),
                'position' => (int) $row['position'],
                'active' => (int) $row['active'],
            ];
        }

        $fields = [
            'id_josracodfee_rule' => ['title' => $this->l('ID'), 'type' => 'text', 'class' => 'fixed-width-xs', 'search' => false, 'orderby' => false],
            'name' => ['title' => $this->l('Nombre'), 'type' => 'text', 'search' => false, 'orderby' => false],
            'fee_type' => ['title' => $this->l('Tipo'), 'type' => 'text', 'search' => false, 'orderby' => false],
            'fee' => ['title' => $this->l('Comisión'), 'type' => 'text', 'search' => false, 'orderby' => false],
            'carriers' => ['title' => $this->l('Transportistas'), 'type' => 'text', 'search' => false, 'orderby' => false],
            'position' => ['title' => $this->l('Orden'), 'type' => 'text', 'class' => 'fixed-width-xs', 'align' => 'center', 'search' => false, 'orderby' => false],
            'active' => ['title' => $this->l('Activa'), 'type' => 'bool', 'active' => 'status', 'align' => 'center', 'class' => 'fixed-width-sm', 'search' => false, 'orderby' => false],
        ];

        $helper = new HelperList();
        $helper->shopLinkType = '';
        $helper->simple_header = false;
        $helper->show_toolbar = true;
        $helper->no_link = false;
        $helper->actions = ['edit', 'delete'];
        $helper->identifier = 'id_josracodfee_rule';
        $helper->table = self::TABLE;
        $helper->list_id = self::TABLE;
        $helper->title = $this->l('Reglas de pago contra reembolso');
        $helper->listTotal = count($list);
        $helper->_default_pagination = 1000;
        $helper->module = $this;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->toolbar_btn['new'] = [
            'href' => $helper->currentIndex . '&add' . self::TABLE . '&token=' . $helper->token,
            'desc' => $this->l('Añadir regla'),
        ];

        $intro = '<div class="alert alert-info">'
            . $this->l('Cada regla activa que cumpla sus condiciones aparece como una opción de pago en el checkout, en el orden indicado. La comisión se suma a los gastos de envío del pedido, así sale en el email, en la factura y en el back office.')
            . '</div>';

        return $intro . $helper->generateList($list, $fields);
    }

    private function renderSettingsForm()
    {
        $switch = function ($name, $label, $desc) {
            return [
                'type' => 'switch',
                'label' => $label,
                'name' => $name,
                'is_bool' => true,
                'desc' => $desc,
                'values' => [
                    ['id' => $name . '_on', 'value' => 1, 'label' => $this->l('Sí')],
                    ['id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')],
                ],
            ];
        };

        $form = [
            'form' => [
                'legend' => ['title' => $this->l('Ajustes generales'), 'icon' => 'icon-cogs'],
                'input' => [
                    $switch(self::CFG_SUMMARY, $this->l('Mostrar la comisión en el resumen del checkout'), $this->l('Al elegir el pago contra reembolso se añade la línea de comisión y se actualiza el total del resumen del carrito (tema Classic y Hummingbird).')),
                    $switch(self::CFG_PDF, $this->l('Nota en la factura PDF'), $this->l('Añade a la factura una nota indicando el importe de la comisión incluida en el envío.')),
                    $switch(self::CFG_BO_ORDERS, $this->l('Aplicar comisión en pedidos del back office'), $this->l('Si creas un pedido desde el back office con este método de pago, se aplica la primera regla que cumpla las condiciones.')),
                ],
                'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJosracodfeeSettings', 'id' => 'josracodfee_settings_save'],
            ],
        ];

        $helper = $this->getFormHelper();
        $helper->table = 'josracodfee_settings';
        $helper->tpl_vars['fields_value'] = [
            self::CFG_SUMMARY => (int) Configuration::get(self::CFG_SUMMARY),
            self::CFG_PDF => (int) Configuration::get(self::CFG_PDF),
            self::CFG_BO_ORDERS => (int) Configuration::get(self::CFG_BO_ORDERS),
        ];

        return $helper->generateForm([$form]);
    }

    private function renderImportForm()
    {
        if (!$this->codfeeTableExists()) {
            return '';
        }

        $form = [
            'form' => [
                'legend' => ['title' => $this->l('Importar desde el módulo codfee'), 'icon' => 'icon-download'],
                'input' => [[
                    'type' => 'html',
                    'name' => 'josracodfee_import_info',
                    'html_content' => '<div class="alert alert-warning">'
                        . $this->l('Se han encontrado reglas del módulo "Pago contra reembolso con comisión" (codfee) en la base de datos. Puedes importarlas aquí: se crearán desactivadas para que las revises antes de activarlas.')
                        . '</div>',
                ]],
                'submit' => ['title' => $this->l('Importar reglas'), 'name' => 'submitJosracodfeeImport', 'icon' => 'process-icon-download', 'id' => 'josracodfee_import_submit'],
            ],
        ];

        $helper = $this->getFormHelper();
        $helper->table = 'josracodfee_import';
        $helper->tpl_vars['fields_value'] = [];

        return $helper->generateForm([$form]);
    }

    private function getFormHelper()
    {
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->module = $this;
        $helper->table = self::TABLE;
        $helper->identifier = 'id_josracodfee_rule';
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->submit_action = '';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = [
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => (int) $this->context->language->id,
        ];

        return $helper;
    }

    /* ---------------- Formulario de regla ---------------- */

    private function renderRuleForm($id_rule, $from_post = false)
    {
        $id_lang = (int) $this->context->language->id;
        $rule = new JosraCodfeeRule($id_rule ? (int) $id_rule : null);
        $currency = Currency::getDefaultCurrency();
        $sign = $currency->sign;
        $weight_unit = Configuration::get('PS_WEIGHT_UNIT');

        $yes_no = function ($name) {
            return [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->l('Sí')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')],
            ];
        };
        $sw = function ($name, $label, $desc = '') use ($yes_no) {
            return ['type' => 'switch', 'label' => $label, 'name' => $name, 'is_bool' => true, 'values' => $yes_no($name), 'desc' => $desc];
        };
        $num = function ($name, $label, $suffix, $desc = '') {
            return ['type' => 'text', 'label' => $label, 'name' => $name, 'class' => 'fixed-width-md', 'suffix' => $suffix, 'desc' => $desc];
        };

        // Datos auxiliares
        $fee_types = [];
        foreach ($this->getFeeTypes() as $k => $v) {
            $fee_types[] = ['id' => $k, 'name' => $v];
        }

        $states = OrderState::getOrderStates($id_lang);
        $state_options = [];
        foreach ($states as $s) {
            $state_options[] = ['id' => (int) $s['id_order_state'], 'name' => $s['name']];
        }

        $tax_groups = [['id' => 0, 'name' => '—']];
        foreach (TaxRulesGroup::getTaxRulesGroups(true) as $t) {
            $tax_groups[] = ['id' => (int) $t['id_tax_rules_group'], 'name' => $t['name']];
        }

        $groups = Group::getGroups($id_lang);

        $carriers = [];
        foreach (Carrier::getCarriers($id_lang, false, false, false, null, Carrier::ALL_CARRIERS) as $c) {
            $carriers[] = [
                'id_reference' => (int) $c['id_reference'],
                'name' => ($c['name'] === '0' ? Configuration::get('PS_SHOP_NAME') : $c['name'])
                    . ((int) $c['active'] ? '' : ' (' . $this->l('inactivo') . ')'),
            ];
        }

        $zones = Zone::getZones(false);

        $countries = [];
        foreach (Country::getCountries($id_lang, false) as $c) {
            $countries[] = ['id' => (int) $c['id_country'], 'name' => $c['name'] . ((int) $c['active'] ? '' : ' (' . $this->l('inactivo') . ')')];
        }

        $manufacturers = [];
        foreach ((array) Manufacturer::getManufacturers(false, $id_lang, false) as $m) {
            $manufacturers[] = ['id' => (int) $m['id_manufacturer'], 'name' => $m['name']];
        }

        $suppliers = [];
        foreach ((array) Supplier::getSuppliers(false, $id_lang, false) as $s) {
            $suppliers[] = ['id' => (int) $s['id_supplier'], 'name' => $s['name']];
        }

        $mode_products = [
            ['id' => JosraCodfeeRule::MODE_ONLY, 'name' => $this->l('Mostrar solo si TODOS los productos del carrito están en la selección')],
            ['id' => JosraCodfeeRule::MODE_EXCLUDE, 'name' => $this->l('Ocultar si ALGÚN producto del carrito está en la selección')],
        ];
        $mode_customers = [
            ['id' => JosraCodfeeRule::MODE_ONLY, 'name' => $this->l('Solo para estos clientes')],
            ['id' => JosraCodfeeRule::MODE_EXCLUDE, 'name' => $this->l('Para todos excepto estos clientes')],
        ];
        $mode_select = function ($name, $label, $options) {
            return ['type' => 'select', 'label' => $label, 'name' => $name, 'options' => ['query' => $options, 'id' => 'id', 'name' => 'name']];
        };

        // Logo
        $logo_url = $id_rule ? JosraCodfeeRule::getLogoUrl($id_rule) : '';
        $logo_field = [
            'type' => 'file',
            'label' => $this->l('Logo'),
            'name' => 'logo',
            'desc' => $this->l('Opcional. Se muestra junto a la opción de pago. PNG, JPG o GIF.'),
        ];
        if ($logo_url) {
            $logo_field['image'] = '<img src="' . $logo_url . '" alt="" style="max-height:60px" />';
            $logo_field['delete_url'] = $this->getConfigUrl('&id_josracodfee_rule=' . (int) $id_rule . '&deleteLogo=1');
        }

        $placeholders = $this->l('Variables: {fee} comisión, {fee_wt} comisión sin IVA, {total_without_fee} total sin comisión, {total_with_fee} total con comisión.');

        $forms = [];

        $forms[] = ['form' => [
            'legend' => ['title' => $id_rule ? sprintf($this->l('Editar regla #%d'), $id_rule) : $this->l('Nueva regla'), 'icon' => 'icon-money'],
            'input' => [
                ['type' => 'hidden', 'name' => 'id_josracodfee_rule'],
                ['type' => 'text', 'label' => $this->l('Nombre interno'), 'name' => 'name', 'required' => true, 'class' => 'fixed-width-xxl', 'desc' => $this->l('Solo se ve en el back office.')],
                $sw('active', $this->l('Activa')),
                $num('position', $this->l('Orden'), '#', $this->l('Orden de la opción en el checkout (menor = antes).')),
                ['type' => 'text', 'label' => $this->l('Texto de la opción de pago'), 'name' => 'title', 'lang' => true, 'desc' => $this->l('Si lo dejas vacío se usa un texto automático.') . ' ' . $placeholders],
                ['type' => 'textarea', 'label' => $this->l('Descripción'), 'name' => 'description', 'lang' => true, 'autoload_rte' => true, 'desc' => $this->l('Se muestra al seleccionar la opción, junto con el desglose del importe.') . ' ' . $placeholders],
                ['type' => 'text', 'label' => $this->l('Nombre del método en el pedido'), 'name' => 'payment_label', 'class' => 'fixed-width-xxl', 'desc' => $this->l('Es lo que aparece como método de pago en el pedido y en la factura. Ej.: Contra reembolso.')],
                $logo_field,
                ['type' => 'select', 'label' => $this->l('Estado inicial del pedido'), 'name' => 'id_order_state', 'options' => ['query' => $state_options, 'id' => 'id', 'name' => 'name']],
                $sw('show_confirmation_page', $this->l('Página de confirmación'), $this->l('Muestra una página intermedia con el desglose antes de crear el pedido.')),
                $sw('show_on_product', $this->l('Aviso en la ficha de producto'), $this->l('Muestra "Disponible pago contra reembolso" en los productos que cumplan la regla.')),
            ],
            'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJosracodfeeRule'],
            'buttons' => [
                ['title' => $this->l('Guardar y seguir editando'), 'name' => 'submitJosracodfeeRuleStay', 'type' => 'submit', 'class' => 'btn btn-default pull-right', 'icon' => 'process-icon-save'],
                ['title' => $this->l('Volver a la lista'), 'href' => $this->getConfigUrl(), 'icon' => 'process-icon-back'],
            ] + ($id_rule ? [
                2 => ['title' => $this->l('Duplicar'), 'href' => $this->getConfigUrl('&id_josracodfee_rule=' . (int) $id_rule . '&duplicate' . self::TABLE . '=1'), 'icon' => 'process-icon-duplicate'],
            ] : []),
        ]];

        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Comisión'), 'icon' => 'icon-euro'],
            'input' => [
                ['type' => 'select', 'label' => $this->l('Tipo'), 'name' => 'fee_type', 'class' => 'josracodfee-fee-type', 'options' => ['query' => $fee_types, 'id' => 'id', 'name' => 'name']],
                $num('fee_fixed', $this->l('Importe fijo'), $sign) + ['form_group_class' => 'josracodfee-fixed'],
                $num('fee_percent', $this->l('Porcentaje'), '%') + ['form_group_class' => 'josracodfee-percent'],
                $mode_select('fee_base', $this->l('Porcentaje calculado sobre'), [
                    ['id' => JosraCodfeeRule::BASE_TOTAL, 'name' => $this->l('Total del pedido (productos + envío - descuentos)')],
                    ['id' => JosraCodfeeRule::BASE_PRODUCTS, 'name' => $this->l('Productos (sin envío, con descuentos)')],
                    ['id' => JosraCodfeeRule::BASE_SHIPPING, 'name' => $this->l('Solo gastos de envío')],
                ]) + ['form_group_class' => 'josracodfee-percent'],
                $num('fee_min', $this->l('Comisión mínima'), $sign, $this->l('0 = sin mínimo')) + ['form_group_class' => 'josracodfee-percent'],
                $num('fee_max', $this->l('Comisión máxima'), $sign, $this->l('0 = sin máximo')) + ['form_group_class' => 'josracodfee-percent'],
                $sw('fee_tax_incl', $this->l('Importes con IVA incluido'), $this->l('Si está activo, los importes fijos, mínimo y máximo ya llevan el IVA. A los clientes exentos (Canarias, exportación...) se les descuenta, igual que con los productos.')) + ['form_group_class' => 'josracodfee-fee'],
                $mode_select('tax_mode', $this->l('Impuesto de la comisión'), [
                    ['id' => JosraCodfeeRule::TAX_CARRIER, 'name' => $this->l('El mismo que el transportista (recomendado)')],
                    ['id' => JosraCodfeeRule::TAX_RULE, 'name' => $this->l('Regla de impuestos concreta')],
                    ['id' => JosraCodfeeRule::TAX_NONE, 'name' => $this->l('Sin impuestos')],
                ]) + ['class' => 'josracodfee-tax-mode', 'form_group_class' => 'josracodfee-fee'],
                ['type' => 'select', 'label' => $this->l('Regla de impuestos'), 'name' => 'id_tax_rules_group', 'form_group_class' => 'josracodfee-fee josracodfee-taxrule', 'options' => ['query' => $tax_groups, 'id' => 'id', 'name' => 'name'], 'desc' => $this->l('Para que la factura cuadre, conviene que sea el mismo tipo que el del transportista.')],
                $num('free_from', $this->l('Sin comisión a partir de'), $sign, $this->l('Total del pedido con IVA. 0 = siempre se cobra.')) + ['form_group_class' => 'josracodfee-fee'],
                $sw('free_on_free_shipping', $this->l('Sin comisión si el envío es gratis')) + ['form_group_class' => 'josracodfee-fee'],
                $sw('round_total', $this->l('Redondear el total al euro'), $this->l('Ajusta la comisión al alza para que el cliente pague un importe redondo (útil para el repartidor).')) + ['form_group_class' => 'josracodfee-fee'],
            ],
            'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJosracodfeeRule'],
        ]];

        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Condiciones del pedido y del cliente'), 'icon' => 'icon-filter'],
            'input' => [
                $num('order_min', $this->l('Importe mínimo del pedido'), $sign, $this->l('Total con IVA. 0 = sin límite.')),
                $num('order_max', $this->l('Importe máximo del pedido'), $sign, $this->l('Total con IVA. 0 = sin límite.')),
                $num('weight_min', $this->l('Peso mínimo'), $weight_unit, $this->l('0 = sin límite.')),
                $num('weight_max', $this->l('Peso máximo'), $weight_unit, $this->l('0 = sin límite.')),
                $num('min_previous_orders', $this->l('Pedidos válidos previos necesarios'), '#', $this->l('Ej.: 1 = no se ofrece en el primer pedido del cliente. 0 = sin requisito.')),
                ['type' => 'checkbox', 'label' => $this->l('Bloquear si el cliente tiene algún pedido en estos estados'), 'name' => 'block_states', 'desc' => $this->l('Útil para no ofrecer contra reembolso a quien rechazó envíos (ej.: estado "Devuelto" o uno propio "Reembolso rechazado").'), 'values' => ['query' => $state_options, 'id' => 'id', 'name' => 'name']],
                $sw('only_in_stock', $this->l('Solo si todos los productos tienen stock')),
                $sw('hide_customized', $this->l('Ocultar si hay productos personalizados')),
                ['type' => 'checkbox', 'label' => $this->l('Grupos de clientes'), 'name' => 'groups', 'desc' => $this->l('Ninguno marcado = todos los grupos. Basta con que el cliente pertenezca a uno.'), 'values' => ['query' => $groups, 'id' => 'id_group', 'name' => 'name']],
                $mode_select('customers_mode', $this->l('Clientes concretos'), $mode_customers),
                ['type' => 'textarea', 'label' => $this->l('Lista de clientes'), 'name' => 'customers', 'rows' => 3, 'desc' => $this->l('IDs o emails separados por comas o saltos de línea. Vacío = sin filtro.')],
            ],
            'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJosracodfeeRule'],
        ]];

        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Transportistas y destinos'), 'icon' => 'icon-truck'],
            'input' => [
                ['type' => 'checkbox', 'label' => $this->l('Transportistas'), 'name' => 'carriers', 'desc' => $this->l('Ninguno marcado = todos.'), 'values' => ['query' => $carriers, 'id' => 'id_reference', 'name' => 'name']],
                ['type' => 'select', 'label' => $this->l('Países'), 'name' => 'countries[]', 'multiple' => true, 'class' => 'josracodfee-chosen', 'desc' => $this->l('Vacío = todos los países.'), 'options' => ['query' => $countries, 'id' => 'id', 'name' => 'name']],
                ['type' => 'checkbox', 'label' => $this->l('Zonas'), 'name' => 'zones', 'desc' => $this->l('Ninguna marcada = todas. Si la dirección tiene provincia se usa la zona de la provincia.'), 'values' => ['query' => $zones, 'id' => 'id_zone', 'name' => 'name']],
            ],
            'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJosracodfeeRule'],
        ]];

        $selected_categories = $from_post
            ? JosraCodfeeRule::toIds(Tools::getValue('categories', []))
            : JosraCodfeeRule::toIds($rule->categories);

        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Productos'), 'icon' => 'icon-archive'],
            'input' => [
                $mode_select('categories_mode', $this->l('Categorías: modo'), $mode_products),
                [
                    'type' => 'categories',
                    'label' => $this->l('Categorías'),
                    'name' => 'categories',
                    'desc' => $this->l('Ninguna marcada = sin filtro. Un producto "está" en la selección si pertenece a alguna de las categorías marcadas.'),
                    'tree' => [
                        'id' => 'josracodfee-categories-tree',
                        'selected_categories' => $selected_categories,
                        'use_checkbox' => true,
                        'use_search' => true,
                    ],
                ],
                $mode_select('manufacturers_mode', $this->l('Fabricantes: modo'), $mode_products),
                ['type' => 'select', 'label' => $this->l('Fabricantes'), 'name' => 'manufacturers[]', 'multiple' => true, 'class' => 'josracodfee-chosen', 'desc' => $this->l('Vacío = sin filtro.'), 'options' => ['query' => $manufacturers, 'id' => 'id', 'name' => 'name']],
                $mode_select('suppliers_mode', $this->l('Proveedores: modo'), $mode_products),
                ['type' => 'select', 'label' => $this->l('Proveedores'), 'name' => 'suppliers[]', 'multiple' => true, 'class' => 'josracodfee-chosen', 'desc' => $this->l('Vacío = sin filtro.'), 'options' => ['query' => $suppliers, 'id' => 'id', 'name' => 'name']],
                $mode_select('products_mode', $this->l('Productos concretos: modo'), $mode_products),
                ['type' => 'textarea', 'label' => $this->l('IDs de productos'), 'name' => 'products', 'rows' => 2, 'desc' => $this->l('IDs separados por comas. Vacío = sin filtro.')],
            ],
            'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJosracodfeeRule'],
        ]];

        $helper = $this->getFormHelper();
        $helper->tpl_vars['fields_value'] = $this->getRuleFormValues($rule, $from_post, $groups, $carriers, $zones, $state_options);

        return $helper->generateForm($forms);
    }

    private function getRuleFormValues(JosraCodfeeRule $rule, $from_post, array $groups, array $carriers, array $zones, array $states)
    {
        $scalar = [
            'name', 'active', 'position', 'payment_label', 'id_order_state', 'show_confirmation_page', 'show_on_product',
            'fee_type', 'fee_fixed', 'fee_percent', 'fee_base', 'fee_min', 'fee_max', 'fee_tax_incl', 'tax_mode',
            'id_tax_rules_group', 'free_from', 'free_on_free_shipping', 'round_total',
            'order_min', 'order_max', 'weight_min', 'weight_max', 'min_previous_orders', 'only_in_stock', 'hide_customized',
            'customers_mode', 'customers', 'categories_mode', 'manufacturers_mode', 'suppliers_mode', 'products_mode', 'products',
        ];

        $values = ['id_josracodfee_rule' => (int) $rule->id];

        if (!$rule->id && !$from_post) {
            // Valores por defecto de una regla nueva
            $rule->active = 1;
            $rule->id_order_state = (int) Configuration::get('PS_OS_COD_VALIDATION');
            $rule->payment_label = $this->l('Contra reembolso');
            $rule->position = 1 + (int) Db::getInstance()->getValue('SELECT MAX(`position`) FROM `' . _DB_PREFIX_ . self::TABLE . '`');
        }

        foreach ($scalar as $f) {
            $values[$f] = $from_post ? Tools::getValue($f, $rule->$f) : $rule->$f;
        }

        foreach (Language::getLanguages(false) as $lang) {
            $l = (int) $lang['id_lang'];
            $values['title'][$l] = $from_post ? Tools::getValue('title_' . $l) : (isset($rule->title[$l]) ? $rule->title[$l] : '');
            $values['description'][$l] = $from_post ? Tools::getValue('description_' . $l) : (isset($rule->description[$l]) ? $rule->description[$l] : '');
        }

        // Checkboxes
        $checkbox_sets = [
            'groups' => [$groups, 'id_group'],
            'carriers' => [$carriers, 'id_reference'],
            'zones' => [$zones, 'id_zone'],
            'block_states' => [$states, 'id'],
        ];
        foreach ($checkbox_sets as $field => $set) {
            $selected = $from_post ? [] : JosraCodfeeRule::toIds($rule->$field);
            foreach ($set[0] as $item) {
                $id = (int) $item[$set[1]];
                $key = $field . '_' . $id;
                $values[$key] = $from_post ? (bool) Tools::getValue($key) : in_array($id, $selected);
            }
        }

        // Selects múltiples
        foreach (['countries', 'manufacturers', 'suppliers'] as $field) {
            $values[$field . '[]'] = $from_post
                ? JosraCodfeeRule::toIds(Tools::getValue($field, []))
                : JosraCodfeeRule::toIds($rule->$field);
        }

        return $values;
    }

    private function getFloat($name)
    {
        $v = str_replace(',', '.', trim((string) Tools::getValue($name, '0')));

        return is_numeric($v) ? (float) $v : 0.0;
    }

    private function getCheckedIds($prefix, array $items, $id_key)
    {
        $ids = [];
        foreach ($items as $item) {
            $id = (int) $item[$id_key];
            if (Tools::getValue($prefix . '_' . $id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return int id de la regla guardada
     */
    private function saveRule($id_rule, array &$errors)
    {
        $id_lang = (int) $this->context->language->id;
        $rule = new JosraCodfeeRule($id_rule ? (int) $id_rule : null);
        if ($id_rule && !Validate::isLoadedObject($rule)) {
            $errors[] = $this->l('La regla no existe.');

            return 0;
        }

        $rule->name = trim((string) Tools::getValue('name'));
        $rule->active = (int) Tools::getValue('active');
        $rule->position = (int) Tools::getValue('position');
        $rule->payment_label = trim((string) Tools::getValue('payment_label'));
        $rule->id_order_state = (int) Tools::getValue('id_order_state');
        $rule->show_confirmation_page = (int) Tools::getValue('show_confirmation_page');
        $rule->show_on_product = (int) Tools::getValue('show_on_product');

        $rule->fee_type = (int) Tools::getValue('fee_type');
        $rule->fee_fixed = $this->getFloat('fee_fixed');
        $rule->fee_percent = $this->getFloat('fee_percent');
        $rule->fee_base = (int) Tools::getValue('fee_base');
        $rule->fee_min = $this->getFloat('fee_min');
        $rule->fee_max = $this->getFloat('fee_max');
        $rule->fee_tax_incl = (int) Tools::getValue('fee_tax_incl');
        $rule->tax_mode = (int) Tools::getValue('tax_mode');
        $rule->id_tax_rules_group = (int) Tools::getValue('id_tax_rules_group');
        $rule->free_from = $this->getFloat('free_from');
        $rule->free_on_free_shipping = (int) Tools::getValue('free_on_free_shipping');
        $rule->round_total = (int) Tools::getValue('round_total');

        $rule->order_min = $this->getFloat('order_min');
        $rule->order_max = $this->getFloat('order_max');
        $rule->weight_min = $this->getFloat('weight_min');
        $rule->weight_max = $this->getFloat('weight_max');
        $rule->min_previous_orders = max(0, (int) Tools::getValue('min_previous_orders'));
        $rule->only_in_stock = (int) Tools::getValue('only_in_stock');
        $rule->hide_customized = (int) Tools::getValue('hide_customized');

        $states = [];
        foreach (OrderState::getOrderStates($id_lang) as $s) {
            $states[] = ['id' => (int) $s['id_order_state']];
        }
        $carriers = Carrier::getCarriers($id_lang, false, false, false, null, Carrier::ALL_CARRIERS);

        $rule->block_states = JosraCodfeeRule::fromIds($this->getCheckedIds('block_states', $states, 'id'));
        $rule->groups = JosraCodfeeRule::fromIds($this->getCheckedIds('groups', Group::getGroups($id_lang), 'id_group'));
        $rule->carriers = JosraCodfeeRule::fromIds($this->getCheckedIds('carriers', $carriers, 'id_reference'));
        $rule->zones = JosraCodfeeRule::fromIds($this->getCheckedIds('zones', Zone::getZones(false), 'id_zone'));
        $rule->countries = JosraCodfeeRule::fromIds(Tools::getValue('countries', []));
        $rule->categories = JosraCodfeeRule::fromIds(Tools::getValue('categories', []));
        $rule->manufacturers = JosraCodfeeRule::fromIds(Tools::getValue('manufacturers', []));
        $rule->suppliers = JosraCodfeeRule::fromIds(Tools::getValue('suppliers', []));
        $rule->products = JosraCodfeeRule::fromIds(Tools::getValue('products', ''));

        $rule->customers_mode = (int) Tools::getValue('customers_mode');
        $rule->categories_mode = (int) Tools::getValue('categories_mode');
        $rule->manufacturers_mode = (int) Tools::getValue('manufacturers_mode');
        $rule->suppliers_mode = (int) Tools::getValue('suppliers_mode');
        $rule->products_mode = (int) Tools::getValue('products_mode');

        // Clientes: IDs o emails
        $tokens = preg_split('/[\s,;]+/', (string) Tools::getValue('customers', ''));
        $clean = [];
        foreach ($tokens as $t) {
            $t = Tools::strtolower(trim($t));
            if ($t === '') {
                continue;
            }
            if (ctype_digit($t) || Validate::isEmail($t)) {
                $clean[$t] = $t;
            } else {
                $errors[] = sprintf($this->l('"%s" no es un ID ni un email válido.'), Tools::safeOutput($t));
            }
        }
        $rule->customers = implode(',', $clean);

        foreach (Language::getLanguages(false) as $lang) {
            $l = (int) $lang['id_lang'];
            $rule->title[$l] = trim((string) Tools::getValue('title_' . $l));
            $rule->description[$l] = (string) Tools::getValue('description_' . $l);
        }

        // Validaciones
        if ($rule->name === '') {
            $errors[] = $this->l('El nombre interno es obligatorio.');
        }
        if (!array_key_exists($rule->fee_type, $this->getFeeTypes())) {
            $errors[] = $this->l('Tipo de comisión no válido.');
        }
        foreach (['fee_fixed', 'fee_percent', 'fee_min', 'fee_max', 'free_from', 'order_min', 'order_max', 'weight_min', 'weight_max'] as $f) {
            if ($rule->$f < 0) {
                $errors[] = $this->l('Los importes no pueden ser negativos.');
                break;
            }
        }
        if ($rule->fee_type == JosraCodfeeRule::TYPE_FIXED && $rule->fee_fixed <= 0) {
            $errors[] = $this->l('Indica el importe fijo de la comisión (o usa el tipo "Sin comisión").');
        }
        if (in_array($rule->fee_type, [JosraCodfeeRule::TYPE_PERCENT, JosraCodfeeRule::TYPE_FIXED_PERCENT]) && $rule->fee_percent <= 0) {
            $errors[] = $this->l('Indica el porcentaje de la comisión.');
        }
        if ($rule->fee_max > 0 && $rule->fee_min > $rule->fee_max) {
            $errors[] = $this->l('La comisión mínima no puede ser mayor que la máxima.');
        }
        if ($rule->order_max > 0 && $rule->order_min > $rule->order_max) {
            $errors[] = $this->l('El importe mínimo del pedido no puede ser mayor que el máximo.');
        }
        if ($rule->tax_mode == JosraCodfeeRule::TAX_RULE && !$rule->id_tax_rules_group) {
            $errors[] = $this->l('Elige la regla de impuestos.');
        }

        $check = $rule->validateFields(false, true);
        if ($check !== true) {
            $errors[] = $check;
        }
        $check = $rule->validateFieldsLang(false, true);
        if ($check !== true) {
            $errors[] = $check;
        }

        if ($errors) {
            return (int) $rule->id;
        }

        if (!$rule->save()) {
            $errors[] = $this->l('No se pudo guardar la regla.');

            return (int) $rule->id;
        }

        $this->processLogoUpload((int) $rule->id, $errors);

        return (int) $rule->id;
    }

    private function processLogoUpload($id_rule, array &$errors)
    {
        if (empty($_FILES['logo']['tmp_name']) || !is_uploaded_file($_FILES['logo']['tmp_name'])) {
            return;
        }

        $error = ImageManager::validateUpload($_FILES['logo'], Tools::getMaxUploadSize());
        if ($error) {
            $errors[] = $error;

            return;
        }

        $dir = JosraCodfeeRule::getLogoDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $tmp = tempnam(_PS_TMP_IMG_DIR_, 'jcf');
        if (!$tmp || !move_uploaded_file($_FILES['logo']['tmp_name'], $tmp)) {
            $errors[] = $this->l('No se pudo subir el logo.');

            return;
        }

        if (!ImageManager::resize($tmp, JosraCodfeeRule::getLogoPath($id_rule), null, null, 'png')) {
            $errors[] = $this->l('No se pudo procesar la imagen del logo.');
        }
        @unlink($tmp);
    }

    private function duplicateRule($id_rule)
    {
        $rule = new JosraCodfeeRule((int) $id_rule);
        if (!Validate::isLoadedObject($rule)) {
            return false;
        }

        $copy = $rule->duplicateObject();
        if (!Validate::isLoadedObject($copy)) {
            return false;
        }

        $copy->name = Tools::substr($rule->name . ' ' . $this->l('(copia)'), 0, 128);
        $copy->active = 0;
        $copy->update();

        if (file_exists(JosraCodfeeRule::getLogoPath($rule->id))) {
            @copy(JosraCodfeeRule::getLogoPath($rule->id), JosraCodfeeRule::getLogoPath($copy->id));
        }

        return true;
    }

    /* ---------------- Importación desde codfee ---------------- */

    private function codfeeTableExists()
    {
        return (bool) Db::getInstance()->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . 'codfee_configuration') . '\''
        );
    }

    private function importFromCodfee()
    {
        if (!$this->codfeeTableExists()) {
            return 0;
        }

        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'codfee_configuration`');
        if (!$rows) {
            return 0;
        }

        $has_lang = (bool) Db::getInstance()->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . 'codfee_configuration_lang') . '\''
        );
        $languages = Language::getLanguages(false);

        $get = function ($row, $key, $default = 0) {
            return isset($row[$key]) ? $row[$key] : $default;
        };
        $list = function ($value) {
            $value = trim((string) $value);

            return ($value === '' || $value === 'all') ? '' : JosraCodfeeRule::fromIds($value);
        };

        $count = 0;
        foreach ($rows as $row) {
            $rule = new JosraCodfeeRule();
            $rule->id_shop = (int) $get($row, 'id_shop') ? (int) $get($row, 'id_shop') : (int) $this->context->shop->id;
            $rule->name = Tools::substr(trim((string) $get($row, 'name', '')) ?: ('codfee #' . (int) $row['id_codfee_configuration']), 0, 128);
            $rule->active = 0;
            $rule->position = (int) $get($row, 'position');

            $type = (int) $get($row, 'type');
            $rule->fee_type = in_array($type, [0, 1, 2, 3]) ? $type : 0;
            $rule->fee_fixed = (float) $get($row, 'fix');
            $rule->fee_percent = (float) $get($row, 'percentage');
            $calc = (int) $get($row, 'amount_calc');
            $rule->fee_base = in_array($calc, [0, 1, 2]) ? $calc : 0;
            $rule->fee_min = (float) $get($row, 'min');
            $rule->fee_max = (float) $get($row, 'max');
            $rule->fee_tax_incl = 1;

            $tax = (int) $get($row, 'id_tax_rule');
            if ($tax === 0) {
                $rule->tax_mode = JosraCodfeeRule::TAX_CARRIER;
            } elseif ($tax === 9999) {
                $rule->tax_mode = JosraCodfeeRule::TAX_NONE;
            } else {
                $rule->tax_mode = JosraCodfeeRule::TAX_RULE;
                $rule->id_tax_rules_group = $tax;
            }

            $rule->free_from = (float) $get($row, 'amount_free');
            $rule->free_on_free_shipping = (int) $get($row, 'free_on_freeshipping');
            $rule->round_total = (int) $get($row, 'round');
            $rule->order_min = (float) $get($row, 'order_min');
            $rule->order_max = (float) $get($row, 'order_max');
            $rule->weight_min = (float) $get($row, 'min_weight');
            $rule->weight_max = (float) $get($row, 'max_weight');
            $rule->min_previous_orders = (int) $get($row, 'hide_first_order') ? 1 : 0;
            $rule->only_in_stock = (int) $get($row, 'only_stock');
            $rule->hide_customized = (int) $get($row, 'hide_customized');

            $rule->groups = $list($get($row, 'groups', ''));
            $rule->carriers = $list($get($row, 'carriers', ''));
            $rule->countries = $list($get($row, 'countries', ''));
            $rule->zones = $list($get($row, 'zones', ''));
            $rule->categories = $list($get($row, 'categories', ''));
            $rule->categories_mode = JosraCodfeeRule::MODE_ONLY;
            $rule->manufacturers = $list($get($row, 'manufacturers', ''));
            $rule->manufacturers_mode = JosraCodfeeRule::MODE_ONLY;
            $rule->suppliers = $list($get($row, 'suppliers', ''));
            $rule->suppliers_mode = JosraCodfeeRule::MODE_ONLY;
            if ((int) $get($row, 'filter_by_product')) {
                $rule->products = $list($get($row, 'products', ''));
                $rule->products_mode = JosraCodfeeRule::MODE_ONLY;
            }
            if ((int) $get($row, 'filter_by_customer')) {
                $rule->customers = $list($get($row, 'customers', ''));
                $rule->customers_mode = JosraCodfeeRule::MODE_ONLY;
            }

            $state = (int) $get($row, 'initial_status');
            $rule->id_order_state = $state ? $state : (int) Configuration::get('PS_OS_COD_VALIDATION');
            $rule->show_confirmation_page = (int) $get($row, 'show_conf_page');
            $rule->show_on_product = (int) $get($row, 'show_productpage');
            $rule->payment_label = $rule->fee_type === JosraCodfeeRule::TYPE_PICKUP ? $this->l('Pago al recoger') : $this->l('Contra reembolso');

            $texts = [];
            if ($has_lang) {
                $lang_rows = Db::getInstance()->executeS(
                    'SELECT * FROM `' . _DB_PREFIX_ . 'codfee_configuration_lang`
                    WHERE `id_codfee_configuration` = ' . (int) $row['id_codfee_configuration']
                );
                foreach ((array) $lang_rows as $lr) {
                    $texts[(int) $lr['id_lang']] = $lr;
                }
            }
            foreach ($languages as $lang) {
                $l = (int) $lang['id_lang'];
                $rule->title[$l] = isset($texts[$l]['payment_name']) ? Tools::substr(strip_tags((string) $texts[$l]['payment_name']), 0, 255) : '';
                $rule->description[$l] = isset($texts[$l]['payment_text']) ? (string) $texts[$l]['payment_text'] : '';
            }

            if ($rule->add()) {
                ++$count;
                $old_logo = _PS_TMP_IMG_DIR_ . 'codfee_' . (int) $row['id_codfee_configuration'] . '.png';
                if (file_exists($old_logo)) {
                    if (!is_dir(JosraCodfeeRule::getLogoDir())) {
                        @mkdir(JosraCodfeeRule::getLogoDir(), 0755, true);
                    }
                    @copy($old_logo, JosraCodfeeRule::getLogoPath($rule->id));
                }
            }
        }

        return $count;
    }
}
