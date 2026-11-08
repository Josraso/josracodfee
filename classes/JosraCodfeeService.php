<?php
/**
 * Contra reembolso con comisión - Lógica de reglas y cálculo de la comisión
 *
 * @author    Jose
 * @license   Comercial
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/JosraCodfeeRule.php';

class JosraCodfeeService
{
    /** @var array caché por petición */
    private static $cache = [];

    /* ------------------------------------------------------------------
     * Utilidades generales
     * ------------------------------------------------------------------ */

    public static function getPrecision()
    {
        $context = Context::getContext();
        if (method_exists($context, 'getComputingPrecision')) {
            return (int) $context->getComputingPrecision();
        }
        if (defined('_PS_PRICE_COMPUTE_PRECISION_')) {
            return (int) _PS_PRICE_COMPUTE_PRECISION_;
        }

        return 2;
    }

    public static function round($amount)
    {
        return (float) Tools::ps_round((float) $amount, self::getPrecision());
    }

    /**
     * Formatea un precio de forma compatible desde 1.7.0 hasta 9.x
     * (Tools::displayPrice ya no existe en PrestaShop 9).
     */
    public static function formatPrice($amount, $currency = null)
    {
        $context = Context::getContext();
        if (!$currency instanceof Currency) {
            $currency = $currency ? new Currency((int) $currency) : $context->currency;
        }

        if (method_exists('Tools', 'getContextLocale')) {
            try {
                return Tools::getContextLocale($context)->formatPrice((float) $amount, $currency->iso_code);
            } catch (Exception $e) {
                // Continúa con el método antiguo
            }
        }

        if (method_exists('Tools', 'displayPrice')) {
            return call_user_func(['Tools', 'displayPrice'], (float) $amount, $currency, false);
        }

        return number_format((float) $amount, 2, ',', '.') . ' ' . $currency->sign;
    }

    /**
     * Factor de conversión de la moneda del carrito respecto a la moneda por defecto
     * (los importes de las reglas se guardan en la moneda por defecto).
     */
    public static function getConversionRate(Cart $cart)
    {
        $currency = new Currency((int) $cart->id_currency);
        $rate = (float) $currency->conversion_rate;

        return $rate > 0 ? $rate : 1.0;
    }

    public static function getTaxAddress(Cart $cart)
    {
        $type = Configuration::get('PS_TAX_ADDRESS_TYPE');
        $id_address = ($type == 'id_address_invoice') ? (int) $cart->id_address_invoice : (int) $cart->id_address_delivery;
        if (!$id_address || !Address::addressExists($id_address)) {
            $id_address = null;
        }

        return Address::initialize($id_address, true);
    }

    /* ------------------------------------------------------------------
     * Selección de reglas
     * ------------------------------------------------------------------ */

    /**
     * Reglas aplicables al carrito, ordenadas por posición.
     *
     * @return array filas de reglas
     */
    public static function getApplicableRules(Cart $cart)
    {
        if (!Validate::isLoadedObject($cart) || $cart->nbProducts() <= 0 || $cart->isVirtualCart()) {
            return [];
        }

        $key = 'rules_' . (int) $cart->id . '_' . (int) $cart->id_carrier . '_' . (int) $cart->id_address_delivery
            . '_' . md5(serialize($cart->getProducts()));
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $id_lang = (int) $cart->id_lang ? (int) $cart->id_lang : (int) Context::getContext()->language->id;
        $id_shop = (int) $cart->id_shop ? (int) $cart->id_shop : (int) Context::getContext()->shop->id;

        $data = self::getCartData($cart);
        $result = [];
        foreach (JosraCodfeeRule::getActiveRules($id_shop, $id_lang) as $rule) {
            if (self::ruleMatches($rule, $cart, $data)) {
                $result[] = $rule;
            }
        }

        self::$cache[$key] = $result;

        return $result;
    }

    /**
     * Devuelve la regla si es aplicable al carrito (para validar lo que envía el cliente).
     */
    public static function getApplicableRule(Cart $cart, $id_rule)
    {
        foreach (self::getApplicableRules($cart) as $rule) {
            if ((int) $rule['id_josracodfee_rule'] === (int) $id_rule) {
                return $rule;
            }
        }

        return null;
    }

    private static function getCartData(Cart $cart)
    {
        $products = $cart->getProducts();
        $customer = new Customer((int) $cart->id_customer);

        if (Validate::isLoadedObject($customer)) {
            $groups = Customer::getGroupsStatic((int) $customer->id);
        } else {
            $groups = [(int) Configuration::get('PS_UNIDENTIFIED_GROUP')];
        }

        $id_country = 0;
        $id_zone = 0;
        $address = new Address((int) $cart->id_address_delivery);
        if (Validate::isLoadedObject($address)) {
            $id_country = (int) $address->id_country;
            $id_zone = $address->id_state ? (int) State::getIdZone((int) $address->id_state) : 0;
            if (!$id_zone) {
                $id_zone = (int) Country::getIdZone($id_country);
            }
        }

        $carrier_ref = 0;
        if ((int) $cart->id_carrier) {
            $carrier = new Carrier((int) $cart->id_carrier);
            $carrier_ref = (int) $carrier->id_reference ? (int) $carrier->id_reference : (int) $carrier->id;
        }

        $conv = self::getConversionRate($cart);

        return [
            'products' => $products,
            'customer' => $customer,
            'groups' => array_map('intval', (array) $groups),
            'id_country' => $id_country,
            'id_zone' => $id_zone,
            'carrier_ref' => $carrier_ref,
            // Total del pedido con impuestos, convertido a la moneda por defecto
            'total' => (float) $cart->getOrderTotal(true, Cart::BOTH) / $conv,
            'weight' => (float) $cart->getTotalWeight(),
        ];
    }

    private static function ruleMatches(array $rule, Cart $cart, array $data)
    {
        // Importe del pedido
        if ((float) $rule['order_min'] > 0 && $data['total'] < (float) $rule['order_min']) {
            return false;
        }
        if ((float) $rule['order_max'] > 0 && $data['total'] > (float) $rule['order_max']) {
            return false;
        }

        // Peso
        if ((float) $rule['weight_min'] > 0 && $data['weight'] < (float) $rule['weight_min']) {
            return false;
        }
        if ((float) $rule['weight_max'] > 0 && $data['weight'] > (float) $rule['weight_max']) {
            return false;
        }

        // Transportista (por id_reference, se mantiene aunque se edite el transportista)
        $carriers = JosraCodfeeRule::toIds($rule['carriers']);
        if ($carriers && (!$data['carrier_ref'] || !in_array($data['carrier_ref'], $carriers))) {
            return false;
        }

        // País y zona de entrega
        $countries = JosraCodfeeRule::toIds($rule['countries']);
        if ($countries && !in_array($data['id_country'], $countries)) {
            return false;
        }
        $zones = JosraCodfeeRule::toIds($rule['zones']);
        if ($zones && !in_array($data['id_zone'], $zones)) {
            return false;
        }

        // Grupos: basta con que el cliente pertenezca a uno de ellos
        $groups = JosraCodfeeRule::toIds($rule['groups']);
        if ($groups && !array_intersect($data['groups'], $groups)) {
            return false;
        }

        // Clientes concretos
        if (!self::customerMatches($rule, $data['customer'])) {
            return false;
        }

        // Pedidos previos / estados que bloquean
        if (!self::customerHistoryMatches($rule, $data['customer'])) {
            return false;
        }

        // Productos, categorías, fabricantes, proveedores, stock, personalizados
        if (!self::productsMatch($rule, $data['products'])) {
            return false;
        }

        return true;
    }

    private static function customerMatches(array $rule, Customer $customer)
    {
        $raw = trim((string) $rule['customers']);
        if ($raw === '') {
            return true;
        }

        $in_list = false;
        if (Validate::isLoadedObject($customer)) {
            $tokens = preg_split('/[\s,;]+/', Tools::strtolower($raw));
            $in_list = in_array((string) (int) $customer->id, $tokens, true)
                || in_array(Tools::strtolower($customer->email), $tokens, true);
        }

        if ((int) $rule['customers_mode'] === JosraCodfeeRule::MODE_ONLY) {
            return $in_list;
        }

        return !$in_list;
    }

    private static function customerHistoryMatches(array $rule, Customer $customer)
    {
        $min = (int) $rule['min_previous_orders'];
        $states = JosraCodfeeRule::toIds($rule['block_states']);
        if (!$min && !$states) {
            return true;
        }

        if (!Validate::isLoadedObject($customer) || $customer->is_guest) {
            // Invitados: no tienen historial fiable
            return !$min;
        }

        if ($min) {
            $valid = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders`
                WHERE `id_customer` = ' . (int) $customer->id . ' AND `valid` = 1'
            );
            if ($valid < $min) {
                return false;
            }
        }

        if ($states) {
            $blocked = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders`
                WHERE `id_customer` = ' . (int) $customer->id . '
                AND `current_state` IN (' . implode(',', array_map('intval', $states)) . ')'
            );
            if ($blocked > 0) {
                return false;
            }
        }

        return true;
    }

    private static function productsMatch(array $rule, array $products)
    {
        $categories = JosraCodfeeRule::toIds($rule['categories']);
        $manufacturers = JosraCodfeeRule::toIds($rule['manufacturers']);
        $suppliers = JosraCodfeeRule::toIds($rule['suppliers']);
        $product_ids = JosraCodfeeRule::toIds($rule['products']);

        foreach ($products as $p) {
            $id_product = (int) $p['id_product'];

            if ((int) $rule['hide_customized'] && !empty($p['id_customization'])) {
                return false;
            }

            if ((int) $rule['only_in_stock']) {
                $stock = (int) StockAvailable::getQuantityAvailableByProduct($id_product, (int) $p['id_product_attribute']);
                if ($stock <= 0 || (int) $p['cart_quantity'] > $stock) {
                    return false;
                }
            }

            if ($product_ids && !self::listCheck(in_array($id_product, $product_ids), (int) $rule['products_mode'])) {
                return false;
            }

            if ($manufacturers && !self::listCheck(in_array((int) $p['id_manufacturer'], $manufacturers), (int) $rule['manufacturers_mode'])) {
                return false;
            }

            if ($suppliers && !self::listCheck(in_array((int) $p['id_supplier'], $suppliers), (int) $rule['suppliers_mode'])) {
                return false;
            }

            if ($categories) {
                $product_categories = array_map('intval', (array) Product::getProductCategories($id_product));
                $in = (bool) array_intersect($product_categories, $categories);
                if (!self::listCheck($in, (int) $rule['categories_mode'])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * MODE_ONLY: el elemento debe estar en la lista. MODE_EXCLUDE: no debe estar.
     */
    private static function listCheck($in_list, $mode)
    {
        return $mode === JosraCodfeeRule::MODE_EXCLUDE ? !$in_list : $in_list;
    }

    /**
     * Comprobación reducida para la ficha de producto (sin carrito completo).
     */
    public static function productIsEligible(array $rule, Product $product, $id_product_attribute = 0)
    {
        $context = Context::getContext();

        if ($product->is_virtual) {
            return false;
        }

        $groups = JosraCodfeeRule::toIds($rule['groups']);
        if ($groups) {
            $customer_groups = $context->customer->id
                ? Customer::getGroupsStatic((int) $context->customer->id)
                : [(int) Group::getCurrent()->id];
            if (!array_intersect(array_map('intval', $customer_groups), $groups)) {
                return false;
            }
        }

        $countries = JosraCodfeeRule::toIds($rule['countries']);
        if ($countries && $context->country && !in_array((int) $context->country->id, $countries)) {
            return false;
        }

        if ((float) $rule['order_max'] > 0) {
            $price = (float) Product::getPriceStatic((int) $product->id, true, (int) $id_product_attribute);
            $conv = (float) $context->currency->conversion_rate ?: 1.0;
            if ($price / $conv > (float) $rule['order_max']) {
                return false;
            }
        }

        $fake = [[
            'id_product' => (int) $product->id,
            'id_product_attribute' => (int) $id_product_attribute,
            'id_manufacturer' => (int) $product->id_manufacturer,
            'id_supplier' => (int) $product->id_supplier,
            'id_customization' => 0,
            'cart_quantity' => 1,
        ]];

        return self::productsMatch($rule, $fake);
    }

    /* ------------------------------------------------------------------
     * Cálculo de la comisión
     * ------------------------------------------------------------------ */

    /**
     * Calcula la comisión de una regla para un carrito, en la moneda del carrito.
     *
     * @return array ['tax_incl' => float, 'tax_excl' => float, 'rate' => float]
     */
    public static function computeFee(array $rule, Cart $cart)
    {
        $zero = ['tax_incl' => 0.0, 'tax_excl' => 0.0, 'rate' => 0.0];
        $type = (int) $rule['fee_type'];

        if ($type === JosraCodfeeRule::TYPE_PICKUP) {
            return $zero;
        }

        $conv = self::getConversionRate($cart);
        $use_incl = (bool) $rule['fee_tax_incl'];
        $order_total = (float) $cart->getOrderTotal(true, Cart::BOTH);

        // Gratis a partir de un importe
        if ((float) $rule['free_from'] > 0 && $order_total >= (float) $rule['free_from'] * $conv) {
            return $zero;
        }

        // Gratis si el envío es gratuito
        if ((int) $rule['free_on_free_shipping']) {
            if ((float) $cart->getOrderTotal(true, Cart::ONLY_SHIPPING) <= 0
                || count($cart->getCartRules(CartRule::FILTER_ACTION_SHIPPING)) > 0
            ) {
                return $zero;
            }
        }

        switch ((int) $rule['fee_base']) {
            case JosraCodfeeRule::BASE_PRODUCTS:
                $base = (float) $cart->getOrderTotal($use_incl, Cart::BOTH_WITHOUT_SHIPPING);
                break;
            case JosraCodfeeRule::BASE_SHIPPING:
                $base = (float) $cart->getOrderTotal($use_incl, Cart::ONLY_SHIPPING);
                break;
            default:
                $base = (float) $cart->getOrderTotal($use_incl, Cart::BOTH);
        }

        $fixed = (float) $rule['fee_fixed'] * $conv;
        $percent = (float) $rule['fee_percent'] / 100;

        if ($type === JosraCodfeeRule::TYPE_FIXED) {
            $amount = $fixed;
        } else {
            $amount = $base * $percent;
            if ($type === JosraCodfeeRule::TYPE_FIXED_PERCENT) {
                $amount += $fixed;
            }
            $min = (float) $rule['fee_min'] * $conv;
            $max = (float) $rule['fee_max'] * $conv;
            if ($min > 0 && $amount < $min) {
                $amount = $min;
            }
            if ($max > 0 && $amount > $max) {
                $amount = $max;
            }
        }

        if ($amount <= 0) {
            return $zero;
        }

        // Impuestos
        $taxes_enabled = (bool) Configuration::get('PS_TAX');
        $rate = 0.0;
        $exempt = false;
        if ($taxes_enabled && (int) $rule['tax_mode'] !== JosraCodfeeRule::TAX_NONE) {
            $rate = self::getTaxRate($rule, $cart, self::getTaxAddress($cart));
            if ($rate <= 0) {
                // El cliente no paga IVA (Canarias, exportación, intracomunitario...)
                $exempt = true;
            }
        }

        if ($use_incl) {
            if ($exempt) {
                // El importe configurado lleva el IVA de la tienda: se descuenta, igual que con los productos
                $shop_rate = self::getShopTaxRate($rule, $cart);
                $excl = $shop_rate > 0 ? $amount / (1 + $shop_rate / 100) : $amount;
                $incl = $excl;
            } else {
                $incl = $amount;
                $excl = $rate > 0 ? $amount / (1 + $rate / 100) : $amount;
            }
        } else {
            $excl = $amount;
            $incl = $amount * (1 + $rate / 100);
        }

        // Redondear el total a pagar al euro superior
        if ((int) $rule['round_total']) {
            $sum = $order_total + $incl;
            $diff = ceil(round($sum, 2)) - $sum;
            if ($diff > 0.0001) {
                $incl += $diff;
                $excl = $rate > 0 ? $incl / (1 + $rate / 100) : $incl;
            }
        }

        return [
            'tax_incl' => self::round($incl),
            'tax_excl' => self::round($excl),
            'rate' => (float) $rate,
        ];
    }

    private static function getTaxRate(array $rule, Cart $cart, Address $address)
    {
        if ((int) $rule['tax_mode'] === JosraCodfeeRule::TAX_RULE) {
            if (!(int) $rule['id_tax_rules_group']) {
                return 0.0;
            }

            return (float) TaxManagerFactory::getManager($address, (int) $rule['id_tax_rules_group'])
                ->getTaxCalculator()
                ->getTotalRate();
        }

        // Mismo impuesto que el transportista
        $id_carrier = (int) $cart->id_carrier;
        if (!$id_carrier) {
            return 0.0;
        }
        $carrier = new Carrier($id_carrier);
        if (!Validate::isLoadedObject($carrier)) {
            return 0.0;
        }

        return (float) $carrier->getTaxesRate($address);
    }

    /**
     * Tipo impositivo para el país por defecto de la tienda (para descontarlo a clientes exentos).
     */
    private static function getShopTaxRate(array $rule, Cart $cart)
    {
        $address = new Address();
        $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
        $address->id_state = 0;
        $address->postcode = '';

        return self::getTaxRate($rule, $cart, $address);
    }

    /* ------------------------------------------------------------------
     * Datos de pedidos
     * ------------------------------------------------------------------ */

    public static function getOrderFee($id_order)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josracodfee_order` WHERE `id_order` = ' . (int) $id_order
        );

        return $row ? $row : null;
    }
}
