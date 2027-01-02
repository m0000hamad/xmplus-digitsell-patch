## 1.41.46 - Restore wallet group routing in settings

Owner requested publication only. Previous 1.41.45 published on main at 617d6e7ef0e1249a819fd9fe3481525352da047d. The group multi-select now controls all former subscribers in wallet mode, including those whose old package group was excluded. An empty selection allows all groups. The independent default group controls customers with no paid subscription history. Zero disables first-time use. No settings are overwritten during update. A group must match both an enabled source profile and the selected active node. Individual and combined links, card projection, scheduled grants, and both XMPlus feeds apply the same selection. Purchases still take priority. No customer data changes or migration.

Local SQLite admin-save, wallet lifecycle and feed tests, model, cards, profile, combined, guard and billing fixtures passed. Installation and authenticated verification left to the owner. Check selected group membership on links and nodes, scheduler, and node refresh after installation.

## 1.41.45 - Match the Servers page to enabled subscription selections

Publication only at the owner's request. Previous 1.41.44 published on main as ccec25b64f21068e1892a80f229124c1d520f482. The GET /portal/servers query for a funded wallet now uses the same selected active IDs and group projection as profiled subscriptions. Private relay dependencies remain available for the model's internal lookups. Native package queries retain their group filter. Before rendering, both paths intersect the cards with enabled, authorized profile selections. Unselected cards and invalid split ports no longer fall back to native configs. Domain-only profiles keep the native port. Identical variants on the same node collapse. Sites without profile configuration keep native cards.

The QR dialog uses the exact copy URI via the existing local invite QR encoder extracted into common/configqr.tpl. No extra request by server ID. Local scope and card fixtures, wallet transitions, billing, subscription suites and JS canvas/copy smoke checks passed. Native encoded controller and authenticated UI remain unverified. No server access, billing changes or installation during this release.

## 1.41.44 - Funded wallet subscription profiles

Publish only. The owner will install via Settings. No customer records, live charges, account changes or live installation verified. Prior main 1.41.43 was published as d46ef21867e23ecd64cd47891f89ac3a7a3d39dd.

With PAYG and automatic use enabled, the minute job grants a funded wallet quota when time or data expires. Configured profile servers replace the legacy default-group prerequisite. The package group stays unchanged. Dashboard, token endpoint, signed native serializer and both XMPlus feeds use temporary access to enabled selections including the optional combined link. Selected relay transports can authenticate but do not become separate subscription entries. Existing status, suspension, verification, IP limit and quota gates remain. No change to OpenVPN/WireGuard membership, rates or multipliers.

A settled type-2 order after the start of wallet use (including the existing ten-minute payment grace) restores package group authorization before the next tick. The job locks each account while switching and defers notifications until commit. Wallet usage excludes purchases and a valid package is no longer treated as expired three minutes early. The prior safeguard for a newly paid plan can delay wallet fallback until ten minutes after purchase. Existing users need no second charge. Check scheduler and node refresh after installation.

Offline SQLite wallet-profiles, payg-profile, profile-billing, subscription endpoint, model, combined, cards and guard tests passed. Deployment checks still needed for the native encrypted serializer, refresh of actual clients, and authenticated installed/latest versions.

## 1.41.43 - Use the checked server's current name for subscription configs

1.41.42 published on main at 1611400be981fd663717662499920b64aa92f8b6. Its migration missed standalone aliases and suggestions left after a profile title change. The profile model now reads the native server label directly for both name and remark. Country prefixes are suppressed for authenticated profiles, while combined duplicate labels retain numeric disambiguation. Profile titles stay in the subscription header. The link editor no longer offers an independent name. Domain saves preserve historical alias settings. No billing or group access changes. Verified local direct and relay model cases, URI labels, cards, endpoint, combined scope, info rows and billing fixtures. Native installation and authenticated live checks pending at packaging.

## 1.41.42 - Independent subscription labels

Blank per-link names inherit the current server name. Link titles no longer seed config names. Migration 050 recognizes matching native suggestions or two old suggestions sharing a base and matching both current link titles. Other custom labels remain. Ambiguous old labels can be cleared in the link editor. Previous suggestions remain in legacyDefaults until the next explicit names save. Panel cards display the port only in the UI. Combined duplicate names still receive numeric suffixes. Local endpoint, combined, card and scope suites passed. Publication and live checks pending at packaging.

## Xray agent 1.5.18 - single listening port speed

The native server speedlimit now controls aggregate Mbps in each direction on the local listening port. Zero removes policing. Ranges remain excluded. Split listeners ignore native speedlimit even when their own limits are zero. Speed-only edits update nftables without restarting Xray. Existing positive native values become effective on upgrade, including traffic sharing the listener with relays. No panel changes. 53 unit tests passed. Isolated Linux nftables test verified creation and removal. Published c10679a. Verified S5 with a backup and Xray config check. Both nftables directions match the native panel cap, both services active, Xray PID unchanged and established connections present. No saturation test.

## Xray agent 1.5.17 - VLESS relay compatibility

Xray 26.12.31 rejected settings.vnext on the VLESS Gemini outbound. The agent now uses flat VLESS settings for this core and newer versions in both disk and live relay operations, retaining legacy formatting on earlier cores. If all nodes fail validation or loading, keep the disk config and retry on the next sync. Render honors file-mode certificate overrides. 52 agent tests passed. Deployed to S3 with verified backup. Both split ports listening, agent and core active. HTTPS to Gemini via the configured S5 outbound returned 200. No panel files changed.

## Xray installer - automatic nftables dependency

Fresh installs, menu updates and dxray update use the same package block. When nft is missing, install nftables via apt-get, dnf or yum and verify the binary before replacing agent files. No explicit firewall reload or service enable. Bash syntax and mocked present, missing, failed and incomplete install tests passed for all three managers. Agent version unchanged. No panel changes or live node updates.

## Panel 1.41.41 - Independent port speeds

Xray agent 1.5.16 needs nftables (nft on PATH with NET_ADMIN). Split profiles start unlimited. Copy the native value or enter integer Mbps per port and save links. Zero removes policing. Each direction has its own aggregate bucket across IPv4 and IPv6. Excess packets drop, so measured throughput can be lower. Use dedicated local listener ports. The agent owns inet digitsell_xray_speed, rebuilt atomically after configuration changes. Disable limits before uninstalling the agent. Speed edits preserve billing revisions and do not require Xray restarts. No migration. Tested PHP endpoints, mocked Chrome, agent profiles and isolated Linux nft rule installation/removal. Published 48ccda8 on main. Fresh clone verified all 253 hashes. Authenticated updater applied 1.41.41, installed/latest agree, backup-20270102-005204. Live split editor showed both speed inputs and native copy action. No settings changed. Isolated Linux UDP load dropped packets only on the lower cap. Live agent lacks readiness. Node address differs from historical inventory. Confirm current management target before upgrading.

## Panel 1.41.40 - Verify pinned subscription TLS before saving

Git-only release to main by owner request. Live panel deliberately left on 1.41.39. No migration. For multiple public domains configure one HTTPS origin whose certificate matches at the pinned IP. Changing either setting checks TLS before writes, without sending HTTP. Blank origin, unpinned DNS, HTTP and unchanged pairs skip this check. Existing installs must correct stale settings manually if certificates rotate. Custom HTTPS ports and IPv6 pinning share one resolver. Local TLS fixture, PAYG, profile, combined and info-row tests passed.

## Panel 1.41.39 - Independent PAYG prices for split links

Enabled two-port profiles display both configured names, ports and multipliers. Slot 1 retains its native rate. Slot 2 uses ledger and rate key 1000000 + node ID, inheriting slot 1 unless explicitly priced (including zero). Existing logs remain on the native key. Migration 049 adds a slot to trafficlog so future reports remain distinguishable after renames or equal multipliers. PAYG uses already weighted bytes. No customer settings changed. SQLite profile billing and PAYG grouping tests passed. Published 3c141f9 to main and verified immutable manifest and all 252 hashes. Authenticated panel updater installed 1.41.39, installed/latest match. Reloaded live PAYG table shows S2, S3 and S4 tunnel rows. No live debit test.
## Panel 1.41.38 - Disable and resume native IPv6

Xray 1.5.15, OpenVPN 1.6.2 and WireGuard 1.2.2 (fcb6e5f) advertise toggle capability. Existing IPv6 now has an explicit disable action. Older agents show the upgrade instructions. Disabling checks the panel TCP port over IPv4 first. The worker preserves static global addresses and non-RA default gateways in the interface override for resume. No live network changes requested. Synthetic tests only. Publication pending.

## Panel 1.41.37 - Native IPv6 via agent sync

Xray 1.5.14, OpenVPN 1.6.1 and WireGuard 1.2.1 include an optional IPv6 worker. The server page offers the pinned 931fe46 agent update for active systemd installs. It backs up and restarts the running agents. No automatic remote upgrades. The panel queues an explicit five-minute command bound to the reporting boot and interface. The worker changes only the primary IPv4 uplink's IPv6 sysctls for SLAAC. The override in /etc/sysctl.d/99-zz-digitsell-ipv6.conf preserves previous values for restore. Shared machine settings affect all co-located nodes. No address allocation, static provisioning, firewall or subscription changes. Public address and default route indicators do not assert connectivity. Synthetic state, browser and WARP checks passed. Published 47d085e to main. Verified immutable manifest, 252 installed files and pinned agent updater. Authenticated installed/latest 1.41.37, server list and login HTTP 200, IPv6 status API healthy. No upgraded node reported during verification. No network changes made on live nodes.

## Panel 1.41.36 - Per-admin SSH keys and host detection

Admins can explicitly save an unencrypted OpenSSH private key by name and select it independently on each side. The SSH bridge validates it with ssh-keygen, exposes only the public key and uses temporary files for login. PHP stores authenticated ciphertext bound to the authenticated admin ID. Provision config/ssh-vault outside public as root with PHP group 0750, an independent random 32-byte master file root with PHP group 0640 and keys/ owned by PHP 0700. Requires PHP sodium. Keep the master out of source control and secure its backup separately. The existing server-managed identity is untouched. Direct upload, paste and password remain available without provisioning.

OpenSSH banner comments on stdout no longer prevent a valid Ed25519 host key being read. Strict host checks remain. Timeout, refusal and missing key now report separately. Synthetic host parsing, Chrome transfer UI, isolated PHP storage and migration tests passed. Published 990505e on main. Immutable manifest and all 250 live hashes matched. Authenticated installed/latest 1.41.36. Login and server list returned 200. Live temporary key save, matching public key, list and delete verified with no residual identity. Host lookup succeeded against the panel itself. The test target responded to the laptop but TCP timed out from the panel before authentication.

## Panel 1.41.35 - SSH transfer form

First use pins the Ed25519 fingerprint per browser origin and IPv4/port after confirmation. Changed keys require the exact new fingerprint from a trusted console. Connection test runs a fixed remote Python effective UID check. Direct transfer generates a recovery password that the operator must save before closing the dialog. Activation remains explicit. Verified with node tools/node-transfer-ui-test.cjs (Chrome, mocked API), synthetic Python transfer tests and a mocked SSH command check. Published b363ba2 on main. Immutable manifest and all 249 installed hashes verified. Authenticated installed/latest both 1.41.35. Login and /admin/servers returned 200 with the new transfer UI present. No customer migration performed.

## Panel 1.41.34 - reservation payments and promotion notices

Installed the four changed PHP files on the panel. The dashboard checks the active prize campaign and each order's payment timestamp, including when a campaign restarts. Ten temporary-table cases passed and the homepage returned HTTP 200. Prize issuance and existing gift records are unchanged.

Checkout accepts subscription reservations with valid plan metadata for commission spending. Cancellation restores held sources in the same transaction. Manual activation boots the panel database, commits the plan before notification and keeps job output out of JSON. Isolated full commission, refund and repeat activation checks passed. All 249 hashes verified locally. This release targets main. Confirm remote head and live patch status after push.

## Node 1.5.13 — AdGuard DNS redirect and S5 Android TV link fix (2026-12-26)

Two live causes were found for the Happ Android TV failure on S5 while phones worked.

First, managed AdGuard DNS interception was blackholed: the `adguard-dns` freedom outbound redirects to `127.0.0.1:55353`, but Xray 26.11.9 freedom's default final rule blocks private destinations unless allowed, so when AdGuard was enabled S5 logged `target blocked by a finalrule: tcp/udp:127.0.0.1:55353` for every redirected DNS query and tunneled plain DNS failed. Phone/Windows clients that used DoH or cached DNS appeared fine; Android TV and plain-DNS apps did not. `xray-agent.py` now builds the outbound through `adguard_outbound()` with `finalRules: [{"action":"allow","ip":["geoip:private"]}]`; agent version 1.5.13. An isolated Xray 26.11.9 VLESS-inbound test confirmed the old outbound timed out on a redirected TCP DNS query while the new one returned a DNS answer, and the new config passed `xray run -test`.

Second, server record 73 (`S5 - YouTube`, `s55.dgtshop.ir:8443`) carried a malformed nested `networkSettings` (`{"streamSettings":{"network":"ws",...}}`) with no top-level `transport`. The node itself runs raw VLESS over TLS on 8443 (agent defaults missing `transport` to tcp), but the panel generated a Happ link with an empty transport: `vless://...@s55.dgtshop.ir:8443?encryption=none&headerType=none&type=&security=tls&sni=s55.dgtshop.ir&fp=safari`. Relaxed clients defaulted it to TCP, but strict clients could fail the handshake. The record was corrected on the live panel to `{"transport":"tcp","acceptProxyProtocol":false,"header":{"type":"none"}}`; the subscription link for a test account now emits `type=tcp&security=tls&sni=s55.dgtshop.ir&fp=safari` and the node inbound remains raw/TLS on 8443 with no inbound change.

Python compile, the 9 AdGuard worker/routing tests and all 53 Windows-runnable Xray node tests passed; the two fcntl-dependent modules (`test_menu.py`, `test_node_manager.py`) still cannot import on Windows. Published `72aca5758bb473b63de7e43eb85416601cdcc1d0` to main; the immutable commit manifest remains 1.41.32 with 249 checksums and the commit-addressed `node/xray/xray-agent.py` SHA256 `cb3da5d0694f661abe1c28f146d6b87d20cc9836b8f67d0c12abc973c16c7b43` matches local. No panel files changed; live `patch_version` is 1.41.32 and the homepage returns HTTP 200.

Deployed agent 1.5.13 to S2 (144.202.55.249, node 58), S4 (91.107.181.199, node 25) and S5 (91.107.182.130, node 73); previous files are in `/root/ag-dns-backup-20261226/` on each. All three agents are active and report 1.5.13. The generated config changed for every node, so Xray restarted once on each while applying it (S2 PID 1607243, S4 1840397, S5 2990494) and all remain active. S5 has AdGuard enabled and active; after its 15:07 UTC Xray restart no `127.0.0.1:55353` blackhole entries appeared. S3 remains unreachable with the available SSH key. The Android TV itself was not available for a customer-side test; the Happ subscription on the TV must be refreshed so it picks up the corrected `type=tcp` link, then retested.

## 1.41.32 - Remove all-server OpenVPN profile button

The dashboard OpenVPN profile list (`view/user/dashboard/ovpnprofiles.tpl`) no longer renders the "دانلود کانفیگ همهٔ سرورها" button when multiple servers are available. Its OpenVPN for Android compatibility note and all-server hint paragraph are removed with it; only the individual per-server download cards remain. The legacy `ovpn.profile?all=1` endpoint and its unused translations were left in place. `tools/vpn-node-address-test.php` passed and `manifest.json` 1.41.32 has 249 verified checksums and 51 migrations. Published `4a36a0e942be2a1612b6d632b57a766547523d7a` to main and verified its immutable manifest; installed over SSH into `/www/wwwroot/p.digitsell-shop.ir` with backup `storage/patch/backup-20261226-083953`, wrote `view/user/dashboard/ovpnprofiles.tpl`, skipped all 51 migrations and recorded `patch_version` 1.41.32. All 249 live hashes match, the live template has no all-server button, and the panel root and login return HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.31 - Reservation card action layout and confirmation

The dashboard reservation card's actions now share one RTL row: the green "activate reservation now" button on the right and the solid red "cancel reservation" button on the left. The top-up shortcut remains a separate choice-only row. Both buttons keep the existing SweetAlert confirmation dialog before running `reserve.activate` or `reserve.cancel`; the activation confirm button is now green. `tools/reserve-choice-test.php` checks the shared RTL row and button colours, and the card's inline JavaScript passes `node --check`. Reservation tests and PHP lint passed; `manifest.json` 1.41.31 has 249 verified checksums and 51 migrations. Published `4190da34fb9b009bfcf5ba703bdf97a8a1083e25` to main and verified its immutable manifest; installed over SSH into `/www/wwwroot/p.digitsell-shop.ir` with backup `storage/patch/backup-20261226-082828`, skipped all 51 migrations, cleared the Smarty compile cache and recorded `patch_version` 1.41.31. All 249 live hashes match, the live template carries the RTL action row and green/red button rules, and the panel root and login return HTTP 200.

## 1.41.30 - Always offer manual reservation activation

The dashboard reservation card (`view/user/dashboard/reservecard.tpl`) now always shows the "activate reservation now" button while a paid reservation is waiting, even when the current plan still has traffic left. Previously the button was rendered only in the traffic-exhausted choice state, so a customer who had bought a paid reservation could not start it from the card and kept buying top-ups instead. The top-up shortcut remains limited to the traffic-exhausted choice, and the confirm dialog still warns that activating replaces the current plan; `ReserveJob::activateNow()` and `reserve.activate` already accepted any waiting reservation.

`tools/reserve-choice-test.php` adds a card-template assertion for the always-visible button. Reservation choice and race tests plus PHP lint passed; `manifest.json` 1.41.30 has 249 verified checksums and 51 migrations. Published `cb9e9152ae19c8f16d1d9848fe9971d1af2d5f37` to main and verified its immutable manifest; installed over SSH into `/www/wwwroot/p.digitsell-shop.ir` with backup `storage/patch/backup-20261226-082308`, skipped all 51 migrations, cleared the Smarty compile cache and recorded `patch_version` 1.41.30. All 249 live hashes match, the panel root and login return HTTP 200, and the live `reservecard.tpl` contains the always-rendered activation button.

## 1.41.33 - Concise Telegram invite section with dynamic discount and reward

The referral section of `PromoJob::couponCampaignPost` no longer prints the three-step instructions. It now shows a short `دعوت دوستان` block stating that during the campaign friends can use the coupon's discount (`تخفیف ۲۵٪`, or the fixed amount/unit when applicable) and that inviting them adds the campaign referral rate (`۵۰٪` for the live winter campaign) of their purchase total, excluding the gateway fee, to the inviter's commission balance, with the replacement-rate note preserved. Both percentages are still generated from the coupon and campaign values, so future campaigns with different rates get the right text automatically.

PHP lint and the announcement/guard/DOM tests passed. `manifest.json` 1.41.33 contains 249 verified checksums. Published `fc0fc71d835a118196a7519efe3ab82d69e3f404` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261227-104334`, skipped all 51 migrations and recorded `patch_version` 1.41.33. The live `winter` campaign message stayed on `message_id` 1093 while its stored hash changed from `da0d4def5068` to `24a182ed048a`, confirming the worker edited the existing Telegram post in place rather than sending a new one. All 249 live hashes match and the panel root/login return HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.29 - Enable the coupon when its campaign is saved enabled

When a campaign is saved with `enabled=1` and its coupon has a valid non-expired window, `CouponCampaignEndpoint::save` now also sets `coupon.status=1` so a newly created campaign cannot be live on the banner while the underlying code stays disabled. Saving a disabled campaign leaves the coupon status unchanged.

Coupon 40 (`pedar`, 30%, Father's Day, theme `father`) had `coupon.status=0` with the campaign entry enabled, which is why no offer appeared. It was enabled manually after deploying 1.41.29; the minute worker then posted its start announcement (`sent=1798026987`, `message_id=1091`, hash `c4030df71b48`). PHP lint and the coupon/guard/DOM tests passed; `manifest.json` 1.41.29 has 249 verified checksums. Published `8fec81becb95828a525e20abd06967c90a22f991` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261223-153316`, skipped all 51 migrations and recorded `patch_version` 1.41.29. All 249 live hashes match and the panel root/login return HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.28 - Full occasion and seasonal theme set for coupon campaigns

Coupon campaigns now support 28 themes instead of five: the original classic, Black Friday, Nowruz, Yalda and Christmas plus Mother's Day, Father's Day, Girls' Day, Boys' Day, spring, summer, autumn, winter, the cultural days (Attar, Saadi, Ferdowsi, Khayyam, Avicenna, Razi, Rumi, Hafez, Cyrus) and the weather themes (spring/autumn/winter rain, walking, first snow, rainbow). Each has its own gradient palette, accent/ink/glow variables, background pattern and monochrome SVG icon tinted by the theme accent. A shared `view/admin/coupons/themeoptions.tpl` supplies grouped options to both the inline coupon editor and the campaigns panel; the inline editor also has suggested default titles for every theme and preserves custom titles. Missing Chinese labels for the cultural/weather themes were added.

Node syntax, announcement/guard/DOM tests and a theme completeness check (every `CouponCampaigns::THEMES` entry has CSS, SVG icon and admin option) passed. `manifest.json` 1.41.28 contains 249 verified checksums. Published `e1a4610b593c8279507486bf64122617432e2b09` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261223-152531`, skipped all 51 migrations and recorded `patch_version` 1.41.28. All 249 live hashes match, the panel root/login return HTTP 200 and the versioned stylesheet serves the new mother/father/rainbow theme rules. The authenticated updater page was not opened because this session has no browser session.

## 1.41.27 - New/old customer targeting for coupon codes

Coupon campaigns now carry an `audience` value (`all`, `new`, `old`) editable in both the inline coupon editor's campaign section and the admin campaigns panel. `new` means no successful subscription purchase (`orders.status=1 AND packagetype=2`); `old` means at least one such purchase. The active-offers endpoint filters campaigns before eligibility so a user only receives offers for their own group (a native first-order coupon is also treated as `new` when audience is `all`), and `couponCampaignPost` prints a matching audience line in Telegram posts. Admins can create one coupon/campaign with `new` and another with `old` plus the same title/theme/window; each group only sees its own code.

Migration 048 adds `patch_coupon_rules.audience` (default `all`) and recreates `digitsell_coupon_eligibility()` to enforce the audience with reason `audience`, blocking cross-group use at coupon check and order triggers. `CouponEligibility::store()` preserves audience when the separate rules form saves fresh/IP options, and campaign saves store the audience alongside the rule row. Legacy campaigns without the key default to `all`.

PHP lint, announcement/guard/DOM tests and all 248 manifest checksums passed; `tools/coupon-mysql-test.php` was extended for migration 048 but the MySQL fixture was not run on this Windows host. Published `0e28f04d5178f001bb5a2a1c95de337ef6e15d12` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261223-152035`, ran migration 048 and recorded `patch_version` 1.41.27. Live check confirmed the audience column and function exist: with an `old` rule the existing buyer passed while the never-purchased account returned `audience`; with a `new` rule the results reversed (test rule removed afterward). All 248 live hashes match and the panel root/login return HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.26 - Auto-disable expired coupons and announce campaign endings

`PromoJob::dispatch()` now calls `disableExpiredCoupons()` on every run, setting `coupon.status=0` for active codes whose Tehran `expire_date` has passed (the campaign entry stays enabled so its ending can still be announced). Ending detection in `CouponCampaigns::announcement()` now checks for the presence of the `announced_rate` key rather than a non-zero rate, so campaigns with no referral rate also receive an ending announcement while legacy entries that never stored announcement state are not backfilled. On an ending, PromoJob sends a new channel announcement containing the campaign title and coupon code (`couponCampaignEnd` now accepts the code), deletes the old promotion message (or edits it to a short ended notice if deletion fails), stores the new `message_id` and end hash, and marks `ended`. The separate Telegram ending message means subscribers get a real announcement instead of a silent edit of the old promotion.

PHP lint, announcement/guard tests and the campaign DOM test passed. `manifest.json` 1.41.26 contains 248 verified checksums. Published `33854ac1104402b342a885986bf4389449299972` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261223-151402`, skipped all 50 migrations and recorded `patch_version` 1.41.26. Live verification re-enabled expired coupon 39 with its `ended` marker cleared: the minute worker automatically set coupon 39 status back to 0 and replaced message 1088 with the new ending announcement (stored `message_id` 1090, `ended=1797850228`). All 248 live hashes match and the panel root/login return HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.25 - Invite reward label on Telegram campaign button

The second button in the coupon campaign Telegram post now reads `👥 ۷۰٪ پاداش دعوت` (derived from the campaign referral rate) instead of `دریافت لینک دعوت`. The current 30% Yalda campaign post (`message_id` 1088) was edited in place through `editMessageText` with the new label, Yalda title and public-discount copy; the stored `announced_hash` (`b2e205d3f136`) was updated so the minute worker does not send another message. Candidate older message IDs 1085-1087 were not found, so no other channel post was edited or deleted.

PHP lint, announcement/guard tests and all 248 manifest checksums passed. Published `449df929f6c2195630e702b786d2a9aeab3c2859` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261221-144800`, skipped all 50 migrations and recorded `patch_version` 1.41.25. All 248 live hashes match, the panel root/login return HTTP 200 and a later worker check kept `message_id` 1088 unchanged. The authenticated updater page was not opened because this session has no browser session.

## 1.41.24 - Edit existing Telegram campaign post when campaign changes

PromoJob now stores the Telegram `message_id` and a content hash (`announced_hash`) for each notified coupon campaign. While the campaign is active, any change to its title, theme text, coupon code/credit, deadline, fresh/first-order wording or referral rate changes the rendered post hash or announcement fingerprint, and the worker calls `editMessageText` on the stored message (updating its inline keyboard) instead of sending a duplicate. If the stored message cannot be edited it falls back to one new send and stores the new ID. When the window ends, the same message is edited to the closing notice and its inline keyboard is cleared. `CouponCampaignEndpoint::save` preserves `message_id` and `announced_hash` on edits so saving a campaign does not destroy the edit target.

