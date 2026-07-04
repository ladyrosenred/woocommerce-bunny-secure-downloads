# In-Spiration Bunny.net Secure Downloads for WooCommerce

A plugin WooCommerce letölthető termékeit kapcsolja össze egy Bunny Storage Zone-nal és az ahhoz tartozó Bunny CDN Pull Zone-nal. A vásárló a WooCommerce saját jogosultság-ellenőrzésén keresztül indítja a letöltést, majd rövid lejáratú, Advanced Token Authentication aláírással védett CDN URL-re kap HTTP 302 átirányítást. A WordPress szerver nem tölti le és nem streameli a fájlt.

## Követelmények

- WordPress 6.5 vagy újabb
- WooCommerce 8.2 vagy újabb
- PHP 8.0 vagy újabb
- PHP OpenSSL vagy Sodium kiterjesztés
- egy Bunny Storage Zone
- egy, a Storage Zone-hoz kapcsolt Bunny CDN Pull Zone
- a Pull Zone-on bekapcsolt **Advanced Token Authentication**

Az MVP egy Storage Zone-t és egy Pull Zone-t kezel. A Basic MD5 Token Authentication nem kompatibilis a plugin által generált `HS256-` tokenekkel.

## Bunny beállítása

1. A Bunny vezérlőpultban hozz létre egy Storage Zone-t, vagy válassz egy meglévőt.
2. A Storage Zone **FTP & API Access** oldaláról másold ki a Storage Zone password/Access Key értékét. Ez nem a Bunny fiók API kulcsa.
3. Hozz létre egy CDN Pull Zone-t, amelynek originje a Storage Zone.
4. Állíts be Bunny hostnevet vagy saját HTTPS hostnevet a Pull Zone-hoz.
5. A Pull Zone **Security → Token Authentication** részén kapcsold be a tokenvédelmet, és másold ki a URL Token Authentication Key értékét.
6. A Pull Zone konfigurációja az **Advanced Token Authentication (HMAC-SHA256)** típussal egyezzen. A plugin közvetlen fájlokhoz query string formátumú tokent használ.

Aktuális Bunny referencia:

