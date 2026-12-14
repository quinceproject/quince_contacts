# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the versioning follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.9.3] - 2026-12-14

### Added

- **Latvian and Estonian translations.** The module now ships in Polish and eleven more
  languages.

### Fixed

- **Admin menu tab names follow the shop languages.** The tab now has a translatable
  name, and the upgrade re-translates tab names in every installed language.
- **Screen titles are translated.** The title passed to the panel was plain English text.
- **Uninstall confirmation translated.**

## [0.9.2] - 2026-12-10

### Added

- **Translations in nine languages**: French, Spanish, Italian, German, Czech, Portuguese
  (Portugal), Ukrainian, Lithuanian and Slovak, in `translations/<locale>/`.

## [0.9.1] - 2026-12-09

### Security

- **Confirmation mail limit per recipient**: the confirmation goes to the address typed
  in the form, so it now counts per recipient too, like quote PDFs in Quince Offers: at
  most 3 in 10 minutes to one mailbox. Before, only the sender's IP address was counted,
  so a script using many addresses could flood someone's mailbox with mail from the
  shop's domain. Over the limit only the confirmation is skipped: the message still
  reaches the specialist. `name+tag@` and dots in Gmail addresses count as the same
  mailbox.

## [0.9.0] - 2026-12-07

### Added

- **`langId` in `/quince-contacts/messages`**: the language (`id_lang`) of the page the
  enquiry form was sent from, so a CRM can answer in the customer's language, as
  `langId` in Quince Offers. Enquiries sent before this version have `0` (unknown). The
  update adds the column to the enquiry log.

## [0.8.1] - 2026-12-06

### Changed

- The value in `generate_lead` for a product enquiry follows the price setting of the
  Quince Insight events (with or without tax), so leads and orders in GA4 use the same
  kind of amount. With tax when Insight is not installed or the setting was never
  changed, as in Insight.

## [0.8.0] - 2026-12-06

### Added

