<?php
/**
 * Quince
 *
 * @author    Quince Project <quinceproject@proton.me>
 * @copyright Since 2026 Marcin Gajewski
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace Quince\Contacts\ApiPlatform\Provider;

if (!defined('_PS_VERSION_')) {
    exit;
}

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Quince\Contacts\ApiPlatform\Resources\ContactThreadLead;
use Quince\Contacts\Lead\Lead;
use Quince\Contacts\Settings\ThreadLeadLog;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Ten sam przebieg co `ContactMessageProvider`: `shopId` wymagane, kursor
 * `sinceId` ostry, rosnąco po id.
 *
 * @implements ProviderInterface<ContactThreadLead>
 */
final class ContactThreadLeadProvider implements ProviderInterface
{
    private const PER_PAGE = 50;
    private const MAX_PER_PAGE = 200;

    public function __construct(
        private readonly ThreadLeadLog $leads,
        private readonly RequestStack $requestStack
    ) {
    }

    /**
     * @param array<string,mixed> $uriVariables
     * @param array<string,mixed> $context
     *
     * @return array<int,ContactThreadLead>|ContactThreadLead|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|ContactThreadLead|null
    {
        $idShop = $this->queryShopId();

        if (isset($uriVariables['id'])) {
            $row = $idShop !== null ? $this->leads->get((int) $uriVariables['id'], $idShop) : null;

            return $row !== null ? $this->map($row) : null;
        }

        if ($idShop === null) {
            return [];
        }

        $query = $this->requestStack->getCurrentRequest()?->query->all() ?? [];

        $sinceId = max(0, (int) ($query['sinceId'] ?? 0));
        $limit = min(self::MAX_PER_PAGE, max(1, (int) ($query['limit'] ?? self::PER_PAGE)));
        $page = max(1, (int) ($query['page'] ?? 1));

        $rows = $this->leads->listSinceId($idShop, $sinceId, $limit, ($page - 1) * $limit);

        return array_map(fn (array $row): ContactThreadLead => $this->map($row), $rows);
    }

    private function queryShopId(): ?int
    {
        $shopId = $this->requestStack->getCurrentRequest()?->query->get('shopId');

        return $shopId !== null && $shopId !== '' ? (int) $shopId : null;
    }

    /** @param array<string,mixed> $row */
    private function map(array $row): ContactThreadLead
    {
        $wynik = new ContactThreadLead();
        $wynik->id = (int) $row['id_quince_contact_lead'];
        $wynik->shopId = (int) $row['id_shop'];
        $wynik->customerThreadId = (int) $row['id_customer_thread'];
        $wynik->customerMessageId = (int) $row['id_customer_message'];
        $wynik->contactId = (int) $row['id_contact'];
        $wynik->createdAt = str_replace(' ', 'T', (string) $row['date_add']);
        $wynik->lead = Lead::fromJson((string) $row['lead']);

        return $wynik;
    }
}
