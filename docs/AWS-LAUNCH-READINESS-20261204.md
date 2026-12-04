# Maqwi Organics AWS launch readiness

4 December 2026 · **Release blocked pending origin access and acceptance testing.**

## Results

| Check | Result |
| --- | --- |
| GitHub | Read and cloned the public repository. Main baseline: `7d33bfbf461314f7f68deb10cf45647cb1b2dff6`. |
| Deployment source tests | Two Python tests passed. `git diff --check main..origin/staging` passed. PHP was unavailable in the runner. |
| Candidate scripts | Both saved copies had identical content. Static inspection shows a loopback HTTPS listener, a separate database and PHP identity, a release-lock MU plugin, and IPv4/IPv6 egress rejection for testing identities. Runtime state remains unverified. |
| AWS SSH | The cloud workspace lacks the existing local key and an SSH agent. TCP port 22 returned “Network is unreachable.” No origin connection or mutation occurred. |
| Public edge | The homepage returned HTTP 520 on repeated checks. Robots returned HTTP 200. The edge response does not establish which maintenance response the origin serves. |
| Existing deployment automation | The guarded main workflow uses InfinityFree FTPS. AWS deployment requires its own verified baseline and transport. |
| Email | Store Core supports Resend SMTP and recognizes the Resend API plugin. The candidate script blocks WordPress mail and HTTP and rejects outbound traffic for the PHP identity. Inbox delivery remains untested. |

## AWS acceptance checklist

1. On the origin, capture the effective Nginx routes, PHP pool identities and socket permissions, DB grants, systemd units, firewall rules and WordPress activation state. Verify public maintenance independently at the origin and Cloudflare edge. Confirm that ports 8080 and 8443 bind only to loopback and that the candidate uses the expected database.
2. Take a restricted snapshot and use `maqwi_preview` for COD testing. Keep mail and outbound callbacks blocked. Use a synthetic customer and application-specific test-only checkout configuration. Check order creation, duplicate submission, Pakistan-only PKR 300 shipping, inventory reduction and cancellation restoration exactly once. Confirm order details and status history. Keep ordering and gateway guards active on the production candidate.
3. Reconcile all five products and ten variations by SKU with the current source. Record prices, stock-management level, quantities, statuses and backorders in restricted operational evidence. Apply approved SKU and price corrections separately from inventory. Treat the historical opening-stock numbers in the repository as historical.
4. Verify installed versions and effective activation, including MU filters. Exercise Rank Math sitemap and metadata, review submission and moderation, duplicate product-tab rendering, canonical URLs, Open Graph and llms.txt. Test mobile layouts, keyboard navigation, product options and cart. Check WPVibe and WooCommerce mobile app against their authentication and connectivity requirements while keeping private endpoints private.
5. Schedule WP-CLI due events under the intended OS identity using a systemd timer and an overlap lock. Keep Nginx's HTTP cron denial and verify it with query strings. Inspect overdue WooCommerce scheduled actions before enabling any scheduler against restored data.
6. Validate Resend with a verified sender and controlled owner inboxes. Keep the global checkout release guard. Use a recipient allowlist and test event isolation before permitting narrowly scoped transport egress. Confirm customer and administrator deliveries in both provider events and inboxes. Keep the API key in restricted server configuration.
7. Before enabling backup rotation, demonstrate a restricted backup and restore to a separate database and filesystem location. Verify file checksums, DB tables and counts, order integrity and a private storefront smoke test. Set monitored, capacity-checked retention for the eligible backup directory only. Keep uploads, database data and secrets outside GitHub.
8. Build the AWS deployment path after comparing the active server theme and plugin checksums with Git. Use a reviewed immutable commit, allowlisted source paths, lint/tests, a preflight baseline comparison, a deployment lock and an atomic file rollback. Keep deploy authentication scoped and store it outside the repo. Use a manually approved environment on the GitHub side and keep DNS, database and ordering actions outside source deployment.

## Final synchronization and rollback

- Identify the authoritative source and agreed write-freeze window. Capture current changes through that window. Take fresh source and candidate snapshots and verify checksums and restore viability before cutover. Leave the original restored database intact.
- Import into a fresh restricted database. Reapply tracked candidate configuration and migration changes through WP-CLI or the application API, including serialization-safe URL updates when needed. Preserve transactional tables, orders and stock. Reconcile source and target counts, SKUs, totals, inventory, timestamps and scheduled jobs before switching the candidate config. Repeat private smoke tests and verify Cloudflare Full (strict) origin TLS and maintenance at the edge.
- Roll back a pre-sales release by restoring maintenance first, switching to the last verified code/config/database set, and verifying origin and edge behavior. If a real order has arrived, keep a fresh copy of the active sales database and reconcile orders and stock before any database rollback. DNS changes and public ordering/payment enablement require owner approval.

## Owner action

Resume from the computer holding the existing key, with network access to the EC2 instance, or authorize a private terminal session with equivalent access. Keep the existing key local. Confirm final release only after the acceptance evidence is recorded.
