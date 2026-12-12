# Academy leads in CRM

The main CRM workspace reads current enquiries from `https://ectro-academy.de/api/academy-leads.php` when a user opens **Academy leads**. Academy keeps the original records and their statuses. CRM displays the feed read-only, with links to uniquely matched, accessible intelligence GmbH stakeholders. Email matching includes primary and additional addresses. Withdrawn or deleted records leave the feed on the next refresh.

## Configure both applications

1. Generate a dedicated random secret (`openssl rand -hex 32`). Set the same `ACADEMY_CRM_SECRET` in the PHP process environment for both sites. On Academy it can also be stored under `academy_crm_secret` in the private `config.local.php`. The Academy installation also needs its usual application key for request rate limiting. Keep both PHP server clocks synchronized.
2. In the main CRM workspace, confirm the legal name of the intended group company is `intelligence GmbH`. Set `ACADEMY_INTELLIGENCE_COMPANY_ID` to its record ID in the CRM PHP environment to pin the mapping. With no pin, CRM requires one unambiguous exact legal-name match, ignoring case and whitespace. A pinned record must also match the legal name.
3. Confirm access using accounts representative of each role. Root and superusers have global company access under CRM’s role model. Other users need both stakeholder view permission and assignment to intelligence GmbH. Tenant, support, and impersonation sessions are excluded.
4. Check outbound HTTPS from the CRM server to the Academy endpoint. The connector uses the canonical HTTPS URL above and rejects redirects. For readiness submissions, configure Academy’s Mailjet delivery and confirmation flow before verifying those opt-ins.

## Verify in a test deployment

Run `php tests/academy-crm.php` locally for synthetic storage, signed-read, consent, and status checks. Pass the CRM checkout as an argument (`php tests/academy-crm.php ../ECTRO-CRM`) to also verify CRM sessions, roles, company mapping, and stakeholder matching with temporary fixtures and a mocked Academy response. This test makes no outbound calls. In a test deployment connected to a test Academy environment, submit an enquiry using a fixture address, then open the CRM feed with intelligence GmbH in scope. Refresh after changing the status in Academy and confirm the record disappears after withdrawal. Repeat with an opted-in, email-confirmed readiness enquiry. Verify that an unrelated company, tenant, and account without stakeholder access cannot view the feed. A fixture email belonging to one visible intelligence GmbH stakeholder should open that stakeholder. If multiple eligible stakeholders share that address, CRM shows the ambiguity and omits the link.
