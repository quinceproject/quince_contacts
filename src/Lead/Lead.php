<?php
/**
 * Quince
 *
 * @author    Quince Project <quinceproject@proton.me>
 * @copyright Since 2026 Marcin Gajewski
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace Quince\Contacts\Lead;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Context;
use Db;
use Module;
use Tools;

/**
 * Lead: zgłoszenie z formularza, które CRM prowadzi dalej, a GA4 liczy.
 *
 * Sklep zapisuje przy zgłoszeniu to, czego CRM potrzebuje, żeby później
 * raportować los leada do GA4 (Measurement Protocol): identyfikator leada,
 * identyfikatory GA4 odwiedzającego i stan zgody analitycznej w chwili
 * wysłania. CRM pobiera to przez Admin API razem ze zgłoszeniem.
 *
 * Ta sama klasa (z innym namespace) jest w quince_offers. Moduły są
 * niezależne, więc nie dzielą kodu; kształt `lead` ma być w obu identyczny.
 */
final class Lead
{
    /**
     * Ustawienie Quince Insight z identyfikatorem strumienia GA4 sklepu
     * (`QUINCE_INSIGHT_GA4_MEASUREMENT_ID`; Insight trzyma je w swojej tabeli
     * bez przedrostka `QUINCE_INSIGHT_`).
     */
    private const INSIGHT_MEASUREMENT_ID = 'GA4_MEASUREMENT_ID';

    /** `QUINCE_INSIGHT_EV_PRICE_TAX`: ceny w zdarzeniach z podatkiem (1) czy bez (0). */
    private const INSIGHT_PRICE_TAX = 'EV_PRICE_TAX';

    /**
     * Lead dla zgłoszenia złożonego w tym żądaniu.
     *
     * Identyfikatory GA4 dosyła skrypt formularza (`ga_client_id`,
     * `ga_session_id`). Bez nich `clientId` bierzemy z ciasteczka `_ga`;
     * `sessionId` zostaje wtedy pusty. Bez zgody analitycznej nie zapisujemy
     * żadnego identyfikatora GA4.
     *
     * @return array<string,mixed>
     */
    public static function capture(string $source, string $formType, string $pageUrl): array
    {
        $zgoda = self::analyticsConsent();
        $ga = null;

        if ($zgoda === true) {
            $clientId = self::clientId((string) Tools::getValue('ga_client_id'));
            $sessionId = self::sessionId((string) Tools::getValue('ga_session_id'));

            if ($clientId !== '') {
                $ga = [
                    'measurementId' => self::measurementId(),
                    'clientId' => $clientId,
                    'sessionId' => $sessionId !== '' ? $sessionId : null,
                ];
            }
        }

        return [
            'uuid' => self::uuid(),
            'source' => $source,
            'formType' => $formType,
            'pageUrl' => mb_substr($pageUrl, 0, 512),
            'submittedAt' => gmdate('Y-m-d\TH:i:s+00:00'),
            'analyticsConsent' => $zgoda,
            'ga' => $ga,
        ];
    }

    /**
     * Parametry zdarzenia `generate_lead` dla dataLayer.
     *
     * Bez danych osobowych. Produkty jako parametry własne: GA4 nie przetwarza
     * pozycji (`items`) w zdarzeniach spoza e-commerce, więc nazwa głównego
     * produktu i lista numerów idą zwykłym tekstem (limit GA4: 100 znaków).
     *
     * @param array<string,mixed> $lead
     * @param array<int,array{id:int,name:string,value:float}> $produkty
     *
     * @return array<string,mixed>
     */
    public static function event(array $lead, ?float $value, ?string $currency, array $produkty): array
    {
        $parametry = [
            'lead_id' => (string) $lead['uuid'],
            'lead_source' => (string) $lead['source'],
            'form_type' => (string) $lead['formType'],
        ];

        if ($value !== null && $currency !== null && $currency !== '') {
            $parametry['value'] = round($value, 2);
            $parametry['currency'] = $currency;
        }

        if ($produkty !== []) {
            // Główny: o najwyższej wartości; przy równych pierwszy z listy.
            $glowny = $produkty[0];

            foreach ($produkty as $produkt) {
                if ($produkt['value'] > $glowny['value']) {
                    $glowny = $produkt;
                }
            }

            $numery = '';

            foreach ($produkty as $produkt) {
                $kolejny = ($numery === '' ? '' : ',') . (int) $produkt['id'];

                if (strlen($numery . $kolejny) > 100) {
                    break;
                }

                $numery .= $kolejny;
            }

            $parametry['main_product'] = mb_substr((string) $glowny['name'], 0, 100);
            $parametry['main_product_id'] = (string) (int) $glowny['id'];
            $parametry['product_ids'] = $numery;
            $parametry['product_count'] = count($produkty);
        }

        return $parametry;
    }

