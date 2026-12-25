=== Apollo Venue Manager ===
Contributors: apollowebuk
Tags: venue, opening hours, locations, business, restaurant
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.1
License: GPL-2.0-only
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage venue locations, contact details and facilities centrally and display them on any WordPress theme.

== Description ==

Apollo Venue Manager provides a central place to manage multiple venue records, including addresses, telephone numbers, public email addresses, websites and facilities.

Display published venue details using the [apollo_venue id="123"] shortcode, replacing 123 with the venue post ID. No Apollo account or external service is required.

Weekly opening hours support up to two opening intervals per day, including overnight hours, closed days and unspecified days. Date-specific special hours and closures can be entered in the venue editor, with an optional venue timezone. Native Venue details, Venue map and Venue opening status blocks are available with a searchable venue selector. Venue details include optional social links and Place structured data. Maps support configurable zoom and visitor activation.

== Installation ==

1. Upload the plugin folder to wp-content/plugins/.
2. Activate Apollo Venue Manager from the Plugins screen.
3. Open Venues in the WordPress administration menu and create a venue.
4. Publish the venue and insert a Venue details, Venue map or Venue opening status block, or use the corresponding shortcode.
5. See Venues > Overview for the shortcode generator and Venues > Help & Support for setup and troubleshooting guidance.

== Frequently Asked Questions ==

= Do I need an Apollo theme? =

No. The plugin is designed to work independently of the active theme.

= Does the plugin require an external service? =

No for core venue details and opening hours. Optional maps and address lookup use external providers.

= Where can I get help? =

See Venues > Help & Support for built-in guidance. Community support is planned through WordPress.org after publication. Administrators can copy a diagnostic report without API keys.

= Does it support multisite and MCP? =

The plugin uses per-site venue records and settings, including when network activated. Configure each site separately. Native WordPress abilities require a compatible authenticated MCP adapter for external AI access. See Venues > Help & Support > MCP integration. CSV tools are in Help & Support and linked from the venue editor.

= Can I show facility icons? =