PHP lint and announcement/guard/DOM tests passed; `manifest.json` 1.41.24 had 248 verified checksums. Published `eeca92f8b2dfb650e1c4942943e2073b4b5e3074` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261221-144454`, skipped all 50 migrations and recorded `patch_version` 1.41.24. A live worker run stored the first tracked message ID and content hash for the 30% campaign before the in-place 1.41.25 edit above.

## 1.41.23 - Per-campaign title and occasion theme in coupon editor

The inline coupon editor's referral section now includes campaign title and occasion theme fields, so new coupons no longer silently inherit `دعوت دوستان دیجیتسل` and the classic theme. On a new coupon it picks a theme from the Tehran Persian calendar (Yalda on the last night of Azar, Nowruz on Farvardin 1-5, Christmas on Dey 3-5, otherwise classic) and fills a matching suggested title (`جشن شب یلدا`, `جشن نوروز`, `جشن کریسمس`, `جمعه سیاه`, `پیشنهاد ویژه دیجیتسل`); changing the theme replaces only an empty or previously suggested/default title, preserving custom text. Existing campaigns load their stored title and theme. Saving only writes the campaign when the referral section was touched and accepts a new campaign with a zero referral rate (enabled when the coupon is percentage-based with a valid schedule). The campaign admin panel remains the place to fine-tune title, theme, referral, enabled and notify.

Live 30% campaign `shabeyalda` was renamed to `جشن شب یلدا` with theme `yalda`; its existing Telegram announcement was not reposted, so the earlier channel post keeps the previous title until replaced. Node syntax, the campaign DOM test, announcement/guard tests and PHP lint passed. `manifest.json` 1.41.23 contains 248 verified checksums. Published `4c641d19159536f17af061603958fd2864886bdd` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261221-144136`, skipped all 50 migrations and recorded `patch_version` 1.41.23. All 248 live hashes match and the panel root/login return HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.22 - Public campaign discount with timed referral commission

Campaign referral rates no longer force the fresh-only coupon rule. Inline coupon editing keeps the coupon's own rule state instead of storing `fresh=1`, and the campaign save no longer rejects a referral rate when the coupon has no fresh rule. Migration 047 recreates the `digitsell_referral_insert/update` order triggers without the `patch_coupon_rules.fresh=1` join, so a public percentage discount still records the inviter's timed commission for first purchases by accounts registered during the coupon window (the registration, first-purchase, campaign-window and guard checks remain). The Telegram announcement now states `قابل استفاده برای همه کاربران` when neither fresh nor first-order rules are active; admin copy no longer says the referral field enables the fresh rule.

Live 30% campaign `shabeyalda` (coupon 39) now has no `patch_coupon_rules` row, stays enabled with 70% referral commission through its expiry, and its Telegram announcement was queued and confirmed again (`sent=1797850228`). The previous 25% campaign `yalda` (coupon 38) is disabled, its coupon status is 0, notification is off and its referral period ended. Old channel posts remain because coupon campaign message IDs were never stored; they need manual deletion.

PHP lint, `coupon-announcement-test.php`, `coupon-guard-test.php` and the campaign DOM test passed; `tools/coupon-mysql-test.php` was extended to cover migration 047 and the public referral trigger but the MySQL fixture was not run on this Windows host. `manifest.json` 1.41.22 contains 248 verified checksums and 50 migrations. Published `7577fe5ec3b96e52b8ca50eee2050f5c75e8d462` to main and verified its immutable manifest; installed over SSH with backup `storage/patch/backup-20261221-143136`, migration 047 ran and `patch_version` is 1.41.22. All 248 live hashes match the manifest and the panel homepage returns HTTP 200. The authenticated updater page was not opened because this session has no browser session.

## 1.41.21 - Reservation choice when time remains but traffic is used up

`ReserveJob::activateDue()` no longer starts a waiting reservation automatically when the current plan still has time left (`expire_in > now`) but its traffic is used up (`transfer_enable <= u + d`). An expired-time plan still starts its reservation automatically as before; the exhausted-traffic state now stores a one-time `choice` notice (`reserve_notice.ref = c:<id>`, sent once to dashboard, Telegram and e-mail through the same unique-ref guard) and leaves the reservation waiting for the buyer.

The dashboard reservation card (`view/user/dashboard/reservecard.tpl`, driven by `User::planTrafficExhausted()`) shows an amber warning and two actions: buy extra traffic (opens the existing `TopupOptions()` modal when the plan has eligible top-ups, otherwise links to `/portal/plans`) and "activate reservation now". The second button posts the new `reserve.activate` action with the existing `reserve.mine` CSRF token; `ReserveJob::activateNow()` claims the waiting paid reservation, rejects dead/missing orders, closes the old reserved/choice notices and runs the same `startSubscription()` (fresh plan fields, order converted to the subscription purchase, started notice). `reservebanner.tpl` renders the new choice notice in amber, `User::planReserveNotices()` hides it once traffic is restored or the reservation is settled, and the new strings exist in all three locales.

PHP lint, `tools/reserve-choice-test.php` (14 checks: no auto-start with time left and traffic spent, single choice notice, expired-time auto-start, manual activation and notice closing) and `tools/reserve-race-test.php` passed. All 248 manifest checksums were verified locally. Published `473b74d2a52751c42f4677207d3099696a155fc5` to main and verified its immutable manifest (version 1.41.21, 248 files, 49 migrations). Installed 1.41.21 over SSH via `xmplus` into `/www/wwwroot/p.digitsell-shop.ir`; the installer wrote the eight changed patch/template/localization files with backup `storage/patch/backup-20261221-082912`, skipped the 49 recorded migrations and recorded `patch_version` 1.41.21. All 248 live hashes match the manifest and the panel homepage returns HTTP 200; the authenticated updater page was not opened because this session has no browser session.

## 1.41.20 - Reservation activation race and first-purchase reservation

The reserved-plan quota could be wiped in the same minute it started. `UserJob` loads every account before its loop; if `ReserveJob` started a reservation for an account whose previous plan had just expired, `UserJob` then ran the expiry wipe from its stale copy and overwrote the new plan's `transfer_enable`, `u`, `d`, `used` and `total_data_used` with `0` while leaving the reservation's `packageid`, `plan` and `expire_in` in place. `UserJob` now claims each expiry wipe against the current row (`expire_in` still equal to the loaded value, `data_expire_cron = 0`, still expired), snapshots only after a successful claim, and applies the data-used flag/reset with SQL conditions on the current row. Migration 046 restores the reserved bandwidth (preserving counted traffic and clearing `data_used_cron`) for active reservation rows whose quota was left at `0` and whose expiry still matches `plan_reserve.expire_after`.

Reserving is now available only to accounts with a running paid plan (`packageid > 0` and an active `expire_in`): `User::canReservePlan()` hides the reservation card on `plan/plan-details.tpl` for a first purchase or a signup-trial account, and `reserve.prepare` rejects the same case server-side. Those accounts buy and start the plan immediately instead of parking it as a reservation.

PHP lint and `tools/reserve-race-test.php` (11 checks: stale wipe race, normal expiry wipe, migration repair scope) passed, and all 248 manifest checksums were verified locally. Published `ec66649cea40f90dfc7ca525d6e6d3be2e9c4b4a` to main and verified its immutable manifest (version 1.41.20, 248 files, 49 migrations). Installed 1.41.20 over SSH via the `xmplus` host into `/www/wwwroot/p.digitsell-shop.ir`; the installer wrote `app/Http/Models/User.php`, `app/Jobs/UserJob.php`, `app/Patch/Reserve.php` and `view/user/plan/plan-details.tpl` with backup `storage/patch/backup-20261221-070110`, ran `046_repair_reserve_quota.php` and recorded `patch_version` 1.41.20. All 248 live hashes match the manifest and the panel homepage returns HTTP 200. The repair migration restored the affected account's quota to 107,374,182,400 bytes (100 GiB) while keeping its counted 916,589,567 bytes used and its `2027-01-07 23:36:07` expiry; the authenticated updater page was not opened because this session has no browser session.

## Node 1.5.12 — AdGuard allowlist for Android TV YouTube (2026-12-20)

The managed AdGuard Home config now allowlists the two Google TV endpoints that the public AdGuard DNS filter blocks as home-screen ads: `@@||androidtvwatsonfe-pa.googleapis.com^` and `@@||androidtvchannels-pa.googleapis.com^`. The Android TV YouTube app relies on them while Windows and phone clients do not, which is why enabling the per-server AdGuard switch broke YouTube only on Android TV. Blocked domains now answer NXDOMAIN instead of 0.0.0.0/:: when the existing mode is `default`, so Android TV fails fast instead of waiting on dead connections; a custom blocking mode is kept. `node/xray/adguard-worker.py` applies this to fresh installs and, on existing installs, merges the allowlist into `AdGuardHome.yaml` through PyYAML (preserving other rules and settings), writes the file atomically with mode 0600, and restarts `digitsell-adguard` only when the config changed. Agent version 1.5.12. The panel patch is unchanged; manifest and `VERSION` remain 1.41.19.

Python compile, the 8 AdGuard worker/routing tests (including existing-config migration, custom blocking mode preservation and idempotent file rewrite) and all 52 Windows-runnable Xray node tests passed; the two fcntl-dependent modules (`test_menu.py`, `test_node_manager.py`) still cannot import on Windows. Published `26557fd34eb074fb6e828a12558404dee17452bd` to main; the immutable commit manifest still has 248 checksums at 1.41.19 and the commit-addressed `node/xray/adguard-worker.py` (SHA256 `8cfd98401a4ca45fbedf484e26bc2e4ee25b3195f77b28fcf8e87d602205ec59`) and `node/xray/xray-agent.py` (SHA256 `912325fa0ac04f144f16ad7e4d8b78b5d4ae3f0af4ca40b4a366e9b20ccd2308`) match the local files.

Deployed agent 1.5.12 to S2 (144.202.55.249, node 58), S4 (91.107.181.199, node 25) and S5 (91.107.182.130, node 73); previous agent files are in `/root/adguard-tv-backup-20261220/` on each. All three agents are active and report 1.5.12. S2 and S5 kept their Xray processes (PIDs 141384 and 2313396); S4's agent restarted Xray once on startup (PID 1212709 at 16:11:08 UTC) before reporting healthy. S3 remains unreachable with the available SSH key.

S5 already had a managed AdGuard Home: the new config migration was applied there (backup `/root/adguard-tv-backup-20261220/AdGuardHome.yaml`), `digitsell-adguard` restarted (PID 2330539, active), and the worker probe passed. Direct DNS checks on 127.0.0.1:55353 returned Google A records for `androidtvwatsonfe-pa.googleapis.com` and `androidtvchannels-pa.googleapis.com`, NXDOMAIN for `ads.youtube.com`, and normal answers for `www.youtube.com` and `youtubei.googleapis.com`. The panel AdGuard switches remain off on every node; the live panel reports `patch_version` 1.41.19 and homepage HTTP 200, while the authenticated updater page was not opened because this session has no browser session. The Android TV itself was not available for a customer-side test; the owner still needs to enable AdGuard on S5 and confirm YouTube opens.

## 1.41.19 - WireGuard multiplier in server usage

WireGuard traffic is logged under virtual ids `950000 + wg_node.id` (`app/Patch/Wg.php`) with the node's single rate. `User::serverList()` now loads `wg_node` rows whenever a usage row carries a `950000+` id and attaches `rate` to those rows, so the dashboard shows `×N` for WireGuard beside Xray, split-profile and OpenVPN rows. Release 1.41.18 had covered Xray and split links only.

PHP lint, the focused `serverList` rate fixture (Xray server rate, split link rates, WireGuard node rates including `0`, unknown and virtual VPN ids) passed, and all 248 manifest checksums were verified locally. Published `113e94ac87db5f2e5aac5e7ee22a79d4badfd2f4` to main and verified the immutable commit manifest (version 1.41.19, `User.php` hash matches). Installed 1.41.19 over SSH via the `xmplus` host into `/www/wwwroot/p.digitsell-shop.ir`; the installer wrote `app/Http/Models/User.php` with backup `storage/patch/backup-20261220-171815`, skipped all 48 recorded migrations and recorded `patch_version` 1.41.19. All 248 live hashes match the manifest, `wg_node` has node 7 with rate 1.00 enabled, and the panel homepage returns HTTP 200; the authenticated updater page and authenticated dashboard were not opened.

## 1.41.18 - Traffic multiplier on every server in usage breakdown

The dashboard "Usage by server" list now shows the Xray server multiplier (`servers.server_rate`) next to each Xray server, matching OpenVPN. Split-profile servers show each link's own rate from `server_profile_billing_<id>` and fall back to the server rate; virtual VPN server ids (`900000+`) stay out of the Xray lookup. `User::serverList()` adds `rate` to each server row when available, and the dashboard renders `×N` for either the VPN route rate or the Xray row rate.

PHP lint, the focused `serverList` rate fixture (Xray server rate, split link rates, null rate and virtual VPN id) and the `drawServers` JavaScript syntax check passed, and all 248 manifest checksums were verified locally. Published `4b2f6786ceea7810cb5c10203277b397074ac41c` to main and verified the immutable commit manifest (version 1.41.18, `User.php` and `dashboard.tpl` hashes match). Installed 1.41.18 over SSH via the `xmplus` host into `/www/wwwroot/p.digitsell-shop.ir`; the installer wrote `app/Http/Models/User.php` and `view/user/dashboard/dashboard.tpl` with backup `storage/patch/backup-20261220-164708`, skipped all 48 recorded migrations and recorded `patch_version` 1.41.18. All 248 live hashes match the manifest and the panel homepage returns HTTP 200; the authenticated updater page and authenticated dashboard were not opened.

## 1.41.17 - VPN Gemini relay through an Xray exit

OpenVPN and WireGuard rows in the Gemini & Antigravity card can now choose another server's IPv4 exit. The exit list still contains only Xray servers, and a target is offered to VPN rows only when its report carries the new `relay_tokens` flag (Xray agent 1.5.11) and a valid relay endpoint. Saving a VPN relay generates the same dedicated UUID credential as the Xray relay and stores `{enabled,target,key}` under `gemini_ipv4_ovpn_<id>` / `gemini_ipv4_wg_<id>`; the panel hands the synthetic client to the Xray target keyed as `o<id>` / `w<id>` (e.g. `gemini-egress-58-o5`) and returns the VLESS endpoint to the VPN node only after the target reports its accepted hash, so the state stays pending until both sides agree. The Xray egress rules and relay-client validation accept these alphanumeric source tokens; numeric Xray sources are unchanged.

OpenVPN agent 1.6.0 and WireGuard agent 1.2.0 add a shared `node/gemini_relay.py`: when a peer is ready they resolve the Gemini/Antigravity domains into a per-role ipset, drop QUIC (UDP 443) to those addresses, and redirect TCP 80/443 from the tunnel interfaces with TPROXY (marks `0x4751`/`0x4752`, tables `47601`/`47602`) to a small local Xray process (`AGENT_DIR/xray`, pinned release v26.11.9). That Xray instance reads the TLS SNI with `routeOnly: false`: Gemini/Antigravity names go through a VLESS outbound to the Xray exit's relay endpoint, and any other SNI on a shared Google IP leaves through the normal route. The DNS AAAA filter from 1.41.16 stays on in both modes so clients keep using IPv4. Graceful stop or switching back to "this server's IPv4" stops the local Xray, removes the mangle chain, policy rule/table and ipset, and leaves OpenVPN/WireGuard untouched. Both VPN installers now copy `gemini_relay.py` and download the pinned Xray binary when missing (and install `ipset`/`unzip`); the agent heartbeat reports `relay: true`, the applied `target`, and the relay manager only reports active after the tunnel, ipset and rules are all in place.

PHP endpoint fixture (34 assertions), the 7 DNS filter tests, the 3 relay config/DNS tests and the 49 Windows-compatible Xray agent tests passed, along with PHP/Python syntax, installer shell syntax, the Gemini template JavaScript check and all 248 manifest checksums. Published `3c16687c3081b31a8ca706f97e4bb011072a08fe` to main and verified the immutable commit manifest (SHA256 `bf7a79565d7b9cd8cebb028be23a345daa150c78933329e9ea73da73c148343e`) and `node/gemini_relay.py` (SHA256 `e7d75ea9bc2a1218e3423135cf3a6a54b8f8a795be403816efefb469f9902ea3`). Installed 1.41.17 over SSH with `patch_version` 1.41.17; all 248 live hashes match the manifest (authenticated updater page not opened). Xray agent 1.5.11 was deployed to S2, S4 and S5 (S3 still refuses SSH and remains on 1.5.10); OpenVPN agent 1.6.0 to Germany (node 5) and Usa (node 9); WireGuard agent 1.2.0 to Germany (node 7), with Xray 26.11.9 placed in each agent directory and previous agents backed up under `/root/gemini-vpn-backup-20261220-2`. OpenVPN PIDs and service start times stayed unchanged (2779460/2779529 on Germany, 2540/2596 on Usa) and the WireGuard interface kept its 447 peers.

Configured OpenVPN Germany (node 5) to use USA S2 (node 58) as its Gemini exit. S2 accepted the `o5` client and the source reported active relay in 25.1s; S2's Xray agent added `gemini-egress-58-o5` through the live API at 12:50:01 with no Xray restart. On the Germany node the local `xray` relay process ran with 23 resolved Gemini addresses in `ds-gemini-o`, the `DSGEM-O` mangle chain had TPROXY rules on `tun0`/`tun1`, policy mark `0x4751`/table `47601` was in place, and the DNS AAAA filter stayed active. A network-namespace test through TPROXY returned HTTP 200 for `gemini.google.com` and `antigravity.google`, while `www.google.com` on the same destination IP went through `[tproxy-in -> direct]`; real customer connections showed both `[tproxy-in -> relay]` and `[tproxy-in -> direct]` and conntrack showed established TCP flows from Germany to 144.202.55.249:443. The test namespace, veth and extra chain were removed; OpenVPN Germany was left enabled on the USA relay as requested, and OpenVPN Usa and WireGuard Germany remain off.

## 1.41.16 - Gemini IPv4 on OpenVPN and WireGuard servers

The Gemini & Antigravity card now lists OpenVPN and WireGuard nodes after the Xray ones, labelled with their service. Ticking one saves a direct preference (`gemini_ipv4_ovpn_<id>` / `gemini_ipv4_wg_<id>`); the exit dropdown on those rows is fixed to the server's own IPv4 and the save path rejects a non-zero target because relaying through another server remains Xray-only. New `ovpn.gemini` and `wg.gemini` node heartbeats (every 10 seconds, authenticated with the existing node keys) store the applied state in `gemini_report_<kind>_<id>` and answer with the switch and the Gemini/Antigravity domain list; older agents show the VPN upgrade hint until updated.

OpenVPN agent 1.5.0 and WireGuard agent 1.1.0 share `node/gemini_dns.py`: each keeps a small DNS forwarder on its tunnel gateway address and, when the switch is on, redirects port 53 of the tunnel interfaces to it. For Gemini and Antigravity names (and their subdomains) it answers A normally and returns NODATA for AAAA, HTTPS and SVCB queries so clients stay on the tunnel's IPv4 path; every other query is forwarded unchanged and with the switch off all queries pass through. Rules and listeners are removed on graceful stop, and no OpenVPN/WireGuard tunnel, peer or session is restarted. Both installers fetch `gemini_dns.py`; the OpenVPN installer also records the DNS list in agent.json. The panel Gemini endpoint fixture covers the VPN list, save, heartbeat and state transitions, and the new DNS filter module has its own unit tests.

PHP endpoint fixture (25 assertions), the 7 DNS filter tests and the 48 Windows-compatible Xray agent tests passed, along with PHP/Python syntax, installer shell syntax, the Gemini template JavaScript check and all 248 manifest checksums. Published `8b239acddae29c662895d99298f5121ca22ae16a` to main and verified the immutable commit manifest (SHA256 `6c42adba0868b4583415f8c98d6167d1241258a7f99cef490dff3a4f9a596ad0`) and `node/gemini_dns.py` (SHA256 `7f748722d22170839fe0e46c45d35d5b9a852509e35655d3fe8d185ed6a4447b`). Installed 1.41.16 over SSH with backup `storage/patch/backup-20261220-160115` and `patch_version` 1.41.16; all 248 live hashes match the manifest. The authenticated updater page was not opened because this session has no browser session.

Deployed OpenVPN agent 1.5.0 to Germany (91.107.164.195, node 5) and Usa (144.202.55.249, node 9), and WireGuard agent 1.1.0 to Germany (node 7), each with `gemini_dns.py` in its agent directory and the previous agent file backed up under `/root/gemini-vpn-backup-20261220`. Only the agent services restarted: OpenVPN process PIDs and service start times stayed unchanged (2779460/2779529 on Germany, 2540/2596 on Usa) and the WireGuard interface kept its 447 peers. Live toggle tests: OpenVPN Germany active in 5.2s and off in 6.8s, WireGuard Germany active in 9.6s and off in 4.8s, OpenVPN Usa active in 6.6s and off in 3.4s. With the switch on, UDP/TCP port-53 REDIRECT rules existed on each tunnel interface and their counters grew from live customers, and queries to the tunnel gateway returned NODATA for Gemini AAAA while A and unrelated AAAA queries worked; after switching off, the rules disappeared and Gemini AAAA resolution returned normally. All three switches were left off in the panel.

## 1.41.15 - Hot Gemini relay activation fixes (agent 1.5.10)

Live testing of 1.41.14 exposed that `write_config` recorded relay outbounds and egress clients from a config prepared for disk, so the frequent account hot-updates could mark the relay as already running before Xray had it; the panel reported active while rules pointed at a missing outbound. The runtime relay state (outbounds, clients, accepted hashes) is now loaded only when Xray actually runs that config (full apply, its no-restart startup path, or an external restart) and is updated directly by the live API operations. The agent also logs each relay outbound/client addition and removal. Agent version 1.5.10; panel files are unchanged and the 1.41.15 manifest still has 248 verified checksums. All 48 Windows-compatible Xray agent tests and the panel Gemini endpoint fixture passed.

All 248 manifest checksums were verified locally. Published `0ef8f73bbf2c91535148b79326e42d3e0a113a35` to main (1.41.14 at `f69ca64` was superseded after the live test exposed its runtime-tracking bug) and verified the immutable commit manifest and agent file (`VERSION` 1.5.10, SHA256 `a61c71c75dff1c46daf8b4134a13569723267a35f2ce122006857501d133c301`). Installed 1.41.15 over SSH from that commit; panel files were already current so the installer skipped all 248 files and 48 migrations, cleared the Smarty compile cache and recorded `patch_version` 1.41.15; all 248 live hashes match the manifest. The authenticated updater status page was not opened because this session has no browser session.

Agents S2 (144.202.55.249), S4 (91.107.181.199) and S5 (91.107.182.130) were updated to agent 1.5.10 from the same commit; S3 (155.103.71.239) refused the management key and remains on 1.5.8 until `digitsell-xray update` is run there, while its S3 → S4 relay still reports active through S4. Live S4 → S2 test with a temporary key: S4 target applied at 6.6s, S2 acknowledged at 13.7s, S4 reported active at 28.9s, with no Xray restarts on either node; the running Xray listed `gemini-relay-n25-to-58`, S2 added `gemini-egress-58-25` with its guarded rules, and a test through S4's own profile returned HTTP 200 for `gemini.google.com` and `antigravity.google`. Disabling removed the outbound and client through the live API within 12–20 seconds, again without restarts; the panel setting was restored to disabled/S2 and S2 reports no relay clients.

## 1.41.14 - Instant Gemini relay activation (agent 1.5.9)

Enabling or disabling a Gemini/Antigravity relay no longer restarts Xray or blocks the domains while the destination server has not acknowledged its dedicated credential. The source keeps its normal exit until the peer route is ready. Relay outbounds, destination relay clients and their guarded routing rules are added and removed in place through Xray's live API, the level-1 policy is always present so a relay client can be added without a restart, and the config file is rewritten atomically to match the live state. The agent polls the exit and Gemini handshake every 10 seconds and runs a sync as soon as that state changes, shortening the round trip to a few seconds per side. A changed peer definition for an existing outbound tag still falls back to a full config apply. Agent version 1.5.9; panel files are unchanged and the 1.41.14 manifest still has 248 verified checksums. The 47 Windows-compatible Xray agent tests (including hot add/remove of relay outbounds and clients and the guarded-rules ordering) and the panel Gemini endpoint fixture passed.

## 1.41.13 - Theme-matched coupon campaign icons

The campaign emoji icons were replaced with monochrome inline SVG icons tinted with each theme's accent colour: a percent discount tag for classic, a shopping bag for Black Friday, a sprout for Nowruz, a crescent moon and stars for Yalda and a Christmas tree for Christmas. The same icon map is used by the corner button and every offer ticket, so future campaigns inherit the matching icon automatically.

Node and CSS syntax, the extended DOM test, PHP lint and the guard/announcement tests passed. `manifest.json` 1.41.13 contains 248 verified checksums. Published `49f3eaeea4f5f052cab1f5cc02b638835717d590` to main and verified the immutable commit manifest with all 248 hashes. Installed 1.41.13 over SSH from that commit; the installer wrote the stylesheet, script and template with backup `storage/patch/backup-20261220-142353`, skipped all 48 recorded migrations and recorded `patch_version` 1.41.13. All 248 live file hashes match the manifest, the panel root and login return HTTP 200 and the versioned script serves the SVG icon markup. The branch-named raw manifest URL was still serving 1.41.12 from cache at check time; the commit-addressed manifest is correct. The authenticated updater status page was not opened because this session has no browser session.

## 1.41.12 - Buy-with-code label on every campaign offer

The shared `CouponCampaignUse` label now reads `خرید با کد تخفیف` in Persian (English `Buy with discount code`, Chinese `使用优惠码购买`). Every active offer and all future campaigns render this key in the campaign ticket button, so no stored campaign data or code path needs editing.

PHP lint, the updated DOM test, the guard and announcement tests passed. `manifest.json` 1.41.12 contains 248 verified checksums. Published `7e9ec428edc0f56ad30152e5cf46c47385e895c4` to main and verified the published manifest. Installed 1.41.12 over SSH; the installer wrote the three localization files with backup `storage/patch/backup-20261220-142055`, skipped all 48 recorded migrations and recorded `patch_version` 1.41.12. All 248 live file hashes match the published manifest and the panel root and login return HTTP 200. The authenticated updater status page was not opened because this session has no browser session.

## 1.41.11 - Vibrant coupon campaign theme

The coupon campaign corner button and offer tickets now use rich gradients instead of the flat navy card: the classic theme blends indigo, violet and pink with a gold accent, border and glow, plus a gold count pill, icon chip, pulsing urgency dot and hover lift. Black Friday, Nowruz, Yalda and Christmas received matching gradient palettes. The offer dialog, ticket actions and referral button were polished to match; no markup behavior or data changed.

