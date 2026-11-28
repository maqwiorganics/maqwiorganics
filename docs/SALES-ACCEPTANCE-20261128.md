# Sales release acceptance — 28 November 2026

Status: NOT APPROVED FOR SALES. Target December 1 is conditional. Keep the existing order guard, payment restrictions and domain unchanged.

Source of approved inputs: config/approved-store.json. The original catalogue importer initializes stock to zero and leaves Achaar unpriced. Do not rerun it or reset opening stock on deployment. Verify actual existing products, variations, orders and stock first.

## Acceptance matrix
- Honey 1 kg: PKR 4500, opening stock 20, checkout 4800.
- Ghee 1 kg: PKR 3500, opening stock 15, checkout 3800.
- Itar 12 ml: PKR 200, opening stock 10, checkout 500.
- Achaar 500 g/1 kg: PKR 1500/3000, one shared parent inventory of 5, checkout 1800/3300.
- Mixed Achaar basket: 4800, two units reserved from same stock pool. Backorders disabled. Test cancellation restores stock exactly once.
- Pakistan only, PKR 300 once per order; verify multiple items and packages. Totals above exclude any applicable tax.
- Native WooCommerce COD, test customer/admin notification, duplicate submission prevention, order status, and stock reservation/reduction/restoration in isolated test environment.
- Fresh complete backup, isolated restore, source parity and rollback verified.
- Actual pack photos and labels, ingredients/allergens, support mailbox, business address, courier and return policy verified by owner.
- Desktop/mobile and public no-order guard verified, including Store API.
- Confirm approved analytics IDs and events without exposing customer data.
- Final domain and SSL cutover only after approval; public ordering and payments require separate explicit owner approval.

## Evidence
Source and theme validation succeeded November 18; historical FTP read-only check succeeded November 17. These are not current runtime or database evidence. No new live acceptance results recorded here.

WPVibe is not an approved dependency for this release; use existing guarded FTPS and native WordPress administration. Do not remove host or deployment guards. Marketing handover follows successful test evidence and owner approval.
