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
 * 0.8.0: leady dla CRM-u i GA4.
 *
 * Kolumny leada w logu zapytań, tabela leadów natywnego formularza
 * kontaktowego i dwa hooki. Wszystko zapytaniami wprost, bez klas modułu:
 * w trakcie aktualizacji w pamięci bywa jeszcze ich stara wersja. Hooki
 * wpisem do `hook_module` z tego samego powodu (opis w upgrade-0.7.0.php).
 *
 * @param Module $module
 */
function upgrade_module_0_8_0($module): bool
{
    $db = Db::getInstance();
    $tabela = _DB_PREFIX_ . 'quince_contact_message';
    $ok = true;

    foreach ([
        'lead_uuid' => 'CHAR(36) NULL DEFAULT NULL AFTER `mail_sent`',
        'lead' => 'TEXT NULL AFTER `lead_uuid`',
    ] as $kolumna => $definicja) {
        $jest = $db->executeS('SHOW COLUMNS FROM `' . $tabela . '` LIKE "' . $kolumna . '"');

        if (empty($jest)) {
            $ok = $ok && (bool) $db->execute('ALTER TABLE `' . $tabela . '` ADD COLUMN `' . $kolumna . '` ' . $definicja);
        }
    }

    $ok = $ok && (bool) $db->execute(
        'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'quince_contact_lead` (
            `id_quince_contact_lead` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT(11) UNSIGNED NOT NULL,
            `id_customer_thread` INT(11) UNSIGNED NOT NULL,
            `id_customer_message` INT(11) UNSIGNED NOT NULL,
            `id_contact` INT(11) UNSIGNED NOT NULL DEFAULT 0,
            `lead_uuid` CHAR(36) NOT NULL,
            `lead` TEXT NOT NULL,
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`id_quince_contact_lead`),
            UNIQUE KEY `uk_message` (`id_customer_message`),
            INDEX `idx_do_odpytania` (`id_shop`, `id_quince_contact_lead`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
    );

    return $ok
        && quince_contacts_0_8_0_hook($module, 'actionObjectCustomerMessageAddAfter')
        && quince_contacts_0_8_0_hook($module, 'actionFrontControllerSetMedia');
}

/**
 * Podpięcie hooka wpisem do `hook_module` (wzorzec z upgrade-0.7.0.php).
 * Hook, którego jeszcze nie ma w bazie, zakładamy jak rdzeń w `Hook::add()`.
 *
 * @param Module $module
 */
function quince_contacts_0_8_0_hook($module, string $nazwa): bool
{
    $idHook = (int) Hook::getIdByName($nazwa, false);

    if ($idHook <= 0) {
        $hook = new Hook();
        $hook->name = $nazwa;
        $hook->title = $nazwa;
        $hook->add();
        $idHook = (int) $hook->id;
    }

    if ($idHook <= 0 || (int) $module->id <= 0) {
        return false;
    }

    $ok = true;

    foreach (Shop::getCompleteListOfShopsID() as $idShop) {
        $jest = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module`
             WHERE id_module = ' . (int) $module->id . ' AND id_hook = ' . $idHook . ' AND id_shop = ' . (int) $idShop
        );

        if ($jest > 0) {
            continue;
        }

        $pozycja = (int) Db::getInstance()->getValue(
            'SELECT MAX(position) FROM `' . _DB_PREFIX_ . 'hook_module`
             WHERE id_hook = ' . $idHook . ' AND id_shop = ' . (int) $idShop
        );

        $ok = $ok && Db::getInstance()->insert('hook_module', [
            'id_module' => (int) $module->id,
            'id_hook' => $idHook,
            'id_shop' => (int) $idShop,
            'position' => $pozycja + 1,
        ]);
    }

    return $ok;
}
