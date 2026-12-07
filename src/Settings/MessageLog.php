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
 * Log zapytań do specjalisty, do odczytu przez Admin API.
 *
 * Wiadomość idzie mailem i zdarzeniem `contact.enquiry` od razu. To jest
 * push, nikną po doręczeniu albo po wyczerpaniu prób. Ten log jest osobnym,
 * trwałym zapisem pod odpytywanie: CEP woła go cyklicznie i pyta o wiersze
 * nowsze niż ostatnio widziany `id`, więc nic nie trzeba tu oznaczać jako
 * „odebrane". To CEP pamięta, gdzie skończył.
 *
 * Nazwa eksperta i adres idą zapisane w chwili wysyłki, nie dociągane z
 * kontaktu na żywo: kontakt mógł się od tamtej pory zmienić albo zniknąć,
 * a log ma pokazywać, do kogo wiadomość trafiła naprawdę.
 */
final class MessageLog
{
    public const TABLE = 'quince_contact_message';

    public function installTable(): bool
    {
        return (bool) Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
                `id_quince_contact_message` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_shop` INT(11) UNSIGNED NOT NULL,
                `id_lang` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `id_contact` INT(11) UNSIGNED NOT NULL,
                `expert_name` VARCHAR(128) NOT NULL DEFAULT "",
                `expert_email` VARCHAR(255) NOT NULL DEFAULT "",
                `id_product` INT(11) UNSIGNED NOT NULL,
                `product_name` VARCHAR(255) NOT NULL DEFAULT "",
                `topic` VARCHAR(255) NOT NULL DEFAULT "",
                `page_url` VARCHAR(512) NOT NULL DEFAULT "",
                `id_customer` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `customer_name` VARCHAR(128) NOT NULL DEFAULT "",
                `customer_email` VARCHAR(255) NOT NULL DEFAULT "",
                `customer_phone` VARCHAR(64) NOT NULL DEFAULT "",
                `message` TEXT NOT NULL,
                `mail_sent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                `lead_uuid` CHAR(36) NULL DEFAULT NULL,
                `lead` TEXT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_quince_contact_message`),
                INDEX `idx_do_odpytania` (`id_shop`, `id_quince_contact_message`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
        );
    }

    /**
     * Kolumna telefonu w tabeli założonej przed 0.5.0. Sprawdzamy, czy jej nie ma,
     * bo `ADD COLUMN` na istniejącej kolumnie kończy się błędem.
     */
    public function addPhoneColumn(): bool
    {
        $jest = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . self::TABLE . '` LIKE "customer_phone"'
        );

        if (!empty($jest)) {
            return true;
        }