CSS and Node syntax, the campaign DOM test, PHP lint and the existing guard/announcement tests passed. `manifest.json` 1.41.11 contains 248 verified checksums. Published `2b428823f0d869f4b8689ea0432d1cb761b251bf` to main and verified the published manifest and hashes. Installed 1.41.11 over SSH from that commit; the installer wrote the stylesheet and template with backup `storage/patch/backup-20261220-141547`, skipped all 48 recorded migrations and recorded `patch_version` 1.41.11. All 248 live file hashes match the published manifest, the panel root and login return HTTP 200, and the versioned stylesheet serves the new gradient and animation rules. The authenticated updater status page was not opened because this session has no browser session.

## 1.41.10 - More persuasive coupon campaign banner copy

The corner campaign button and offer tickets now lead with the coupon's actual percentage (`۶۰٪ تخفیف ویژه` in Persian, `60% OFF` in English, `60% 特别优惠` in Chinese) and keep the admin campaign title as the ticket subtitle. A localized "فرصت محدود" / "Limited time" indicator with reduced-motion handling highlights the deadline. The popup heading, CTA and inviter commission link are localized; offers without a percentage still fall back to the configured title. No schema, campaign data or Telegram announcement changed.

Node syntax, the DOM test `tools/coupon-campaign-test.js` (Persian and English headline, urgency, subtitle, localized referral and fallback), PHP lint and the existing guard/announcement tests passed. `manifest.json` 1.41.10 contains 248 verified checksums. Published `7e1b7ba6dae79c98ef9a9bc502a9b15807de5f84` to main and verified the immutable remote manifest with all 248 hashes. Installed 1.41.10 over SSH from that commit; the installer wrote the six changed files with backup `storage/patch/backup-20261220-141352`, skipped all 48 recorded migrations and recorded `patch_version` 1.41.10. All 248 live file hashes match the published manifest, the panel root and login return HTTP 200, and the versioned campaign asset contains the new headline and urgency logic. The authenticated updater status page was not opened because this session has no browser session.

## 1.41.9 - Fix order trigger collation failure

Native `orders` columns use utf8mb4_unicode_520_ci while `coupon` and the patch guard/referral tables use utf8mb4_unicode_ci. MySQL 5.7 evaluates the EXISTS subquery in `digitsell_guard_update` even when the coupon is empty, so every order UPDATE and INSERT raised error 1267; cancelling order 23887 (`WHOD2OKQHAG0CWR`, user a.zaghi1366@gmail.com) failed. Migration 045 drops and recreates the guard and referral INSERT/UPDATE triggers with an explicit utf8mb4_unicode_ci conversion of NEW.coupon; trigger logic and version gates are unchanged. The disposable mixed-collation MySQL fixture reproduced error 1267 on insert and update before the migration and passed update, insert, coupon guard block and referral payment checks after it. `tools/coupon-mysql-test.php` now uses the mixed collations and applies 045.

PHP lint, announcement test and the disposable mixed-collation MySQL fixture passed: error 1267 was reproduced on order insert and update before 045, and update, insert, guard block and referral payment checks passed after it. Published 0a0a4d01b0ca447bab8d8553bc624ddaebf05ae9 to main and verified the immutable manifest and all 248 published and installed hashes. Installed 1.41.9 over SSH; the installer ran 045_order_trigger_collation.php (48 migrations) and recorded patch_version 1.41.9 with all 248 files already current. Live rollback tests confirmed order 23887 now updates and inserts succeed; order 23887 (WHOD2OKQHAG0CWR) was then cancelled (status -2, user_balance 0). Homepage returned HTTP 200. Authenticated updater comparison pending.

## 1.41.8 - Clearer coupon campaign Telegram announcement

The channel post for a running coupon campaign now separates the headline, discount, eligibility and deadline, states the new-account and first-purchase condition when the coupon's fresh or first-order rules are active, numbers the inviter steps, highlights the temporary commission rate and adds a separate invite-link button. The closing post uses the campaign title instead of a fixed name. Message text and buttons live in PromoJob::couponCampaignPost and couponCampaignEnd. No schema, campaign or earlier channel post is changed.

Announcement tests, PHP lint, coupon guard/announcement and Tehran checks passed. Published f3fd293cda98e2c421a24b7f58b6e3fb1b781393 to main and verified the immutable manifest and all 248 published and installed hashes. Installed 1.41.8 over SSH with the release archive and installer backup storage/patch/backup-20261220-133656; recorded version 1.41.8 with the same 47 migrations. Homepage and login returned HTTP 200. After owner approval the 40leh sent marker was cleared once; the minute job posted the new-format announcement to the channel and Telegram confirmed it (sent restored to 1797758724, rate 30). The earlier post was left in place for manual deletion. Authenticated updater comparison pending.

## 1.41.7 - Inline referral rate on coupon creation and edit

The schedule now includes the inviter's total temporary percentage and notification choice. The native successful save is followed by a campaign write before redirect, with the fresh rule and rate in the same transaction. An existing campaign keeps its theme and title. Four simulated browser cases passed. Published 0779d57 on main and verified immutable manifest, 248 hashes and authenticated installed/latest 1.41.7. Backup-20261220-125138. Live add/edit controls loaded and 12.5 enabled the announcement option. No live write to coupon settings.

## 1.41.6 - Welcome coupon review and timed referral commission

Admin coupons review uses a 180-day first-party browser identifier and current Telegram links as leads only. Confirm related accounts manually. Acknowledgment and a later attempt precede suspension. Permanent suspension is a separate decision. Exclusion applies in both XMPlus node user feeds. Pardon clears this restriction without writing quota or account status.

Set a percentage coupon with fresh registration required, then save the campaign rate and notification preference. Zero leaves native rates alone. The first eligible subscription payment within the Tehran window records the net payment excluding gateway fee. Rate overrides native commission. Native affiliate matching requires a unique same-buyer/package paid order within 120 seconds. Ambiguous or missing native records need reconciliation via patch_referral_payment where settled is null. Direct card approvals have their own settlement path. No campaign enabled automatically.

Guard/announcement tests and disposable MySQL fixture passed. Published 3230024 to main and verified immutable manifest and 248 hashes. Authenticated updater applied 17 files and both migrations with backup-20261220-124212 and confirmed installed/latest 1.41.6. Live coupon review list loaded and campaign percentage control displayed. SSH alias was blocked before authentication so installation used the web updater. No real customer or Telegram tests.

## 1.41.5 - Temporary admin-only migration test notice

The web test notice expires automatically and is independent of migration state. The private Telegram test uses the same admin transport as production alerts. Published f0ce709 to main and verified the published and installed hashes and authenticated installed/latest 1.41.5. Telegram acknowledged the requested test message and the authenticated admin page displayed the 15-minute test banner.

## 1.41.4 - Five-minute minimum migration observation

Use the greater of five minutes and the observed DNS TTL. Includes the source-deleted close action from 1.41.3. Published fcda9ea to main, matched all installed hashes and authenticated installed/latest 1.41.4. Closed the S2 watch through the guarded action after both destination reports and DNS passed. Only the watch records were removed. Login returned HTTP 200.

## 1.41.3 - Close watches after operator-confirmed source deletion

The new admin action checks fresh destination reports and observed connections for all group members, prior route confirmation, DNS and source silence. It removes only the monitoring records.

## 1.41.2 - Migration shutdown notices

Minute job checks all nodes together using the same two-hour, health, traffic and DNS conditions as the operator screen. A per-group notice is delivered to the configured private Telegram chat only when linked to an admin. Failed sends retry while eligible. Successful acknowledgments are recorded by quiet period. The admin footer refreshes current notices and withdraws unsafe ones. No automatic shutdown. The operator confirmed route testing and the panel accepted confirmation. The original host still had active sessions during testing.

Tested simulated handover and notice delivery, retry, deduplication, withdrawal, browser rendering, PHP and JS syntax. No test message sent to the live chat. Published fb8d94ee3b25aab5e8e6b3fd8d7f467b0d7cb4ee on main and verified immutable manifest and all 245 published and installed hashes. Version 1.41.2 installed with backup storage/patch/backup-20261220-120107. Live scheduler heartbeat advanced, configured private admin chat resolved, login returned 200 and anonymous notices returned 403. The admin session expired, so the final authenticated updater comparison remains pending. No shutdown approval issued. Source stopped reporting while sessions remained and destination continues reporting.

## 1.41.1 - Two-hour observation window

Published 1.41.0 at 10fdb0318066a75db7971a726ae9a30cd887d763 and superseded before deployment at the owner's request. Set the minimum quiet and observed period after route confirmation to two hours. Longer DNS TTLs, remaining sessions, missing usage and stale reports still block shutdown. Boundary tests passed. Published ccf38ba69bb316bfcc12ba354ed9100ada13121a on main. Verified immutable manifest, all 242 published and installed hashes, migration 042, and authenticated updater installed/latest 1.41.1. The admin monitor registered both protocols. A real destination passed preflight, started in parallel via CLI, and reported alongside the unchanged source. Matched TLS and OpenVPN identities and unchanged source PIDs. Confirmed the live change-IP prompt. TCP 1194 timed out from the panel network on both hosts and succeeded through a separate path to the replacement. Other tested TCP ingress ports answered. Outbound SSH from the panel to these hosts timed out. The operator owns the relay/DNS cutover and subsequent real-client confirmation. No old host was stopped, reconfigured or deleted.

## 1.41.0 - Staged dual-host monitoring and panel SSH identity

Verified 1.40.0 in the authenticated updater. Fixed PHP open_basedir failure on /dev/null, added optional host-managed SSH identity outside web root, tested as the web user. The live panel's outbound SSH attempts to the two machines timed out. Used the standalone tool via the owner's workstation for a real encrypted stage. Verified target hash, Xray offline configuration and both OpenVPN certificate/key pairs. No DNS or tunnel changes.

Migration 042 tracks opt-in Xray and OpenVPN groups by direct reporting IP. The panel combines online snapshots while preserving per-user accounting, avoids alternating published relay endpoints, isolates destination OpenVPN session IDs and gates cutover and retirement separately. Simulated overlap, outage and retirement tests, DNS checks from the panel, PHP and JS lint, Smarty, billing and Linux backup regressions passed. WireGuard remains offline restore only. Publication and live validation pending at build time.

## 1.40.0 - Multi-protocol node backup and staged migration

The admin server list now supports inspection, encrypted downloads, direct SSH transfer, file staging and explicit cutover. The standalone bin/digitsell.py uses the same engine. See NODE_TRANSFER.fa.md for prerequisites, key handling, activation and rollback. Source inspection reads standard Digitsell agents. No existing agent, node installer, billing, subscription or customer configuration is modified by this release. No migration runs automatically.

All seven synthetic combinations passed on Windows and Linux including mixed Xray IDs, both OpenVPN instances, WG key retention, wrong-password and tamper rejection and occupied destination refusal. Systemd operations were mocked. PHP lint, Smarty rendering, JS row and mode checks, VPN address, online snapshot and profile card regressions passed. Real destination cutover requires an empty host and a maintenance window. Published 995743102c668beac801faf4f07b8d7828103da0 to main. Checked immutable manifest and all 240 archive and live hashes. Installed 1.40.0 with backup storage/patch/backup-20261220-070443. Live settings record 1.40.0. Homepage and login returned HTTP 200, anonymous migration calls returned 403. The browser session redirected to the user dashboard. Authenticated updater comparison and live admin UI remain unverified. No actual node was accessed or transferred.

## 1.39.0 - Tehran clock and Persian calendar

The panel now sets Asia/Tehran in the runtime, patch endpoint, SQL sessions, scheduled jobs and installer. Display and input use Solar Hijri dates and Persian digits. Invoice emails and Telegram include issue time. Issued invoice lists show payment time from a settled order. ISO data, Unix timestamps, money and expiry records remain unmodified. Annual traffic groups whole Persian months with the same boundary in per-server totals.

The CLI installer and job:run check the host independently of migration history. On Linux with systemd and an existing root CLI, the fixed timedatectl operation sets Asia/Tehran when needed. The web updater never elevates privileges. Settings shows the panel time and host check, with a short-lived CLI report when FPM cannot see /etc/localtime. A database-only backup still requires a current patch install and normal scheduling on the replacement server.

Local checks include all 141 Smarty templates, PHP lint, SQLite invoice visibility and payment dates, JS date round trips, DOM input and dynamic-table checks, and existing checkout and promotion regressions. Published e0a38fa5d442c823141c615bf71ad0816585451f to main. Matched the exact Git tree and immutable manifest with all 236 checksums. The admin updater confirmed the prior 1.38.71 before publication. A fresh visit redirected to login before installation. SSH access via the configured alias was blocked at connect time. Installation, version equality, host time and production invoice checks remain pending.

## 1.38.71 - choose a Gemini and Antigravity exit

The Gemini switch can pick the local IPv4 connection or a compatible Xray server's direct IPv4 exit. Agent 1.5.8 reuses a native VLESS over TLS listener on the destination. The panel gives the dedicated credential only to the selected pair, and hands the source the endpoint after the exit has acknowledged it. The receiving credential can reach the same exact Gemini and Antigravity domains and associated API hosts, on ports 80 or 443. Removing or changing the route revokes the previous credential.

The source keeps customer authentication, traffic counters and online presence. The destination uses a separate synthetic identity with no customer identifier and with usage and online counters disabled. Existing customer blocking, device limits and subscription relay priority still apply. The selected exit is one hop even if it has a separate Gemini route configured for its own users.

Published `b1ad9f81623b8722dd9f5b83dba5fc66b1531d4b` to `origin/main`. The native updater installed 1.38.71 with `storage/patch/backup-20261209-002905` and reported installed/latest equal. All 231 immutable and installed checksums passed, along with the authenticated Servers page, login, admin and CSRF checks, the Gemini endpoint fixture and 44 Xray tests.

Upgraded S2 and S3 to agent 1.5.8 and saved S3 → S2 in the panel. Both agents confirmed the route. Through the actual S3 v2rayN profile, Gemini and Antigravity returned HTTP 200 and the Antigravity Cloud Code API reached authentication. An unrelated IP check still exited S3. The same profile appeared online and accrued usage on S3 in the panel, with no recent S2 usage or presence for that profile. The S2 relay identity had no Xray usage counters or online record and denied a non-allowlisted destination. Xray processes restarted during initial application. The agent backups are in each server's private root `gemini-relay-agent.*` directory.

## 1.38.70 - Gemini and Antigravity over IPv4 per Xray server

The Servers page saves a Gemini switch per Xray server. Agent 1.5.7 reads it over the existing authenticated node sync, hot-applies the domain rules for that server's profiles and reports the applied state. The rules use a direct IPv4 outbound for Gemini, Antigravity and their selected Google APIs. Account blocks, DNS rules and subscription relay routes retain priority. Clearing the switch restores the normal exit for these domains. An older or offline agent can receive a saved preference when it next reports with support.

Published `934a55592356904c7113ad22be65a6386eb988f5` to `origin/main`. The native updater installed 1.38.70 with `storage/patch/backup-20261208-232913` and authenticated status reported installed/latest equal. All 231 immutable and installed file checksums passed, as did the Servers page, login, admin authorization, CSRF, PHP/JavaScript syntax and 42 Xray tests including rule isolation, retry and clearing.

The existing S2 IPv4 exception is now managed by the panel for node 58. Agent 1.5.7 reported the switch active and both VLESS profiles passed the Gemini and Antigravity HTTPS checks. Antigravity's Cloud Code endpoint reached its authentication check. S2 Xray restarted once during the agent migration. Its previous files are in the private root backup `s2-gemini-panel-wvi1md6t`. S3, S4 and S5 reported agent 1.5.6 and require an agent update. Their SSH endpoints answered but did not accept the available management identity.

## 1.38.69 - identify the compatible app for the all-server OpenVPN download

Germany and USA report different OpenVPN control-channel keys. The current combined download uses a separate key inside each connection block. The dashboard identifies OpenVPN for Android, which preserves those blocks with its OpenVPN 2.x engine, and points OpenVPN Connect users to the existing single-server profiles. The owner asked to keep current VPN sessions connected, so live VPN reconfiguration and restarts are deferred.

Published `960733a5ada2ab9731e4fc2eec3e49deb12eae5a` to `origin/main`. The authenticated updater installed version 1.38.69 with backup `storage/patch/backup-20261208-171805` and reported matching installed and latest versions. All 229 published and installed checksums, the two-backend download, localized guidance and panel health passed. Both nodes reported current heartbeats, and the Germany listener PIDs and start times matched the pre-existing services. The Android importer was verified against its upstream source. No handset connection was run.

## 1.38.68 - reconcile the customer dashboard's daily usage

OpenVPN and WireGuard logs contain transport bytes and the rate at recording time, while Xray profile logs already contain weighted bytes. The customer dashboard applies each VPN record's rate before aggregating upload, download and total. Today’s tile, chart and server breakdown share one snapshot, independent of subscription counter resets. The daily roll-up stores charged upload and download alongside the existing traffic totals for reporting. Older archives without a recorded rate retain their existing values. Quota and wallet charging paths are untouched.

MariaDB fixtures passed for mixed recorded rates on one route, WireGuard, already-weighted Xray, zero rate, per-report rounding, repeated roll-up, legacy archives and all dashboard date ranges.

Published `89319c124ecbffa95e226b4f94df44aa7ffc9ebf` to `origin/main` with owner approval. Verified the immutable manifest and all 229 published files. The authenticated updater installed version 1.38.68 with backup `storage/patch/backup-20261208-120012` and reported matching installed and latest versions. All deployed checksums, migration 041 and panel and login health passed. The affected account's rendered today tile and server breakdown both showed 1.13 GB, consistent with the quota counter.

## 1.38.67 - keep OpenVPN usage together when a tunnel is renamed

OpenVPN saves historical usage labels when the tunnel host and port selections identify the same route. The customer dashboard merges those labels under the current route name for live and archived ranges. It resolves aliases within their own node and leaves stored traffic and recorded rates intact.

Published `873af33034312ebab771e9d4f991dc8eb0f0b5af` to `origin/main`. The authenticated updater installed version 1.38.67 with backup `storage/patch/backup-20261207-175814` and reported matching installed and latest versions. All 228 release and deployed checksums and panel health passed. Added the verified former label to the existing Germany tunnel's usage aliases. The affected account's day, week, month, year and custom dashboard payload each reported a single current label with the same uploaded and downloaded totals and the current multiplier metadata.

## 1.38.66 - aligned application cards

Step 2 uses equal grid tracks across rows and keeps a partial final row aligned with the rest of the choices. Narrow panels fall back to one column. A seven-app Chromium fixture covered mobile and desktop widths with one, two, and three columns, including the final card's width and position, one-line labels, and green selection. Smarty rendered all three locales. Published source commit `207e807fafdc090b62a837b749413ba092692f64` to `origin/main` and verified its immutable manifest. The authenticated updater installed version 1.38.66 with backup `storage/patch/backup-20261206-040540` and reported installed and latest versions equal. All 228 release and deployed checksums, signed-in dashboard output, and panel and login health passed.

## 1.38.65 - responsive app names and green selection

Application cards fit their complete names before sharing a row, and stack as space narrows. Typography follows the actual dashboard card width. Nearby titles, instructions, and download actions wrap within the card. The checked application has a green surface, border and radio indicator in both themes.

Smarty passed in Persian, English, and Chinese. Chromium at default zoom kept the fixture app names on one line across mobile viewports from 320 to 430 px and desktop card widths from 300 to 620 px. Green selection in both themes, larger text, and keyboard navigation passed. Published source commit `6764572cf14d64f89438bc5df3bafca6b9c5be7d` to `origin/main` and verified its immutable manifest. The native updater installed version 1.38.65 with backup `storage/patch/backup-20261206-035950`. Authenticated installed and latest versions matched. All 228 release and deployed checksums, signed-in dashboard output, and panel and login health passed.

## 1.38.64 - visible dashboard application choices

Step 2 displays the selected platform's app names as large, directly selectable cards. The first choice remains explicit. The selected card opens the existing subscription link, OpenVPN profile, or WireGuard configuration panel. Native radio groups support keyboard selection and keep each platform's choice independent. The picker follows the portal's light and dark themes and has short instructions in Persian, English, and Chinese.

Smarty rendered the picker in all three locales. Chromium fixtures passed at 320, 390, and 1000 px across the light and dark themes, including keyboard navigation, configuration panels, and independent platform selections. Published source commit `d0b141418514587d3a814f2fddd77d23df125927` to `origin/main` and verified its immutable manifest. The authenticated updater installed version 1.38.64 with backup `storage/patch/backup-20261206-034858` and reported installed and latest versions equal. All 228 release and deployed checksums passed. The signed-in dashboard rendered the new cards, and both panel roots and login pages returned HTTP 200.

## 1.38.63 - faster OpenVPN Smart fallback

The live Smart profile listed 11 direct endpoints before its first tunnel endpoint. Smart profiles now try the first UDP and TCP port of each route before extra ports and wait five seconds for each unresponsive endpoint. Combined profiles use the same timeout and retain each backend's TLS key. Individual Direct and named tunnel downloads retain their order and timeout. A loopback OpenVPN 2.6.19 client attempted both tunnel protocols within 22 seconds with two unresponsive direct endpoints.

Published a186d442a68b2718065ead0cf83cba40417a1e57 to origin/main. The authenticated updater installed version 1.38.63 with backup `storage/patch/backup-20261206-020614`. Its installed and latest versions agree. All 228 release and deployed checksums, the Smart and combined download order, individual downloads, and panel health passed. Testing on the owner's IranCell connection requires importing a fresh profile on that phone.

## 1.38.62 - smart download usage explanation

The customer OpenVPN cards explain the reach of smart profiles and that usage follows the connected route's multiplier. The all-server profile describes its wider scope. The quota example shows how a 2× tunnel counts 1 GB as 2 GB. Published be0213e0bea8def0debd9af1b2819971e8b3cabc to origin/main. The authenticated updater installed version 1.38.62 with backup `storage/patch/backup-20261206-013809`. Installed and latest versions agree. All 228 release and deployed checksums, the rendered Persian dashboard note, downloads and panel health passed. The all-server note also passed the local multi-server render check.

## 1.38.61 - simplified customer OpenVPN downloads

Removed the standalone TCP and UDP buttons from the shared customer download row. Smart, Direct and named relay downloads continue to use their configured protocols. Published 55d232b270710b25236637e8a0b3d3c2480b5370 to origin/main. The authenticated updater installed version 1.38.61 with backup `storage/patch/backup-20261206-013250`. Installed and latest versions agree. All 228 release and deployed checksums, rendered customer buttons, downloads and panel health passed.

## 1.38.60 - OpenVPN route multipliers and visible route downloads

The customer dashboard shows the primary and relay downloads directly. Android's OpenVPN export now keeps the selected route. The OpenVPN relay editor accepts an optional usage multiplier for routes with dedicated, explicitly selected ports. The main and automatic profiles exclude ports assigned to a priced relay. Overlaps, unavailable ports and unverified agents are rejected at save time. Agent 1.4.4 reads the kernel connection table before the node's existing NAT redirect, pins the observed ingress to the authenticated session, and reports it for volume accounting. Migration 040 records the ingress on the session. The dashboard can mark priced routes with a recent recorded connection. Route rates apply to subscription quotas and are recorded as the traffic multiplier. WireGuard does not offer a per-route multiplier in this release.

The live pre-release check confirmed that the saved OpenVPN route already downloaded separately, but its customer link was inside collapsed details and the Android importer ignored route-specific links. An isolated Linux test recovered the original TCP and UDP ports despite redirection to one listener. An authenticated HTTP fixture verified different usage multipliers, captured ingress, labels and replay-safe deltas. No customer rate value was assigned during development.

The download group now shows a clear label and consistent buttons, with a star on the violet smart option, green primary and red relay variants. Relay labels use the configured name or domain and keep port numbers in the URL only. Server usage displays the configured OpenVPN route label, current multiplier and connection indicator based on the observed ingress. If two downloads share a port, the backend leaves the route ambiguous. The PHP CGI accounting fixture and Smarty and dashboard JavaScript checks passed. The local Android 0.10 test APK and instrumentation APK compiled and its application signature verified.

Published 679df87c560a7828aac42fdc79c67c34050286c0 to origin/main. The authenticated updater installed version 1.38.60 with backup `storage/patch/backup-20261206-012543` and reported installed/latest equal. All 228 release and deployed checksums and migration 040 passed. The live templates show the OpenVPN rate field and the Direct label. The live named route download and customer usage metadata passed. OpenVPN agent 1.4.4 authenticated and reported ingress support with both existing listeners retaining their PIDs. The existing route passed multiplier validation in memory. Its stored multiplier was not edited.

## 1.38.59 - named VPN routes and automatic or custom ports

The primary address and each relay now have an explicit automatic or custom port selector. OpenVPN relay TCP and UDP can independently follow the main profile, accept an ordered list or range of up to 16 ports, or be disabled. WireGuard automatic follows its reported listener, while custom choices produce one download per configured UDP endpoint. Migration 039 stores the primary WireGuard public ports. Each relay can have its own display name in the administrator list, customer downloads and downloaded profile. Existing route URLs and stored defaults continue to work.

OpenVPN agent 1.4.3 reports a wider set of available ports when the backend already has all-port forwarding. Public ports entered for relays describe existing forwarding. Adding a route does not create independent backend listeners. Exact per-route rates and the active-route dashboard still require separate counters from those listeners, and charging continues to use the node rate.

Profile and port fixtures, Smarty rendering in all three locales, PHP lint and the isolated automatic-port agent checks passed. Published ef58d6099ab1684c2d49e2b8d19fc328c7432257 to origin/main. The authenticated updater installed version 1.38.59 with backup `storage/patch/backup-20261206-000433` and reported installed/latest equal. All 228 published and installed checksums, migrations 037–039, both admin APIs, the Servers page and login health passed. OpenVPN agent 1.4.3 authenticated on the designated test node and both listener processes retained their PIDs. DigitSell Android 0.9 compiled in a temporary build directory and its application APK signature verified. The instrumentation APK compiled and device execution is pending.

## 1.38.58 - all-server OpenVPN profile

The customer dashboard offers one combined profile when multiple OpenVPN servers are available to the account. OpenVPN 2.6 or newer tries each backend and the configured relay ports with the correct per-connection TLS key. The file trusts the CAs of available backends and requires a server certificate. The single-backend downloads retain their certificate name check. The all-server option is labeled for OpenVPN 2.6 or newer because OpenVPN Connect uses a shared TLS context for its remote list.

DigitSell Android 0.8 has a separate local test-signed build that can select from the WireGuard routes. It reuses the app's route measurements and serializes game probes to routes that share a node peer. The app and its instrumentation APK compiled and its application APK signature verified. The instrumentation suite needs a device run.