    /** Lead zapisany w kolumnie JSON, do odpowiedzi Admin API. */
    public static function fromJson(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        $lead = json_decode($json, true);

        return is_array($lead) ? $lead : null;
    }

    public static function toJson(array $lead): string
    {
        return (string) json_encode($lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Identyfikator strumienia GA4 sklepu z ustawień Quince Insight.
     * Tylko odczyt. Bez Insight: null.
     */
    public static function measurementId(?int $idShop = null): ?string
    {
        $wartosc = trim((string) self::insightSetting(self::INSIGHT_MEASUREMENT_ID, $idShop));

        return preg_match('/^G-[A-Z0-9]{4,20}$/', $wartosc) === 1 ? $wartosc : null;
    }

    /**
     * Czy wartość leada liczyć z podatkiem: tak samo jak ceny w zdarzeniach
     * zakupowych Quince Insight (`QUINCE_INSIGHT_EV_PRICE_TAX`), żeby leady
     * i zamówienia w GA4 dały się porównać. Bez Insight albo bez zapisanego
     * ustawienia: z podatkiem, jak domyślnie w Insight.
     */
    public static function pricesWithTax(?int $idShop = null): bool
    {
        $wartosc = self::insightSetting(self::INSIGHT_PRICE_TAX, $idShop);

        return $wartosc === null || $wartosc === '' ? true : (bool) (int) $wartosc;
    }

    /** Ustawienie Quince Insight (tylko odczyt). Null bez Insight albo bez wiersza. */
    private static function insightSetting(string $nazwa, ?int $idShop): ?string
    {
        $idShop = $idShop ?? (int) Context::getContext()->shop->id;

        if (!Module::isInstalled('quince_insight')) {
            return null;
        }

        try {
            $wartosc = Db::getInstance()->getValue(
                'SELECT `value` FROM `' . _DB_PREFIX_ . 'quince_insight_setting`
                 WHERE `id_shop` = ' . (int) $idShop . ' AND `name` = "' . pSQL($nazwa) . '"'
            );
        } catch (\Throwable $e) {
            return null;
        }

        return $wartosc === false || $wartosc === null ? null : (string) $wartosc;
    }

    /**
     * Zgoda analityczna odwiedzającego w chwili wysłania, z Quince CMP.
     * Bez CMP: null (CRM traktuje to jak brak zgody).
     */
    private static function analyticsConsent(): ?bool
    {
        $cmp = Module::getInstanceByName('quince_cmp');

        if (!$cmp || !Module::isEnabled('quince_cmp')) {
            return null;
        }

        try {
            if (method_exists($cmp, 'consentState')) {
                $stan = $cmp->consentState();

                return ($stan['signals']['analytics_storage'] ?? '') === 'granted';
            }

            if (method_exists($cmp, 'allowed')) {
                return (bool) $cmp->allowed('cookies_analytics');
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /** `123456789.1700000000` z pola formularza albo z ciasteczka `_ga`. */
    private static function clientId(string $zFormularza): string
    {
        $zFormularza = trim($zFormularza);

        if (preg_match('/^\d{1,20}\.\d{1,20}$/', $zFormularza) === 1) {
            return $zFormularza;
        }

        // `GA1.1.123456789.1700000000`: dwie ostatnie liczby to identyfikator.
        $ciasteczko = (string) ($_COOKIE['_ga'] ?? '');

        if (preg_match('/^GA\d\.\d+\.(\d{1,20}\.\d{1,20})$/', $ciasteczko, $m) === 1) {
            return $m[1];
        }

        return '';
    }

    private static function sessionId(string $zFormularza): string
    {
        $zFormularza = trim($zFormularza);

        return preg_match('/^\d{1,20}$/', $zFormularza) === 1 ? $zFormularza : '';
    }

    /** UUID v4. */
    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $h = bin2hex($b);

        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-'
            . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }
}
