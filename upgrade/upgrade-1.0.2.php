<?php
/**
 * josracodfee 1.0.2: conexión con el servidor de actualizaciones de josra.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_0_2($module)
{
    return $module->getUpdater()->registerHooks();
}
