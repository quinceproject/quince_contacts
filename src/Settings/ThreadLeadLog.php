<?php
/**
 * Quince
 *
 * @author    Quince Project <quinceproject@proton.me>
 * @copyright Since 2026 Marcin Gajewski
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace Quince\Contacts\Settings;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Db;
use DbQuery;

/**
 * Leady z natywnego formularza kontaktowego (moduł `contactform`), od 0.8.0.
 *
 * Wiadomość z formularza zapisuje rdzeń w wątkach obsługi klienta, a CRM
 * pobiera je stamtąd przez webservice. Wątek nie ma miejsca na dane leada,
 * więc trzymamy je tutaj, z numerem wiadomości i wątku, a CRM dopasowuje
 * je po numerze wiadomości (`GET /quince-contacts/threads`).
 *
 * Kluczem jest wiadomość, nie wątek: `contactform` dopisuje kolejne
 * zgłoszenia z tego samego adresu do istniejącego wątku, a każde z nich
 * jest osobnym leadem.
 */
final class ThreadLeadLog
{
    public const TABLE = 'quince_contact_lead';

    public function installTable(): bool
    {
        return (bool) Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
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
    }

    public function dropTable(): bool
    {
        return (bool) Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    /** @param array<string,mixed> $lead */
    public function record(int $idShop, int $idThread, int $idMessage, int $idContact, array $lead): bool
    {
        return Db::getInstance()->insert(self::TABLE, [
            'id_shop' => $idShop,
            'id_customer_thread' => $idThread,
            'id_customer_message' => $idMessage,
            'id_contact' => $idContact,
            'lead_uuid' => pSQL((string) $lead['uuid']),
            'lead' => pSQL(\Quince\Contacts\Lead\Lead::toJson($lead), true),
            'date_add' => date('Y-m-d H:i:s'),
        ], false, true, Db::INSERT_IGNORE);
    }

    /** @return array<string,mixed>|null */
    public function get(int $id, int $idShop): ?array
    {
        $query = (new DbQuery())
            ->select('*')
            ->from(self::TABLE)
            ->where('id_quince_contact_lead = ' . $id)
            ->where('id_shop = ' . $idShop);

        $row = Db::getInstance()->getRow($query);

        return is_array($row) ? $row : null;
    }

    /**
     * Leady nowsze niż `$sinceId`, rosnąco, jak w `MessageLog::listSinceId()`.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listSinceId(int $idShop, int $sinceId, int $limit, int $offset): array
    {
        $query = (new DbQuery())
            ->select('*')
            ->from(self::TABLE)
            ->where('id_shop = ' . $idShop)
            ->where('id_quince_contact_lead > ' . $sinceId)
            ->orderBy('id_quince_contact_lead ASC')
            ->limit($limit, $offset);

        $rows = Db::getInstance()->executeS($query);

        return is_array($rows) ? $rows : [];
    }
}
