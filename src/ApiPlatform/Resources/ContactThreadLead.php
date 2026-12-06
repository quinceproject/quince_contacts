<?php
/**
 * Quince
 *
 * @author    Quince Project <quinceproject@proton.me>
 * @copyright Since 2026 Marcin Gajewski
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

declare(strict_types=1);

namespace Quince\Contacts\ApiPlatform\Resources;

if (!defined('_PS_VERSION_')) {
    exit;
}

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Quince\Contacts\ApiPlatform\Provider\ContactThreadLeadProvider;

/**
 * Lead wiadomości z natywnego formularza kontaktowego, w Admin API (od 0.8.0).
 *
 * Samą wiadomość i wątek odbiorca pobiera z rdzenia (wątki obsługi klienta).
 * Ten zasób dokłada do nich lead: dopasowanie po `customerMessageId`.
 * Wiadomości do zamówień i odpowiedzi sklepu leadu nie mają.
 *
 * Ten sam zakres co zapytania do specjalisty (`quince_contacts_read`).
 */
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/quince-contacts/threads',
            provider: ContactThreadLeadProvider::class,
            extraProperties: ['scopes' => ['quince_contacts_read']],
            openapiContext: [
                'summary' => 'Leads of contact form messages, recorded since a given one',
                'description' => 'Filter with `sinceId` and `shopId`. Page with `page` and `limit` (50 by default, '
                    . '200 at most), ordered oldest-first. Take the `id` of the last item on the page as `sinceId` '
                    . 'for the next call. Match an item to the core customer message by `customerMessageId`.',
            ],
        ),
        new Get(
            uriTemplate: '/quince-contacts/threads/{id}',
            provider: ContactThreadLeadProvider::class,
            extraProperties: ['scopes' => ['quince_contacts_read']],
            openapiContext: ['summary' => 'One contact form lead by its id'],
        ),
    ],
)]
class ContactThreadLead
{
    #[ApiProperty(identifier: true)]
    public int $id = 0;

    public int $shopId = 0;

    public int $customerThreadId = 0;

    public int $customerMessageId = 0;

    /** Kontakt wybrany w formularzu (temat), np. obsługa klienta. */
    public int $contactId = 0;

    public string $createdAt = '';

    /** @var array<string,mixed>|null ten sam kształt co `lead` w `/quince-contacts/messages` */
    public ?array $lead = null;
}
