# K2 Locations

A lightweight WordPress plugin for one ordered list of office locations per site. The same list drives a Leaflet map with cards, a map on its own and a card list, so each office is edited in one place.

**Developed by [Yahor Buiniakou](https://github.com/buiniakou) / K2 Analytics.** License: GPL-2.0-or-later.

## Features

- **Settings → Locations**: add, edit, enable/disable, delete and reorder locations with accessible Up/Down buttons (these also work without JavaScript). Fields: name, street and suite, city, state, ZIP, phone, latitude/longitude, Google Business Profile URL and an optional landing page. Also sets the site accent color.
- **Validation**: requires `manage_options` and nonces. Coordinates are range-checked, URLs must be http(s), phones need 7–15 digits and become normalized `tel:` links (`+17027271152`). A rejected save keeps what you typed and highlights the fields to fix. Stale forms from another window can't overwrite newer data without confirmation.
- **JSON import/export**: the import is checked in full before anything changes and won't replace existing locations unless you confirm. Nothing is added on activation.
- **Server-rendered output** that works without JavaScript, without map tiles and without coordinates. Locations with no coordinates keep their card and get no pin. Missing profile links are hidden.
- **Leaflet 1.9.4 bundled locally** (BSD-2-Clause) with desaturated OpenStreetMap tiles and numbered pins:
  - maps start only when scrolled near and fit all pins on first display
  - wheel zoom is off; zoom controls and touch work
  - zoom doesn't reset when a popup opens or after the visitor pans
  - works with several instances per page, hidden tabs and resizing
  - nearby pins are spread apart so they don't overlap
- **Assets load only when needed**: list and footer layouts load no map assets, and Leaflet loads once per page. CSS is scoped under `.k2loc` and inherits theme typography. No dependency on Flatsome, ACF, Google API keys or a page builder. When Flatsome's UX Builder is present, an optional element is added.

## Shortcodes

| Shortcode | Output |
|---|---|
| `[k2_locations]` | Map left, cards right (stacked on narrow screens). 1–3 cards stack beside the map at its height; 4+ form a grid. |
| `[k2_locations layout="map"]` | Map only (text list without JS) |
| `[k2_locations layout="list"]` | Cards only, filling the row and wrapping responsively |

Optional attributes: `height="compact|standard|tall"` (map height: 300 / 380 / 480px on desktop, 240 / 300 / 360px on phones; the site default is set in Settings → Locations) and `map_label="…"` (the map's accessible name). Card titles are `h3`. Put section titles, padding and buttons around the shortcode in your page builder.

## Installation

1. Download `k2-locations-1.1.0.zip` from [Releases](../../releases).
2. Go to **Plugins → Add New Plugin → Upload Plugin**, then activate.
3. Add locations in **Settings → Locations**, or import a JSON file in the format the Export button produces.
4. Place the shortcode. If you used an inline map snippet before, remove it so the map isn't shown twice.

## Developer filters

- `k2loc_tile_layer`: switch the tile provider. The default OpenStreetMap tiles are for light use only (see the OSMF tile usage policy). Return `['url' => …, 'attribution' => …, 'options' => ['maxZoom' => 19]]`.
- `k2loc_leaflet_handle`: the Leaflet script handle to depend on. It defaults to a `leaflet` handle already registered by another plugin, otherwise the bundled copy.
- CSS custom properties on `.k2loc`: `--k2loc-accent`, `--k2loc-card-bg`, `--k2loc-radius`, `--k2loc-gap`, `--k2loc-card-gap`, `--k2loc-card-min` (minimum card width, default 230px), `--k2loc-tile-filter`.

## Changelog

### 1.1.0
- Map height presets (Compact, Standard, Tall): site default in Settings → Locations, `height="…"` per shortcode, and in the Flatsome element.
- Beside the map, 1–3 cards stack in one column and stretch to the map height; 4+ form a grid.
- Cards-only layout fills the row and wraps responsively.
- Removed the footer layout and the card title tag option (titles are always `h3`). Old shortcodes using them still render; `layout="footer"` now shows map and cards.

### 1.0.1
- More compact cards: 2×2 grid beside the map on desktop, number on the title line, tighter padding and text. The map-and-cards block is about half as tall.

### 1.0.0
- Initial release.
