# Webmecanik marketing automation for Dolibarr (MarkAutoMecanik)

[![CI](https://github.com/iseffi/markautomecanik/actions/workflows/ci.yml/badge.svg)](https://github.com/iseffi/markautomecanik/actions/workflows/ci.yml)
![Dolibarr](https://img.shields.io/badge/Dolibarr-19%2B-blue)
![PHP](https://img.shields.io/badge/PHP-7.4%20%E2%80%93%208.5-777bb4)
![License](https://img.shields.io/badge/license-GPLv3-green)

*[Version française](README-fr.md)*

**MarkAutoMecanik** connects [Dolibarr ERP & CRM](https://www.dolibarr.org) to
[Webmecanik Automation](https://www.webmecanik.com) (the Mautic-based marketing automation platform).
Contacts that become *sales ready* in Webmecanik (points threshold, optional segment) are imported
into Dolibarr as **marketing leads**, qualified by your team, assigned to sales representatives and
converted into third parties, contacts and opportunities. The lead status can be pushed back to
Webmecanik as a tag to close the loop between marketing and sales.

## Features

- **Import of qualified contacts** from Webmecanik Automation
  - hourly scheduled job, incremental (only contacts modified since the last successful run);
  - points threshold and optional segment filter;
  - mapping of core fields (name, email, phone, company, town, country, language, website),
    UTM tags and up to three custom fields (message, interests, industry);
  - de-duplication by email / Webmecanik id: an open lead is refreshed instead of duplicated,
    a closed lead is re-created only when the contact shows new activity, an invalid lead is never re-created;
  - optional **real-time webhook** with HMAC-SHA256 signature verification.
- **Qualification workflow**: to process → assigned → converted / lost / invalid / archived,
  with mandatory lost reason, private notes and sales representative assignment
  (email notification and agenda event).
- **Conversion**: link to an existing third party (the assigned sales representative is added to it),
  create the third party, the contact and an opportunity (project) prefilled from the lead.
- **Closed loop**: lead status pushed to Webmecanik as tags (`dolibarr-converted`, `dolibarr-lost`, …).
- **Reminders**: daily email to sales representatives for leads waiting beyond the processing delay,
  and summary of late unassigned leads to a shared address.
- **GDPR**: one-click anonymisation (the contact is then never imported again) and scheduled purge of
  unconverted leads after a retention period.
- **Dashboard widget**, **statistics** (per month, status and sales representative, conversion rate)
  and **synchronisation history**.
- **Dolibarr → Webmecanik**: Dolibarr contacts (optionally restricted to some categories) and their
  third party are created and updated in Webmecanik through a queue sent by a scheduled job, with
  retries; contacts unsubscribed in Dolibarr are flagged *do not contact*; optional deletion.
  Replaces the contact synchronisation of the DoliMautic module and keeps its links.
- **REST API** (`/api/index.php/markautomecanik/leads`) to read and create leads.
- Multi-company aware, English and French translations.

## Requirements

| Component | Version |
|-----------|---------|
| Dolibarr  | 19.0 or later (tested with 19, 21, 22, 23 and 24) |
| PHP       | 7.4 or higher (tested up to 8.5; 7.4 and 8.0 are no longer maintained by PHP, use 8.2 or later), with the `curl`, `json` and `openssl` extensions |
| Database  | MySQL / MariaDB (PostgreSQL should work but is not tested) |
| Webmecanik Automation | API enabled (Settings > Configuration > API settings) |

Dolibarr modules: **Third parties** (required); **Agenda** and **Projects** (optional).

## Installation

### From the release archive

1. Download `module_markautomecanik-x.y.z.zip` from the [releases page](https://github.com/iseffi/markautomecanik/releases).
2. In Dolibarr: *Home > Setup > Modules > Deploy/install external app/module*, upload the archive.

### From git

```sh
cd /path/to/dolibarr/htdocs/custom
git clone https://github.com/iseffi/markautomecanik.git markautomecanik
```

The directory **must** be named `markautomecanik`.

Then enable **Webmecanik marketing automation** in *Home > Setup > Modules* (CRM section).

## Configuration

### 1. Create API credentials in Webmecanik

1. *Settings > Configuration > API settings*: enable the API (and HTTP basic auth if you choose this mode).
2. **OAuth2 (recommended)**: *Settings > API Credentials > New*, protocol OAuth 2, any redirect URI.
   Copy the *Client ID* and *Client secret*.
   **Basic authentication**: create a dedicated Webmecanik user with a role restricted to
   *Contacts: view* (and *edit* if you enable the closed loop).

Use a dedicated API account with the least privileges required.

> **OAuth2 and least privilege**: depending on the Mautic / Webmecanik version, OAuth2 *client
> credentials* may not be attached to a restricted role and then give access to the whole API.
> Check it with your Webmecanik administrator; if a restricted role cannot be attached to the client,
> prefer basic authentication with a dedicated user restricted to *Contacts: view* (and *edit*).

### 2. Configure the module

*Home > Setup > Modules > Webmecanik marketing automation* (gear icon):

| Setting | Description |
|---------|-------------|
| Instance URL | e.g. `https://mycompany.webmecanik.com` – **https only** |
| Authentication | OAuth2 client credentials or HTTP basic |
| Minimum points | contacts below this score are ignored (default 40, `0` = every contact, see [Import scope](#import-scope)) |
| Segment alias | optional, restricts the import to one segment |
| Custom field aliases | message, interests, industry (optional) |
| Processing delay | days before a lead is flagged late and reminders are sent (0 = off) |
| Alert email | receives the list of late unassigned leads |
| Retention | months before unconverted leads are anonymised (0 = unlimited) |
| Also erase the company | anonymisation also erases the company (personal data for sole traders) |
| Allow a private IP address | only for an instance hosted on your internal network |
| Push status as tag | closed loop with Webmecanik |
| Webhook | optional real-time import, secret of at least 32 characters |

Click **Test connection**, then **Synchronise now** (use a window of e.g. 30 days for the initial import).

#### Import scope

The *Minimum points* and *Segment alias* settings decide which Webmecanik contacts are imported.
Two typical set-ups:

| Use | Minimum points | Segment alias |
|-----|----------------|---------------|
| Sales-ready leads only (default) | your lead scoring threshold, e.g. 40 | optional |
| Every contact modified in Webmecanik | `0` | empty, or a segment to narrow the scope |

With `0`, every contact modified in Webmecanik since the last synchronisation is imported, whatever
its score. Keep in mind that:

- this import goes from Webmecanik to Dolibarr: each contact becomes a **marketing lead** to process,
  not directly a third party or a contact (the lead status can be sent back as a tag). Sending the
  Dolibarr contacts and third parties to Webmecanik is a separate, optional flow, see
  [Optional: send Dolibarr contacts to Webmecanik](#4-optional-send-dolibarr-contacts-to-webmecanik);
- contacts without a valid email (anonymous visitors) and contacts with a negative score are
  never imported;
- an existing lead is not overwritten: only its points and modification date are refreshed;
- each run covers at most the *Maximum synchronisation window* (30 days by default, up to 365) and
  20,000 contacts. To import an older or larger base, raise the window and run the initial import
  in several passes, or narrow it with a segment.

### 3. Enable the scheduled jobs

*Home > Setup > Scheduled jobs* (module *Scheduled jobs* must be enabled and its cron entry configured,
see the [Dolibarr documentation](https://wiki.dolibarr.org/index.php/Module_Cron_En)):

| Job | Frequency |
|-----|-----------|
| Webmecanik - synchronise marketing leads | hourly |
| Webmecanik - remind pending marketing leads | daily |
| Webmecanik - GDPR purge of marketing leads | daily |

All jobs are created **disabled**: enable them once the connection works.

### 4. Optional: send Dolibarr contacts to Webmecanik

Tab **Dolibarr → Webmecanik** of the module setup:

1. choose the contacts to send (categories and exclusions; empty = all contacts with an email),
   optionally the deletion in Webmecanik of contacts deleted in Dolibarr, and enable the push;
2. enable the scheduled job *Webmecanik - send Dolibarr contacts and third parties* (every 5 minutes);
3. for the initial load, click **Queue the contacts not yet in Webmecanik**.

Contacts are queued when they are created or modified (or added to / removed from a category); the
third party is created or updated as a Webmecanik company and linked to the contact. Empty Dolibarr
values are never sent, so data collected by Webmecanik forms are not erased. The API user needs the
*Contacts* and *Companies* view / create / edit permissions (and *delete* for the deletion option).

**Extra fields**: in the same tab, map each contact or third party extra field to a Webmecanik field
(the list of the Webmecanik fields is loaded from the API, the *Fields* view permission is needed;
otherwise type the alias). The mapped fields are sent with the standard fields at each
synchronisation. Formats: dates `YYYY-MM-DD`, dates and times `YYYY-MM-DD HH:MM:SS` (UTC), checkboxes
`1`/`0` (always sent), lists as the keys of their options (create the same values in the Webmecanik
list field), lists linked to a table and links to an object as their label, multi-line texts without
HTML. Email and company name cannot be overwritten by an extra field. After a change of the mapping,
click **Send again the synchronised records** to update the records already in Webmecanik.

**Receiving extra fields (Webmecanik → Dolibarr)**: choose the direction of each mapped field (sent,
received or both). It works even if the push is disabled.

- Only the fields that are empty in Dolibarr are filled; an existing value is never replaced.
- Contacts already in Dolibarr (linked, or the only one with the same email) are completed at each
  synchronisation whatever their points; the segment filter still applies. Their third party is completed
  if it is linked to a Webmecanik company.
- Otherwise the values are kept on the lead and copied to the contact and third party created or linked.
- Values must be in the formats listed above; an unknown list option is ignored. Lists linked to a table,
  links to an object and prices with a currency cannot be received.
- A change made only on a Webmecanik company is received when one of its contacts is modified.

**Coming from DoliMautic**: disable DoliMautic first (both modules cannot be enabled together), then
enable this module. Its connection settings, scope and exclusions are imported once, and the
Webmecanik ids already stored by DoliMautic (`mautic_contact_id`, `mautic_tier_id` extrafields) are
reused, so no duplicate is created. The OAuth2 client of DoliMautic must allow the *client
credentials* grant. Its extra field mappings are imported too; segments, tags, commercial tags and
mappings of standard fields are not taken over.

### 5. Optional: real-time webhook

1. In the module setup, check *Generate a new secret* (or paste a secret of at least 32 characters)
   and enable the webhook; copy the displayed secret and URL.
2. In Webmecanik: *Settings > Webhooks > New*, paste the URL and the secret,
   select the events *Contact Updated Event* and *Contact Points Changed Event*.

The webhook only carries contact ids: contact data are always read back from the API.
The scheduled job remains the reference and catches up anything the webhook missed.

### 6. Permissions

| Permission | Typical profile |
|------------|-----------------|
| Read leads assigned to / created by the user | sales representatives |
| Read all leads | marketing, sales managers |
| Create and qualify leads | marketing, sales |
| Delete and anonymise leads | DPO, administrators |
| Run the synchronisation manually | marketing |

## REST API

Requires the Dolibarr *API REST* module and a user API key.

```sh
# List leads to process
curl -H "DOLAPIKEY: <key>" "https://erp.example.com/api/index.php/markautomecanik/leads?status=1"

# Read one lead
curl -H "DOLAPIKEY: <key>" "https://erp.example.com/api/index.php/markautomecanik/leads/12"

# Create a lead
curl -X POST -H "DOLAPIKEY: <key>" -H "Content-Type: application/json" \
     -d '{"lastname":"Doe","firstname":"John","email":"john.doe@example.com","company":"Example Ltd"}' \
     "https://erp.example.com/api/index.php/markautomecanik/leads"
```

Visibility rules are the same as in the user interface.

## Security

Security is a design goal of this module; see [SECURITY.md](SECURITY.md) for the details and
for how to report a vulnerability. Highlights:

- credentials and webhook secret encrypted in the database, never displayed back nor logged;
- HTTPS enforced, certificates verified, redirects refused, response size and time bounded;
- CSRF token and permission checked on every state-changing action, POST required for forms;
- row-level visibility (own leads vs all leads) and multi-company isolation on every query;
- third parties, contacts and projects linked to a lead shown and linked only within the Dolibarr
  visibility rules of the user;
- all input normalised (no HTML or line feed in single-line fields, strict email and phone formats),
  all output escaped, all SQL values cast or escaped, sort fields white-listed;
- outgoing calls through the Dolibarr proxy, to public IP addresses only;
- HMAC-signed webhook with constant-time comparison and rate limiting; no personal data in logs
  (except at the `LOG_DEBUG` level, where Dolibarr logs every SQL query).

Encryption prerequisites: the PHP `openssl` extension and a non-empty
`$dolibarr_main_instance_unique_id` in `conf.php` (keep this file read-only). Otherwise Dolibarr stores
the secrets in clear, and the setup page displays an alert. The secrets are deleted when the module
is disabled: they must be entered again after re-enabling it.

## Development

```sh
# Syntax check
find . -name "*.php" -print0 | xargs -0 -n1 php -l

# Unit tests (need a Dolibarr checkout, no database)
DOLIBARR_ROOT=/path/to/dolibarr/htdocs php test/unit_test.php

# Build the installable archive
./build/build.sh
```

See [CONTRIBUTING.md](CONTRIBUTING.md). Development files (`.github/`, `build/`, `test/`,
`CONTRIBUTING.md`) are only in the git repository: they are excluded from the release archive
(`export-ignore` in `.gitattributes`).

## Data model

| Table | Content |
|-------|---------|
| `llx_markautomecanik_lead` | marketing leads |
| `llx_markautomecanik_synclog` | synchronisation history (no personal data) |
| `llx_markautomecanik_optout` | GDPR opt-out list (salted hashes only) |
| `llx_markautomecanik_lock` | short-lived import locks |
| `llx_markautomecanik_pushqueue` | queue of contacts / third parties to send to Webmecanik (ids only) |
| `llx_markautomecanik_fieldmark` | checkbox extra fields already exchanged (ids only) |
| extrafields `mautic_contact_id`, `mautic_tier_id` | Webmecanik ids of contacts and third parties (shared with DoliMautic) |

Tables are kept when the module is disabled.

## Upgrading

After replacing the files, disable and re-enable the module to create the new tables (1.1.0: opt-out
list and import locks; 1.2.0: push queue and Webmecanik id extrafields; 1.4.0: received extra fields). Disabling the module deletes the Webmecanik credentials and the webhook secret:
enter them again in the setup page (and copy the new webhook secret into Webmecanik if you generate one).

## License

Copyright (C) 2026 Michel L'Hostis

This program is free software: you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation, either version 3 of the
License, or (at your option) any later version. See [COPYING](COPYING).

*Webmecanik* and *Mautic* are trademarks of their respective owners. This project is not affiliated
with or endorsed by Webmecanik or Dolibarr.