- [Advanced Token Authentication](https://docs.bunny.net/cdn/security/token-authentication/advanced)
- [Storage API](https://docs.bunny.net/api-reference/storage)
- [Storage fájlok listázása](https://docs.bunny.net/api-reference/storage/browse-files/list-files)

## Telepítés

1. Töltsd fel a `in-spiration-bunny-net-secure-downloads-for-woocommerce.zip` fájlt a WordPress **Bővítmények → Új hozzáadása → Bővítmény feltöltése** oldalon.
2. Aktiváld a plugint.
3. Éles környezetben adj legalább 32 karakteres, véletlen kulcsot a `wp-config.php` fájlhoz:

```php
define( 'WC_BUNNY_SECRET_KEY', 'legalabb-32-karakteres-veletlen-titkos-kulcs' );
```

4. Nyisd meg a **WooCommerce → Bunny Downloads** oldalt.

## WordPress beállítások

- **Plugin engedélyezése:** a `bunny://` letöltési adapter be- vagy kikapcsolása.
- **Storage Zone Name:** a Bunny Storage Zone neve.
- **Storage Endpoint / Region:** például `storage.bunnycdn.com`, `ny.storage.bunnycdn.com` vagy a teljes `https://storage.bunnycdn.com/inspiration-files` Storage Zone URL. Teljes URL beillesztésekor a plugin az üres Storage Zone Name mezőt is automatikusan kitölti.
- **Storage Access Key:** kizárólag a szerveroldali fájllistázáshoz használt Storage Zone password.
- **CDN Hostname:** például `files.example.com` vagy `https://files.example.com/`. A teljes URL copy-paste értéket a plugin automatikusan hostname-re normalizálja.
- **CDN Token Authentication Key:** a Pull Zone URL Token Authentication Key értéke.
- **URL lejárata:** 30 és 86400 másodperc közötti idő, alapértéke 300.
- **Root Path:** opcionális közös mappa, például `downloads`.
- **Debug mód:** maszkolt WooCommerce diagnosztikai napló.
- **Adatok törlése:** csak bekapcsolva törli az opciót uninstallkor.

A két secret üresen hagyva nem változik. Külön checkboxszal törölhetők. Mentés után nem kerülnek vissza a HTML-be, csak maszkolt állapot látható.
A secret sanitizer idempotens: a WordPress ismételt sanitize-futása nem titkosítja újra a már titkosított értéket. A korábbi kettős titkosítású értékeket a plugin kompatibilisen olvassa.

## Fájl kiválasztása WooCommerce-termékhez

1. Nyiss meg egy egyszerű vagy variálható WooCommerce-terméket a klasszikus termékszerkesztőben.
2. Jelöld be a **Letölthető** opciót.
3. Adj hozzá egy letölthető fájlsort.
4. Kattints a **Tallózás Bunny Storage-ból** gombra.
5. Navigálj a mappák között, majd válassz fájlt.

A fájl URL mezőbe ilyen belső hivatkozás kerül:

```text
bunny://edzestervek/kezdo-program.pdf
```

A `bunny://` utáni rész a beállított Root Path-hoz képest relatív. A plugin nem használ fájlkiterjesztés-whitelistet, ezért PDF, ZIP, Office, kép, hang, videó és kiterjesztés nélküli fájl is kiválasztható.

## Letöltési folyamat

1. A WooCommerce ellenőrzi az order állapotát, a download permissiont, a letöltésszám-korlátot, a lejáratot és a bejelentkezési követelményt.
2. Csak ezután hívja meg a plugin saját `bunny://` letöltési metódusát.
3. A plugin normalizálja és validálja az útvonalat.
4. Elkészíti az Advanced Token Authentication HMAC-SHA256 URL-t.
5. HTTP 302 válasszal a Bunny CDN-re irányít.

Más WooCommerce fájl-URL-ek és letöltési metódusok változatlanok maradnak. A plugin nem valósít meg saját membership- vagy subscription-jogosultságot; az ilyen kiegészítők WooCommerce-be épülő download permissionjeit használja.

## Biztonsági modell

- A Storage Access Key és a Token Authentication Key hitelesített titkosítással kerül a `wcbsd_settings` `wp_options` rekordba, `autoload = no` beállítással.
- Elsődleges titkosítás: AES-256-GCM OpenSSL-lel; fallback: Sodium `secretbox`.
- A titkosítási kulcs a `WC_BUNNY_SECRET_KEY` konstansból származik. Ha ez hiányzik, a fallback az `AUTH_KEY` és `SECURE_AUTH_KEY`, ezért a másik környezetbe történő backup/restore után a kulcsok csak az azonos WordPress saltokkal fejthetők vissza.
- A secret értékek nem kerülnek frontend vagy admin JavaScriptbe, HTML source-ba és debug logba.
- Az admin AJAX végpontok nonce-ot és `manage_woocommerce` vagy `manage_options` capabilityt ellenőriznek.
- A Storage endpoint kizárólag `*.storage.bunnycdn.com` lehet, ezzel az admin oldali szerverkérés SSRF felülete korlátozott.
- A path validáció tiltja az üres, kontrollkarakteres, backslash-es, query/fragmentes és egyszeresen vagy többszörösen kódolt `..` útvonalakat.

**A plugin nem akadályozza meg 100%-osan a fájl továbbosztását, de nem ad publikus, stabil URL-t. A letöltési linkek rövid lejáratúak és Bunny CDN Token Authentication védi őket.**

## Ismert korlátok

- Egy Storage Zone és egy Pull Zone támogatott.
- Nincs Bunny Storage feltöltés, törlés vagy tömeges import.
- A fájltallózó a klasszikus WooCommerce-termékszerkesztő downloadable files felületéhez készült.
- Nincs IP-lock, országkorlátozás, directory token vagy letöltési dashboard.
- A Pull Zone IP Validation beállítását ne kapcsold be; a plugin nem köt tokent kliens-IP-hez.
- A kapcsolat teszt élő Bunny hitelesítő adatok nélkül nem futtatható.

## Fejlesztés és tesztelés

Izolált path-, token- és titkosítási tesztek:

```bash
php tests/run.php
```

Minden PHP fájl lintelése:

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
```

A token generátor publikus, unit-szerűen tesztelhető metódusa:

```php
$generator->generate_signed_url( 'folder/file.pdf', time() + 300 );
```

## Licenc

GPL-2.0-or-later.
