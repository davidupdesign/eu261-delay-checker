# EU261 Delay Checker

A WordPress plugin that tells passengers whether a delayed flight qualifies for
compensation under EU Regulation 261/2004, and how much.

[![CI](https://github.com/davidupdesign/eu261-delay-checker/actions/workflows/ci.yml/badge.svg)](https://github.com/davidupdesign/eu261-delay-checker/actions/workflows/ci.yml)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![WordPress 6.5+](https://img.shields.io/badge/WordPress-6.5%2B-21759b)
![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

<p align="center">
  <img src="docs/screenshots/demo.gif" width="560" alt="Demo: checking a Tbilisi to Munich flight delayed 3 h 20 min returns €400">
</p>

## What it does

A visitor enters the route, how late they arrived, and whether the airline is
based in the EU. The plugin works out the great-circle distance between the two
airports, applies the EU261 rules and shows the result as a boarding pass: the
amount, the distance, and a plain-language reason for each step of the decision.

- **Airport search** over ~3,200 airports, imported weekly from the public-domain
  [OurAirports](https://ourairports.com/data/) dataset into a custom table.
- **Optional flight lookup**: with an [AviationStack](https://aviationstack.com/)
  key, a flight number and date fill in the route and arrival delay. The key stays
  on the server and responses are cached. Only today's and yesterday's flights are
  looked up (the free plan has no history), and a monthly budget plus a per-visitor
  daily limit keep the site inside the free plan's 100 requests.
- **Signed webhooks** for eligible results, for a CRM or an automation tool,
  delivered in the background with retries.
- **Admin screens** for settings and for the airport import and recent checks log.
- Works as a **shortcode** (`[eu261_checker]`) and as a **Gutenberg block**.
- Adds **schema.org JSON-LD** to pages that show the checker.
- Mobile-first, keyboard accessible, and it loads its CSS and JS only on pages
  that use it.

<table>
  <tr>
    <th>Desktop result</th>
    <th>Mobile, airline unknown</th>
  </tr>
  <tr>
    <td valign="top"><img src="docs/screenshots/result-desktop.png" width="460" alt="Result card for TBS to MUC: €400 per passenger"></td>
    <td valign="top"><img src="docs/screenshots/result-mobile-depends.png" width="204" alt="Mobile result for JFK to FRA: €600 if the airline is EU-based"></td>
  </tr>
</table>

**In the block editor**, with the block's Title setting in the sidebar:

![The block in the editor with a Title setting](docs/screenshots/block-editor.png)

**Settings**, under Settings → EU261 Checker:

![Settings page with the flight lookup, webhook and check log settings](docs/screenshots/admin-settings.png)

**Tools**, under Tools → EU261 Checker:

![Tools page with airport import status and recent checks](docs/screenshots/admin-tools.png)

## How the rules work

The rules engine ([`class-rules-engine.php`](includes/class-rules-engine.php)) is
plain PHP with no WordPress calls, and is covered by unit tests.

| Step | Rule | Source |
| --- | --- | --- |
| Who is covered | Any flight departing from the EU, Iceland, Norway, Liechtenstein or Switzerland. A flight *into* that area only if the airline is based there. | Article 3(1) |
| Distance | Great-circle distance between the airports | Article 7(4) |
| Amount | Up to 1,500 km: €250. 1,500–3,500 km: €400. Over 3,500 km: €600. Flights within the EU over 1,500 km: €400. | Article 7(1) |
| Threshold | Arrival delay of 3 hours or more | CJEU, *Sturgeon* (C-402/07) |
| Reduction | Flights over 3,500 km delayed 3–4 hours: the airline may pay 50%, so the checker shows that lower figure | Article 7(2)(c) |

A worked example that matters for a Georgian travel company: **Tbilisi → Munich,
2,688 km, 3 h 20 min late**. On Lufthansa that's €400. On a Georgian airline it's
nothing, because Georgia is outside the EU and the airline isn't an EU carrier.
The other way, **Munich → Tbilisi**, is €400 on any airline, because it departs
from the EU.

Out of scope on purpose: cancellations, denied boarding, UK261 (the result notes
when a UK departure might fall under it), extraordinary circumstances, and claim
deadlines. Every result carries a disclaimer.

## Quick start

You need Docker and Node.js 22+. No local PHP is required.

```bash
git clone https://github.com/davidupdesign/eu261-delay-checker.git
cd eu261-delay-checker
npm install
npm run env:start            # WordPress at http://localhost:8888 (admin / password)
npm run composer -- install  # dev tools inside the container
npm run wp -- plugin activate eu261-delay-checker
```

Activation creates the tables and schedules the first airport import, which runs
on the next page load (or now: `npm run wp -- cron event run eu261dc_import_airports`).
Then add the **EU261 Delay Checker** block, or `[eu261_checker]`, to any page.

**Flight lookup (optional).** Get a free AviationStack key and either paste it in
*Settings → EU261 Checker*, or keep it out of the database with a constant. For
wp-env, create a git-ignored `.wp-env.override.json`:

```json
{ "config": { "EU261DC_AVIATIONSTACK_KEY": "your-key" } }
```

On a normal site, add `define( 'EU261DC_AVIATIONSTACK_KEY', 'your-key' );` to `wp-config.php`.

## Architecture

```mermaid
flowchart LR
    subgraph Browser
        UI["checker.js<br/>(vanilla JS)"]
    end
    subgraph WordPress
        REST["Rest_Controller<br/>/wp-json/eu261dc/v1"]
        RL[Rate_Limiter]
        ENG["Rules_Engine<br/>(pure PHP)"]
        AR[(wp_eu261dc_airports)]
        CR[(wp_eu261dc_checks)]
        FAC[Flight_Api_Client]
        WH[Webhook_Dispatcher]
        CRON((WP-Cron))
        IMP[Airport_Importer]
    end
    AS[(AviationStack API)]
    OA[(OurAirports CSV)]
    EXT[Webhook receiver]

    UI -- "GET /airports, POST /check, GET /flight" --> REST
    REST --> RL
    REST --> ENG
    REST --> AR
    REST -- log --> CR
    REST --> FAC -- "cached in transients" --> AS
    REST -. "do_action('eu261dc_check_completed')" .-> WH
    WH -- "queues" --> CRON
    CRON -- "signed POST, retries" --> EXT
    CRON -- weekly --> IMP -- "download + upsert" --> OA
    IMP --> AR
    CRON -- daily cleanup --> CR
```

Every `add_action` and `add_filter` lives in one file,
[`class-plugin.php`](includes/class-plugin.php), so it reads as a map of how the
plugin attaches to WordPress. Each class has one job:

| File | Responsibility |
| --- | --- |
| `eu261-delay-checker.php` | Plugin header, constants, autoloader, activation hooks |
| `includes/class-plugin.php` | Builds the services and wires every hook |
| `includes/class-rules-engine.php`, `class-check-input.php`, `class-check-result.php` | The EU261 decision |
| `includes/class-distance.php`, `class-eu-territory.php`, `class-airport.php` | Haversine distance, which countries count, airport value object |
| `includes/class-schema.php` | Custom tables via `dbDelta`, schema versioning |
| `includes/class-airport-repository.php`, `class-check-repository.php` | All SQL, through `$wpdb->prepare()` |
| `includes/class-airport-importer.php` | Streams and imports the OurAirports CSV |
| `includes/class-flight-api-client.php` | AviationStack lookup, caching, throttling |
| `includes/class-rest-controller.php` | REST routes, argument schemas, permissions |
| `includes/class-rate-limiter.php` | Per-visitor limits in transients |
| `includes/class-webhook-dispatcher.php` | Queues, signs, sends and retries webhooks |
| `includes/class-cron.php` | Scheduled events |
| `includes/class-frontend.php`, `templates/`, `assets/` | Shortcode, renderer, assets, JSON-LD |
| `blocks/checker/` | Dynamic block (`block.json`, editor script, server render) |
| `includes/admin/` | Settings and Tools screens |
| `uninstall.php` | Removes tables, options, transients and events |

## WordPress APIs used, and why

| API | Where | Why |
| --- | --- | --- |
| Plugin API (actions and filters) | `class-plugin.php` | All wiring in one place. The plugin also defines its own hooks (below) so other code can extend it, and uses one internally: webhooks listen to `eu261dc_check_completed` instead of being called by the REST code. |
| Activation, deactivation, uninstall | main file, `uninstall.php` | Create tables on activation, stop cron on deactivation, remove all data only on uninstall. |
| `$wpdb` and `dbDelta` | `class-schema.php`, repositories | Two custom tables. Airports are reference data and checks are a log; neither fits posts or post meta. Every query is prepared, `LIKE` terms go through `esc_like`, and table names use the `%i` placeholder. |
| Options API | `class-settings.php` | One `eu261dc_settings` array, read with defaults. |
| Transients | flight client, rate limiter, importer | A TTL cache for API responses (30 days once a flight has landed, 15 minutes otherwise), rate-limit counters, an import lock, and a "quota used up" flag. The monthly lookup budget is an option. |
| WP-Cron | `class-cron.php`, webhooks | Weekly airport import, daily log cleanup, background webhook delivery with retries. |
| REST API | `class-rest-controller.php` | `GET /airports`, `POST /check`, `GET /flight`, with argument schemas and `permission_callback`s. |
| HTTP API | importer, flight client, webhooks | `download_url()` for the CSV, `wp_remote_get()` for the API, and `wp_safe_remote_post()` for webhooks, which refuses private network addresses. |
| Settings API | `admin/class-settings-page.php` | `register_setting()` with a sanitize callback; WordPress handles the form, nonce and saving. |
| Shortcode API | `class-frontend.php` | `[eu261_checker title="…"]`. |
| Block API | `blocks/checker/` | A dynamic block from `block.json`, rendered by the same PHP as the shortcode. No build step. |
| Script and style loading | `class-frontend.php` | Assets are registered on `init` and enqueued only when the checker renders. The script uses `strategy => defer`, and the stylesheet goes in `<head>` on pages that contain the checker, so the layout doesn't shift. |
| Nonces and capabilities | REST, admin | `wp_rest` nonce on the routes that cost something, `manage_options` plus `check_admin_referer()` on admin actions. |
| i18n | everywhere | Every string goes through `__()` and its relatives, with the `eu261-delay-checker` text domain. |

## Extending

| Hook | Type | Arguments |
| --- | --- | --- |
| `eu261dc_eu_country_codes` | filter | `string[] $codes`: ISO codes treated as EU261 territory |
| `eu261dc_compensation_result` | filter | `array $result`, `Check_Input $input` |
| `eu261dc_check_completed` | action | `int $check_id`, `array $result` |
| `eu261dc_rate_limits` | filter | `array $limits`: bucket ⇒ `[ max, window seconds ]` |
| `eu261dc_client_ip` | filter | `string $ip`, for sites behind a trusted proxy |
| `eu261dc_monthly_lookup_budget` | filter | `int $budget`: AviationStack requests per month (default 90) |
| `eu261dc_json_ld` | filter | `array $data`: the schema.org object |

Themes can restyle the checker by overriding its CSS custom properties
(`--eu261dc-accent`, `--eu261dc-paper`, `--eu261dc-radius` and so on) on `.eu261dc-checker`.

### Receiving webhooks

Each request has `X-EU261DC-Event: check.eligible` and
`X-EU261DC-Signature: sha256=<HMAC-SHA256 of the raw body with your secret>`:

```js
import crypto from 'node:crypto';

function isFromEu261Checker( rawBody, signatureHeader, secret ) {
	const expected = 'sha256=' + crypto.createHmac( 'sha256', secret ).update( rawBody ).digest( 'hex' );
	return signatureHeader.length === expected.length &&
		crypto.timingSafeEqual( Buffer.from( signatureHeader ), Buffer.from( expected ) );
}
```

## Security and privacy

- **Input** is validated by REST argument schemas and sanitized before use. **Output** is
  escaped where it's printed (`esc_html`, `esc_attr`, `esc_url`). The JS writes API data
  with `textContent` only.
- `/airports` is public by design and is called without a nonce. `/check` and `/flight`
  require the page's REST nonce, so other sites can't trigger them through a visitor's
  browser (CSRF). That isn't an anti-bot measure, since logged-out visitors all share
  the same nonce, which is why all three routes are also rate-limited per visitor.
  Rate-limit counters are keyed by a salted hash of the IP (`wp_hash()`), never the IP.
- The AviationStack key never reaches the browser. API failures return only a fixed
  error code, so nothing the provider echoes back can leak. The settings page never
  prints the saved key.
- Checks store no names, emails or IP addresses, and are deleted after a configurable
  retention period (90 days by default).
- Known trade-offs: a full-page cache can serve an expired nonce. Airport search still
  works, and a check asks the visitor to reload the page; excluding checker pages from
  page caching avoids it. Rate limits use transients, which are not atomic, so a burst
  of simultaneous requests can slightly exceed a limit; atomic counters would need
  `wp_cache_incr()` with a persistent object cache.

## Development

```bash
npm run lint:php    # PHP_CodeSniffer with WordPress Coding Standards
npm run test:php    # PHPUnit: rules engine, distance, territory, importer, API parsing, quota, webhooks
npm run test:js     # Node's test runner: airport code parsing and delay maths in checker.js
npm run wp -- …     # WP-CLI in the wp-env container
```

CI runs PHPCS and PHPUnit on PHP 8.1 and 8.3, and the JavaScript tests, on pushes to
`main` and on pull requests.

## Data and licences

- Airport data: [OurAirports](https://ourairports.com/data/), public domain.
- Flight data (optional): [AviationStack](https://aviationstack.com/), under its own terms.
- Plugin code: GPL-2.0-or-later.

This plugin estimates eligibility and is not legal advice.
