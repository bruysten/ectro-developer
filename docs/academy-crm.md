# Academy leads in CRM

The CRM reads eligible Academy enquiries from `https://ectro-academy.de/api/academy-leads.php` through signed HTTPS requests. The Academy remains responsible for its records and their statuses. Withdrawn or deleted records leave the feed on the next refresh. The key permits read access to the feed, including contact details. Keep it out of tickets, chat, source control and logs.

## Connect the Academy

1. Open **Academy → Admin → Integrationen → CRM** (`/admin/#crm`). Choose **Secret erstellen** and copy the new secret. This is the only time the Academy returns it. The page hides the value after five minutes, on dismissal or when leaving the page. Copying places it on the system clipboard.
2. As Root in the main CRM workspace, open **Admin → System → Integrations → Lead sources → ECTRO Academy**. Select the intended **intelligence GmbH** record. Paste the secret and save.
3. Start **Verbindung testen** in the Academy, then **Test connection** in the CRM. The CRM makes the request. The Academy waits up to two minutes for a new successful signed read, including reads with zero matching leads. A valid inbox refresh also counts. The timestamp records successful processing on the Academy server. Check the CRM test result for receipt.
4. Enable the source in the CRM. Check **Relationships → Lead inbox** with intelligence GmbH in scope. Use accounts with the relevant company and stakeholder permissions. Check outbound HTTPS, synchronized server clocks and the public endpoint if no request arrives.

## Key lifecycle

Only Academy administrators can create, rotate or revoke the shared secret. The Academy generates 32 random bytes, encodes them as 64 hexadecimal characters and encrypts the stored value with the application key. Protect the application key and retain it across releases. Audit events record the actor and action without key material. Existing `ACADEMY_CRM_SECRET` environment values and the private `academy_crm_secret` setting in `config.local.php` continue working until the first administrative change.

**Secret erneuern** replaces the old key immediately. Update the CRM and repeat the two-sided test. Use this action if a secret was lost. **Zugriff widerrufen** removes the managed credential and blocks fallback to an old server key. A subsequent **Secret erstellen** establishes a new credential. Revocation does not delete enquiries. No database migration or Mailjet changes are required.

## Verification

Run `php tests/academy-crm.php` for signed reads, replay protection, lead projection, consent, key storage, rotation and revocation. Test both applications with synthetic data before production use. Verify that withdrawing an enquiry removes it on refresh and that a self-assessment only creates a lead after confirmed contact consent.