On the designated VPN test node, OpenVPN's firewall forwards public TCP and UDP ports to a single backend port for each protocol, and WireGuard listens on a single interface and UDP port. The services report aggregate counters at those listeners. Isolated OpenVPN 2.6 loopback tests reached initialization after failing over from an unused port to a second port with its own TLS key. Production per-route charging and exact dashboard attribution still require separate measurement at the backend ingress. No test-node service, customer account or billing settings were changed.

Published f3609fcb7e646764cdf3509ccdf190f63db71c7f to origin/main. The native updater installed it with backup `storage/patch/backup-20261205-234638` and reported installed/latest 1.38.58. All 227 published and installed checksums, admin APIs, the Servers page and login health passed. The live all-server endpoint returned a valid profile for its single available backend. Multiple-backend output and dashboard rendering passed local fixtures. There was no connected Android device for instrumentation.

## 1.38.57 - multiple public relay routes per VPN node

The Servers page can save ordered relay domains and public ports for one OpenVPN or WireGuard backend. Migration 038 adds nullable per-node route lists. The OpenVPN automatic profile tries the main endpoint and relay candidates with fallback, and each relay has its own download. All OpenVPN routes keep the same backend CA and certificate identity. The automatic profile preserves at least one candidate per route and available protocol within OpenVPN 2.4's 64-entry limit. WireGuard downloads one endpoint per file while retaining the same node peer and device identity.

The operator must forward the configured public ports on each relay to its backend. The feature adds panel configuration and profile generation. It does not configure a relay or change the VPN services' listening ports.

Profile generation, field validation, WireGuard save/edit, PHP lint and native Smarty rendering in all three locales passed. Published 39c8252d3a458a5eda19f6f30df00092cdc3c51f to origin/main. The native updater installed it with backup `storage/patch/backup-20261205-233041`. Authenticated installed/latest agree at 1.38.57. All 226 published and installed checksums, migrations 037–038, the live Servers page, both admin APIs and login health passed.

The owner confirmed that each tunnel domain forwards to a different port on the backend. The route downloads now exist. Production charging still uses each node's rate. Per-route charging and exact dashboard attribution need an agent observation of the backend ingress and counters isolated per ingress, especially for WireGuard peers that can roam. An OpenVPN all-node profile for Connect also needs a solution for the independently provisioned node TLS keys. Live checks verified the panel only. An isolated VPN backend with at least two mapped ports is needed to exercise actual attribution before changing billing.

## 1.38.56 - OpenVPN and WireGuard backend addresses

The Servers page now stores an explicit backend IPv4 or IPv6 address separately from the optional customer connection domain. Both downloads use the customer domain when configured, otherwise the backend IP or the agent's reported address. Migration 037 adds the backend IP columns and retains existing endpoint overrides. Authentication, status and usage continue to come from the backend agents.

A customer domain may resolve to the backend or a tunnel relay forwarding the configured ports. OpenVPN obtains its domain certificate from the backend's own CA, independent of DNS validation. The node package now records certificate readiness after the service restart succeeds. WireGuard uses its existing keys and formats IPv6 endpoints with brackets.

The isolated profile regression, WireGuard key cross-check, OpenVPN certificate issuance and retry fixtures, changed PHP lint, and manifest validation passed. Published 83d6f512e16b503be5dce3816313173c5466bfa3 to origin/main. The native updater installed it with backup `storage/patch/backup-20261205-154720`. The authenticated updater reported installed/latest 1.38.56. All 225 published and installed checksums, migration 037, admin VPN APIs, the Servers page and login health passed.

## 1.38.55 - number of connected addresses by server

The usage chart shows the count of distinct fresh source IPs per account and server or split profile. Migration 036 adds the profile IP count while admin profile totals continue counting accounts. Devices sharing an IP and a credential are indistinguishable in node snapshots. PHP lint, presence snapshot tests and per-server badge rendering passed for this release build. Published 0980bfcef1dfe52f90be0d52f774ccfd9cda3c2a to origin/main. Installed over SSH with backup storage/patch/backup-20261124-172055. All 225 published and installed hashes match. Migration 036 and the native MySQL checks passed, the authenticated updater reports installed/latest 1.38.55, the signed-in dashboard renders and login returns HTTP 200.

## 1.38.54 - dashboard profile presence (2026-11-24)

The dashboard now uses each user's fresh profile membership from the authenticated node snapshot. Previously it inferred profile presence from traffic history on the shared server, so a direct connection could show the tunnel badge. Migration 035 creates the account-level presence table and each node snapshot atomically replaces its own memberships. Agents without profile observations leave split badges hidden. PHP lint, SQLite and native MySQL snapshot tests, native Smarty rendering and Xray profile tests passed. Published 31bfaa70fc2bf555ea0aa63925331262d5842583 to origin/main and verified all 225 published and installed checksums. Installed over SSH with backup storage/patch/backup-20261124-165638; migration 035 ran. Authenticated updater reports installed/latest 1.38.54, login returns HTTP 200 and S4 sends fresh profile snapshots. The refreshed signed-in dashboard showed the connected badge beside S4 direct, with no badge beside the S4 tunnel.

## 2026-11-18 — Coupon restrictions visible in the native editor (1.38.53)

The native coupon pages keep their save, cancel and delete controls in a separate fixed toolbar. The editor now binds to the native save button in that toolbar. Smarty renders the restrictions with the saved coupon ID outside the replacement editor, so the controls can load and save even when the native form remains visible. Tested with the separate toolbar and with no replacement editor.

Published `44f25f6bb34832189f65b5f51ffb7c50fe15dfa1` to the configured main branch and installed over SSH. Backup `storage/patch/backup-20261118-172440`. The installed version matches the published manifest and all 225 live checksums. The installed Smarty view renders the controls for a native saved coupon. The panel, login, and versioned editor asset return HTTP 200. The authenticated web updater status was not opened during the SSH-only verification.

## 2026-11-18 — Coupon registration eligibility (1.38.52)

After creating a native code, open its editor and select either optional rule under Additional eligibility rules. Fresh registration uses the saved coupon start timestamp. The registration-IP rule allows the oldest customer account at each already recorded public IP, normalizes IPv4-mapped IPv6 and equivalent IPv6 literals, and excludes staff accounts from the match. It also rejects an account without a public registration IP. People sharing a public address can be affected when this rule is enabled. The patch does not collect new network identifiers or export IPs to the customer UI.

The same MySQL rule serves the authenticated quote and active-offer checks and runs for direct order inserts and later coupon or buyer changes. Existing assignments can settle normally. Migration 034 is additive and idempotent, with the rules dormant when the recorded patch rolls back below 1.38.52. Coupon deletion clears its rule via the foreign key. Existing codes start with both rules off.

Native checkout with connection-local fixtures confirmed that it writes the validated coupon code and discount directly to orders without firing an Eloquent save event. Isolated MySQL tests covered fresh registrations, duplicate IPv4/IPv6, unsupported addresses, direct inserts and reassignment, payment-status updates, rollback, disabling rules, and safe deletion. Smarty and checkout behavior checks passed.

Published `bfd22c0e2d936f1dd6eed22bd557b1b91c82923a` to the configured main branch and verified the immutable manifest, installer and migration. Installed over SSH with backup `storage/patch/backup-20261118-165204`. Migration 034 ran successfully. All 225 live files match the published manifest, and the live application configuration reports installed 1.38.52 against published 1.38.52. Both order triggers, the rule function, native Smarty compilation, login, public assets and unauthenticated access rejection passed. No production coupon rule was enabled during deployment. The authenticated web updater status was not opened during the SSH-only deployment.

## 2026-11-18 — Redesigned coupon editor (1.38.51)

The add and edit screens now use a responsive editor grouped around discount, schedule, purchase eligibility, redemption limits and campaign settings. It mounts the native controls and save action in the new layout, preserving plan and billing-cycle scope, first-order eligibility, and usage caps. Tehran calendar controls synchronize native start and end fields. Entering validity days fills the end from the chosen start, or uses the current Tehran time when the start is empty. The popup, admin summary and Telegram announcement recognize the panel's native numeric percentage type (2).

Coupon eligibility still uses the native first-order and redemption-limit checks. A registration-age guard and cross-account identity checks require a tested purchase-side enforcement point. The relevant native routing and checkout controllers are ionCube encoded. HTTP requests cannot supply a client's MAC address.

Smarty rendered the editor in all three locales. DOM fixtures passed for both routes, native control and save bindings, percentage labels, month rollover, missing-start handling, and invalid schedule rejection. Published `63734244299c882fd0c40d9faef2551113bd6774` to the configured main branch. Installed over SSH using the shipped installer after verifying the immutable package and all 223 checksums. Backup `storage/patch/backup-20261118-152119`. Verified the installed version through the panel's configuration provider and compared it with the configured branch manifest. All 223 live hashes match. The native add/edit and new editor templates compile on the server, existing native percentage coupons are detected, and the panel root, login and both editor assets return HTTP 200. The authenticated web updater status was not separately opened during the SSH-only deployment.

## 2026-11-18 — Native coupon picker and validity details (1.38.50)

The campaign editor selects saved discount codes from the native coupon list. Selecting a code shows its discount, Tehran start and end times, duration, and any missing dates or disabled or expired status. New and edit links open the native coupon forms that own the percentage and dates. The editor loads and saves each campaign by its coupon ID, and customer offers follow the current code if it is renamed. Percentage coupons show their native percentage in the popup and Telegram announcement. The admin checkbox labels have explicit spacing and can wrap without covering text.

Smarty rendered the updated templates in all three locales. Isolated model and editor checks covered separate native codes, timestamp parsing, campaign ID binding, renamed codes, and disabling an orphaned campaign. Published at `24c22cc7f59d4be2a7193a4382ab193f3230bb37`; verified the remote branch, immutable manifest, installed application version, all 220 runtime checksums and HTTP health. The on-server read-only model check identified native numeric type 2, addressed in 1.38.51.

## 2026-11-18 — Timed coupon campaigns (1.38.49)

In Admin → Coupon codes, link a saved timed coupon to a campaign title and an occasion design. Black Friday, Nowruz, Yalda, Christmas and classic designs share the customer's timed popup and persistent corner button. The campaign follows the native code's start, expiry and enabled status. Selecting an offer carries it into the native plan quote and checkout, which validate the chosen plan and billing cycle. The existing promotion worker can post the activation once per scheduled start in the configured Telegram promotion channel. Its purchase link carries the campaign ID into the portal.

PHP and JavaScript syntax checks passed. Smarty 4.5.3 compiled the changed layouts and checkout and rendered the new interfaces in all three locales. Isolated checks passed for schedule boundaries, native redemption responses and stale quote ordering, plus Telegram activation and duplicate prevention. The legacy rainy and occasion-picker test failures are recorded below. No customer coupon or Telegram message was created for testing.

Published to the configured `origin/main` at `99a82e60ce4e61ee1f279a2f9361385de7b39211`. The remote branch and immutable manifest were verified against all 220 release checksums. Installed with the authenticated panel updater. Its status reports installed and latest 1.38.49. All 220 live files match the immutable manifest. The panel root, login and both new campaign assets returned HTTP 200.

## 2026-11-18 — Black Friday promotion theme (local 1.38.48)

Black Friday is a manual occasion in both promotion theme pickers, with a black-and-gold sticker and banner palette and localized suggested occasion text that preserves custom text. Focused PHP and JavaScript checks passed. The older occasion tests already failed on the legacy rainy key and the picker template split before this change. Not published or installed live.

## 2026-11-18 — Dark theme readability (1.38.47)

Native select popups, Bootstrap dropdowns and Tom Select menus use explicit dark surfaces and readable text. The portal sidebar uses a darker active item and a subdued hover glow. Customer traffic and quota charts and admin sales and server-usage charts use brighter labels and grid lines. Both layouts share the resolved theme, including system preference changes, and the charts redraw when it changes.

Chrome RTL fixture passed for option colors, menus, dropdown selection and light/dark/auto switching, including chart option updates. JavaScript syntax checks passed. Publication and live installation are pending. The GitHub connector did not expose its commit endpoint and automatic approval for Git/SSH network access returned HTTP 404, so authenticated installed/latest and live health were not checked.

## 1.38.46 - explicit application choice (2026-11-17)

The dashboard application selector starts with the localized “Choose an app” placeholder. Step 3 and every connection pane remain hidden until the customer explicitly selects an application, including OpenVPN and WireGuard. A highlighted localized instruction explains selecting an app first and getting its link/config next; step 3 uses a dedicated link/config title. Existing app selections remain scoped to their operating system.

Validation: localization PHP lint and JavaScript behavioral assertions passed (initial/empty states, application switching and platform isolation). All changed templates compiled and rendered with the live server's Smarty engine using isolated fixtures; DOM assertions confirm placeholders, hidden connection sections, no preselected applications, and link/config titles for ordinary apps, OpenVPN and WireGuard. Published source commit fcdf5a8d18ce7e20b49e7cdb22b54f2ef2ea9dbf to origin/main; remote branch, immutable published manifest and all 212 published checksums verified. Installed through the native authenticated updater with backup storage/patch/backup-20261117-170945. Live authenticated status reports installed/latest 1.38.46; all 212 runtime checksums match, installed templates pass the same Smarty/DOM checks, and both panel roots and login pages return HTTP 200.

## 1.38.44 - task-first customer menu (2026-11-15)

The customer sidebar now follows task frequency instead of configuration order: home first, then purchase/order/wallet, owned services, support, and finally notices/invitations/settings. New localized section labels keep related destinations together in Persian, English and Chinese; the former transaction heading is now the clearer purchase-and-billing label.

Validation: all three localization files pass PHP syntax checks; structural assertions verify the exact section and destination order and ensure every destination occurs once. Publication, installation and live verification are pending.

## 1.38.43 - staged Telegram gift invitations (2026-11-15)

The dashboard Telegram invitations are now a sequential reward funnel. An eligible paying customer without a linked Telegram account sees only the bot invitation, explicitly offering the existing one-time 1–10 GB gift. After linking, `TgJoinJob` confirms the awarded amount inside the bot and offers the channel as the next step. A linked user who is not a channel member sees the channel invitation with the existing up-to-50-GB reward plus news, discount-code and installation-guide benefits. Known channel members continue to see no channel invitation; users who are ineligible for the bot-link gift are not promised one.

## 1.38.42 - passwordless OpenVPN profile imports (2026-11-15)

Newly downloaded OpenVPN profiles embed the account's derived username and password in the standard inline `auth-user-pass` block, so OpenVPN Connect imports and connects without prompting. `auth-retry nointeract` prevents a stale profile from falling back to a password prompt. Resetting the subscription link still rotates the UUID-derived password, so previously downloaded profiles stop authenticating and the customer must download a new one. Installing this release does not rotate `ovpn_secret`, UUIDs or any stored credential, so profiles downloaded before the release continue to work until that customer resets the subscription link. The dashboard no longer exposes separate OpenVPN credentials and explains the new download/reset flow.

Validation: changed PHP and localization files pass syntax checks; generated-profile assertions verify inline credentials, noninteractive retry and removal of standalone interactive `auth-user-pass`; credential-rotation assertions verify a changed subscription UUID produces a different valid password. Published release commit `721bddbcf6173e6700ebffb108de2bf5d2faf894` to `origin/main` and verified its immutable manifest and all 212 hashes. Installed live with backup `storage/patch/backup-20261115-163429`; authenticated updater status reports installed/latest 1.38.42, all 212 runtime hashes match, both changed Smarty templates compile and all panel root/login health checks return HTTP 200. The enabled OpenVPN node remained live with 15 active sessions after deployment, confirming the release did not disconnect existing profiles.

## 1.38.41 - action links in customer emails (2026-11-15)

Customer notification emails now end with a prominent action button and the same full URL as visible text. Expired subscriptions and exhausted traffic link to plan/top-up purchase; wallet alerts link to wallet charging or plan purchase as appropriate; promotions, reservations, card-to-card results, ticket closure and invoices link to their relevant panel pages. The canonical panel origin is resolved from configured URLs with the production panel as a safe cron fallback. Stock expiry and traffic templates are now shipped by the patch so those two high-priority notices cannot omit their purchase links.

Validation: all changed PHP files pass syntax checks; structural assertions cover every notification-to-route mapping; manifest 1.38.41 contains 212 files and all source checksums were independently verified. Published release commit `4879953c9e87348db85af70a7136476e330bed19` to `origin/main`; remote branch, immutable manifest and every published hash were verified. Installed live with backup `storage/patch/backup-20261115-162839`; authenticated updater status reports installed/latest 1.38.41, all 212 runtime hashes match, all four email templates compile, rendered notices contain both the action button and visible canonical URL, and both panel roots and `/login` routes return HTTP 200.

## 1.38.40 - stack gift traffic under plan traffic (2026-11-15)

The radial quota legend now places remaining gift traffic on its own centered row directly below remaining plan traffic instead of presenting both labels inline. The single-label no-gift state remains centered.

Validation: the changed template compiles with the installed Smarty engine and its legend is structurally column-stacked. Manifest 1.38.40 contains 209 files and all source checksums were verified. Published release commit `d81cf277c7dc1bc060364fbb3856c5407f32f97f` to `origin/main`; remote branch, immutable manifest and all published hashes were verified. Installed live with backup `storage/patch/backup-20261115-161417`; installed/latest are 1.38.40, all 209 runtime hashes match, the installed template compiles, and both panel roots and `/login` routes return HTTP 200.

## 1.38.39 - restore visual quota and sparkler countdown (2026-11-15)

The Active subscription card again contains the radial remaining-traffic chart, separating the plan remainder from purchase-gift traffic in its legend. The animated sparkler countdown and exact expiry return below it. The fixed remaining-traffic and remaining-days metric tiles are removed, as are the duplicate fixed traffic balances above the detailed range chart; today's use and wallet remain as the only compact metrics.

Validation: the changed subscription, chart and dashboard templates compile with the installed Smarty engine; structural assertions confirm one radial-chart host, the sparkler countdown, no fixed remaining-days metric and no duplicate fixed balances above the range chart. Manifest 1.38.39 contains 209 files and all source checksums were verified. Published release commit `6ee1c84ca3cd811894240ae8792db4153a2dd0a1` to `origin/main`; remote branch, immutable manifest and all published hashes were verified. Installed live with backup `storage/patch/backup-20261115-160342`; installed/latest are 1.38.39, all 209 runtime hashes match, installed templates compile, and both panel roots and `/login` routes return HTTP 200.

## 1.38.38 - grouped dashboard usage and connection details (2026-11-15)

People online now sits inside the per-server usage card instead of occupying a separate dashboard row. The active subscription card no longer repeats Telegram bot/channel connection status; the existing popup remains the connection prompt when needed. The next responsive row pairs the applications/setup card on the right with the usage details and chart on the left. The usage card now surfaces remaining, used and conditional gift traffic above the existing range chart.

Validation: all six changed templates compile with the installed Smarty engine; structural assertions confirm online people is nested only in the server card, connection-status copy is absent, apps precede the chart in the RTL responsive row, and remaining/gift traffic is present. Manifest 1.38.38 contains 209 files and all source checksums were verified. Published release commit `34a7da3306501b024c154ba6832415f1fac2d490` to `origin/main`; remote branch, immutable manifest and all published hashes were verified. Installed live with backup `storage/patch/backup-20261115-154944`; installed/latest are 1.38.38, all 209 runtime hashes match, installed templates compile, and both panel roots and `/login` routes return HTTP 200. The legacy nonexistent `/auth/login` path returns the application's debug-style 500 for a not-found route and is not the panel login health path.

## 1.38.37 - merged active dashboard cards (2026-11-15)

The duplicate top overview is removed. Active-plan traffic left, days left, today's usage and wallet balance now live inside the existing Active subscription card, paired at equal desktop width with the compact current-style per-server usage list. The apps/setup card moves below at full width, Telegram/reward/reservation extras start collapsed, and the detailed time-range chart remains under its own collapsed section. The People online card is now an inline fit-content card: it keeps the online/limit count but renders only the currently online silhouettes, so one online person no longer stretches a row sized for all 30 allowed slots.

Validation: changed templates compile with the installed Smarty engine; dashboard JavaScript parses; structural checks confirm no overview duplicate, one server card, full-width apps and fit-content online rendering from the live count rather than the IP limit. Manifest 1.38.37 contains 209 files and all checksums were verified. Published release commit `89a1ee5da18b261213c9edbf6ef5bbf99d6483aa` to `origin/main`; remote branch, immutable manifest and all published hashes were verified. Installed live with backup `storage/patch/backup-20261115-153507`; installed/latest are 1.38.37, all 209 runtime hashes match, installed templates compile, and both panel login hosts return HTTP 200.

## 1.38.36 - responsive priority dashboard (2026-11-15)

