# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/).

## [1.4.0] - 2026-12-17

### Added
- Extra fields received from Webmecanik: a direction (sent, received, both) can be chosen for each mapped
  extra field of contacts and third parties. Existing mappings stay *sent only*.
  - Only the fields that are empty in Dolibarr are filled, an existing value is never replaced.
  - Contacts already in Dolibarr are completed whatever their points; for the others the values are kept
    on the lead, displayed on its card, and copied to the contact and third party created or linked.
  - A checkbox unticked in Dolibarr is not ticked again by the synchronisation.
  - Received values are erased when the lead is anonymised, and are not sent back to Webmecanik.

### Fixed
- PHP 8: the synchronisation and the push stopped with a fatal error when building their summary (more
  parameters than `Translate::trans()` accepts): the date of the last synchronisation was not saved and
  the lock was not released.

### Upgrade notes
- Disable and re-enable the module to create the table `llx_markautomecanik_fieldmark` and the column
  `llx_markautomecanik_lead.wm_extrafields` before choosing a received field (the Webmecanik credentials
  and webhook secret must then be entered again).
- When a field is received, the scheduled synchronisation reads every contact modified in Webmecanik, not
  only those above the minimum points (the leads are still created above this threshold only).

## [1.3.0] - 2026-12-15

### Added
- Extra fields sent to Webmecanik: in the *Dolibarr → Webmecanik* setup tab, each extra field of
  contacts and third parties can be mapped to a Webmecanik contact or company field (list loaded from
  the Webmecanik API, or alias typed by hand). The mapped fields are sent at each synchronisation of
  contacts and third parties, with the same rule as the standard fields (empty values not sent, except
  checkboxes sent as 0). Dates, numbers, lists and links are converted (see the README).
- Button *Send again the synchronised records*, to resend the contacts and third parties already
  linked to Webmecanik after a change of the mapping.
- DoliMautic migration: its active extra field mappings are imported once.

### Security
- Webmecanik aliases are checked (lower case letters, digits, `_`); the fields identifying the
  records (email, company name) and the fields managed by Webmecanik cannot be filled by an extra
  field. Password and computed extra fields cannot be sent.

### Upgrade notes
- No new table. The DoliMautic extra field mappings are imported when the module is enabled: disable
  and re-enable it to import them (the Webmecanik credentials and webhook secret must then be entered
  again).

## [1.2.0] - 2026-11-14

### Added
- Synchronisation Dolibarr → Webmecanik of contacts and their third parties, taken over from the
  DoliMautic module: contacts in scope (categories and exclusions, or all contacts with an email) are
  created or updated in Webmecanik, their third party as a company linked to the contact.
  - Queue filled by the triggers (contact created / modified / deleted, third party modified, category
    linked / unlinked) and sent by the new scheduled job *Webmecanik - send Dolibarr contacts and third
    parties*, with retries and exponential backoff; saving a record never waits for Webmecanik.
  - New setup tab *Dolibarr → Webmecanik*: scope, deletion option, queue status, initial load of the
    contacts not yet in Webmecanik, immediate sending, retry of failed items.
  - Empty Dolibarr values are never sent (no data erased in Webmecanik); contacts unsubscribed in
    Dolibarr are flagged *do not contact*; optional deletion in Webmecanik of deleted contacts.
- DoliMautic migration: the extrafields `mautic_contact_id` and `mautic_tier_id` are reused (existing
  links kept, no duplicate), and the connection settings, scope, exclusions and deletion option of
  DoliMautic are imported once. Both modules cannot be enabled together.

### Changed
- The re-engagement of a closed lead is based on the last activity of the contact (`lastActive`)
  instead of its modification date, which is also changed by the Dolibarr → Webmecanik push.

### Upgrade notes
- Disable and re-enable the module to create the queue table and the extrafields.
- Not taken over from DoliMautic: segments and tags as categories, commercial tags, field mapping,
  Mautic → Dolibarr contact synchronisation (this module imports marketing leads instead).

## [1.1.0] - 2026-11-11

