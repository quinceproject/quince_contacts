<?php
/**
 * Quince
 *
 * @author    Quince Project <quinceproject@proton.me>
 * @copyright Since 2026 Marcin Gajewski
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 0.9.0: język strony w logu zapytań (`langId` w Admin API).
 *
 * Zapytaniem wprost, bez klas modułu: w trakcie aktualizacji w pamięci bywa
 * jeszcze ich stara wersja (opis w upgrade-0.7.0.php). Starsze wiersze
 * dostają 0, czyli „nieznany”.
 *
 * @param Module $module
 */
function upgrade_module_0_9_0($module): bool
{
    $db = Db::getInstance();
    $tabela = _DB_PREFIX_ . 'quince_contact_message';

    $jest = $db->executeS('SHOW COLUMNS FROM `' . $tabela . '` LIKE "id_lang"');

    if (!empty($jest)) {
        return true;
    }

    return (bool) $db->execute(
        'ALTER TABLE `' . $tabela . '` ADD COLUMN `id_lang` INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `id_shop`'
    );
}