Active subscriptions now open with a compact four-card overview (remaining traffic, days, today's usage and wallet) followed immediately by a slim per-server usage list. The full time-range chart moves into a collapsed details section, reducing the initial card wall without removing it. Accounts without an active subscription instead get a full-width purchase callout before all other dashboard content. The responsive overview becomes two columns on tablets and phones. The former online-IP tile is now “People online”: it retains the current/limit count and draws one silhouette per allowed slot, lighting exactly the currently online count.

Validation: all changed PHP localizations lint, usage-chart JavaScript parses, static layout/translation assertions pass, and the five changed/new templates compile with the installed Smarty engine. Manifest 1.38.36 contains 208 runtime files and all source checksums were verified. Published release commit `273ebad779be4d1ddfc881246af1e79e8ed4945e` to `origin/main`; remote branch, immutable manifest and all 208 published checksums were verified. Installed on the live panel with backup `storage/patch/backup-20261115-151531`; live installed/latest are 1.38.36, all 208 runtime hashes match, installed templates compile, and both panel login hosts return HTTP 200.

## 1.38.35 - compact application selector (2026-11-15)

The dashboard connection guide keeps operating systems as the only large cards. Each selected operating system now exposes its applications in one compact native dropdown, right-aligned and sized by its longest application name, instead of rendering every application as a second card grid. Changing the dropdown switches the existing install/connect pane without changing application data, download links, subscription profiles, OpenVPN or WireGuard behavior. The light/dark styles and mobile maximum width are retained.

Validation: JavaScript syntax and static picker structure passed; the changed template compiled with the panel's installed Smarty engine before release. Manifest 1.38.35 contains 206 files and every source checksum was verified. Published release commit `43ae9242d3a05becdd959e0497c04d1fa3c1da0f` to `origin/main`; the remote branch, immutable commit manifest and all 206 published checksums were verified. The owner applied the update through the authenticated panel updater. Live settings report installed/latest `1.38.35`, all 206 runtime hashes match the published manifest, and both panel login hosts return HTTP 200.

## 1.38.34 - profile-specific live badge in usage chart (2026-11-12)

Split profile rows no longer inherit the physical node's shared online flag. While that node is online for the customer, the dashboard assigns the “connected” badge to the profile name in the newest traffic observation; both profiles are marked only when both have traffic in the same latest second. Ordinary unsplit servers retain the physical-server online flag.

## Xray agent 1.5.6 - traffic-proven profile presence (2026-11-12)

Xray can mirror one shared credential's online IP onto both profile inbounds, so the two online counters could both include an account connected only through one port. Agent 1.5.6 requests per-profile traffic in the same online snapshot and uses counter movement to resolve ambiguous shared-UUID presence. The selected profile remains attributed while idle, changes when traffic moves on the other port, and can include both only when both counters actually move. Device-limit accounting remains merged across the shared account. Profile tests pass; the remaining Windows full-suite failures are unchanged Linux-only `fcntl` tests and a sandbox temp-directory permission error. S3 must update to agent 1.5.6 before its live counters gain this correction.

## 1.38.33 - hide legacy third row for split usage (2026-11-12)

For a server with profile-port billing enabled, the customer usage chart now folds any unsuffixed legacy traffic row into link 1 instead of rendering a third copy of the physical server. Link 1 and link 2 remain separate and the total bytes are preserved.

## 1.38.32 - profile-port names in customer usage (2026-11-12)

Customer dashboard usage now keeps traffic from the two configured profile ports separate and labels each row with that port's configured server name. New profile traffic logs store the configured per-port name, falling back to the former node/link label only when no custom name exists. Daily rollups now key rows by node and displayed name; migration 033 updates the unique key, and each raw user/day is rebuilt before rollup so a former combined row cannot double-count traffic. Existing already-pruned historical combined rows remain combined; newly reported and still-raw usage is split. Profile billing regression and PHP syntax checks passed.

## 1.38.31 - separate per-port user server cards (2026-11-11)

The user Servers page expands its already-authorized native cards into the enabled subscription-profile endpoints for the current subscriber group. Each endpoint has its configured hostname, name and billing port, with the port in the visible/import label and its own copy/QR payload. Native online/country/protocol metadata is retained. No additional server IDs are queried or granted; disabled profiles and other subscriber groups cannot supply overrides. Unmapped nodes and disabled per-profile billing retain their native card.

ServerProfileCards preserves native TLS/SNI, transport paths, credentials and plugin options while rewriting only endpoint and label for VLESS, Trojan, VMess JSON, SIP002 and legacy Shadowsocks. Unsupported links fall back to the original native card. This is scoped to the user template; subscription serializers, node configuration, billing and administrator queries are unchanged.

Validation: PHP lint; 19 regression assertions including actual Smarty 4 page compilation/render, independent QR/copy payloads, HTML escaping, IPv6, both Shadowsocks formats and profile/group restrictions. Existing subscription-profile and combined-model regression suites passed. Manifest rebuilt and every shipped checksum verified. Published release commit 4ceb951cb9f8614193ba33fef92a9685826b6424 to origin/main through the connected GitHub API after local Git HTTPS push lacked credentials. An initial API tree write normalized the mixed line endings in User.php; corrected with a byte-preserving base64 blob. Final published branch and immutable manifest verified: all 206 checksums match. Deployment remains incomplete until the owner applies the update. Live installation and authenticated installed/latest/health checks have not been performed: this session has no panel authentication or deployment connection. The owner can install from Settings → Patch updates after publication.
## 1.38.30 - ticket delete visibility preference (2026-11-08)

The admin ticket list's native column picker gains a Delete checkbox, controlling per-row delete buttons independently of the original actions column. Default visible; preference persists per URL/browser and applies to newly drawn/paginated rows. Batch deletion remains available in the management toolbar. No ticket data or endpoint changes. JavaScript syntax and existing send-lock regression passed. Published 75d6cc8 to configured origin/main and verified branch and immutable manifest. Native updater installed 1.38.30; authenticated installed/latest agree and all 205 runtime checksums match. Live admin list includes tkDeleteVisible; ticket authorization/CSRF/image/bootstrap and login health passed.

## 1.38.29 - ticket retry protection and administrator batch actions (2026-11-08)

Customer create button locks synchronously before awaiting attachment upload and remains disabled until the HTTP request completes. The Ticket model serializes inserts using the author row lock and reuses an exact same-author/thread/title/department/body/attachment message from the last five minutes, preserving the original model ID. Different content and expired retry windows remain valid new submissions. Existing tickets are not automatically removed.

Admin ticket list adds page selection, a cross-page selected count, batch close and permanent deletion, plus per-row deletion. Deletion confirmation explicitly includes all replies. Authenticated ticket.manage accepts POST, validates the session CSRF token, checks current staff role, limits to 100 root IDs, locks roots in numeric order and atomically closes roots or deletes threads and pending close notices. Uploaded image files remain on disk; deleted-ticket images become inaccessible through the authenticated image endpoint. No customer tickets were modified during development.

Validation: PHP lint; actual management endpoint under isolated SQLite with only FOR UPDATE syntax adapted tests close/delete, nonstaff denial, CSRF, method, child/missing IDs, batch limit and invalid operation. Actual create-handler JavaScript under Node VM proves duplicate clicks blocked throughout upload and HTTP request, then unlocked; management script syntax passes. Native temporary-table ORM/Smarty regression passed on the panel runtime, including retry reuse, changed content, expired windows, lifecycle/notification/attachment regressions and compilation of new templates. Read-only authenticated native DataTables request confirms row root-link matching. Concurrent submissions are serialized by database row locks; a multi-connection race test and visual browser rendering have not been performed.

Owner explicitly approved server testing, publication and installation on 2026-11-08. Published release source 212c308d4b5ec9b4b1b79494cb501ac39d804373 to configured origin/main; remote branch and immutable published manifest verified. Native updater installed 1.38.29; authenticated installed=latest=1.38.29, all 205 runtime checksums match. Live admin ticket management markup, ticket token, management CSRF/anonymous rejection, existing upload/image access controls and login health passed. No customer tickets were closed or deleted by verification.

## 1.38.28 - seasonal rain themes (2026-11-08)

Separate Spring rain, Autumn rain and Winter rain choices are available in both main and independent special-theme selectors. Spring uses mint/green and blossom ornaments, autumn warm orange/red and leaves, winter slate/blue and rain clouds; all use rain icons/drop particles. Winter snow retains its separate option. Legacy rainy entries resolve to spring_rain and restore as Spring rain in the form; no database settings are rewritten. Added allowlist/model keys, Persian/English labels and occasion suggestions.

Validation: four PHP lints; actual promoSave stub tests all three main/special theme values; model resolver test includes legacy alias. Native installed Smarty restores all selections and renders actual plan cards. Chrome visual QA confirms three distinct palettes/rain icons and equal 168px headers at 1200px without horizontal overflow. Published 4aec4ce to origin/main and verified immutable manifest from the server. Native updater installed 1.38.28; authenticated installed/latest agree and all 204 runtime hashes match. Authenticated /portal/plans, all three rain choices in both live editor selectors, and ticket/login health passed.

## 1.38.27 - aligned plan caps and independent special theme (2026-11-08)

Plan caps share a 168px minimum, flex title space and reserved 24px list-price row. Removed sticker-count-dependent cap padding and unified feature-row top padding, aligning discounted and regular cards. Added a separate special-theme selector using shared theme options, including inherit (legacy default), automatic season, classic and all existing occasion/weather themes. Save validates the separate allowlist; Package resolves its icon and season independently. Higher-specificity per-sticker palette/ornament selectors isolate special styling from main discount/prize theme, with matching particle animation. No live promotion settings changed by deployment.

Validation: four PHP lints; actual promoSave with stub persistence tests independent theme round-trip, invalid fallback and unchanged discount/repeat-save/restore behavior. Native installed Smarty verifies six independent theme selections, main theme restoration and real mixed-card rendering. Headless Chrome desktop/mobile visual checks passed. Browser mobile metrics width=390, scrollWidth=390 and all three cap heights=168, with winter/Nowruz special palettes independent of autumn main theme. Published a0248e2 to origin/main and verified its immutable manifest from the server. Native updater installed 1.38.27; authenticated installed/latest agree and all 204 runtime checksums match. Authenticated /portal/plans, /admin/plan/4/edit independent special-theme selector and ticket/login health passed.

## 1.38.26 - adjacent special promotion sticker (2026-11-08)

Special now renders as its existing themed starburst alongside discount and prize stickers, rather than as an upper card badge when combined with a discount. Each active tag takes the next adjacent slot. Added desktop/mobile third-slot placement and extended selected seasonal/occasion palettes to the third slot. Card sticker counts include independent special flags and legacy special-only entries. Details-page badges and independent admin checkbox retained.

Validation: native installed Smarty verifies contiguous slot numbers, exact sticker counts and absence of duplicate upper special badge across 24 combinations/themes. Local headless Chrome mobile visual QA confirms three touching stickers with selected seasonal styling. Published ea7d9f3 to origin/main and verified immutable manifest from the server after local raw-GitHub transport failures. Native updater installed 1.38.26; authenticated installed/latest agree and all 203 runtime checksums match. Authenticated /portal/plans and ticket/login health passed. Initial health URLs /user/plan and /portal/plan were invalid and returned the native Whoops 404 page with HTTP 500; the actual menu route /portal/plans passed.

## 1.38.25 - independent special promotion label (2026-11-08)

Special is a separate checkbox alongside the none/discount selector. Discount plus special persists both and shows the special badge alongside the existing discount sticker on plan cards, and both badges/lines on details. Prize stickers retain their existing slots. Special-only entries retain kind=special for existing promotion lifecycle compatibility; older special entries restore as a checked special checkbox. Existing callers posting kind=special remain supported. Discount pricing, original-price restoration and promotion start counters are preserved when toggling special. PromoJob channel/customer/admin descriptions include both tags.

Validation: PHP lint for all three changed PHP files; real promoSave with stub persistence verifies combined saving, repeated discount without double-discount, clearing special, legacy special and closing/restoring list prices. Native installed Smarty verifies restored forms and combined card/detail badges across discount/special combinations. No live plan or promotion settings are edited by release. Published 0119187 to origin/main, verified branch and immutable manifest. Native updater installed 1.38.25; authenticated installed/latest agree and all 203 runtime checksums match. Live admin plan edit includes the independent special checkbox and omits the old special select option. Ticket/login health passed.

## 1.38.24 - conditional channel and bot invitations (2026-11-08)

Channel invitation is shown only for known nonmembers, followed by a separate bot invitation for accounts without linked telegram_id. Linked members see neither. Membership uses bounded getChatMember (2s connect/3s total), correctly treating restricted is_member, with unknown API results suppressing the channel invitation. No reward mutation. Existing gift history is not membership proof. Without linked Telegram identity, channel membership cannot be checked and both invitations appear; linking enables verification on the next dashboard entry. Bot CTA uses the existing account start token. Sequential pending queue preserves modal focus/scroll handling.

Validation: PHP lint, isolated membership decisions including failure and restricted states, native installed Smarty rendering of all four combinations and channel/bot order passed. Published 7ce1220 to origin/main and verified branch and immutable manifest. Native updater installed 1.38.24; authenticated installed/latest agree, all 203 runtime hashes match, and live ticket/login health passed.

## 1.38.23 — manual cultural and weather promotion themes (2026-11-08)

Adds the owner-provided nine cultural commemorations (Attar, Saadi, Ferdowsi,
Khayyam, Avicenna/Doctors Day, Razi/Pharmacists Day, Rumi, Hafez and the
unofficial Cyrus Day) and five weather occasions (rainy day, first autumn rain,
walking day, first winter snow and rainbow) to the existing plan promotion
sticker-theme selector. Cultural labels retain the supplied Solar Hijri dates.
The owner explicitly chose manual weather selection. Dates/weather/location do
not trigger promotions; auto continues to follow the current season.

Every added key is accepted by promo.save and Package, restored on edit, and
has Persian/English labels and suggested text, sticker palettes/ornaments and
banner colours. Existing picker logic preserves custom occasion text and replaces
previous suggestions. No promotion, discount, prize, announcement or channel
settings are changed by deployment.

Validation: PHP lint, standalone model/allowlist checks and actual picker behavior
checks pass. Native installed Smarty rendered all 14 selections and editor/user
style templates against staged source. Live baseline 1.38.22 and all 203 installed
file hashes verified before publication. Published source commit 1bfe4db to the
configured origin/main and verified its immutable manifest. Native updater installed
1.38.23; authenticated installed/latest agree. All 203 runtime hashes, the live
/admin/plan/4/edit options and login health passed. Promotion settings unchanged.

## 1.38.22 — Telegram channel invitation (2026-11-08)

Adds the owner-approved red/cream channel invitation with a large central Telegram
blue membership CTA immediately below the up-to-50GB reward badge, news/important
announcements copy, the actual round site logo (/uploads/digit.jpg), and a subtle
later/close action. Responsive layout caps modal height and permits scrolling;
CTA precedes explanatory copy. Existing connection notice stays disabled.

Channel URL comes from User::tgJoin() / configured tgjoin_link, HTML-escaped; popup
is omitted when the channel feature is off. All configured-channel users may see
the invitation (including past gift recipients, for news access). Unlinked users
also receive the existing bot-account linking path. The CTA itself always opens
the channel, not the bot. No gift eligibility or award logic is changed: TgJoinJob
remains authoritative (new-member detection, one-time awards and plan-dependent
reward ranges). Clicking the CTA never awards anything or asserts membership.

Opens on each dashboard entry after other modal/commission/gift notifications.
Keyboard focus containment, scroll/focus restoration and Escape/close/later are
retained; no client storage suppresses subsequent invitations. The preview's
illustrative gift is represented by a decorative gift glyph in the actual UI.

Published 1.38.22 to configured main: 3916bece57f018b110c3309b55a411040478a4d2.
Published branch, immutable manifest and all 203 file checksums verified. Owner explicitly handles installation using
the website updater; no live deployment or authenticated version synchronization
is claimed. Browser visual QA/native installed Smarty verification unavailable;
JavaScript/DOM behavior and complete manifest byte checks are performed locally.

## 1.38.21 - disable connection announcement (2026-11-06)

Published e71a206 to origin/main and verified immutable manifest. Native updater installed 1.38.21. Authenticated installed/latest agree and all 202 runtime checksums match. Live health passed.

Removed dashboard notice include at owner request. Announcement template retained for future use.

## 1.38.20 - approachable connection guidance (2026-11-06)

Published 102d872 to origin/main with immutable manifest verified. Native updater installed 1.38.20, authenticated installed/latest agree and all 202 runtime checksums match. Live health checks passed.

Prominent blue information dialog replaces red warning styling. Conditional connection guidance names V2Box, Happ, v2rayNG and subscription clients, recommending OpenVPN or Amnezia until further notice.

## S4 throughput investigation — no release (2026-11-06)

Owner reported fast direct Internet and stalled downloads through VLESS / WS /
TLS. Reproduced from the desktop with checksum-verified official Xray 26.10.31,
using an isolated loopback SOCKS listener; system proxy and routing unchanged.

Evidence:
- Server direct 10 MB download: 23.55 MB/s; same production account through
  the production WS/TLS inbound over server loopback: 17.71 MB/s.
- Desktop direct 10 MB: 7.19 MB/s. Production VLESS path downloaded only
  41,575 bytes in 20 s. A separate ordinary HTTPS responder on this server,
  serving generated zero bytes only (no filesystem access), likewise stalled
  after 50,000 of 2,000,000 bytes in 15 s. Thus the failure is reproducible
  independently of the agent and proxy implementation.
- Temporary WS on two other ports, XHTTP/H2, raw TLS, REALITY/Vision, and
  Shadowsocks 2022 all stalled after tens of KB. SSH transfers completed,
  though achieved throughput varied; this does not establish full link capacity.
- Destination-scoped route MTU 1280 / advertised MSS 1200 did not help.
  Destination-scoped CUBIC instead of BBR did not help the production VLESS
  transfer. Briefly disabling TSO/GSO/GRO did not help either.
- Server CPU/memory were not saturated; fq had no queue drops. Most tiny-MSS
  sockets were long-unacknowledged old connections; recently acknowledged
  sockets usually had normal MSS. Do not equate that stale-socket symptom
  with proof that the physical MTU is wrong.

Conclusion: strong evidence of a failing/throttled external path to this host,
not an identified agent regression. ISP filtering, routing and upstream faults
are not distinguishable from these measurements alone. Await the owner's ISP
name and comparison using another access network. Do not claim an agent update,
MTU adjustment, transport change or arbitrary IP change is a demonstrated fix.
No product code/version/manifest changed and no release was published or deployed.
Production agent was 1.5.2, core 26.10.31; repository agent is already 1.5.3.

All temporary routes and offload changes were reverted. Diagnostic services and
local clients are removed/stopped at the end of this investigation. Production
services remained active. Client credentials/private keys are excluded from
this repository; raw scratch remains outside repo/. Verify the alternative
network/path before deciding on remediation or a general agent release.

## 1.38.19 - Xray connection announcement (2026-11-06)

Published d9fbf0b to origin/main, verified immutable manifest, installed through native updater. Authenticated installed/latest 1.38.19 and all runtime hashes verified. Live health passed.

Restored dashboard notice with the owner-provided Xray restriction message and OpenVPN/Amnezia alternatives.

## 1.38.18 - remove dashboard connection notice (2026-11-06)

Removed the dashboard include. Published 9c75def to origin/main and verified the immutable manifest. Native updater installed 1.38.18. Authenticated installed/latest agree, all 202 runtime hashes match, and login and ticket health checks passed.

## 1.38.17 — shorter ticket closure notification (2026-11-05)

Removed the final instruction to open a new ticket from the closure message
shared by Telegram and queued email. The closed-thread page retains its guidance.
Published source 12fda76c539d65216a81d7f347d7df725c120269 to origin/main;
branch and immutable manifest verified. Authenticated native updater installed
1.38.17; live installed/latest agree and all 202 runtime checksums match.
Ticket bootstrap/list, session/CSRF/traversal denial and login health pass.
The old suffix was also removed from 1165 pending closure emails only, matching
the exact subject/template/message prefix and suffix. Sent messages were untouched.

## 1.38.16 — ticket lifecycle and private images (2026-11-05)

Tickets expire after 172800 seconds since the latest message (root or reply).
The minute scheduler closes up to 100 due roots per run. Parent-row locks serialize
closure against ORM replies. Model save and custom Eloquent Builder update refuse
replies to expired/closed roots and refuse reopening a closed root, including
encoded controller paths. Closed threads retain history and display the instruction
to open a new ticket. Existing manually closed tickets are also immutable.

A migration creates ticket_close_notice. Closing and the outbox insert are atomic;
email enqueue and its completion marker are atomic. Connected configured email
and Telegram receive the closure notice. Telegram failures retry; a crash after
remote acceptance but before marking may repeat a Telegram notice. Disabled or
unconnected channels are marked skipped, preventing starvation by disconnected
accounts. Old open inactive tickets are eligible when the scheduled job starts.

New image uploads allow server-verified JPEG/PNG/WebP, up to 5 MiB and 24 MP,
with random owner-prefixed names stored outside public/ in storage/ticket-images.
The session/CSRF endpoint requires an existing account, and serving requires an
attached ticket owned by the viewer or a current administrator. File references
are validated at model write time. Existing attachments retain legacy URLs.
User and staff composers support image uploads; native handlers omitting files
are supplemented at model creation. Responsive thumbnails open a full image dialog
with save/download and a new-tab fallback. Full image downloads are authenticated.

Validation: native temporary-table ORM checks cover deadline boundary, activity
reset, both write guards, idempotent close/outbox and malicious attachment refs.
Seven modified Smarty templates compile on the installed engine. PHP lint passes.
Notification tests also prove single email enqueue and skip disconnected Telegram.
Published 1.38.15 source 22ef48aa8e8ec9e66eb61ea4572ff6c57ca8984b;
immutable manifest verified and authenticated updater installed it. Live exact
multipart image bytes, protected reads/downloads and open/closed native thread
rendering pass. Installed/latest agreed and all 202 runtime hashes matched.
The real minute scheduler has closed tickets and processed the notification outbox.
1.38.16 corrects legacy public-image download URLs and reuse of a previously
selected upload after submitting a new ticket. Published final runtime source da3c32a0f89034805ddd1e96f880d2719b7c1ccc to
origin/main; branch and immutable manifest bytes verified. Authenticated updater
installed 1.38.16; live installed=latest=1.38.16 and all 202 runtime hashes match.
Final native ORM/notification/Smarty regressions pass. Live multipart upload,
exact protected image/download bytes, anonymous denial, CSRF/traversal rejection,
ticket list/bootstrap/login and open/closed native thread rendering pass.
No customer ticket content or credentials were used by the image fixture; its
administrator-owned synthetic ticket and private image were removed afterward.

## 1.38.14 — Happ connection notice (2026-11-05)

Replaces the dashboard referral-popup include with a standalone Persian connection
notice, regardless of the rebate switch. Owner-approved copy identifies the Happ
application issue and lists V2Box, OpenVPN and Amnezia VPN; users are reminded to
choose the app matching their configuration. Existing referral pages are retained.

Matches the approved red/white concept with an alert icon, prominent heading,
three alternative-app cards and full-width acknowledgement. Cards stack on phones;
viewport-height caps, scrollable body and fixed footer keep dismissal accessible.
Dark-theme styles, RTL/bidi, keyboard focus containment/restoration, Escape and
44px close control are included. The notice appears on each dashboard entry,
waits for existing notice/commission/gift dialogs, and requires explicit dismissal
(backdrop does not close it). No referral cooldown or storage state suppresses it.

Validation: JavaScript syntax and DOM checks pass for modal sequencing, long wait,
backdrop, both buttons, Escape, Tab/Shift+Tab, restored focus/scroll and unconditional
include. Browser visual QA and native installed Smarty rendering were unavailable
in this environment; responsive CSS is implemented but not visually verified.
Release manifest/checksums are rebuilt and independently checked before publication.
Published release commit b222acdc20984f9d87d93b4222466f7fd750489d to origin/main.
Published branch, immutable manifest and all 195 published file checksums verified.
Live deployment and authenticated installed/latest version verification are pending: no panel administrator session or server access
is available in this task. Do not describe this release as live/synchronized.

## 1.38.13 / node 1.5.3 — managed AdGuard Home (2026-11-05)

Independent administrator switches on Servers use admin/session/POST/CSRF checks.
Desired per-ID state and bounded reports reuse authenticated torexit.sync. Default
is off; unsupported/old agents never claim activation. Agent persists desire and
starts a background worker only when selected. A private, separately managed
AdGuard Home is installed in /opt/digitsell-adguard, with official release SHA256
verification, amd64/arm64 binaries and a dedicated systemd unit. Existing unmanaged
paths/units are refused. DNS/admin bind only to 127.0.0.1:55353/55354; host resolver,
firewall, DHCP and other AdGuard installations are not changed. Query logging and
statistics are disabled. AdGuard DNS filter updates daily. A deterministic DNS
blocking probe must pass before interception is configured.

Only selected Xray inbounds (including profile variants) redirect plain TCP/UDP
port 53 through a private freedom outbound. Security blocks and IP limits precede
this rule; relays/WARP/Tor catchalls follow it. Non-DNS traffic retains its exit.
Disable removes interception; the shared service is retained for in-flight users.
Initial provisioning/health failure reports failure and retains normal DNS routing;
this feature is not a mandatory/fail-closed DNS policy. DoH/DoT, local DNS resolution,
and DNS outside the tunnel bypass it. Domain/IP proxy connections are not magically
filtered when their DNS does not traverse the tunnel. YouTube ads are not guaranteed.
The administrator card explicitly states this limited DNS scope.

Native Linux official archive verification, config migration/check and actual
AdGuard Home DNS blocking probe pass in isolated /tmp; no host service was installed
by the test. Local worker/routing and endpoint authorization regressions pass.
Native latest Xray-core config validation and an actual SOCKS TCP DNS request
redirected to AdGuard pass, with the official filter downloaded. All 51 Linux
node regressions, seven endpoint checks and native Smarty rendering pass.
Published source b87ddee45613 to origin/main; published branch and immutable
manifest bytes verified. Authenticated native updater installed 1.38.13 on the
panel. Live status confirms installed=latest=1.38.13; all 194 runtime hashes
match. Native live AdGuard card, default-off bootstrap, anonymous read denial,
invalid-CSRF denial and login health pass. No server switch was enabled and no
customer node was updated remotely. Node deployment/actual user DNS coverage
remain owner-run, not inferred from panel installation.
Existing nodes require owner-run `digitsell-xray update` before switches take effect;
no customer node or server selection has been changed by development.

## Node 1.5.2 — rejected WARP exit IPs (2026-11-04)

Adds local agent.json `warp_blocked_ips`, a validated list of IPv4 addresses.
The list is private node configuration, not a hardcoded customer policy in the
public source. A matching Cloudflare trace exit fails health with an explicit
error. With exclusions configured, managed WARP inbounds start with an exit-tag
blackhole until an allowed IPv4 trace succeeds. Later denied exits select the
blackhole again, changing the config fingerprint, rather than retaining a
previous SOCKS route or falling back direct. The marker survives state restore.
Other node IDs and disabling WARP keep their previous behavior. No firewall rule
against a public NAT address is added: that cannot control Cloudflare's egress
allocation. This rejects the observed trace exit; it cannot prove the NAT address
Cloudflare uses for every other destination, force a replacement, or reserve an IP.
Thirteen focused tests and the twenty adjacent profile/online/revocation checks
pass. Node-only source is published on origin/main; panel/runtime manifest remain
1.38.12 unchanged. Owner will configure the private exclusion and run the node
update themselves. Live node blocking and replacement-IP verification are pending
owner execution; no customer node was remotely modified.

## Node 1.5.1 — IPv4-only WARP (2026-11-04)

Owner requested IPv4 instead of the reported IPv6 WARP exit and will execute
the node update themselves. Only the node agent/worker changes; panel remains
installed/published 1.38.12 with the same manifest and runtime checksums.
WARP SOCKS outbounds now use Xray targetStrategy=ForceIPv4 to resolve target
domains before proxying. An inbound-scoped ::/0 block rejects literal IPv6
requests, alongside the existing UDP block. Other proxy/Tor/direct exits are
unchanged. Health uses curl -4 with --socks5 (local IPv4 resolution), validates
the returned address is IPv4 and still requires warp=on/plus. Merely adding
curl -4 with --socks5-hostname would leave remote resolution unconstrained.
Ten focused regressions pass, including IPv6 rejection and non-WARP isolation.
Node-only source release published on origin/main. Node deployment and live WARP IPv4 verification
are owner-run; do not claim them complete from panel reports alone.
Reference: https://xtls.github.io/en/config/outbound.html#outboundobject

## 1.38.12 — per-server managed WARP (2026-11-04)

Servers now has an independent WARP switch, backed by admin/session/POST/CSRF
checks and per-ID settings. Existing authenticated torexit.sync transports only
reported nodes' desired state and bounded WARP health reports. No schema change.
Agent 1.5.0 ships warp-worker.py through the existing installer/update path.
Its background worker installs the official signed Cloudflare package on
supported Debian/Ubuntu, registers and configures local proxy before connect,
then verifies Cloudflare trace through SOCKS. A healthy proxy takes precedence
for selected inbounds only. UDP is blocked. Disable restores prior Tor/file
policy. The shared package/proxy is retained; unmanaged installations are refused.
Initial install retains prior exit; later failures retain the WARP route to avoid
a direct fallback. Persisted desired state survives restart/panel outage.

Existing node agents need a one-time `digitsell-xray update`; the panel cannot
remotely update old agents without node access. No server is enabled by this
release. Automatic setup is only triggered by an administrator's switch.
Validation: eight WARP worker/routing regressions, seven endpoint checks, existing
20 profile/online/revocation checks and PHP lint pass locally. Native Smarty rendering passes. Linux modules pass independently; the combined
suite has a PTY menu timeout, while that menu suite passes in isolation. Real
WARP provisioning has not been triggered on a customer node.
Published source b02496ca2a52442feaf546e6d9133ce5ae2214cb to origin/main;
remote branch and immutable published manifest verified. All 192 committed
runtime checksums match. Native authenticated updater installed 1.38.12 after
verifying the entire installed 1.38.11 baseline against its manifest.
Authenticated live status confirms installed=latest=1.38.12. All 192 installed
runtime hashes match. Live Servers WARP card, default-off bootstrap, anonymous
read denial, invalid-CSRF denial and login health pass. No WARP node selection,
node agent, host route or customer traffic was changed during panel deployment.

## 1.38.10 — prevent repeated combined-variant expansion

The 1.38.9 combined hook expanded shared servers twice: Eloquent hydrate()
and Builder::get() both call Model::newCollection(). A server present in both
source profiles therefore became four entries instead of two, with unwanted
numeric name suffixes. Make expansion idempotent by retaining already marked
source-variant instances unchanged. Legitimate direct/tunnel endpoint variants
remain distinct; no stored selection, address, port, rate or name is edited.

Regression now rebuilds the same collection twice and checks object identity
and exact cardinality. The native serializer fixture asserts the real ORM
returns exactly two variants for a shared split server, across all formats.
Original profiles and access restrictions remain unchanged. A proposed read-only
count using a real administrator subscription token was rejected by automatic
approval review; it was not executed or retried. Synthetic fixtures supply the
cardinality proof without accessing real subscription credentials.
Published source 37d65dcb1d925b59866bec14a0071296bf143040, with remote branch
and immutable manifest verified. Installed only the helper after prior-hash
verification; backup storage/patch/backup-20261031-105424-subprofiles. All 188
installed runtime hashes match the release. Authenticated status confirms
installed=latest=1.38.10; editor/bootstrap/access/login health pass. Source and
combined settings, names/domains/ports/rates and signing secret are unchanged.
The native 28-case matrix now passes exact cardinality as well as content;
seven-format loopback HTTP and denial cases pass. No node restart or customer
subscription-token access was performed. Refresh the combined subscription in
the client to replace the old generated list.

## 1.38.9 — optional automatically combined subscription

Admin Settings -> subscription links now has an opt-in combined-link checkbox
with editable title and description. It is off when absent. Saving remains
admin/POST/CSRF protected and transactional; older saves omitting the combined
field preserve its value. Invalid combined metadata cannot partially save sources.

Profile 3 dynamically includes only enabled source profiles allowed for the
subscriber's server_group. Their selected IDs are intersected with native node
entitlements. No separate server/group list must be maintained. Disabled sources
and subsequent source selection changes are reflected on subscription refresh.
The customer dashboard and admin user editor append the third card through their
existing profile loop, retaining the one shared application download below.

A verified internal signature for slot 3 resolves the token's current group
again before installing a union scope. Server collections expand read-only
clones for each authorized source variant before native serialization. Each
variant keeps its source name/address/billing port, shared credentials, SNI and
transport. Identical variants are deduplicated; conflicting display labels get
stable numeric suffixes for structured-client validity. Stored model attributes,
node APIs and native/unprofiled subscriptions remain unchanged. Managed refresh
URLs retain profile=3 in every supported format. No migration or node restart.
Combined information rows currently use the existing legacy/default row behavior;
the independent row editors for source profiles 1 and 2 are unchanged.

Validation: pure combined access/model tests, source-profile and endpoint suites,
full-quota admission regression, original per-profile model variants, 28 native
serializer cases (source slots and combined, shared billing ports/hostnames and
relay dependencies), native Smarty/customer/admin card checks, and loopback HTTP
for seven formats with wrong-group/disabled/missing-marker denial passed.
Published source 2d5f0999c566ca7a75484bcc19c1e1c4434cfbbd, with origin/main and
immutable manifest verified. Six runtime files installed atomically after prior
hash verification; backup storage/patch/backup-20261031-104244-subprofiles.
All 188 installed runtime hashes match the published manifest. Authenticated
updater confirms installed=latest=1.38.9. The live admin settings editor and
combined bootstrap/default-off state, anonymous denial and login health pass.
Existing source profiles, signing secret, information rows and per-server
name/domain/port/rate settings remained unchanged. The checkbox was left off
for the owner to choose; no customer account or node service was modified.

## Installed and published 1.38.8 — editable information rows per subscription link

Owner requested row-level checkboxes and editable subscription information text
at the bottom of Admin → Servers, then clarified that link 1 and link 2 must
be independently configured. The new final card has two separate master switches
and complete row/template controls, with safe sample previews and documented
dynamic placeholders. One admin/POST/CSRF-protected setting write saves both
validated profile configurations atomically. No schema/agent change is needed.

SubInfo keeps account-specific dynamic values and its existing status conditions.
Configured profile links use their own row settings; unconfigured and unprofiled
links retain legacy behavior. All-off cannot resurrect native English metadata
or Shadowrocket STATUS rows. Real connection entries are retained, including
real endpoints with Total/Expire-like labels. Structured configuration bodies
remain pass-through. No real profile settings, tokens, quota, agent, port or
customer account was modified during preparation.

Pure rendering/settings suites, the headless two-card editor test, native Smarty
and loopback HTTP/native serializer tests passed for both profiles. See
SUB_INFO_ROWS.md for behavior, compatibility and validation. Private staging is
/tmp/digitsell-sub-info-rows-check. Owner explicitly accepted final transfer,
publication and panel installation following the approval block. Source release
5cdbf4e0ac5c8694b1469d0550ef650c9a9f0618 was published to origin/main. Its immutable
manifest and all 188 committed-source hashes were verified. The authenticated
native updater installed 1.38.8; backup: storage/patch/backup-20261031-103702.
All 188 installed hashes match. Authenticated status confirms
installed=latest=1.38.8. The live final Servers card, two-link bootstrap, invalid
template rejection, CSRF/anonymous denial and login health passed. Existing
profile names/domains/ports/rates, signing key and row settings were unchanged;
no row choices were configured for the owner. No node agent, account, traffic
quota or schema was changed. Customers receive future text/checkbox edits after
refreshing their subscription; no backend/node update is required.

## Installed and published 1.38.7 — retain native count for nodes without split enabled

Owner clarified that only nodes with the saved per-profile billing/ports
checkbox enabled should render two online-count rows. The admin aggregate API
now returns enabled native node IDs from current billing settings only (not
history or snapshot readiness). The renderer leaves/restores the native count
for all other nodes, including before the first API response. Stale snapshots
cannot keep split display enabled after the checkbox is cleared. No agent,
presence, quota or migration change is needed.

Endpoint tests and headless Edge using real DataTables passed unchecked/native
counts, checked two-row counts, live enable/disable, paging and stale/zero
behavior. Owner explicitly approved transfer, publication and installation.
Source 6d7683022fb0813bec3290f17257aaccb4ef8272 was published to origin/main;
its immutable manifest and all 185 committed-source checksums were verified.
The authenticated native updater installed 1.38.7; backup:
storage/patch/backup-20261031-070648. All 185 installed checksums match.
Authenticated installed=latest=1.38.7, aggregate API, server editor, authorization
and login health checks passed. No profile settings, node agents, ports, rates,
presence tables or schema were changed by this fix. No agent update is needed
for unchecked nodes to regain their native counter.

## Installed and published 1.38.6 — online accounts split by subscription profile

Owner requested two rows in Admin → Servers → online-users column: profile 1
above profile 2. The existing DataTables count cell is now rendered as two
labelled counts without changing row IDs, filtering, pagination or native
online/accounting/device-limit data. Counts are distinct native account IDs per
actual inbound profile; an account connected through both appears once in each.

Agent 1.4.1 retains profile membership from the same successful Xray observation
before merging IPs for shared device limits. Only allowed IPs are reported, and
the native union snapshot is unchanged. An optional profile payload on node.online
updates new aggregate-only node_profile_online rows in the same transaction as
native presence (migration 031). Empty snapshots clear only that node. Legacy
or inactive-profile reports are explicitly unclassified, rather than guessed
from group access or profile selections. No extra account/IP identifiers leave
the new admin-only aggregate endpoint.

Counts refresh every 15 seconds and expire after 60 seconds, including request
latency. Missing/stale/legacy counts display “—”; known empty profiles show 0.
Tooltip marks partial/unclassified data and identifies each configured link.
On old agents or unsplit ports, actual per-link attribution is unavailable and
requires agent 1.4.1 plus separate profile inbounds. No node agent was upgraded
or production port setting changed by this preparation.

Verification: snapshot/endpoint suites, all 33 Linux agent tests, native MySQL
temporary-table membership/count tests and native Smarty rendering passed.
Headless Edge with the actual panel DataTables libraries passed vertical order,
paging, unknown versus zero, stale expiry and script-error checks. Native server
list contract verified: row.id is numeric; online-users data key is count.
Private test staging: /tmp/digitsell-profile-online-check. Owner confirmed final
transfer/publication and panel installation. Source release
4ca6a9e725c2fda07e060f19177d4f13e0a7c6b7 was published to origin/main; its immutable
manifest and all 185 committed-source hashes were verified. The native updater
installed 1.38.6 and migration 031; backup:
storage/patch/backup-20261031-042136. All 185 installed hashes match.
Authenticated status confirmed installed=latest=1.38.6. Live two-row server-list
markup, private aggregate API, migrations, CSRF and anonymous denial, server-edit
controls and login health passed. Installed-code MySQL/Smarty fixtures passed
using connection-local temporary tables. Customer profile configuration and
signing key were unchanged. Agent 1.4.1 is published; no node agent or core was
restarted or upgraded by this deployment. Real split counts require that running
agent and configured profile ports; older/unsplit observations show “—”.
Final documentation publication was interrupted by automatic approval-review
usage exhaustion; the owner requested continuation to finish that step.

## Installed and published 1.38.5 — separate profile ports and traffic multipliers

Owner approved separate ports while sharing one native server/configuration and
quota. The server editor now adds an opt-in checkbox, port and rate per profile
(suggested rates 1 and 4). No port or multiplier is activated automatically.
Activation requires a recent standalone agent 1.4.0 capability heartbeat and
rejects equal/out-of-range or agent-reserved ports. While enabled, legacy
port/listening-port/rate controls are hidden but their values are retained.

Agent 1.4.0 builds two inbounds using the same account credential, certificates,
transport, relay and exit settings. Counter labels distinguish profile/revision;
block/exit/relay rules expand to both ports and online IP limits merge both by
the native account. A rate or port change rebuilds Xray once and reconnects its
users; names/domains alone do not. External firewall/tunnel forwarding remains
the owner's configuration. Other machines were previously elected for the
owner's own updates; publishing this agent does not claim deployment there.

New authenticated node.profileconfig and node.profiletraffic actions use the
existing node API key. Billing revisions are immutable settings snapshots.
Profile batches have durable IDs, retry on failure, and are acknowledged only
after a transaction records replay protection, atomic shared-quota increments,
native weighted traffic logs and raw node bandwidth. Migration 030 adds
profile_traffic_batch; existing native traffic controllers now use atomic
increments so legacy reports cannot overwrite a concurrent profile debit.

Validation: local billing/endpoint/scope/native-model suites passed; all 31 Linux
agent/menu tests passed as root. MySQL temporary-table fixtures passed exact
1x/4x quota, replay deduplication, old-revision rates, and both actual native
controller/schema paths. Native baseline/profile port serializer matrix passed
72 supported Trojan/VLESS direct/relay cases across seven formats; four native
protocol/relay/format combinations are already omitted by the original baseline.
Tests and source staged privately in /tmp/digitsell-profile-billing-check.
Owner explicitly authorized final transfer, publication and panel installation
following the automatic approval rejection. Source release:
dca5b417abc23fd269f67918912d2014e5e984a4, published to origin/main. The immutable
manifest and all 184 committed-source checksums were verified. The authenticated
native updater installed 1.38.5 and migration 030; backup:
storage/patch/backup-20261031-015701. All 184 installed checksums match.
Authenticated updater confirms installed=latest=1.38.5. Live editor port/rate
controls, migration presence, bootstrap, invalid-CSRF denial, unauthenticated
denial and login health passed. Both native billing controller/schema fixtures
and both VLESS relay profile-port fixtures passed against actually installed
code using connection-local temporary tables.
No production profile port/rate configuration or node agent was changed. Agent
1.4.0 is published with this source; install it on the intended machines before
enabling their two ports/rates. Remaining-node updates follow the owner's prior
self-update choice. No node/core restart was performed by this deployment.
See PROFILE_BILLING.md for
activation, accounting, tests and safe rollback/draining requirements.

## Installed and published 1.38.4 — per-profile server names and hostnames

Owner authorized installation on 2026-10-30 and then requested separate server
names so direct/tunnel entries can be distinguished. Every native server edit
page now includes two subscription-profile groups, each with its own display
name and connection hostname, labeled with the configured profile title. The
original address row is hidden; its native input is kept for compatibility with
the encoded save handler. The original name is labeled “نام سرور در پنل”.
Unconfigured hostname inputs start with the existing address; suggested names
append the profile title. All four visible fields are required and saved using
the block's own button. The shared server-save remains independent.

A verified profile request applies that profile's name/address through two
accessors on the native Server model. Both links may contain the same node and
retain its UUID/password, SNI, TLS, transport, port and relay dependency. Legacy
or missing overrides retain the stored native values. Names/domains are stored
per server in existing settings and saved together in one transaction, with
admin/CSRF, server existence, hostname and UTF-8 validation. No schema change,
node restart or production domain/profile selection was performed.

Validation passed: local scopes/endpoints/model tests, both names and empty
fallbacks, four native protocol item constructors and relays, 156 supported
native serializer cases across baseline/both profiles and seven formats, plus
loopback HTTP name/domain separation and disabled/wrong-group/missing-marker
denials. Four protocol/relay/format combinations are omitted by the original
native baseline and are not claimed as newly supported. VMess, Shadowrocket
VLESS and SS assertions decode the extra URI base64 layer. Synthetic database
fixtures are connection-local temporary tables; customer rows stay untouched.

Source release: aaf73382ec8c8c056549ecab9534c32f75037fa8, published to origin/main.
The immutable manifest and all 183 committed-source checksums were verified.
Installation used the authenticated native updater; backup:
storage/patch/backup-20261030-224735. All 183 installed checksums match the
published manifest. Authenticated updater reports installed=latest=1.38.4;
server 25 edit renders both name/domain groups and hides the original address.
Live bootstrap, CSRF denial, unauthenticated denial and login health passed;
customer profile definitions, signing secret and per-server mappings were
unchanged. Deployment/test scratch stays private in
/tmp/digitsell-server-domains-check. No service or node restart was performed.

## 1.38.3 — restore native node capacity during connection incident

Emergency compatibility rollback: 1.38.2 began forwarding global online-IP
occupancy to XMPlus/XMPlusNew agents. The agent subtracts that count from the
node quota and drops account admission entirely on a new node at full quota.
This cannot distinguish a new device from an existing public IP switching nodes.
Reproduced: quota=2, global=2, local=0 produces no client; local=1 produces
capacity=1. Live Turkey logs also showed a two-IP account being constrained to
one local IP. This is a confirmed connection-failure mechanism, not proof of
every reported latency symptom.

Restore the native ipcount=0 API contract, preserving configured iplimit,
existing global over-limit eligibility, expiry, traffic, subscriber groups,
profile links and per-node authoritative presence. No customer account changes
or node/core restarts are required; normal API refresh removes reduced local
quotas. This temporarily forgoes the added cross-node residual allocation and
may again permit aggregate occupancy above a plan limit between polling cycles.
A future global solution must recognize source-IP membership rather than evict
whole accounts based on occupancy alone. Do not re-enable count-only allocation.

Diagnostics: real configs in both profiles exactly matched native link entries
for both reported accounts; all six endpoints accepted TCP and verified TLS
from the panel. Turkey has no request-count cap, no listen drops/overflow and
no recent agent/core restart. TLS handshake timeouts were also observed but
cannot be attributed to this quota regression or a particular customer.
Regression: both API suites cover stable full-quota admission, intact per-node
limits, existing over-limit exclusion, unlimited accounts and stable caching.
Published source: 772a1e94275bfe6ed25ab7e7b258575a0dbd9c40, verified against
origin/main and the immutable raw manifest. Two controller files installed
atomically after checking their prior hashes; backup:
storage/patch/backup-20261030-131142-subprofiles. Native PHP regression passed
against installed files. Authenticated updater reports installed=latest=1.38.3;
profile settings unchanged. From the Turkey machine, both live subscriptions
APIs returned ipcount=0 for all 339 accounts, including all reported accounts.
No node/core restart was performed. End-user latency recovery remains unconfirmed.

## 1.38.2 — online presence and global IP count propagation

Approved follow-up (agent 1.3.2): old authenticated
TCP sessions survive HandlerService account replacement. Targeted recovery for
the two reported accounts cleared their old sessions without restarting other
users. Agent fix detects UUID/password rotation even when IP admission masks the
new client and collects usage before one Xray restart per changed batch. The
restart briefly reconnects all users in that Xray process; the owner explicitly
approved activation and one-time Xray cleanup on 2026-10-29. Startup now restores
this node's own online-IP share before admission, preventing full-quota users
being evicted merely by an agent restart. All 24 node tests pass. Owner will
update the other machines personally. Published agent source: 87226aa. Turkey
is running agent 1.3.2 with healthy S3/S5 services; the approved one-time core
restart completed, and credential-revocation restarts were observed in the live
log. The full native panel updater applied 1.38.2 from published source, backup
storage/patch/backup-20261030-003519 (server-generated name). Authenticated status
confirms installed=latest=1.38.2, uptodate=true; GET /login returns 200. Other
machines were not restarted by this chat after the owner elected to handle them.
See ONLINE_PRESENCE.md.

2026-10-29 online-presence hotfix: native ingestion now scopes membership to
user + IP + server instead of letting a heartbeat move a shared-IP row between
countries. Authenticated node.online snapshots clear only the reporting node,
including on empty reports. Agent 1.3.1 reports presence independently at 15 s
and never refreshes cached users after a stats API failure. See
[ONLINE_PRESENCE.md](ONLINE_PRESENCE.md) for deployment, rollback and tests.

XMPlus and XMPlusNew subscription APIs now return the calculated active global IP count instead of constant zero. This restores the existing node-agent contract for remaining device capacity across nodes. Existing expiry, traffic, group, verification and over-limit admission rules are unchanged. Dashboard continues reporting distinct observed IPs; IPs are not physical device identities. Polling and node enforcement still apply, so this is not an atomic connection reservation system.

Regression: tools/ip-limit-api-test.php passes for both shipped controllers (empty, partially occupied, full, over-limit and unlimited accounts, plus count-sensitive response caching). The online snapshot PHP suite and all 24 Python tests pass. The online-presence hotfix is deployed on the panel and Turkey agent; its real disconnect test passed. The full 1.38.2 package, including global IP counts, has now been installed through the native updater and verified against the published version. Publication authorized by the owner on 2026-10-29.

# Handoff â€” Digitsell XMPlus panel patch

Installed and published 2026-10-28: **1.38.1** layout follow-up: dashboard subscription titles and multiline
descriptions now sit inside their respective link cards. Both cards are adjacent;
the connection heading, application download/help actions and how-to render once
per app. Native Smarty/DOM regression verifies title-description order, adjacent
cards, no download inside either card, one shared download below both, correct
profile copy/import URLs, disabled/group scoping and legacy behavior. Only the
dashboard template changes at runtime; profile settings and access are unchanged.
Live customer dashboard verification passed for the two titled/described cards
and single download below them. The updater reports installed=latest=1.38.1.
Backup: storage/patch/backup-20261028-200011-subprofiles.

Installed 2026-10-28: **1.38.0**, two independently configurable subscription
links with editable titles and multiline descriptions, subscriber-group and
server-ID selection, per-profile customer/admin copy/import blocks and signed
native-query filtering. Relay transport lookups stay private; managed refresh
URLs retain their profile. Unconfigured installations keep the old link.
The owner explicitly approved server transfer/testing/installation after the
initial automatic approval rejection. Local suites, native baseline/both-profile
serializer matrix (URI, Shadowrocket, Surfboard, Stash, Clash, Meta, sing-box),
loopback HTTP filtering/denial tests and native Smarty rendering passed. Live
admin settings rendering, real auth/CSRF/validation and invalid-token denial
passed. No production profile/group/server selection was changed; the owner
must configure the new Settings → لینک‌های اتصال card. No migrations.
Backup: storage/patch/backup-20261028-193347-subprofiles. Installed metadata and
rollback pointer updated. Publication follow-up: this release includes the
complete source, manifest and version for the updater repository. AGENTS.md now
requires publication plus matching live installed/latest status before any
future release is reported complete. Live authenticated updater verification
confirmed installed=latest=1.38.0 after publication. See SUBSCRIPTION_PROFILES.md.

Living document. **Update it after every change**, alongside the release it
describes.

2026-10-27 node-selection follow-up: Add now reads the source XMPlus YAML even
when agent.json already exists. Discovery checks the remembered source_config,
standard XMPlus/root paths and the current directory; --from selects a custom
file. Imports record source_config for subsequent additions. Display labels mark
installed, YAML and newly configured nodes alongside all other panel nodes.
Enter defaults to the installed/YAML ID union; Enter confirms additions, q cancels.
New YAML nodes retain API credentials, certificate/key paths (relative to YAML
when needed) and enabled fallbacks; existing node objects are never overwritten.
The installer now always includes PyYAML, also during updates. No customer
configuration or credentials were copied into the repository. Validation: all
13 Linux tests pass, including a synthetic multi-node YAML fixture added through
the actual CLI with two blank answers, real agent parsing, certificate references,
private backup, single agent restart and firewall handling. Bash syntax passed.

2026-10-27 follow-up: menu Install and dxray install now use --reuse-config,
preferring installed agent.json and otherwise discovering XMPlus YAML (both
extensions under /etc/XMPlus, /usr/local/XMPlus, /root or the working directory).
Only a missing configuration enters guided setup; explicit menu 17 / dxray setup
retains the reconfiguration wizard. Explicit --from supports custom YAML paths.
YAML certificate/key references resolve relative to that file and fail clearly
if missing instead of being silently dropped. Existing node configuration is
retained when an old XMPlus YAML also exists.
Validation: all eleven Linux tests pass, including agent/YAML discovery
precedence, missing-config setup fallback, relative certificate paths and an
explicit error for a missing referenced private key. Bash syntax passed.

2026-10-27: Xray standalone installer now opens a management menu by default,
including on installations with an old dxray command. The bootstrap fetches the
current CLI and node manager; explicit installer flags retain their old behavior.
Installed dxray defaults to the same menu. Add/remove membership is separate from
binary installation, preserves existing per-node objects, checks additions against
the panel and port conflicts, confirms changes, writes private atomic config and
backup files, detects concurrent edits and rolls back if restarting the agent
fails. Removal affects this machine only and cannot leave an empty node list.
Menu offers lifecycle, status, recent/live logs, diagnostics, update, configuration
and confirmed uninstall with keep-config/restore-XMPlus options. No panel release
version change: these standalone node files are fetched directly from main.
Validation: nine Linux unittest cases passed under WSL, including PTY tests for
the /dev/fd process-substitution entry point, cancellation of stop/uninstall,
headless-menu refusal, real agent parsing, per-node credential/override retention,
port conflict and last-node guards, private backups, rollback and concurrent-edit
detection. Bash syntax and git diff whitespace checks passed. The node server was
unreachable by SSH during this change; no production configuration was modified.

> This repository is **public**. No password, token, connection string or
> customer data belongs in any file here. Server and database credentials are
> held by the owner and passed in the working session only.

2026-10-26: owner confirmed the 1.37.1 save fix works. Repository synchronized
with upstream 1.34.0 before publication, preserving its existing features.
Deployment scratch files are excluded from Git.

Installed 2026-10-26: **1.37.1**, filter all balance-edit/CSRF metadata out of the
native user-save body. Full browser payload regression now verifies successful
saving and unchanged user token. The reported failed wallet edit was rolled
back; no actual balance was modified by the agent. See
[ADMIN_USER_BALANCES.md](ADMIN_USER_BALANCES.md).

Installed 2026-10-26: **1.37.0**, separate editable usage-wallet and total
commission fields on Admin → Users → Edit. Native profile saving and balance
adjustments are atomic, source-isolated, primary-admin-only for money, audited
and guarded against stale snapshots/retries. Migration 029, native integration
tests and live read-only health passed. No real balance changed. Details:
[ADMIN_USER_BALANCES.md](ADMIN_USER_BALANCES.md).

Installed 2026-10-26: **1.36.3** separates legacy `user.money` commission from
the usage wallet in both payment-source quotes and reservations. Both source
checkboxes remain visible; zero balances are disabled (1.36.2). Source isolation
and exact-source refunds tested, including read-only checks on the named test
account. No balance migration. See [CHECKOUT_FUNDS.md](CHECKOUT_FUNDS.md).

Installed 2026-10-26: **1.36.1**, explicit optional wallet/commission funding on
the payment page, transactional reservations, native gateway remainder and
exact-source cancellation refunds. Includes the immediate Smarty literal fix
for the commission shim; package page verified in browser. Architecture, backup,
validation and operational limits: [CHECKOUT_FUNDS.md](CHECKOUT_FUNDS.md).

2026-10-26 operational reconciliation: with explicit owner approval, the
principal of one paid service invoice was credited to its owner's usage wallet.
The invoice/order/payment records were retained. Wallet balance and charged
total changed atomically with a `charge` ledger entry using the native `order:`
reference to prevent duplicate credit; gateway fees and bonuses were excluded.
The private before-state backup is under `/root/digitsell-invoice-credit-*`.
This was a one-time correction; future service invoices still collect fees for
services and do not automatically charge wallets.

Installed checkout repair 2026-10-26: **1.35.2** fixes cold-request database and
translation initialization and keeps checkout JSON clean. Regression starts
without a preloaded console; native gateway page verified for the affected
invoice. See [INVOICES.md](INVOICES.md).

Installed repair 2026-10-26: **1.35.1** restores invoice dispatch removed by an
upstream update and guards against incompatible archives. Customer/plan/period
dropdowns verified in the user's browser; see [INVOICES.md](INVOICES.md).

Installed 2026-10-26: **1.35.0**, admin-issued service/subscription/renewal invoices,
customer alerts, existing email/Telegram channels and native gateway checkout.
Scoped installation over live 1.34.0, preserving reservations/card-to-card;
migration 027 and full database/file backup. Live invoice API health passed.
Usage, architecture, validation, backup and installation: [INVOICES.md](INVOICES.md).
Invoice installation ownership repaired the same day: eight affected files now
www:www/0644; updater write access verified as the PHP-FPM worker.

> This repository is **public**. No password, token, connection string or
> customer data belongs in any file here. Server and database credentials are
> held by the owner and passed in the working session only.

Last updated: 2026-10-24 Â· installed version **1.9.2** Â· latest release **1.32.2** Â· repo
<https://github.com/m0000hamad/xmplus-digitsell-patch>

---

## 1. What this is

`panel.example.com` is an **XMPlus** proxy-subscription panel. This repository
holds every customisation made to it, plus an updater that lets the owner apply
new releases from inside the admin panel instead of over SSH.

Local clone: `E:\Ai-Folder\digitsell` (moved here from a temp directory on
2026-09-06 so it survives between sessions).

## 2. The constraint everything else follows from

The install is **ionCube encoded**. These cannot be read or changed:

- `app/Http/Controllers/**`, `routes/**`, middleware, `app/Services/**`
- `app/Helpers/**`, `public/index.php`, `bootstrap/**`

These are plain source and are what the patch edits:

- `app/Http/Models/**`, `app/Jobs/**`, `app/Console/Commands/**`
- `view/**` (Smarty 3), `localization/*.php`, `bin/*.php`

**Consequences that bite constantly:**

- **No new HTTP route can be added.** The updater exists only because nginx
  passes any `.php` under `public/` straight to php-fpm, so a standalone file
  works as an endpoint.
- Whatever an encoded controller passes to a template is all a template gets.
  Several requests have had to be scoped down for this reason â€” see Â§7.

## 3. Repository shape

```
patch/          mirrors the panel's own directory layout; copied in verbatim
migrations/     idempotent PDO migrations, run once each, in filename order
tools/          build_manifest.php â€” regenerates manifest.json
install.php     first-time install, run once from the server shell
manifest.json   version, per-file SHA-256, migration list
VERSION         the version manifest.json was last built with
NOTES.txt       release notes; the builder copies them into the manifest
HANDOFF.md      this file
```

### Releasing

```bash
# edit files under patch/
php tools/build_manifest.php 1.4.3 --notes="what changed"
git commit -am "release 1.4.3 â€” ..."
git push
```

> **A release must land on `main`.** The updater reads the commit `main` points
> at, and only that (see Â§4). Work committed to a side branch â€” a worktree
> branch like `kilo/...`, a `claude/...` branch, any PR branch â€” is **invisible
> to the panel** until it is merged into `main` and `main` is pushed. Push the
> release to `main` (or merge the branch into `main` with a fast-forward and
> push), and confirm `git branch -r --contains <commit>` lists `origin/main`.
> The updater's `DEFAULT_BRANCH` is `main` (`patch/public/xmplus-patch.php`);
> only a `patch_branch` setting on the server could point it elsewhere.

**1.24.0 got this wrong once.** The plan-reservation release was committed and
pushed to the worktree branch `kilo/add-plan-reservation-capability`, so
Settings â†’ Patch updates saw nothing to update. Fixed by fast-forwarding
`main` to that commit and pushing `main`; `origin/main` and the release commit
are the same tree. If a release seems to have "not arrived" in the panel, check
this first: `git log --oneline origin/main..HEAD`.

**Pick one path, not both.** Either push the release straight to `main`, or
open a PR from the branch and merge it into `main` â€” do not do both. Once `main`
already holds every commit of the branch (`git log --oneline origin/main..HEAD`
is empty), GitHub refuses the PR with *"No commits between main and â€¦"*: there
is nothing left to merge. An empty PR like that is not an error to fix; the
release is simply already on `main`.

The manifest **must** be rebuilt after any change under `patch/`, or the
updater refuses the release. That is the safe failure, but still a failure.

On Windows the clone needs `core.autocrlf=false` (already set here) and the repo
carries `.gitattributes` with `* -text`: the manifest hashes exact bytes, and a
line-ending rewrite makes a correct release fail its own checksum.

## 4. The in-panel updater

`patch/public/xmplus-patch.php`, reached at `/xmplus-patch.php`. Admin UI is
**Settings â†’ Ø¨Ù‡â€ŒØ±ÙˆØ²Ø±Ø³Ø§Ù†ÛŒ Ù¾Ú†** (`patch/view/admin/settings/patchsettings.tpl`).

Flow: ask the GitHub API which commit `main` points at â†’ read `manifest.json`
**at that SHA** â†’ download the archive **at that SHA** â†’ verify every file's
SHA-256 â†’ back up what it replaces into `storage/patch/backup-<stamp>/` â†’ copy â†’
run new migrations â†’ clear `storage/smarty/compile` â†’ record the version.

Refuses: a request without an admin session; without the CSRF token that
`?do=status` issues; a manifest naming a path outside `app/ bin/ localization/
view/ public/xmplus-patch.php`; any path containing `..`; any checksum mismatch.

Auth is checked twice â€” the session must claim `is_admin`, **and** the account's
`role` is re-read from the database. A session with a forged `is_admin` is
refused.

**It does not protect against a compromised repository.** Anyone who can push
here can run code on the server as the web user. Keep write access tight.

**1.4.4 was deployed by hand over SSH**, not through the updater: the manifest
files were diffed against live, the seven changed files copied in (backup in
`storage/patch/backup-manual-20260908-181913/`), `storage/smarty/compile`
cleared, and the `patch_version` setting bumped to 1.4.4. 1.4.3 had already been
applied through the panel. Live, repo and manifest are in sync at 1.4.4.

## 5. Environment facts worth knowing before touching anything

| Thing | Value |
|---|---|
| Panel root | `/www/wwwroot/p.digitsell-shop.ir` |
| Web user | `www` |
| PHP | 7.4 Â· MySQL 5.7 Â· nginx via aaPanel |
| Session cookie | **`xmplus`**, not `PHPSESSID` |
| Session store | files in `/tmp/sess_*`, owner `www` |
| DB config | `config/config.php`, `$DB` array |
| Public hostname | `p.digitsell-shop.ir` â€” **behind an Iranian CDN** |
| Direct hostname | `my.digitsell-shop.ir` â€” resolves straight to the origin |
| Backups | hourly encrypted zips in `storage/backup/`, password in the `backuppass` setting |

### Traps that have each cost an outage

- **nginx eats 404 and 502.** The vhost sets `error_page` to files that do not
  exist, so those responses are handed to `index.php` and the caller gets the
  panel's HTML 404. The updater answers **200 with `ok:false`** for every
  failure; only 403 and 405 pass through.
- **`display_errors` is on.** One warning printed before JSON breaks the whole
  response. The updater disables it for itself.
- **Whoops turns every `E_NOTICE` into a fatal.** An undefined index takes the
  page down.
- **PDO returns numeric columns as strings.** `=== 0` never matches `"0"`. This
  put the dashboard behind a Whoops page for 2518 zero-quota accounts. Cast
  before comparing, and distrust `===` against numbers anywhere in this codebase.
- **Ownership comes from the app directory, not from a file in it.**
  `public/index.php` is `root:root` while the directories are `www:www`.
- **Never delete rows by a name pattern.** MySQL's collation here is
  case-insensitive; a `LIKE 'zz_%'` cleanup deleted a real customer. Delete test
  data by the exact ids you created.
- **Never edit a file with an inline `sed`/`php -r` regex over SSH.** Quoting
  passes through several shells and mangled a Persian localization file, taking
  the site down. Upload a script and run it.
- **Never leave a `.bak` file inside the app.** The admin settings page scans
  `localization/` and treats any file there as a locale.
- **Smarty:** `{literal}` around CSS/JS with braces; `{}` in JS is read as a tag;
  a `{literal}` region cannot straddle `</script>`; escaping is **off**, so
  anything user-authored must be escaped in PHP.

### Dark mode â€” the single most load-bearing detail

`hs.theme-appearance.js` swaps stylesheet `<link>` elements and **never marks
the document**, so `html[data-hs-appearance="dark"]` matches nothing. A mirror
script in `patch/view/user/layout/header.tpl` stamps the resolved theme on
`<html data-hs-theme>`, and **every dark rule in this patch keys off that**.

Do not reuse the name `data-hs-appearance` on `<html>` â€” the theme script
queries that attribute to find its stylesheet nodes, and theme switching breaks.

## 6. What the patch changes, by area

| Area | Summary |
|---|---|
| Dashboard | Usage chart on ApexCharts (day/week/month/year, per server, up/down/total); subscription card, balance and IP tiles; apps card as a guided flow; Telegram link row |
| Servers | QR and copy as real buttons; per-protocol colours; config link as text |
| Tickets | Paragraphs survive, links clickable, Telegram-style sides, stickers, staff signature; **stored XSS closed** |
| Affiliate | Invite tab and commission tab; per-referral earnings; withdrawal form with card and IBAN; written cash-out rules |
| Commission | Automatic payout, popup, ledger, cash/credit routing |
| Invites | Dashboard invite popup in three stages with an "assistant" quoting the visitor's own numbers; ready-to-send invite message with share buttons on the affiliate page; friends-only note. Released in 1.8.0 â€” see below |
| Telegram channel gift | One-time weighted gift for new channel members (GB on a running plan, a free plan otherwise), `TgJoinJob`. Released in 1.8.0 â€” see below |
| Purchase flow | Plans, plan detail, checkout and orders redesigned; a verdict popup states the result and survives the redirect |
| Admin dashboard | Rebuilt on ApexCharts from one read-only call, `xmplus-patch.php?do=dashboard.overview` (`app/Patch/Dashboard.php`): KPI cards with sparklines and deltas, daily revenue by kind, 12-month trend (Solar Hijri months for fa_IR), sales mix and gateways, top plans, weekday x hour heatmap, user status, 14-day expiry pipeline, sign-ups, traffic by day and server, node table, latest paid orders, and a system health card (DB, nodes, cron locks, trafficlog freshness, 24h paid rate, disk, load, cache dir, unapplied time orders, patch version). Released in 1.7.0 |
| Invoice | A real document with seller, buyer, line item and totals; prints on one sheet; readable on a phone |
| Settings (user) | Gradient hero, glass section rail with a colour per section and the current one lit, cards carrying that accent; notification rows became switches; 2FA dialog restyled; every input id, button class and section anchor kept so the encoded controller and page JS are untouched |
| Notices | User timeline shows the title and reads as coloured cards; latest-notice popup restyled with a labelled dismiss switch; admin add/edit got RTL Persian TinyMCE, one-click snippets and a live user-popup preview |
| Time plans | A third plan type selling days only â€” see the section below |
| Card to card | A manual payment method the encoded gateway list cannot hold: several receiving cards, each with its own cap, rotating automatically; a transfer form on the checkout; approval on the site or from the Telegram message; automatic package grant and a confirmation banner. Off until switched on - see the section below |
| Reserved plans | Buy a subscription now, have it start later (after the current plan ends, or on a chosen date) â€” see the section below |
| Menu | Labelled glass toggle, per-item colours, current page marked, works on phones |
| Themes | Dark mode fixed panel-wide (see above) |
| Gift cards | Redeem dialog redesigned, Telegram notice on redemption (1.8.9) - see below |
| Sign-in page | `view/auth/login.tpl` redesigned (1.8.6) â€” see below |
| Sign-up page | `view/auth/register.tpl` in the sign-in page's design (1.9.1) â€” see below |

### Time plans â€” how days are sold without touching the order pipeline

A time plan is **not** a new package type. It is an ordinary topup package
(`package.type = 1`, `bandwidth = 0`) whose `order_note` carries a marker, a
field nothing renders for type 1:

```json
{"timeplan":{"v":1,"mode":"fixed","days":7,"applies_to":[2,3]}}
{"timeplan":{"v":1,"mode":"perday","price_per_day":150000,"min_days":1,"max_days":60,"applies_to":[]}}
{"timeplan":{"v":1,"mode":"minted","days":12,"parent":41,"created":1789537529,"applies_to":[]}}
```

That keeps checkout â€” coupon, gateway, invoice, order history â€” inside the
panel's own encoded code: the browser posts `plan: "topup"` with the package id
to `/portal/order/create`, exactly as "add data" does. `applies_to` empty means
every plan. A `perday` row is a parent and is never bought directly; picking N
days calls `timeplan.mint`, which finds or creates a `minted` row priced at
N Ã— the daily rate, so the row count is bounded by `max_days`. Unsold minted
rows are switched off after a day and switched back on if the same N comes up.

Nothing in the paid path knows about days, so `bin/timeplans.php`
(`app/Jobs/TimePlanJob.php`, scheduled every minute from `TaskCommand`) grants
them. `timeplan_log.orderid` is UNIQUE and is claimed **before** the expiry is
moved, so a grant happens exactly once even if two runs overlap.

**A minted row is not a plan and must never be edited as one.** It is priced
for the exact day count it was made for, and the pay page
(`view/user/pay/cycle.tpl`) and order history read the name from it, so it
cannot be deleted once an order points at it either. The plans list hides these
rows client-side (`timeplanHideGenerated()` in `timeplanjs.tpl`, re-run on every
DataTable draw), the edit page refuses to save one, and `timeplanAdminSave()`
refuses server-side as well. Before that guard existed, opening one and saving
turned it into a priceless `fixed` plan.

Each plan carries two limits, `max_buys` and `max_total` (days), zero meaning
none. They are counted per subscription: `timeplanUsage()` sums `timeplan_log`
since the user's last paid `packagetype = 2` order, so renewing resets the
allowance. A minted row counts against its parent. `timeplan.options` drops a
plan with nothing left and narrows a per-day plan's range to what remains;
`timeplan.mint` checks again, because the browser is not to be trusted.

Watch out for these:

- **`UserJob` zeroes `transfer_enable` the moment a plan expires.** Buying days
  in the grace window afterwards would otherwise return a working account with
  no data. `UserJob` now writes the remaining traffic to `timeplan_snapshot`
  before wiping, and the grant restores it â€” only when the snapshot's
  `expire_in` still equals the user's, so old traffic can never come back.
- **A paid order is `orders.status = 1`.** `orders.state` is 0 on essentially
  every row; `Package::period_sales()`, which filters `state = 1`, counts
  nothing. Do not copy it.
- **`Package::topupList()` filters the marker out**, or time plans would show up
  inside the "add data" modal.
- The admin and user endpoints are in `app/Patch/TimePlan.php`, dispatched from
  `public/xmplus-patch.php` **before** its blanket `requireAdmin()`, because the
  buying half answers ordinary users. It has its own CSRF token,
  `$_SESSION['timeplan_csrf']`, and re-checks eligibility server-side.
- Visibility is two settings, `timeplan_visible_days` (7) and
  `timeplan_grace_hours` (24), edited in the time plan form and read by
  `User::timePlanVisible()`.
- If `/portal/order/create` ever refuses a zero-gigabyte package, set the
  `timeplan_bandwidth` setting to `0.01`; the endpoint reads it when writing the
  package row.
- Smarty's `{$x = ...}` assignment rejects ternaries â€” `edit.tpl` uses `{if}`
  blocks to unpack the marker.

### Limiting a traffic top-up to certain plans

Same idea, different storage. A top-up is saved through the encoded
`/admin/plan/save`, which rewrites `order_note` on every save, so the marker
trick would be wiped. The scope lives in one settings row instead:

    timeplan_topup_scope = {"7":[18,19],"8":[]}

package id â†’ the subscription packages it is offered on; missing or empty means
everyone, which is what every pre-existing top-up is. The page writes it with
`timeplan.topupscope` right after the encoded save returns, identifying a brand
new package by name because that save does not report the id.

`Package::topupList()` and `topupAllowed()` do the filtering, and
`Package::scopeViewer()` deliberately returns null for staff â€” the admin pages
list top-ups too and must keep seeing all of them.

### Two scoping dimensions, not one

Both a time plan and a top-up can be limited by **subscription plan** and by
**server group**, independently. Each list is open when empty, and both have to
pass. The group is matched against `user.server_group` â€” not `user.user_group`,
which is the staff permission role and has nothing to do with this.

A time plan keeps `groups` in its marker next to `applies_to`. A top-up cannot,
for the reason above, so it gets a second settings row alongside the first:

    timeplan_topup_groups = {"7":[3,8]}

Both rows are written by the same `timeplan.topupscope` call.

### Reserved plans â€” buy now, start later

A customer can reserve a subscription plan at checkout: the money is paid
today and the plan starts later, either **after the current plan ends** or on a
**chosen date**. Same trick as the time plans: the panel's checkout and the code
that applies a subscription are encoded, so a reserved plan is sold as an
ordinary traffic top-up (`type = 1`, `bandwidth = 0`) whose `order_note` carries
a marker, and the subscription is started afterwards by `bin/reserve.php`.

```json
{"planreserve":{"v":1,"plan":41,"cycle":"month","days":30}}
```

- One package row per `(plan, cycle)`, named `Ø±Ø²Ø±Ùˆ <plan> - <cycle>`, priced at
  the plan's price for that cycle as it stands at mint time (a running
  promotion's discounted price included). It is hidden from the customer's
  "add data" list (`Package::topupList()` drops `RESERVE_MARKER`) and from the
  admin plan list (added to `generated` in `TimePlan.php`).
- `plan_reserve` (migration 021) holds the reservation: the buyer, the plan and
  cycle, the plan's numbers (so it survives the plan being edited or switched
  off), the mode and date, and the state â€” `0` prepared/unpaid, `1` paid and
  waiting, `2` started, `3` cancelled.
