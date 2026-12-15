=== K2 Locations ===
Contributors: Yahor Buiniakou (K2 Analytics)
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

One ordered list of office locations per site, shown as a Leaflet map with cards, a map on its own, or cards on their own.

== Description ==

Manage locations under Settings → Locations. Use the shortcode anywhere: the Shortcode block or a Flatsome UX Builder text element (an optional K2 Locations element is added when Flatsome is active).

* [k2_locations]               Map left, cards right (stacked on narrow screens). 1–3 cards stack beside the map; 4+ form a grid.
* [k2_locations layout="map"]  Map only
* [k2_locations layout="list"] Cards only, filling the row (no map assets)

Optional attributes: height="compact|standard|tall" (map height; default is set under Settings → Locations: compact 300px, standard 380px, tall 480px on desktop), map_label="…" (accessible name of the map). Card titles are h3.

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

= 1.1.0 =
* Map height presets: Compact, Standard, Tall. Site default under Settings → Locations; per shortcode with height="…"; also in the Flatsome element.
* Beside the map, 1–3 cards stack in one column and stretch to the map height; 4+ form a grid.
* Cards-only layout fills the row and wraps responsively.
* Removed the footer layout and the card title tag option (titles are always h3). Old shortcodes with these attributes still render: layout="footer" now shows map and cards.

= 1.0.1 =
* More compact cards: cards flow into a 2×2 grid beside the map on desktop, the number sits on the title line, tighter padding and text. Map minimum height 320px. The map-and-cards block is about half as tall.

= 1.0.0 =
* First release.
