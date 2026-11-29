=== EU261 Delay Checker ===
Contributors: davidupdesign
Tags: flight, delay, compensation, eu261, travel
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tells passengers whether a delayed flight qualifies for compensation under EU Regulation 261/2004, and how much.

== Description ==

Visitors enter the route, how late they arrived, and whether the airline is based in the EU. The plugin works out the great-circle distance between the airports, applies the EU261 rules and shows the amount with a plain-language explanation.

* Airport search over about 3,200 airports, imported weekly from the public-domain OurAirports dataset.
* Optional flight lookup with an AviationStack key: a flight number and date fill in the route and delay.
* Signed webhooks for eligible results, delivered in the background with retries.
* Shortcode `[eu261_checker]` and a Gutenberg block.
* schema.org JSON-LD on pages that show the checker.
* Loads its CSS and JS only where the checker is used.

The result is an estimate, not legal advice. Cancellations, denied boarding, UK261 and extraordinary circumstances are not assessed.

== Installation ==

1. Upload the `eu261-delay-checker` folder to `/wp-content/plugins/`, or install the zip from Plugins → Add New.
2. Activate the plugin. Airport data is imported on the next page load.
3. Add the EU261 Delay Checker block, or the `[eu261_checker]` shortcode, to a page.
4. Optional: add an AviationStack key in Settings → EU261 Checker, or define `EU261DC_AVIATIONSTACK_KEY` in wp-config.php.

== Frequently Asked Questions ==

= Does it store personal data? =

No. Each check logs the route, delay and result only, with no names, emails or IP addresses, and checks are deleted after the retention period you set (90 days by default).

= Why do I need to say whether the airline is EU-based? =

Flights into the EU from outside are covered only when the airline is an EU, EEA or Swiss carrier. Choose "Not sure" and the checker shows what you would get if it is.

= How do I verify webhooks? =

Each request carries an `X-EU261DC-Signature` header: `sha256=` followed by the HMAC-SHA256 of the raw body, keyed with the signing secret from the settings page.

== Changelog ==

= 1.0.0 =
* First release.