- `app/Jobs/ReserveJob.php` (`bin/reserve.php`, scheduled every minute from
  `TaskCommand`) links each paid reserve order to its reservation (rebuilding it
  from the marker if the intent is gone), then starts the subscription once the
  current plan has ended **and** the chosen date has come â€” the "replace when
  the current plan ends" rule the owner chose. Starting is the same fresh-plan
  write `TgJoinJob` uses (`packageid`, `plan`, `server_group`, `iplimit`,
  `speedlimit`, `transfer_enable = bandwidth * GiB`, `u = d = used = 0`,
  `expire_in = now + days`), and the reserve order is turned into the
  subscription order it really was (`packagetype = 2`, `plan`, `plan_expire`,
  `expire`), leaving `pay_date` where the money changed hands.
- A conditional `UPDATE ... WHERE status = 1` claims each activation, so two
  overlapping runs can never start the same plan twice.
- **Only one reservation per customer.** Cancel (before it starts) refunds the
  full amount into `user.money` â€” the payment is not reversed, it becomes store
  credit, which is what the owner asked for. The reservation row is claimed
  first, so a second request can never refund twice. An unpaid check-out older
  than an hour is dropped, and an unpaid intent never blocks a fresh one.
- The user half answers ordinary users and therefore rides the `reserve.*`
  dispatch in `public/xmplus-patch.php` **before** the blanket `requireAdmin()`;
  it has its own CSRF token, `$_SESSION['reserve_csrf']`, handed out by
  `reserve.mine`. `reserve.prepare` re-checks everything server-side.
