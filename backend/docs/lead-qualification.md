# Qualified lead workflow

Leadova distinguishes a discovered prospect from a qualified sales lead. Geoapify searches and Overture Places extracts supply candidates. Neither source guarantees current contact details or buying intent. Staff verify a public contact path and review fresh service evidence before a lead becomes qualified.

The Business directory opens on its **Leads** quick view. A business needs at least one recorded, unexpired phone contact and at least one service opportunity. A provider-derived phone whose source has expired does not count. New Geoapify, Overture, and operator-licensed imports require a valid phone number; Geoapify run history reports how many provider results were excluded for lacking one. Older records and manual business records remain available under **All businesses** for correction and sales-history preservation. The Leads view can include unverified numbers and landlines; it is a research queue, not outreach clearance. **Qualified** remains the stricter reviewed state below, and actual outreach still requires a current verified Indian mobile and the applicable channel checks.

## Second source: Overture Places

Overture Places is an open dataset with a different upstream mix from Geoapify's OpenStreetMap-derived results. Its source-level licenses include CDLA Permissive 2.0, Apache 2.0, and CC0; inspect the [Overture licensing page](https://docs.overturemaps.org/attribution/) for each release. This importer accepts only records whose source items declare CDLA Permissive 2.0 or CC0. It skips missing or other licenses, including Apache records until their notice requirements are implemented. It accepts Chennai-area coordinates and Tamil Nadu addresses, skips permanently closed places, stores the release and license reference, and sends exact identity/website matches to duplicate review. It does not silently merge candidates.

The separate Admin business-import API accepts only an operator-licensed source with a source URL and license reference. It does not accept Google Maps or Meta Ad Library content as an unrestricted durable import.

The Overture importer keeps a listed email only when its domain matches the business website domain. All imported phones and emails remain unverified until staff check a current contact path. No outreach is sent from the import.

Install the [official Overture CLI](https://github.com/overturemaps/overturemaps-py) with pip install overturemaps. Download a bounded Chennai Places extract in GeoJSONSeq format. Pin a release when downloading and pass the same release identifier to the importer:

    overturemaps download --bbox=80.0,12.8,80.4,13.3 -f geojsonseq --type=place --release=2026-12-16.0 -o chennai.geojsonseq
    cd backend
    php artisan leadova:import-overture ../chennai.geojsonseq --release=2026-12-16.0 --limit=5000

With the initial single workspace, the importer selects it automatically. If there are multiple workspaces, pass an explicit --workspace ID. Replace the release with the downloaded release. This is an operator-controlled import because Overture publishes bulk release files rather than a per-business API. Review skipped and duplicate-review counts after each run. No fictional records are created if no extract is supplied.

## Contact verification

On a business profile, Find website contacts reads the recorded public homepage and at most one same-host contact page. It extracts published mailto, tel, and contact-form paths, records the source URL and check time, and marks every new contact unverified. The safe website fetcher blocks local/private targets, redirects, unsafe ports, and oversized responses.

The scanner now checks the site's `/robots.txt` for `LeadovaBot` or wildcard rules before either page. It treats a missing robots file as no rule, blocks on fetch errors, respects the longest matching allow/disallow path, waits one second between requests, and permits one scan per host every 30 seconds. It also stores public Instagram, Facebook, and LinkedIn links as unverified social paths. Social links and web forms do not count as verified email or phone channels for outreach. This is a bounded contact check, not a general crawl. The robots implementation follows the [Robots Exclusion Protocol](https://www.rfc-editor.org/rfc/rfc9309.html).

Geoapify's OSM-derived records retain an OSM source link and ODbL reference. [OpenStreetMap's license](https://www.openstreetmap.org/copyright) requires attribution and may impose share-alike obligations on published derived databases. The application does not query the public OSM Nominatim or tile services for bulk prospecting; their [Nominatim](https://operations.osmfoundation.org/policies/nominatim/) and [tile](https://operations.osmfoundation.org/policies/tiles/) usage rules are separate from the data license. Overture import remains a separate licensed open-data path. No government registry importer is enabled without review of that registry's terms.

On each business profile, staff can record a hiring-marketing, new-outlet, or new-registration intent signal. Each requires a dated public source URL, source name, permission or license reference, confidence, and evidence note. These signals remain observations; they do not automatically assert purchase intent, change the fit score, or trigger outreach.

Staff select a contact, choose the verification method, and write an evidence note. Website verification requires a recorded source. Phone-call and email-response methods record the staff actor and time in append-only contact verification events. Editing a contact clears its prior verification. Do not treat an email pattern, phone format, or provider listing as verified.

Phone numbers must also pass libphonenumber validation for the India region before staff can verify them. This checks numbering format, not whether a line is active. Staff can record an observed email bounce with its delivery evidence; that removes verification and rechecks qualification. A bounced address cannot be reverified solely because it still appears on a website. Leadova cannot know that an email will not bounce before delivery, and it has no automatic sending provider.

Contactability is a separate deterministic score (rule `contact-v1`) shown beside the opportunity fit score. A current verified website email scores 45, a website phone 40, a confirmed phone call 75, and an email reply 80. Two verified channel types add 15, capped at 100. Suppressed, expired, malformed, and stale contacts contribute nothing. Draft creation and approval require a verified usable contact on the selected email or WhatsApp channel.

## Qualification rule v1

The opportunity assessment requires all five conditions:

1. An identified Chennai business.
2. No unresolved duplicate or merged candidate.
3. A verified contact checked in the last 180 days, with provenance, still within permitted retention.
4. A scored service opportunity with a fresh supported finding and evidence.
5. No business or contact suppression match.

Eligible assessments enter a staff review queue automatically after an audit or contact-verification change, and staff can reassess an opportunity manually. A staff member records a note and approves or rejects. Approval updates the opportunity from New to Qualified and recomputes linked discovery run qualified counts. Activity and review records retain the decision and rule version. Qualified leads are revalidated daily and after contact, website, suppression, or finding changes; a lead that no longer meets the criteria becomes blocked. An opportunity still in the Qualified CRM stage returns to New with a system activity record. A rejected lead can be reassessed manually after a correction. The rule is deliberately conservative: a score or an API-provided phone alone is insufficient.

## Pilot measurement

The Lead Qualification page shows a 30-day source cohort by source and category: discovered, unique, contactable, evidence-backed, qualified, contacted, interested, replied, and booked calls. Contactable means a verified Indian mobile number; it is stricter than the Business directory's Leads quick view. Staff record replies and booked calls as explicit activity outcomes with evidence notes. Counts use persisted records; one business can appear under both sources. The date window selects businesses discovered during that period, while later outcomes remain attributed to that cohort. These are distinct-business counts, not message counts or a claim of causal attribution.

For a local database smoke check that rolls back all temporary records, run the script in backend/scripts/smoke_leads.php through Artisan Tinker. It covers a licensed Overture import, skipped unlicensed data, idempotence, qualification, and suppression.

The site does not scrape search engines, infer private contacts, or automatically send outreach. Respect suppression and source retention rules during follow-up.
