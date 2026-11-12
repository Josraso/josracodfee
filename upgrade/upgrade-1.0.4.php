<?php
/**
 * josracodfee 1.0.4: aviso de licencia: el cartel con el botón sale desde la primera vez.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_0_4($module)
{
    return $module->getUpdater()->registerHooks();
}
