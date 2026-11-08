<?php
/**
 * Contra reembolso con comisión - Regla
 *
 * @author    Jose
 * @license   Comercial
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosraCodfeeRule extends ObjectModel
{
    const TYPE_FIXED = 0;
    const TYPE_PERCENT = 1;
    const TYPE_FIXED_PERCENT = 2;
    const TYPE_PICKUP = 3;

    const BASE_TOTAL = 0;
    const BASE_PRODUCTS = 1;
    const BASE_SHIPPING = 2;

    const TAX_CARRIER = 0;
    const TAX_RULE = 1;
    const TAX_NONE = 2;

    /** Modo de filtro: solo si TODOS los elementos están en la selección */
    const MODE_ONLY = 0;
    /** Modo de filtro: ocultar si ALGUNO está en la selección */
    const MODE_EXCLUDE = 1;

    public $id_shop;
    public $name;
    public $active = 1;
    public $position = 0;

    public $fee_type = self::TYPE_FIXED;
    public $fee_fixed = 0;
    public $fee_percent = 0;
    public $fee_base = self::BASE_TOTAL;
    public $fee_min = 0;
    public $fee_max = 0;
    public $fee_tax_incl = 1;
    public $tax_mode = self::TAX_CARRIER;
    public $id_tax_rules_group = 0;
    public $free_from = 0;
    public $free_on_free_shipping = 0;
    public $round_total = 0;

    public $order_min = 0;
    public $order_max = 0;
    public $weight_min = 0;
    public $weight_max = 0;
    public $min_previous_orders = 0;
    public $block_states = '';
    public $only_in_stock = 0;
    public $hide_customized = 0;

    public $groups = '';
    public $customers = '';
    public $customers_mode = self::MODE_EXCLUDE;
    public $carriers = '';
    public $countries = '';
    public $zones = '';

    public $categories = '';
    public $categories_mode = self::MODE_ONLY;
    public $manufacturers = '';
    public $manufacturers_mode = self::MODE_ONLY;
    public $suppliers = '';
    public $suppliers_mode = self::MODE_ONLY;
    public $products = '';
    public $products_mode = self::MODE_EXCLUDE;

    public $id_order_state = 0;
    public $show_confirmation_page = 0;
    public $show_on_product = 0;
    public $payment_label;

    public $date_add;
    public $date_upd;

    /* Multilang */
    public $title;
    public $description;

    public static $definition = [
        'table' => 'josracodfee_rule',
        'primary' => 'id_josracodfee_rule',
        'multilang' => true,
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'position' => ['type' => self::TYPE_INT, 'validate' => 'isInt'],

            'fee_type' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'fee_fixed' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'fee_percent' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'fee_base' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'fee_min' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'fee_max' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'fee_tax_incl' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'tax_mode' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'id_tax_rules_group' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'free_from' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'free_on_free_shipping' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'round_total' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],

            'order_min' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'order_max' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'weight_min' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'weight_max' => ['type' => self::TYPE_FLOAT, 'validate' => 'isFloat'],
            'min_previous_orders' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'block_states' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'only_in_stock' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'hide_customized' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],

            'groups' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'customers' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'customers_mode' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'carriers' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'countries' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'zones' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],

            'categories' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'categories_mode' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'manufacturers' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'manufacturers_mode' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'suppliers' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'suppliers_mode' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'products' => ['type' => self::TYPE_STRING, 'validate' => 'isString'],
            'products_mode' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],

            'id_order_state' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'show_confirmation_page' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'show_on_product' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'payment_label' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 128],

            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],

            'title' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isCleanHtml', 'size' => 255],
            'description' => ['type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml'],
        ],
    ];

    public function add($auto_date = true, $null_values = false)
    {
        if (!$this->id_shop) {
            $this->id_shop = (int) Context::getContext()->shop->id;
        }

        return parent::add($auto_date, $null_values);
    }

    public function delete()
    {
        $ok = parent::delete();
        if ($ok) {
            self::deleteLogo((int) $this->id);
        }

        return $ok;
    }

    /**
     * Reglas activas de una tienda, ordenadas por posición, con textos en el idioma indicado.
     *
     * @return array
     */
    public static function getActiveRules($id_shop, $id_lang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT r.*, rl.`title`, rl.`description`
            FROM `' . _DB_PREFIX_ . 'josracodfee_rule` r
            LEFT JOIN `' . _DB_PREFIX_ . 'josracodfee_rule_lang` rl
                ON (rl.`id_josracodfee_rule` = r.`id_josracodfee_rule` AND rl.`id_lang` = ' . (int) $id_lang . ')
            WHERE r.`active` = 1 AND r.`id_shop` = ' . (int) $id_shop . '
            ORDER BY r.`position` ASC, r.`id_josracodfee_rule` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Convierte una lista guardada ("1,5,7") en array de enteros.
     */
    public static function toIds($value)
    {
        if (is_array($value)) {
            $list = $value;
        } else {
            $value = trim((string) $value);
            if ($value === '') {
                return [];
            }
            $list = preg_split('/[\s,;]+/', $value);
        }

        $ids = [];
        foreach ($list as $v) {
            $v = (int) $v;
            if ($v > 0) {
                $ids[$v] = $v;
            }
        }

        return array_values($ids);
    }

    /**
     * Guarda una lista de IDs como "1,5,7" (vacío = sin filtro).
     */
    public static function fromIds($ids)
    {
        return implode(',', self::toIds($ids));
    }

    public static function getLogoDir()
    {
        return _PS_IMG_DIR_ . 'josracodfee/';
    }

    public static function getLogoPath($id_rule)
    {
        return self::getLogoDir() . 'rule_' . (int) $id_rule . '.png';
    }

    public static function getLogoUrl($id_rule)
    {
        if (!file_exists(self::getLogoPath($id_rule))) {
            return '';
        }

        $url = Context::getContext()->link->getMediaLink(_PS_IMG_ . 'josracodfee/rule_' . (int) $id_rule . '.png');

        return $url . '?' . (int) filemtime(self::getLogoPath($id_rule));
    }

    public static function deleteLogo($id_rule)
    {
        $path = self::getLogoPath($id_rule);
        if (file_exists($path)) {
            @unlink($path);
        }
    }
}
