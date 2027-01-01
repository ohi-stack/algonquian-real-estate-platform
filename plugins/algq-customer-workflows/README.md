# Algonquian Customer Workflows 1.0.0

**Status:** staging release candidate, not deployed.

Additive front-door repair. The native seller and buyer plugins retain their submission, authentication, CRM and marketplace authorities. The Stewardship plugin retains client, visit, owner authorization, vendor and report authority. This plugin owns only new prospective service inquiries; it never creates a customer, canonical deal, order, charge, vendor commitment or visit report. It does not replace or downgrade any existing plugin. The staff record supports review, recorded written quote, confirmed authorization and appointment, and manual handoff to an existing stewardship client.

- Reuses the published nested or flat service request page; creates a missing request page once.
- Temporarily redirects the legacy seller-intake route to a verified native form, otherwise directs the visitor to contact.
- Replaces the audited misrouted stewardship presentation only when the known heading matches; preserves original editorial data.
- Restores Client Portal by rendering the existing ownership-filtered Stewardship shortcode, with separate login and capability checks. Never renders privileged records on public pages.
- Preserves WooCommerce listings/prices and existing buyer registration/login flows. No checkout or payment changes.
- Request mail is an acknowledgment only; staff quote and appointment must be confirmed in writing outside this isolated intake. Email acceptance by transport is not proof of delivery.

Before rollout recover exact live plugin versions/source and verify that existing Stewardship 1.2.0 has no competing request intake; if it does, integrate the native owner instead. Exclude the request and client pages from every caching layer, verify nonce/receipt freshness, role/record isolation, SMTP, duplicate handling, real staging submission and the existing service handoff, and test backup/rollback. Deactivate adapter to restore prior page presentation; records and page content are retained. Approve price/service-area/scope/terms separately. See ARE-REVENUE-01 design and tests.
