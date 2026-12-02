# Stripe Billing in Control Plane

## Goal
Prepare Stripe Billing and the commercial catalogue, including private conversion of administrative courtesy tenants.

## Tasks
- [x] Add Stripe configuration and SDK → Verify: import and configuration checks work without exposing secrets.
- [x] Add versioned services, offers, billing accounts, subscriptions, entitlements and webhook-event storage → Verify: MySQL migration applies.
- [x] Add an admin catalogue for monthly CRM offers and create the corresponding Stripe Product/Price → Verify: a published offer records both Stripe identifiers.
- [x] Connect tenant checkout, trial and webhook-driven provisioning → Verify: syntax and template checks pass; live Stripe test events remain pending.
- [x] Add cancellation, retention and notification jobs → Verify: lifecycle command supports dry-run; live Stripe event validation remains pending.
- [x] Add Stripe customer portals for partners and direct-sale tenants → Verify: portal-session unit test passes.
- [x] Allow admin-only courtesy tenants and controlled billing activation → Verify: courtesy bypass is limited to admin source type; private contracts support custom recurring and one-time prices, immediate Checkout, reminder and 15-day suspension.
- [x] Generate a module catalog during build, persist the selected modules and activate them during tenant provisioning → Verify: catalog export, tenant deploy payload and CRM syntax checks pass.

## Done When
- [x] Admin can publish a Stripe-backed CRM offer without editing the Stripe Dashboard.
- [x] Admin can send a tenant-specific private offer without changing the public catalogue.
- [ ] No existing tenant provisioning or demo behaviour changes.