Security hardening following the code review of version 1.0.1 by Webmecanik (issues #2, #3 and #4).

### Upgrade notes
- Disable and re-enable the module to create the new tables `llx_markautomecanik_optout` and
  `llx_markautomecanik_lock`.
- Disabling the module now deletes the Webmecanik credentials and the webhook secret: enter them again
  in the setup page afterwards.
- A webhook secret shorter than 32 characters still works but is flagged in the setup page: generate a
  new one and copy it into Webmecanik.

### Security
- Lead card: the email and phone links are built by the module from escaped values instead of
  `dol_print_email()` / `dol_print_phone()`, which do not escape their argument (stored XSS through the
  REST API, attribute injection in the `tel:` link on Dolibarr 19). (#2)
- Input normalisation for every source (form, REST API, import, webhook): HTML tags and line feeds
  removed from single-line fields (no more line injection in reminder emails), emails restricted to safe
  characters (quoted local parts refused), phone numbers restricted to digits and `+ ( ) . / -`. (#2, #3)
- Linked third parties, contacts and projects follow the Dolibarr visibility rules (`societe/lire`,
  `societe/client/voir`, private contacts, project visibility) when linking, confirming, displaying
  (card, list, agenda events) and in the REST API; the assigned sales representative is added to the
  third party only by a user with `societe/creer`. (#4)
- GDPR: anonymisation (and deletion, as an option) keeps a salted hash of the email and of the
  Webmecanik id in an opt-out list: the contact is never imported again. Administrators can lift the
  exclusion after a new consent. New option to also erase the company. The scheduled purge now also
  handles assigned leads left without status change during the retention period. (#3)
- The webhook applies the segment filter of the setup. (#3)
- Leads imported from Webmecanik have no author anymore: running the synchronisation no longer gives
  visibility on all imported leads (existing leads are migrated when the module is re-enabled). (#3)
- Webhook: per-contact import lock (no duplicate lead on concurrent calls), short API timeouts, rate
  limiting of invalid signatures per IP address with one log line per window. (#3)
- Secrets: alert in the setup page when a secret is stored unencrypted or encryption is unavailable,
  webhook secret of at least 32 characters with a generator, secrets deleted when the module is
  disabled. (#3)
- HTTP client: Dolibarr outgoing proxy (`MAIN_PROXY_*`) honoured, instance restricted to public IP
  addresses with DNS pinning (option for an internal instance), generic network error message. (#3)

### Changed
- Documentation: OAuth2 least privilege, encryption prerequisites, debug logs, supported PHP versions,
  release archive contents, upgrade procedure. (#3)

## [1.0.1] - 2026-11-06

### Changed
- Dolibarr 21, 22, 23 and 24 support: the module APIs used (CommonObject, DolibarrModules, boxes, triggers,
  REST API, `dol_eval` expressions of menus / cron jobs) were checked against these versions; the unit test
  bootstrap now loads `blockedlog/lib/securitycore.lib.php`, where Dolibarr 24 moved `dolEncrypt()` /
  `dolDecrypt()`; CI unit tests now run against Dolibarr 19, 21, 22, 23 and 24.
- PHP 8.4 and 8.5 support: `curl_close()` is no longer called on PHP 8.0+ (no-op since 8.0,
  deprecated since 8.5); CI lint and unit tests now run on PHP 8.4 and 8.5.

## [1.0.0] - 2026-11-05

First public release, derived from the internal *leadform* module and dedicated to
Webmecanik Automation (the Plezi connector and all customer-specific code were removed).

### Added
- Incremental import of qualified Webmecanik contacts (points threshold, optional segment,
  custom field mapping, UTM tags) with de-duplication and re-engagement rules.
- OAuth2 client credentials and HTTP basic authentication.
- Optional real-time webhook with HMAC-SHA256 signature verification.
- Qualification workflow, sales assignment with email notification and agenda event,
  conversion to third party / contact / opportunity.
- Closed loop: lead status pushed to Webmecanik as tags.
- Reminders, GDPR anonymisation and scheduled purge.
- Dashboard widget, statistics, synchronisation history, REST API.
- Row-level visibility permissions, multi-company support, English and French translations.

### Security
- Encrypted secrets, hardened HTTPS client, systematic CSRF / permission checks,
  no personal data in logs. See SECURITY.md.