- Visibility and the date horizon are two settings, `reserve_enabled` (1) and
  `reserve_max_days` (365), edited in Settings â†’ Plan reservations and read by
  `User::reserveFeatureOn()`. `User::planReserveWaiting()` draws the dashboard
  card (`view/user/dashboard/reservecard.tpl`, included from `subsciption.tpl`):
  plan, cycle, days, quota, when it starts, amount paid, cancel.
- **A reservation announces itself in three places, at both moments** â€” when it
  is taken and when it starts. The dashboard half is the `reserve_notice` table
  (migration 022): `view/user/layout/reservebanner.tpl`, included from
  `usermenu.tpl` right after the wallet banner, draws the unseen rows on every
  customer page and its close button posts `reserve.ack`. The other two are
  Telegram and e-mail, sent by `ReserveJob` through the panel's own bot and
  `Queue`. The unique key on `reserve_notice.ref` is the guard for all three, so
  nothing is sent twice.
- `User::planReserveWaiting()` first calls `ReserveJob::linkForUser()` (once per
  account per request), so a just-paid reservation is linked on the first page
  load after the gateway rather than waiting for the cron â€” the card and the
  banner are there the moment the customer is back.
- The plan page (`view/user/plan/plan-details.tpl`) gained a "Ø±Ø²Ø±Ùˆ Ù¾Ù„Ù†" card;
  when it is on, Checkout calls `reserve.prepare` and then posts the minted row
  to `/portal/order/create` with `plan: "topup"`, exactly as the "add data"
  flow does.
- The reserve order sends **`disableactive: 1`**, and that is deliberate. The
  encoded checkout refuses *any* order while the account has a running plan
  unless this flag is set â€” that is the "Ø§Ø´ØªØ±Ø§Ú© ÙØ¹Ø§Ù„ Ø¯Ø§Ø±ÛŒØ¯" (you have an active
  subscription) it answers with otherwise. For a `type 1` top-up the flag is
  ignored, so nothing is cancelled; every customer top-up flow on the panel
  sends it too ("add data" `dashboard.tpl:751`, "add time" `dashboard.tpl:971`,
  wallet charge `wallet.tpl:794`). Sending `0` here is the bug the 1.24.1 fix
  undid: reserving was impossible while a subscription was running. The
  customer's own "cancel my plan" switch is only *hidden* in reserve mode; its
  state is left untouched and the reserve order never acts on it.

- At checkout (iew/user/pay/cycle.tpl, included from pay/pay.tpl) the balance (AccBalance, alue=-1) is shown above the gateways whenever user.money > 0, pre-selected when it covers the order's 	otal_amount. The buy button then posts method=-1 to /portal/order/pay, the same wallet-balance path the panel already uses (Order::gateway(-1)), so a refunded reservation credit is consumed automatically and the user is not sent to a gateway when the balance is enough.

### Card to card - a manual gateway the encoded checkout cannot have

Files: `app/Patch/Card2Card.php` (customer + admin + the Telegram decision
page), `app/Jobs/Card2CardJob.php`, `bin/c2c.php`,
`migrations/025_card2card.php`, `view/user/pay/card2card.tpl`,
`view/user/layout/c2cbanner.tpl`, `view/admin/settings/c2csettings.tpl`,
`User::cardToCardNotices()`.

The panel's payment drivers are ionCube encoded, so `/portal/order/pay` cannot
be taught a new one. The checkout page can be patched: `card2card.tpl` adds a
fourth choice to the gateway grid and takes over the Pay button. The order is
still the panel's own, created by `/portal/order/create`; it simply stays
unpaid while the transfer waits.

- The customer transfers the exact `orders.total_amount` to the card shown and
  records the last four digits of their own card. That is the whole declaration:
  the bank SMS already carries the name, the time and the reference, so payer
  name, transfer date/time and reference live in an optional "more details"
  section (pre-filled, editable) and may stay empty. There is one request per
  order (`c2c_request.orderid` UNIQUE); a rejected one can be corrected and
  sent again.
- Cards rotate (`c2c_card`): each carries an amount cap and/or a count cap,
  measured per day / per month / in total (0 = no cap). The checkout always
  shows the first enabled card in `sort` order that still has room, and moves
  to the next one by itself. Pending requests count towards a cap too, so a
  burst of transfers cannot overrun a card before anyone is approved.
