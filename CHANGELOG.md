# Changelog

All notable changes to this project are documented in this file.

## [1.0.4] - 2026-07-01

### Fixed

- A `bunny://...` letoltesi URL-eket a WooCommerce admin menteskor mar nem probalja helyi fajlkent ervenyesiteni.
- A plugin a bekuldott Bunny parent directory-ket mentes elott automatikusan felveszi a Woo Approved Download Directories listaba.

## [1.0.3] - 2026-07-01

### Fixed

- A secret mezők mentése idempotens lett, így a WordPress ismételt sanitizer-hívása nem titkosítja újra a már titkosított Bunny kulcsokat.
- A korábban kettősen titkosított kulcsokat a plugin kompatibilisen feloldja, ezért nem kell azokat újra megadni.

## [1.0.2] - 2026-07-01

### Fixed

- A teljes Bunny Storage Zone URL, például `https://storage.bunnycdn.com/inspiration-files`, most az endpoint mellett az üres Storage Zone Name mezőt is automatikusan kitölti az URL első path szegmenséből.

## [1.0.1] - 2026-07-01

### Fixed

- A Storage Endpoint és CDN Hostname mezők most teljes `http://` vagy `https://` URL copy-paste értéket is elfogadnak, majd biztonságosan hostname-re normalizálják azt.

## [1.0.0] - 2026-07-01

### Added

- WooCommerce letöltési adapter `bunny://` fájlútvonalakhoz, a natív download permission, limit és expiry ellenőrzések megtartásával.
- Bunny Advanced Token Authentication HMAC-SHA256 signed URL generálás és 302 CDN redirect.
- Bunny Storage mappalistázó és fájlválasztó a klasszikus WooCommerce-termékszerkesztőben.
- Titkosított, `autoload = no` Bunny Storage és CDN kulcstárolás, maszkolt admin mezőkkel és külön törlési lehetőséggel.
- Storage kapcsolat- és signed URL-teszt, maszkolt debug log, opcionális uninstall cleanup.
- Path traversal, kontrollkarakter, SSRF, CSRF és jogosultsági védelmek.
- Izolált path-, token- és titkosítási regressziós tesztek.
