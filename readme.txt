=== K2 Locations ===
Contributors: Yahor Buiniakou (K2 Analytics)
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later

One ordered list of office locations per site, shown as a Leaflet map with cards, a card list or a compact footer.

== Description ==

Manage locations under Settings → Locations. Use the shortcode anywhere: the Shortcode block, a Flatsome UX Builder text element or a footer block.

* [k2_locations]                 Map left, cards right (stacked on narrow screens)
* [k2_locations layout="map"]    Map only
* [k2_locations layout="list"]   Cards only (no map assets)
* [k2_locations layout="footer"] Compact text links (no map assets)

Optional attributes: heading="h2|h3|h4|h5|h6|p|div" (card title tag, default h3), map_label="…" (accessible name of the map).

No Flatsome, ACF, Google API key or page builder is required. No client data is added on activation.

== Developer filters ==

k2loc_tile_layer: change the tile provider (recommended for higher traffic; the default OpenStreetMap tiles are for light use under the OSMF tile usage policy). Return an array with 'url', 'attribution' (HTML, links only) and 'options' (maxZoom, minZoom, maxNativeZoom, subdomains, tileSize, zoomOffset, detectRetina).

    add_filter( 'k2loc_tile_layer', function () {
        return array(
            'url'         => 'https://tiles.example.com/{z}/{x}/{y}.png?key=YOUR_KEY',
            'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, &copy; Example Tiles',
            'options'     => array( 'maxZoom' => 19 ),
        );
    } );

k2loc_leaflet_handle: script handle of Leaflet to depend on. Defaults to an already registered "leaflet" handle if another plugin provides one, otherwise the bundled Leaflet 1.9.4.

CSS custom properties on .k2loc: --k2loc-accent, --k2loc-card-bg, --k2loc-radius, --k2loc-gap, --k2loc-card-gap, --k2loc-card-min (minimum card width before cards wrap to fewer columns, default 230px), --k2loc-tile-filter.

== Third-party ==

Leaflet 1.9.4, BSD-2-Clause, bundled in assets/vendor/leaflet (see LICENSE there).

== Changelog ==

= 1.0.1 =
* More compact cards: cards flow into a 2×2 grid beside the map on desktop, the number sits on the title line, tighter padding and text. Map minimum height 320px. The map-and-cards block is about half as tall.

= 1.0.0 =
* First release.