        return (bool) Db::getInstance()->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . self::TABLE . '`
             ADD COLUMN `customer_phone` VARCHAR(64) NOT NULL DEFAULT "" AFTER `customer_email`'
        );
    }

    /**
     * Kolumny tematu i strony w tabeli założonej przed 0.7.0. Zapytanie bez
     * produktu (przycisk w bloku na dowolnej stronie) niesie temat z przycisku
     * i adres strony, z której przyszło, zamiast produktu.
     */
    public function addTopicColumns(): bool
    {
        $ok = true;

        foreach ([
            'topic' => 'VARCHAR(255) NOT NULL DEFAULT "" AFTER `product_name`',
            'page_url' => 'VARCHAR(512) NOT NULL DEFAULT "" AFTER `topic`',
        ] as $kolumna => $definicja) {
            $jest = Db::getInstance()->executeS(
                'SHOW COLUMNS FROM `' . _DB_PREFIX_ . self::TABLE . '` LIKE "' . $kolumna . '"'
            );

            if (empty($jest)) {
                $ok = $ok && (bool) Db::getInstance()->execute(
                    'ALTER TABLE `' . _DB_PREFIX_ . self::TABLE . '` ADD COLUMN `' . $kolumna . '` ' . $definicja
                );
            }
        }

        return $ok;
    }

    /**
     * Kolumny leada w tabeli założonej przed 0.8.0. Stare zapytania zostają
     * bez leada (`lead` null w Admin API).
     */
    public function addLeadColumns(): bool
    {
        $ok = true;

        foreach ([
            'lead_uuid' => 'CHAR(36) NULL DEFAULT NULL AFTER `mail_sent`',
            'lead' => 'TEXT NULL AFTER `lead_uuid`',
        ] as $kolumna => $definicja) {
            $jest = Db::getInstance()->executeS(
                'SHOW COLUMNS FROM `' . _DB_PREFIX_ . self::TABLE . '` LIKE "' . $kolumna . '"'
            );

            if (empty($jest)) {
                $ok = $ok && (bool) Db::getInstance()->execute(
                    'ALTER TABLE `' . _DB_PREFIX_ . self::TABLE . '` ADD COLUMN `' . $kolumna . '` ' . $definicja
                );
            }
        }

        return $ok;
    }

    /**
     * Kolumna języka w tabeli założonej przed 0.9.0. Starsze wiersze mają 0,
     * czyli „nieznany”, bo języka strony wtedy nie zapisywaliśmy.
     */
    public function addLangColumn(): bool
    {
        $jest = Db::getInstance()->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . self::TABLE . '` LIKE "id_lang"'
        );

        if (!empty($jest)) {
            return true;
        }

        return (bool) Db::getInstance()->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . self::TABLE . '`
             ADD COLUMN `id_lang` INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `id_shop`'
        );
    }

    public function dropTable(): bool
    {
        return (bool) Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    /** @param array<string,mixed> $osoba karta eksperta z People::expertForCategory() */
    public function record(
        int $idShop,
        array $osoba,
        int $idProduct,
        string $productName,
        int $idCustomer,
        string $customerName,
        string $customerEmail,
        string $message,
        bool $mailSent,
        string $customerPhone = '',
        string $topic = '',
        string $pageUrl = '',
        ?array $lead = null,
        int $idLang = 0
    ): bool {
        return Db::getInstance()->insert(self::TABLE, [
            'id_shop' => $idShop,
            // Język strony, z której wysłano formularz (od 0.9.0): CRM odpowiada
            // klientowi w tym języku.
            'id_lang' => $idLang,
            'id_contact' => (int) $osoba['id_contact'],
            'expert_name' => pSQL((string) $osoba['name']),
            'expert_email' => pSQL((string) $osoba['email']),
            'id_product' => $idProduct,
            'product_name' => pSQL($productName),
            'topic' => pSQL(mb_substr($topic, 0, 255)),
            'page_url' => pSQL(mb_substr($pageUrl, 0, 512)),
            'id_customer' => $idCustomer,
            'customer_name' => pSQL($customerName),
            'customer_email' => pSQL($customerEmail),
            'customer_phone' => pSQL($customerPhone),
            'message' => pSQL($message, true),
            'mail_sent' => $mailSent ? 1 : 0,
            // Lead dla CRM-u i GA4 (`Quince\Contacts\Lead\Lead`), od 0.8.0.
            'lead_uuid' => $lead !== null ? pSQL((string) $lead['uuid']) : null,
            'lead' => $lead !== null ? pSQL(\Quince\Contacts\Lead\Lead::toJson($lead), true) : null,
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<string,mixed>|null */
    public function get(int $id, int $idShop): ?array
    {
        $query = (new DbQuery())
            ->select('*')
            ->from(self::TABLE)
            ->where('id_quince_contact_message = ' . $id)
            ->where('id_shop = ' . $idShop);

        $row = Db::getInstance()->getRow($query);

        return is_array($row) ? $row : null;
    }

    /**
     * Wiadomości nowsze niż `$sinceId`, od najstarszej do najnowszej, tak,
     * żeby `id` ostatniego wiersza na stronie było `sinceId` następnego wołania.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listSinceId(int $idShop, int $sinceId, int $limit, int $offset): array
    {
        $query = (new DbQuery())
            ->select('*')
            ->from(self::TABLE)
            ->where('id_shop = ' . $idShop)
            ->where('id_quince_contact_message > ' . $sinceId)
            ->orderBy('id_quince_contact_message ASC')
            ->limit($limit, $offset);

        $rows = Db::getInstance()->executeS($query);

        return is_array($rows) ? $rows : [];
    }
}