- **Leads for a CRM and GA4.** Every enquiry from the product page or a contact button,
  and every message from the native contact form, is saved with a `lead` object: a lead
  id, the page, the visitor's analytics consent (from Quince CMP) and their GA4 client
  and session ids. A CRM reads it through the Admin API and can later report what
  happened to the lead to GA4. See [API.md, section 5](API.md#5-the-lead-object).
- **Admin API: `/quince-contacts/threads`.** Lead data for messages from the native
  contact form, matched to the core message by `customerMessageId`. Same
  `quince_contacts_read` scope.
- **`generate_lead` on the page.** After an enquiry is saved, the reply carries the
  parameters of a `generate_lead` event (lead id, source, and for a product enquiry the
  net price of the product and the product) and the Quince theme puts it in the
  dataLayer. The contact form gets the same after it is sent.
- The GA4 measurement id is read from Quince Insight when it is installed, so the
  theme can ask the Google tag for the visitor's ids.

## [0.7.1] - 2026-11-26

### Fixed

- **Upgrade to 0.7.0 stopped with "Hook with the name displayBeforeBodyClosingTag
  has been registered by Quince_Contacts, but the corresponding method … has not
  been defined"** on shops with the debug mode on. During an upgrade PrestaShop
  still holds the old module class, without the new method, and refuses the hook.
  The upgrade now adds the hook directly, the same way PrestaShop does, without
  that check. A shop where 0.7.0 stopped finishes the upgrade with this version;
  the log columns it already added stay as they are.

## [0.7.0] - 2026-11-26

### Added

- **Contact button on any page.** A button with `data-q-contact-open` anywhere in the
  shop (for example in a Quince Block on the home page) opens the "Ask an expert"
  panel without a product. The attribute names the person by contact number; empty
  or unknown means the person set for the rest of the shop. `data-q-contact-topic`
  gives the enquiry a topic. The panel is added once at the end of every page
  (hook `displayBeforeBodyClosingTag`) when at least one person is on the list.
  Needs the Quince theme 0.1.31 or newer.
- **E-mail for an enquiry without a product** (`quince_enquiry_general`, English
  and Polish). The subject is "Shop name: topic"; instead of the product card the
  e-mail shows the topic and the page the customer wrote from, with a button to
  open that page. Only an address of the shop itself is accepted as that page.
- **Confirmation without a product.** When the confirmation is on, it shows the
  topic instead of the product card and its button leads back to the page.
  `{product_name}` in the subject and body becomes the topic.
- **Enquiry log and Admin API**: new `topic` and `pageUrl` fields. The upgrade adds
  both columns to the existing log.
- **Event** `contact.enquiry`: an enquiry without a product carries
  `context.page` (`topic`, `url`) instead of `context.product`.

## [0.6.1] - 2026-11-25

### Fixed

- Emails in Outlook for Windows: the elements no longer stick together (headings,
  the customer's message box, the buttons and the text around them), and the
  buttons have their full height and side padding. Outlook ignores spacing on `div`
  blocks, table margins and link padding, so the spacing now sits on table cells.

## [0.6.0] - 2026-11-25

### Changed

- Both emails (to the specialist and the confirmation to the customer) have a new
  layout: the shop's email logo, a bar in the shop colour, the content on a white
  card and a dark footer with the seller details. Colours and fonts come from the
  engine appearance settings (Quince → Appearance), the seller details from Shop
  Parameters → Contact → Stores.
- The email to the specialist shows the product with SKU and price, the customer's
  details, the message, and buttons to reply and to open the product.
- The default confirmation text uses the new blocks. A text the shop already saved
  stays as it is.

### Added

- Blocks for the confirmation text: `{product_card}`, `{expert_card}`,
  `{message_box}`, `{reply_to}`, `{product_button}`.
- Values for the confirmation text: `{product_reference}`, `{product_price}`
  (gross, net in brackets), `{product_url}`, `{expert_name}`, `{expert_job}`,
  `{expert_phone}`, `{expert_email}`.

## [0.5.0] - 2026-11-16

### Added

- Phone number in the "Write to us" form of the "Ask an expert" drawer. It goes to
  the e-mail to the specialist, to the enquiry log, to the `contact.enquiry` event
  (`data.sender.phone`) and to the Admin API (`customerPhone` on
  `/quince-contacts/messages`). Needs the Quince theme 0.1.9 for the form check.
- Card "Form “Write to us”" on the Contacts screen: show or hide the name and the
  phone field and make them required. The e-mail and the message are always shown
  and required.
- Card "Confirmation for the customer": an e-mail to the customer right after the
  form is sent, in the language they browse the shop in, with an optional copy to
  the person they wrote to. Subject and HTML text per language; variables `{logo}`
  (logo from the shop's appearance settings), `{name}`, `{email}`, `{phone}`,
  `{product_name}`, `{message}`, `{shop_name}`. Off by default.

### Security

- The confirmation text is cleaned when saved: no scripts, frames, forms, event
  attributes or `javascript:` links. Customer data put into the e-mail is always
  escaped, so the form cannot inject markup or links.

## [0.4.8] - 2026-11-16

### Changed

- New module logo: the letter Q in the project gradient.
- Files in `src/` stop when opened directly instead of through PrestaShop.

## [0.4.7] - 2026-11-15

### Fixed

- A message to the product expert can be sent only about a product the customer can
  see in the shop. A disabled product or one with visibility set to "Nowhere" is
  refused. A product that is visible but not available for order still accepts
  messages.

## [0.4.6] - 2026-11-15

### Security

- Every back-office screen of the module checks the employee's permissions. Before,
  any logged-in employee, whatever their profile, could change the specialists and the
  addresses their messages go to. The screens now belong to the module's own menu tab
  (`AdminQuinceContacts`): grant it to a profile under **Advanced Parameters → Team →
  Permissions**. SuperAdmin needs nothing. A profile that had access through the hidden
  `AdminQuince` tab needs access to this tab now.

## [0.4.5] - 2026-11-15

### Security

- The visitor's name and e-mail address are escaped in the message sent to the
  specialist. Before, a name with HTML put a link of the visitor's choosing into an
  e-mail sent from the shop's address. Use with Quince Engine 0.8.1, which makes the
  form guard mandatory for this form.

## [0.4.4] - 2026-11-13

### Fixed

- The back office no longer sends you to the shop's home page after this module is
  installed from its release ZIP. The index.php file in every folder of the package
  redirected and stopped the process also when PrestaShop loaded it while scanning
  `src/ApiPlatform/Resources`, so the back office could not be built.

## [0.4.3] - 2026-11-10

### Added

- Polish translation of the product page block and the enquiry form.
- Polish version of the e-mail to the specialist.

### Changed

- Polish translation completed: the texts added since the previous translation are now translated.

## [0.4.2] - 2026-11-10

### Fixed

- The first line of the plain-text e-mail to the specialist separates the shop name
  with a colon instead of a long dash, like the subject.

## [0.4.1] - 2026-11-10

### Fixed

- The subject of the e-mail to the specialist separates the shop name and the
  product name with a colon instead of a long dash.

## [0.4.0] - 2026-11-10

First public release.

### Added

- People of the shop built on the native shop contacts: photo, job title, phone
  number and the categories each person looks after, edited on one back office
  screen.
- Phone number added to shop contacts as a PrestaShop extra property, so it shows in
  the native contact form, the contact list and the Admin API `/contacts` resource.
- "Ask an expert" on the product page: the specialist assigned to the product's
  category (or one of its parent categories) with photo, job title and phone, and a
  form to write to them.
- Each enquiry is sent by e-mail to the specialist, reported as a `contact.enquiry`
  event when Quince Events is installed, and stored in a log.
- Read-only Admin API resource `/quince-contacts/messages` for polling the enquiry
  log, with the `quince_contacts_read` scope.
- Polish translation of the back office screen.