Enable Font Awesome 6 Free in Venue settings. Optionally enable automatic fallback to reuse existing compatible glyphs or display bundled Font Awesome Free 6.7.2 SVG icons (Fonticons, Inc., CC BY 4.0, https://creativecommons.org/licenses/by/4.0/). Enter one facility per line. Recognised labels receive decorative icons; all text remains visible. No external font requests are made by Venue Manager. Only list accessibility facilities confirmed by the venue.

= How do I change the venue layout? =

Use Venues > Shortcode Generator or the Venue details block. Default preserves the original stacked display. Choose Compact and position the map left or right. Older two- and three-column shortcodes remain supported. The generator previews saved data at desktop, tablet and mobile widths without loading external maps. Example: [apollo_venue id="123" layout="four" map="left"]. Compact separate details, hours, facilities and map; empty optional sections are omitted. Layouts stack on narrow screens.

= How do I check API connections? =

Save credentials first. Geoapify tests retain the last result and timestamp for the current key. Google Maps Embed requires browser verification on the authorised website; saving a key does not prove it works. Tests may consume provider credits.

== Screenshots ==

1. The Lazy Boar contact page shows a loaded OpenStreetMap, venue details, weekly hours and live opening status.
2. On a phone, the venue details stack vertically and visitors can choose whether to load the map.
3. Enter the venue address, telephone number and public email in WordPress.
4. Set weekly opening hours, mark closed days and add a second service on the same day.
5. Choose a map provider, enter coordinates and adjust the venue marker settings.
6. Select a venue, layout and map position, then copy a shortcode for the venue, map or opening status.

== Changelog ==

= 1.0.1 =
* Use a distinct Apollo Venue Manager prefix and preserve existing venues, settings, blocks and shortcodes on upgrade.
* Apply consistent branding inside Venue Manager screens without using the global admin notices area.
* Tighten validation of administrative request fields.

= 1.0.0 =
* First public release of Apollo Venue Manager.
* Manage contact details, facilities, weekly schedules and date-specific hours per venue.
* Display venue information, live status and optional maps with blocks or shortcodes.
* Includes the shortcode generator, CSV tools and per-site settings on multisite.

= 0.8.0 =
* Native dynamic blocks, visitor-activated maps, zoom, social links, structured data and setup dashboard.
* Global map settings, optional Geoapify address lookup and connection test.
* Date and time pickers with editable special opening periods.
* Consent-aware map loading and legacy Google key migration.

= 0.7.0 =
* Refresh opening status through a same-site REST endpoint every minute while the page is visible.

= 0.6.0 =
* Opening status shortcode with special-date precedence, overnight weekly hours and a 30-minute closing-soon threshold.

= 0.5.0 =
* Date-specific special hours, closures and venue timezone settings.

= 0.4.0 =
* Optional lazy-loaded OpenStreetMap and Google Maps embeds and directions links.

= 0.3.0 =
* Split opening hours, venue list shortcode and address columns, contextual help and responsive admin styling.

= 0.2.0 =
* Weekly opening hours editor and shortcode display.

= 0.1.0 =
* Initial venue records, contact details, facilities and shortcode.

== External services ==

Maps require valid venue coordinates and an enabled provider. OpenStreetMap is the global default. Click-to-load is the default loading mode. The selected map provider receives the venue coordinates, visitor IP address and browser request information when an embed loads, including automatic loading when enabled and consented to. Directions links open Google Maps for Google embeds or OpenStreetMap for OpenStreetMap and Leaflet, sharing the destination and browser request information when followed. Google embeds additionally require a restricted Maps Embed API key. The map-only shortcode is [apollo_venue_map id="123"]. Site developers can use the apollo_venue_manager_allow_map_embed filter to suppress embeds; automatic loading can use WP Consent API or a custom consent callback.

* OpenStreetMap: https://www.openstreetmap.org/ — privacy: https://osmfoundation.org/wiki/Privacy_Policy — attribution: https://www.openstreetmap.org/copyright
* Google Maps: https://maps.google.com/ — terms: https://www.google.com/intl/en/help/terms_maps/ — privacy: https://policies.google.com/privacy

Geoapify address autocomplete is optional and requires an administrator-configured key. Address lookup sends the entered search text, country filter and configured API key from your server to https://api.geoapify.com. Testing the saved key also contacts Geoapify. The provider receives your server IP address. Manual address and coordinate entry remains available.
The optional interactive Leaflet map uses locally bundled Leaflet 1.9.4 (BSD 2-Clause licence) and Geoapify map tiles. When activated, tile requests transmit the visitor IP address, browser request information, tile coordinates and configured browser-visible API key to Geoapify. Tile coordinates describe the displayed map area. Restrict the key to authorised websites and configure consent before automatic loading. Leaflet itself does not require an external service. Source: https://github.com/Leaflet/Leaflet

Geoapify terms: https://www.geoapify.com/terms-and-conditions/
Geoapify privacy: https://www.geoapify.com/privacy-policy/

Opening status: [apollo_venue_status id="123"]. Initially calculated when the page is rendered, then refreshed through a no-store REST endpoint when JavaScript is enabled. Configure caching layers to respect the endpoint's no-store header. Next scheduled opening is searched up to 14 days ahead.


== Map consent integration ==

Click-to-load is the default. Lazy and immediate loading use a custom window.avmMapConsent(provider) callback when present, otherwise the WP Consent API marketing category. The callback must return boolean true only when the relevant provider has consent. Provider values are osm, google and leaflet. The integration must dispatch a document event named avm:consent-changed after consent changes. On withdrawal the plugin removes loaded frames and restores their buttons; this cannot undo information already transmitted. Manual activation is a separate visitor action. Sites requiring stricter blocking can use the apollo_venue_manager_allow_map_embed PHP filter; avoid visitor-specific PHP decisions on shared cached pages.

No built-in CookieYes adapter is claimed. Configure and test your consent platform before enabling automatic loading.