- The administrator gets a Telegram message with everything needed to match
  the transfer. With a **dedicated bot** (`c2c_bot_token`, optional) the two
  buttons are callbacks: `setWebhook` points that bot at
  `xmplus-patch.php?do=c2c.tgwebhook`, the update is verified by the secret
  header Telegram sends, the callback payload is `c2c|a|id|sig` where `sig` is
  an HMAC with `c2c_bot_secret`, only chats in `c2c_telegram_chat` may decide,
  and approve/reject happens on the spot, removes the buttons and shows a
  toast. Without a dedicated bot the buttons are one-tap URL links to
  `c2c.decide` (the request's own 64-hex token, 7 days, one decision).
  Approving from Settings -> Card to card does the same.
- Approval marks the order paid (`status = 1`, `pay_date`, `gateway_name`) and
  grants what it bought. Time plans, reserved plans and pay-as-you-go charges
  are left to their own jobs, which watch for a paid order; a plain top-up
  adds its gigabytes. A subscription follows the plan's `renew_type` when the
  order is a renewal (`c2c_grant_mode = fresh` forces a fresh plan). The
  request row is claimed first, so overlapping approvals can never grant
  twice.
- **A transfer takes longer than a gateway redirect.** The panel's `UserJob`
  cancels an unpaid order once `gateway_expire` passes, so `Card2CardJob`
  keeps moving that window ahead while a request waits (`c2c_hold_hours`,
  default 48) and brings a `-1` order back to `0`. `c2c_reject_hours` (72)
  auto-rejects a request nobody looked at.
- The outcome reaches the buyer three ways: the pay page polls `c2c.status`,
  `c2c_notice` drives `c2cbanner.tpl` on every customer page (its close button
  posts `c2c.ack`), and Telegram/e-mail are sent by the job. The notice `ref`
  includes the decision time, so a rejected-then-approved request leaves two
  rows instead of colliding.
- Paid still means `orders.status = 1`; `orders.state` is not used here (it is
  0 on almost every row, as noted above).

Settings: `c2c_enabled` (off until switched on), `c2c_telegram_chat`
(fallback: `telegramchatid`), `c2c_note` (text under the transfer form),
`c2c_reject_hours`, `c2c_hold_hours`, `c2c_grant_mode` (`auto` / `fresh`),
`c2c_site_url` (fallback: `appName` / `baseUrl`).

Watch out for these:

- `c2c.info` hands out the full card number only with one of the caller's own
  orders; without an order it returns no card. The banner's close button calls
  it only for the CSRF token.
- The Pay button only carries the panel's `.checkout` class when a gateway
  exists. `card2card.tpl` binds its own click handler for the gateway-less
  case, and `Gatewayfee()` answers `c2c` locally (no fee, the full total) -
  the encoded fee endpoint has no row for it.
- Do not create a `payment` row for card to card. The encoded gateway list
  would offer it at checkout and try to load a driver that does not exist.
- The Telegram approve/reject action runs on the first request: with a dedicated
  bot it is a callback answered by the webhook; without one it is a one-tap GET
  to `c2c.decide`, whose 64-hex token is the credential. Do not add a second
  confirmation step - the owner asked for one tap.
- The webhook (`c2c.tgwebhook`) is public, so it trusts nothing but the
  `X-Telegram-Bot-Api-Secret-Token` header, the callback HMAC, and the chat id
  against `c2c_telegram_chat`. Keep all three checks.
- The dedicated bot is for admin approvals only. Customer notices still go
  through the panel's own bot (`telegramtoken`), so turning the panel bot off
  does not silence the buyer.

### Commission â€” money rules already decided. Do not redo without asking.

- Only **new** commission is credited automatically.
- The watermark setting `commission_last_affiliate_id` marks the last paid row.
  **Never lower it** â€” everything below would pay a second time.
  `commission_log.affiliate_id` is UNIQUE as a second guard.
- Routing (the owner chose this): the referrer keeps it in `payout_balance` and
  can cash out **only** if their subscription is active **and** the gap since
  their previous one is at most `withdraw_max_gap_days` (90). Otherwise it is
  **moved** into `user.money` as spendable credit â€” moved, not added.
- Minimum cash withdrawal: `min_withdrawal` = 10,000,000 IRR. The server's own
  limit is the `payoutlimit` setting, measured at the same value.
- Two one-off migrations already ran: 143 active users (113,219,705 IRR) and
  219 expired users (171,144,159 IRR). **Staff keep their commission on
  purpose** â€” confirmed twice.

- Routing fix, installed by hand on the server on 2026-10-24 (a release is
  still to be cut from this worktree): when `commission_wallet_enabled` is on,
  **every** commission goes to `commission_wallet`, whether or not the referrer
  could cash out. The `payout_balance` route only applies while that switch is
  off. Before this, an active account's rows were left in `payout_balance`,
  invisible in the dashboard and unusable below the 10M withdrawal minimum.
  A reported account's whole payout balance was moved into its commission
  wallet by hand; the other 85 payout balances (70 of them active and below the
  minimum) were left for the owner to decide on.
- 1.33.0: the destination is a setting, not a rule. The admin picks
  `commission_destination` (payout | money | wallet) in the affiliate page
  (`view/admin/affiliates/option.tpl`, a new card saved through
  `xmplus-patch.php?do=commission.routing`), and may switch on
  `commission_user_choice` so the customer picks on the invite page
  (`view/user/affiliate/commissionroute.tpl`, `commission.pref`). The customer's
  pick lives in `commission_pref` (migration 026). Only new commission is
  routed; existing balances stay where they are. Choosing `wallet` turns
  `commission_wallet_enabled` on. With no setting saved, the legacy routing
  above applies. A customer's saved wallet pick falls back to account credit
  while that feature is off. The card-to-card gap remains.
- 1.34.0: the admin also ticks which of the three the customer may pick
  (`commission_user_options`). The invite-page selector only offers those, and
  the default destination must be one of them; the server refuses a save
  otherwise. Empty/missing options mean all three, as before.
- Known gap: a card-to-card approval grants the plan directly
  (`Card2Card::c2cApplyOrder`) and never writes an `affiliate` row, so a
  purchase paid by card-to-card earns **no** referral commission yet.

### Invites â€” popup, assistant, share bar (1.8.0)

Files: `view/user/affiliate/invitepopup.tpl` (included at the end of
`dashboard.tpl` when `rebate` is on), `inviteinsight.tpl` (the assistant
bubbles), `sharebar.tpl` (message + buttons; `shareEditable=1` on the affiliate
page, `shareCompact=1` in the popup), `User::referralCount()`,
`User::inviteInsight()`.

- Stages: 0 offer â†’ dismissed â†’ 12 h â†’ 1 "what is lost" â†’ 2 days â†’ 2
  "discount on your next plan" â†’ 7 days â†’ back to 1. Any share button = done,
  quiet for 30 days. State is `localStorage['dsInvitePop:<uid>']` â€” there is no
  endpoint for it, and losing it only shows the offer once more.
- It never stacks: it waits until no `.modal.show`, `.swal2-container` or layer
  dialog is open, then 2 s of quiet.

---

## 7. Release history

| Version | Changes |
|---|---|
| 1.0.0 | Initial patch release: dashboard rebuild, tickets redesign, affiliate tab, commission payout |
| 1.1.0 | Time plans â€” a third plan type selling days only, fixed or per-day price |
| 1.2.0 | Plan scoping â€” limit time plans and top-ups to chosen subscription plans and server groups |
| 1.3.0 | Commission payout redesign â€” automatic, with popup and ledger |
| 1.4.0 | Invoice redesign, printable, readable on phone |
| 1.5.0 | Time plan per-day mode with minted rows |
| 1.6.0 | Limit traffic top-up to chosen subscription plans |
| 1.7.0 | Admin dashboard rebuild with ApexCharts |
| 1.8.0 | Invite popup, assistant, share bar; Telegram channel gift |
| 1.9.0 | Sign-in page redesign |
| 1.10.0 | Purchase flow redesign â€” plans, payment pages, verdict popup |
| 1.11.0 | Charge wallet (pay-as-you-go): top up any amount from 200k toman with tiered bonus, plan runs out â†’ usage billed from the balance at each server's price per GB (free while a server is down), plan-ending / low / empty / resumed notices on the dashboard, Telegram and e-mail; admin report of charged / spent / unspent, per-user ledger, manual adjustment; separate commission wallet usable for subscription plans only; status rows in Happ / V2Box / v2rayNG / Shadowrocket (Solar Hijri end date, data left, wallet balance, "update for the live balance"). Off until switched on |
| 1.11.1 | Wallet in the operator-app layout: wallet tile in the subscription card, wallet state at the top of the card while on balance, side panel / bottom sheet with add funds, transactions, prices and settings, toast for billing messages, menu item; admin amounts in toman, minimum any value including 0, save answered with the stored values, GETs bypass the CDN cache, token retry; status rows in the client apps (from the 1.11.0 branch) |
| 1.11.2 | Client apps: the `?do=sub` link no longer sends `subscription-userinfo` when it adds the status rows, so the app's own total / Gregorian expiry bar is gone; Clash / sing-box keep it |
| 1.11.3 | Client apps: the status link sends `subscription-userinfo` with all zeros instead of leaving it out, because the apps kept the old total / Gregorian expiry from their previous update |
| 1.11.4 | Client apps: the status link drops the panel's own "Total:â€¦ Used:â€¦" / "Expire:â€¦" info entries from the list, which still showed the Gregorian expiry under the Persian rows |
| 1.11.5 | Client apps: shorter status rows (about 25 characters) so they are not cut off on a phone; end date / days left and updated time / "update to refresh" split into two rows each |
| 1.12.0 | OpenVPN servers on the same subscription: node agent + installer (`node/openvpn/`), login and usage through `xmplus-patch.php?do=ovpn.*`, traffic counted against the plan and billed by the charge wallet, cut-off when the plan or data ends, admin server list with install command, dashboard card with profile download and credentials. Off until switched on |
| 1.12.1 | OpenVPN: `node/openvpn/uninstall.sh` removes a node from its server (agent, OpenVPN config, NAT rules, services; `--keep-ca`, `--purge`); the admin page shows the command |
| 1.13.0 | OpenVPN: the node redirects every port of its protocol to OpenVPN (except ports in use, SSH and `--exclude`), and the ports customers use are chosen in the panel, several allowed with fallback; admin ðŸ“¥ profile download per server and a test login, working before OpenVPN is switched on. Existing nodes: run the install command again |
| 1.13.1 | OpenVPN: shown inside the apps card for any panel app named OpenVPN (download link / icon / guide edited in the panel's apps list), with server files and login instead of the subscription link; profile says `setenv CLIENT_CERT 0` so OpenVPN Connect no longer asks for a certificate; push errors carry the database message to the agent log |
| 1.13.2 | OpenVPN: `xmplus-openvpn` icon class in the panel's own icon style (`<span class='xmplus xmplus-openvpn fs-15'></span>`) for the OpenVPN app in the client apps list |
| 1.13.3 | OpenVPN: the app picker draws the OpenVPN icon as inline SVG for any app named OpenVPN, since the `xmplus-openvpn` class did not show on the live panel |
| 1.14.0 | OpenVPN: UDP and TCP side by side (`install.sh --proto both`, default), per-server choice in the panel (automatic / both / UDP / TCP) with separate UDP and TCP ports; with both, customers get a combined file (UDP first, TCP fallback) and a UDP-only and TCP-only file. Existing nodes: run the install command again |
| 1.14.1 | OpenVPN: online / offline messages for OpenVPN servers to the admin Telegram chat (`OvpnJob`, every minute), with a switch on the OpenVPN settings card |
| 1.15.0 | OpenVPN: card moved to the Servers page; per-instance status (ðŸŸ  part down) so stopping UDP or TCP alone is reported, scheduler last-run line and Telegram test button; bypass (Iranian IPs, custom domains / IPs / networks) as `net_gateway` routes; automatic free install port and customer ports that avoid ports other programs use; automatic certificate for the server's domain with `verify-x509-name` in new files. Nodes: run the install command again (agent 1.4.0) |
| 1.15.1 | OpenVPN: bypass files stay under OpenVPN Connect's profile size limit ("profile is too large"): at most 1200 routes, custom entries first, then the largest Iran ranges (~98.5% of Iran's addresses) |
| 1.16.0 | Affiliate page: ðŸ“± QR code button on the invite link card opens a dialog with the link as a QR code (drawn in the browser, no library), save as PNG, send the image (phones), copy the link |
| 1.16.1 | Copy buttons work on iPhone / iPad after downloading the OpenVPN profile (synchronous copy inside the tap first). OpenVPN nodes on servers that already run Xray or a firewall: live socket skip, atomic redirect, openings kept first and mirrored into iptables-legacy / nftables, `digitsell-ovpn-nat doctor` (run the install command again) |
| 1.17.0 | Direct routes for Xray customers: "Xray customers too (Happ)" switch on the OpenVPN direct-routes card sends the Iran / custom list to Happ with the subscription (`routing` header). `node/xray/`: our own Xray node with the official Xray-core in place of the XMPlus node binary (node files, not copied into the panel) |
| 1.17.1 | The panel's own link builders (`app/Http/Schema`) are fixed automatically so an xhttp node cannot take the subscription link and the Servers page down: once at install (migration 014) and every hour (`bin/schemafix.php`), since a panel update puts the originals back |
| 1.18.0 | Exit location per server: card on the Servers page picks a Tor exit country per Xray server; the node's agent (digitsell-xray 1.2.0) installs tor-geo, starts the country and switches once it answers (`torexit.*`, migration 015) |
| 1.19.0 | Guided node install: `node.list` (servers with their domains / IPs, API key) so `node/xray/install.sh` asks for the panel and key, lists the panel's servers with the ones pointing at the machine marked, asks which nodes it runs (and their certificates), then installs; also for servers moving from XMPlus (`--yes` = old silent path) |
| 1.20.0 | Charge wallet server-group routing: admin selects groups allowed after subscription expiry and a default group for accounts without subscription; invalid groups stay disconnected without wallet spending |
| 1.21.0 | Charge wallet banner: a slim closable bar at the top of every customer page (`view/user/layout/paygbanner.tpl`, included from `usermenu.tpl`) tells people the connection is not cut when the plan ends and the balance pays per GB; wording follows the wallet mode (plan / balance / empty), the button opens the wallet drawer (`#wallet-charge`), close hides it 3 days per mode in this browser. Admin switch `payg_banner` in the wallet settings (default on, migration 017) |
| 1.21.1 | Sign-in and sign-up pages announce the charge wallet (a "new" card at the top of the benefits list, a short line on phones; only while `payg_enabled` is on). Sources in `tools/login/login.src.tpl` and `tools/register/register.src.tpl`, rebuilt with their `build.js` |
| 1.21.2 | Happ direct routes: Iranian services outside .ir (filimo.com, aparat.com, digikala.com, ...) added to the Iran list; `routing-enable` header sent with `routing`. The profile still only reaches Happ through `xmplus-patch.php?do=sub` links, not `/link/` |
| 1.21.3 | Pay-as-you-go charge mint: cancel any pending payg order for the user when a new amount is chosen, so changing the amount on the wallet page always creates a fresh package instead of reusing an old pending order |
| 1.22.0 | PAYG iplimit override: admin sets a connection limit (`payg_iplimit`) applied when a plan expires and the account falls back to wallet balance; server_group stays unchanged from the subscription; 0 = keep package value |
| 1.22.1 | Show wallet state in subscription card immediately after charge (payg balance > 0) instead of waiting for the minute-cron job to switch the mode from plan to balance |
| 1.22.2 | Payg banner now shows balance mode immediately when wallet balance > 0 (instead of waiting for cron job to switch mode from plan to balance) |
| 1.22.3 | Header countdown shows payg balance instead of Expired text when wallet balance > 0 |
| 1.22.4 | Header countdown shows nicer payg balance format (ðŸ’° balance Â· ðŸ“¶ GB) when wallet balance > 0 |
| 1.23.1 | Wg.php PHP 7.4 compatibility |
| 1.23.2 | WireGuard node installer fixed: wg0.conf generated, ip_forward, bypass-start argument order, NAT + forwarding rules, TCPMSS clamping, rp_filter=2 (agent 1.0.2) |
| 1.23.3 | WireGuard icon (xmplus-wireguard) for the client apps list |
| 1.23.4 | Auto-fallback to SERVER_IP when a node has no host; app-download button in the WireGuard tab |
| 1.23.5 | WireGuard UI text and instruction list on the customer card |
| 1.23.6 | Public keys preserved byte-exact (strtolower had corrupted base64 PublicKey values) |
| 1.23.7 | Live DNS check for a WireGuard node's domain in the admin panel |
| 1.23.8 | Single-slash panel URL auto-fix (protocol error) |
| 1.23.9 | MTU per WireGuard server in the admin panel |
| 1.23.10 | Preshared keys synced to the agent; policy-routing default route fixed; pending-peers query improved |
| 1.23.11 | Pending peers no longer restricted to one node; address reserved again when switching nodes |
| 1.23.12 | Multi-device support: several keys / addresses per account with a shared quota, device manager card, awg auto-detect (migration 020) |
| 1.23.13 | Customer session authentication fixed inside the WireGuard device manager |
| 1.23.14 | High-contrast dark mode for the device manager |
| 1.23.15 | Server-group access strictly enforced: nodes without groups serve nobody, accounts limited to their group's servers |
| 1.23.16 | Site URL resolved from General Settings for promo links and broadcasts |
| 1.23.17 | AmneziaWG: disconnected customers no longer shown online (a peer whose counters do not grow across two pushes is closed); resetting the subscription link now rotates the WireGuard key (stale wg_credential rows repaired, old sessions dropped); obfuscation randomized per file - junk train Jc/Jmin/Jmax varies and optional I1-I3 chains added, on/off by the admin switch wg_awg_chains (default on); agent 1.0.3 reports handshake age (nodes pick it up on their next install run) |
| 1.23.18 | WireGuard liveness switched to **inbound rx growth only**: a peer is live iff its rx counter grew since the previous push, so a closed app whose tx keeps advancing no longer keeps the session online. Online freshness windows (dashboard, per-server, IpCount()) cut from 600/300 s to 120 s. Closed-session rows now preserve their original closed timestamp instead of being refreshed on every push, so they are cleaned up after 24 h. |
| 1.23.22 | Promotions: the single "Ø§Ø¹Ù„Ø§Ù… Ø¨Ù‡ Ù‡Ù…Ù‡â€ŒÛŒ Ú©Ø§Ø±Ø¨Ø±Ø§Ù†" switch split into separate **Telegram** and **Ø§ÛŒÙ…ÛŒÙ„** switches, so a promotion can be announced on either channel on its own (both on by default). Saving writes `announce_telegram` / `announce_email` next to the old `announce`, which stays the master flag the cron checks (`announce` = either channel on); `PromoJob::broadcast()` sends each channel only when its switch is on, and entries saved before the split (no per-channel keys) still announce on both. UI in `view/admin/plans/promoform.tpl` + `promojs.tpl`, keys added to `localization/{fa_IR,en_US,zh_CN}.php`. |
| 1.24.0 | Plan reservation: reserve a subscription at checkout â€” pay now, start later, either after the current plan ends or on a chosen date. Sold as a marked traffic top-up and started by `bin/reserve.php` (`app/Jobs/ReserveJob.php`); one active reservation per customer, cancellable before it starts with a full refund into account credit. New table `plan_reserve` (migration 021), admin card in Settings, reservation card on the dashboard, new keys in all three locales |
| 1.24.1 | Fix: reserving while the account still had a running plan was refused by the checkout ("Ø§Ø´ØªØ±Ø§Ú© ÙØ¹Ø§Ù„ Ø¯Ø§Ø±ÛŒØ¯"). The reserve order now sends `disableactive: 1` like every other customer top-up (ignored for a type-1 top-up, so the current plan is untouched); the "cancel my plan" switch is only hidden in reserve mode |
| 1.25.0 | Reserved plans are announced everywhere: a notice banner on every customer page when a reservation is taken and when it starts (dismissible, `reserve.ack`, new table `reserve_notice`, migration 022), a fuller dashboard card, and Telegram + e-mail at both moments exactly once each. A just-paid reservation is linked on the first page load (`ReserveJob::linkForUser`) instead of waiting for the cron |
| 1.25.1 | Fix: the reservation banner crashed every customer page with "Cannot use object of type stdClass as array" - the notice rows are now plain arrays (User::planReserveNotices) |
| 1.25.2 | At checkout the payment page now surfaces the wallet balance (`AccBalance`, value -1) above the gateways whenever `user.money > 0` - pre-selected when it covers the total - so a reservation refund credit is spent automatically |
| 1.25.3 | Fix: the ghost reservation banner. Its close button used jQuery where usermenu.tpl renders, before the footer loads that library, so the x never worked - it is vanilla JS now (fetch + FormData). A booked notice also shows only while its reservation still waits: User::planReserveNotices joins plan_reserve and hides the notice once the reservation is cancelled, started or deleted; cancelling marks the notice seen, and migration 023 marks such stale notices seen |
| 1.25.4 | Fix: checkout popped up "Trying to get property 'fee_percent' of non-object" whenever the account balance was pre-selected - which happens when the balance covers the total, typically a small order (e.g. one paid with a reservation refund credit). The wallet is not a gateway and the encoded `gateway_fee` endpoint has no row for method -1, so `Gatewayfee()` now fills the fee (0) and the total in locally for it |
| 1.25.5 | The panel wallet (`user.money`) now shows its real unit, rial - the checkout balance radio, the dashboard money tile and the payg panel-money line label the amount `PaygRial` instead of the panel currency symbol, so the balance is never read as toman next to the payg wallet (which divides by ten). The raw number is kept, like the order totals next to it, so the checkout balance-covers-total check and its display agree |
| 1.26.0 | (1) Cancelling a reservation now tells the buyer on Telegram (and e-mail) that the amount went back to their account credit and is applied automatically in future purchases - `ReserveJob::announceRefund`, fired by `reserve.cancel` right after the refund. (2) The pay-as-you-go wallet shows rial like everything else: `payg_show_toman` now defaults to 0 and migration 024 flips the stored setting, so the balance, the charge presets, the minimum charge, every price and every message are written in rial; the admin can re-enable the toman display in Settings |
| 1.26.1 | Fix: cancelling a paid reservation sometimes did not refund and sent no Telegram notice. The check read `orders.status === 1`, but the panel's own order list can move a paid order out of that status (or delete the row) between payment and cancel, while `pay_date` is the durable paid proof and `plan_reserve.amount` remembers the price. `reserve.cancel` now refunds on `pay_date` (falling back to `plan_reserve.amount` when the order row is gone), and `ReserveJob::reconcile()` (every minute, between `linkPaid` and `activateDue`) cancels, refunds and notifies any waiting reservation whose order is missing or dead (`-2/-1/0`) |
| 1.26.2 | Fix: every cancel now sends a notice - `announceRefund` when there is a refund, `announceCancelled` when there is none (unpaid, zero-amount, or already reconciled). `reconcile()` no longer skips zero-amount rows, and `reserve.cancel` notifies in both branches so the action is never silent on Telegram/e-mail |
| 1.26.3 | Fix: an account on its plan with a charged wallet showed "paying from credit". The subscription card and wallet banner follow the real wallet mode; `PaygJob` no longer switches to balance mode for a plan paid in the last 10 minutes and `newSubscription()` allows a 10 minute grace |
| 1.26.4 | Fix: a reserved plan only started once the current plan's time had expired, so a customer whose traffic ran out while days remained never got their reservation. `ReserveJob::activateDue()` now treats a used-up quota the same as an expired plan - the reservation starts when the current plan's time is up or its traffic is used up; a dated reservation still waits for its date |
| 1.27.0 | Card-to-card payments: a manual method on the checkout (the encoded gateway list cannot hold one). Several receiving cards, each with an amount and/or count cap per day / month / in total, rotating automatically when a cap is reached; the customer pays the exact order total and records the last four digits, payer name, date/time and an optional reference. A new request is announced on the admin Telegram chat with approve/reject buttons (signed one-time links, no webhook) and is also approvable in Settings -> Card to card; approval marks the order paid and grants it (time plans, reservations and wallet charges by their own jobs; normal plans and top-ups here, following the plan's renewal type), then tells the buyer in the panel, on Telegram and by e-mail. A job keeps waiting orders open, auto-rejects unanswered requests, and closes the Telegram buttons. New tables `c2c_card`, `c2c_request`, `c2c_notice` (migration 025). Off until switched on |
| 1.27.1 | Card to card, minimal declaration: the buyer only enters the last four digits of their own card - the bank SMS already has the name, the time and the reference. Payer name, transfer date/time and reference moved into an optional "more details" section (pre-filled and editable); the admin Telegram message shows only the fields that were filled, plus the submission time. A rejection carries the admin's reason to the buyer's Telegram whenever they have started the bot, independently of the panel's Telegram master switch, and to the panel banner. |
| 1.27.2 | Fix: the card-to-card admin section and the checkout dialog were bound inside `$(function(){...})`, but the panel loads jQuery in the footer, after these inline scripts run, so `$` is undefined at parse time - the section rendered but every button (Add card, Save, approve/reject) did nothing. The admin manager now binds with a plain DOM-ready guard and the checkout dialog opens through the Bootstrap Modal API. |
| 1.27.3 | Fix: approving a reserved plan could fail with "the package behind this order is gone" - the panel deletes the minted top-up row between checkout and approval, and the grant read the marker off that row. A reserve is now recognised through `plan_reserve` instead, its reservation is linked and marked paid, and the grant is deferred to the reserve job. The Telegram approve/reject buttons are now one-tap: the decision runs straight from the link (the one-time token is the credential) and shows a one-line outcome. |
| 1.27.4 | Fix: approving a request whose order was already paid (a gateway, the panel, or a duplicate tap racing the first) no longer reports "could not complete / this order was already paid another way". The request is closed as approved with a note, nothing is granted twice, and the Telegram page says the order was already paid. A repeated tap on a decided request reads as already handled. |
| 1.27.5 | Fix: approving a subscription/top-up whose package row was deleted no longer fails. The order snapshots `bandwidth`, `plan` and `plan_expire`, so the grant is rebuilt from the order when the package is missing; the routing limits are left as they are instead of being zeroed. A top-up with no snapshot bandwidth, and a marked top-up that cannot be identified without its package, are marked paid and left to their job. |
| 1.28.0 | Card to card approvals can happen entirely inside Telegram. A dedicated bot token (Settings -> Card to card) is registered as a webhook on save (`xmplus-patch.php?do=c2c.tgwebhook`, verified by Telegram's secret header); the admin message then carries callback buttons, so approve/reject decides on the spot, shows a toast and removes the buttons - no page opens. The callback payload is `c2c|a|id|hmac`, and only the configured admin chats may decide. Without a dedicated token the one-tap URL buttons remain. Customer notices still use the panel bot. |
| 1.28.1 | Fix: a card's cap counts only **approved** payments, so abandoned/pending test requests no longer keep a card full and hide card to card at checkout. The amount cap is in rial and the hint now says so. The support handle (`c2c_support`, default `@digitsellshop`) is shown in the buyer's approval/rejection message, in the panel rejection reason, and in the checkout dialog. |
| 1.29.0 | Fix: dedicated-bot callbacks spun forever because Telegram could not reach the panel's webhook through the CDN, so answerCallbackQuery never ran. The bot now polls `getUpdates` from `bin/c2c.php` (mode `poll`, the default) and applies a tap through the same `c2c.decide` endpoint the URL buttons use, then answers the callback and edits the message with the outcome. Only outbound Telegram access is needed. `webhook` mode remains a setting for hosts Telegram can reach. |
| 1.30.0 | Rejection reasons from Telegram: tapping "❌ رد" asks the bot for the reason (text reply; `/skip` = no reason, `/cancel` = keep it pending), then rejects with that reason and edits the original message. The reason is stored in `c2c_request.note`, so the panel banner, the Telegram/e-mail notice and the support line all carry it. The site's note field already did this. Polling picks the reply up within a minute. |
| 1.31.0 | Reset and test mode. Settings -> Card to card gets a "reset all card-to-card transactions" button (deletes `c2c_request` and `c2c_notice`; cards, settings and orders stay). `c2c_test_user` marks one account as a test account: its requests are applied but excluded from card caps and from the admin history (they still show while pending with a "تست" badge) and produce no customer notice; the Telegram admin message says "🧪 تست". 0 turns it off. |
| 1.32.0 | The display title is editable (`c2c_title`, default "کارت به کارت", up to 60 characters) in Settings -> Card to card -> "Display title". It is used at checkout, in the dialog header, in the admin request message, in the buyer's approval/rejection message, in the bot's /start text, and as the order's payment-method label (shortened for the column). |
| 1.32.1 | Mobile fix for the card-to-card dialog: it is scrollable and capped to the viewport, and a full-width "انصراف" button at the bottom closes it in every state (form, waiting, rejected, approved), so the top X is no longer the only way out. |
| 1.32.2 | The dialog is moved to `<body>` at runtime (escaping the page's stacking context), gets a high z-index, starts 72px below the top and is capped to the viewport as a flex column: the title and the cancel footer stay fixed while the body scrolls. This fixes the title still sitting under the menu bar on phones. |

## 1.38.11 — purchase payment breakdown (2026-11-04)

Adds an admin Telegram companion to the encoded transaction alert, keyed by
order number. Shows package price, coupon discount, usage-wallet debit, combined
legacy/dedicated commission debit, gateway fee and actual external payment.
Any remaining native upgrade/proration adjustment is explicitly labeled rather
than silently attributed to a coupon or wallet. Reads paid order snapshots and
reserved/spent checkout_funds only; never mutates financial records.

Scheduled by the existing minute checkout-funds script. Migration 032 seeds a
payment-time cutoff so historical purchases are not replayed; an older pending
order paid after installation is included. Per-order/chat claims prevent
concurrent delivery; explicit Telegram errors retry, ambiguous timeouts are
recorded uncertain without automatic duplicate sends. Recipients are exactly
the configured admin telegramchatid, using the panel bot/master switch.

Validation: pure formatter tests cover gateway-only, mixed funding, full wallet,
legacy commission and explicit adjustments; PHP syntax checks. Published to configured main and installed 1.38.11; authenticated updater status confirms installed/latest equality (uptodate=true). Live installation: 1.38.11; both panel hosts HTTP 200. Real PHP 7.4/MySQL integration passed with connection-local temporary tables and mocked Telegram: paid delivery, duplicate suppression, historical and pending exclusion.


## 2026-11-10 - node agent 1.5.4 / installer release
- Resolve latest Xray dynamically; fail rather than silently download a pinned fallback. Explicit version selection remains available.
- Missing TLS file pairs offer per-node HTTP ACME issuance in install/add flows. Existing certificate paths remain intact. cert_issue_mode persists and is honored for issuance and renewal. DNS and public port 80 must permit HTTP validation.
- Publication authorized to origin/main; node-only release, panel VERSION/manifest unchanged (node sources are outside the panel manifest). No server installation requested or performed.


## 2026-11-10 - node 1.5.5 certificate reuse repair
- Reuse-config now enters certificate repair when a YAML file-mode certificate/key is missing. Import no longer aborts on stale file references before wizard overrides can be merged. Existing valid paths are preserved; unattended import warns and lets the agent use its documented fallback.
- Regression: menu choice 1 with a second node referencing a nonexistent certificate. Node-only publication authorized; no live server deployment.
Release 1.38.45 adds inclusive custom usage dates and archives completed local days before deleting their logs in the same transaction. Temporary-table MySQL checks passed. Existing incomplete archives require independent recovery.

## 2026-11-17 - usage archive release and last-month recovery

Release 1.38.45 was published in commit b934dee and installed through the panel updater. Authenticated live status confirmed installed/latest 1.38.45, and login health returned HTTP 200.

At the owner's request, historical usage reports were recovered for all users within 2026-10-18 through 2026-11-16. Traffic observations from 257 on-server encrypted backup snapshots were deduplicated by trafficlog ID and grouped by user, Tehran calendar day, server and recorded profile name. Upload, download and total values already include the historical billing multiplier, so recovery did not multiply them again.

A user/day was replaced only when its reconstructed total exceeded the existing archive. Recovery improved 3,593 user-days across 386 users, adding approximately 4,412.3943 GiB of previously missing report history. Every replacement was verified against its reconstructed sum inside one database transaction. Repeating the recovery comparison produced zero further candidates. The login endpoint returned HTTP 200 after recovery.

The operation changed traffic_daily report history only. Previous affected rows and recovery inputs remain in a private, mode-0600 server backup outside this repository. Customer quota counters were not updated. Sparse older snapshots may leave gaps, so this recovery does not establish byte-for-byte completeness for the entire month. No additional panel release was needed for the data recovery.
