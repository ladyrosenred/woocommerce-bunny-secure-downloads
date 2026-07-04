# Feladat: In-Spiration Bunny.net Secure Downloads for WooCommerce plugin fejlesztése

Készíts egy WordPress / WooCommerce plugint, amely WooCommerce digitális letölthető termékekhez Bunny Storage + Bunny CDN Pull Zone alapú, nem publikus, tokenes, lejáró letöltési linkeket biztosít.

A plugin célja nem teljes fájlkezelő rendszer, hanem egy szűk, stabil WooCommerce download adapter.

## Projektkörnyezet

A fejlesztés BlackFit rendszerhez készül, de legyen általánosan használható open source WordPress plugin.

Használd a WordPress/WooCommerce fejlesztési best practice-eket. Használd a rendelkezésre álló WordPress skilljeidet. Nézd meg a meglévő `blackfit-core` plugint is, és keress benne újrahasznosítható részeket, különösen:

- admin settings struktúra;
- kulcsok / secret adatok titkosított tárolása;
- nonce kezelés;
- AJAX endpoint minták;
- admin UI minták;
- fájltallózás / modal / browser logika, ha van ilyen;
- helper osztályok;
- logging / debug helper.

Ne másolj át vakon kódot: csak azt használd újra, ami tiszta, biztonságos és illik ehhez a pluginhez.

---

## Plugin célja

A WooCommerce letölthető termékek fájlmezőjébe lehessen Bunny Storage fájlokat rendelni, például:

```text
bunny://edzestervek/kezdo-program.pdf
```

A vásárló / előfizető letöltéskor ne nyers, publikus Bunny linket kapjon, hanem a plugin:

1. hagyja, hogy WooCommerce ellenőrizze a vásárlói jogosultságot;
2. felismerje a `bunny://` fájlútvonalat;
3. generáljon egy rövid lejáratú Bunny CDN signed URL-t;
4. 302 redirecttel átirányítsa a felhasználót a Bunny CDN linkre;
5. a fájlt a Bunny CDN szolgálja ki, ne a WordPress szerver.

A letöltés működése:

```text
WooCommerce download permission
↓
Plugin felismeri: bunny://...
↓
Signed Bunny CDN URL generálás
↓
302 redirect
↓
Bunny CDN kiszolgálja a fájlt
```

---

## Kötelező funkciók

### 1. Egy Bunny Storage Zone + egy CDN Pull Zone támogatása

MVP-ben egy Storage Zone és egy Pull Zone teljesen elég.

Ne építs több Pull Zone / több tenant / több storage profilos logikát.

Admin beállítások:

- Bunny Storage Zone Name
- Bunny Storage Region / Endpoint
- Bunny Storage Access Key
- Bunny CDN Hostname
- Bunny CDN Token Authentication Key
- Default URL Expiry Seconds
- Root Path / Base Folder opcionálisan
- Debug mode opcionálisan

Példa:

```text
Storage Zone Name: blackfit-files
Storage Endpoint: storage.bunnycdn.com vagy régiós endpoint
Storage Access Key: ********
CDN Hostname: files.blackfit.hu
CDN Token Auth Key: ********
Default Expiry: 300
Root Path: /pdf/
```

---

### 2. Két külön Bunny kulcs kezelése

A plugin két külön kulcsot kezeljen.

#### Bunny CDN Token Authentication Key

Ez kell a letöltési URL-ek aláírásához.

Ebből készül a signed URL:

```text
https://files.blackfit.hu/edzestervek/kezdo-program.pdf?token=...&expires=...
```

#### Bunny Storage Access Key

Ez kell az admin fájlválasztóhoz, hogy a plugin listázni tudja a Bunny Storage fájlokat és mappákat.

Fontos:

- a Storage Access Key soha ne kerüljön frontendbe;
- a Token Auth Key soha ne kerüljön frontendbe;
- egyik kulcs se jelenjen meg debug logban;
- admin oldalon maszkolva jelenjenek meg.

---

### 3. Kulcsok titkosított eltárolása

A kulcsokat ne sima szövegként tárold.

Használj titkosított tárolást.

Elvárt működés:

- `wp_options` tárolás;
- `autoload = no`;
- `openssl_encrypt()` / `openssl_decrypt()` használata, ha elérhető;
- encryption key lehetőség szerint `wp-config.php` konstansból jöjjön.

Javasolt konstans:

```php
define('WC_BUNNY_SECRET_KEY', 'legalabb-32-karakteres-random-secret');
```

Ha a konstans nincs definiálva, legyen fallback, de jelezzen admin notice-ban, hogy éles rendszerhez javasolt a konstans beállítása.

A fallback lehet WordPress salt alapú, például `AUTH_KEY` / `SECURE_AUTH_KEY`, de dokumentáld, hogy ez kevésbé hordozható és nem ideális backup/restore esetén.

Követelmény:

- adatbázis exportban ne legyenek olvasható Bunny kulcsok;
- beállítás mentéskor sanitize;
- megjelenítéskor maszkolás;
- ha a mező üresen marad mentéskor, ne törölje a meglévő kulcsot;
- legyen külön „kulcs törlése” logika vagy checkbox, ha szükséges.

---

### 4. WooCommerce download integráció

A plugin illeszkedjen a WooCommerce letöltési flow-ba.

Cél: a WooCommerce végezze a jogosultságellenőrzést, ne a plugin találjon ki külön jogosultsági rendszert.

Keress megfelelő WooCommerce hookot/filtert a letölthető fájl path módosítására vagy a download redirect kezelésére.

Lehetséges irányok:

- `woocommerce_file_download_path`
- `woocommerce_download_file_redirect`
- WooCommerce download handler flow elemzése

A megoldás legyen kompatibilis a WooCommerce natív letöltési jogosultságával:

- vásárlás után letölthető termék;
- lejáró WooCommerce download permission;
- letöltésszám limit;
- aktív Memberships / Subscriptions jogosultság, ha WooCommerce oldalon ez már be van állítva.

Ne írj saját membership logikát.

---

### 5. `bunny://` séma támogatása

A plugin ismerje fel ezt:

```text
bunny://folder/file.pdf
```

Ez a Bunny Storage relatív path-ja.

A plugin ebből készítsen CDN URL-t:

```text
https://{cdn_hostname}/folder/file.pdf
```

Majd írja alá Bunny Token Authentication alapján.

Támogassa a normális URL encodingot.

Példák:

```text
bunny://edzestervek/kezdo-program.pdf
bunny://etrendek/hetfoi étrend.pdf
bunny://2026/julius/blackfit guide v1.pdf
```

Fontos path védelem:

- ne engedjen `../` útvonalat;
- ne engedjen üres pathot;
- ne engedjen kontrollkaraktereket;
- normalizálja a kezdő `/` jeleket;
- ne legyen fájlkiterjesztés-korlát.

---

### 6. Ne legyen fájlkiterjesztés-korlátozás

A plugin semmilyen kiterjesztés alapján ne tiltson.

Engedélyezett legyen például:

```text
.pdf
.zip
.docx
.xlsx
.jpg
.png
.mp3
.mp4
.mov
```

A plugin ne döntsön üzletileg arról, mi lehet letölthető. Ezt a WooCommerce termékbeállítás és a rendszergazda kezeli.

Biztonsági validáció legyen, de kiterjesztés whitelist ne.

---

### 7. Bunny Storage fájlválasztó adminban

Kell admin fájlválasztó.

WooCommerce termék szerkesztőben, a letölthető fájloknál legyen egy gomb:

```text
Choose from Bunny Storage
```

Vagy magyar UI esetén:

```text
Tallózás Bunny Storage-ból
```

A gomb nyisson egy modalt.

A modal tudja:

- Bunny Storage mappák listázása;
- mappába belépés;
- visszalépés;
- fájl kiválasztása;
- aktuális path megjelenítése;
- keresés opcionális, nem MVP-kötelező;
- hibaüzenet, ha nincs Access Key vagy rossz endpoint;
- kiválasztás után írja be a WooCommerce letölthető fájl URL mezőbe:

```text
bunny://path/to/file.ext
```

Ne CDN URL-t írjon be, hanem `bunny://` pathot.

A fájlválasztó AJAX-on keresztül működjön.

AJAX követelmények:

- csak admin;
- capability check: `manage_woocommerce` vagy `manage_options`;
- nonce check;
- Bunny Storage Access Key kizárólag szerveroldalon;
- JSON response;
- hibaüzenetek emberi nyelven.

---

### 8. Bunny Storage API használat

A fájlválasztóhoz használd a Bunny Storage API-t.

Szükséges:

- Storage Zone Name;
- Storage Endpoint / Region;
- Storage Access Key;
- path.

Listázásnál kezeld:

- fájl;
- mappa;
- méret;
- módosítás dátuma, ha elérhető;
- path.

Ne töltsd le a fájlokat a WordPress szerverre. Csak listázás kell.

---

### 9. Bunny CDN signed URL generálás

A letöltéshez ne a Storage API-t használd.

Ne ez legyen:

```text
WordPress → Storage API → WordPress streameli a fájlt
```

Hanem ez:

```text
WordPress → signed CDN URL → 302 redirect → Bunny CDN
```

A plugin a Bunny CDN Token Authentication szabályai szerint generáljon signed URL-t.

Használd a Bunny aktuális dokumentációját. Preferált: Advanced Token Authentication, ne elavult Basic MD5 megoldás, ha a Pull Zone ezt támogatja.

A token generálást külön service/helper osztályba tedd, például:

```php
WCBunnySecureDownloads\Bunny\SignedUrlGenerator
```

Legyen unit-szerűen tesztelhető metódus:

```php
generate_signed_url(string $relative_path, int $expires_at): string
```

---

## Plugin struktúra

Javasolt név:

```text
In-Spiration Bunny.net Secure Downloads for WooCommerce
```

Javasolt slug:

```text
in-spiration-bunny-net-secure-downloads-for-woocommerce
```

Javasolt namespace:

```php
WCBunnySecureDownloads
```

Javasolt fájlstruktúra:

```text
in-spiration-bunny-net-secure-downloads-for-woocommerce/
├─ in-spiration-bunny-net-secure-downloads-for-woocommerce.php
├─ readme.txt
├─ README.md
├─ includes/
│  ├─ Plugin.php
│  ├─ Admin/
│  │  ├─ SettingsPage.php
│  │  ├─ ProductDownloadPicker.php
│  ├─ Bunny/
│  │  ├─ StorageClient.php
│  │  ├─ SignedUrlGenerator.php
│  ├─ WooCommerce/
│  │  ├─ DownloadHandler.php
│  ├─ Security/
│  │  ├─ Encryption.php
│  │  ├─ PathSanitizer.php
│  ├─ Support/
│  │  ├─ Logger.php
├─ assets/
│  ├─ admin.js
│  ├─ admin.css
```

Ha composer/autoload van a projektben, használhatod. Ha nincs, egyszerű saját autoload vagy require struktúra is jó.

---

## Admin settings oldal

Legyen egy beállítási oldal WooCommerce alatt vagy Settings alatt.

Javasolt hely:

```text
WooCommerce → Settings → Bunny Downloads
```

vagy:

```text
WooCommerce → Bunny Downloads
```

Mezők:

```text
Enable plugin
Storage Zone Name
Storage Endpoint / Region
Storage Access Key
CDN Hostname
CDN Token Authentication Key
Default URL Expiry Seconds
Root Path
Debug mode
```

Legyen:

- connection test gomb Storage API-hoz;
- signed URL test gomb egy megadott path-ra;
- admin notice, ha WooCommerce nincs aktív;
- admin notice, ha hiányzik a CDN hostname vagy token key;
- admin notice, ha nincs `WC_BUNNY_SECRET_KEY`.

---

## Biztonsági követelmények

Kötelező:

- nonce minden admin formhoz és AJAX kéréshez;
- capability check;
- sanitize minden inputon;
- escape minden outputon;
- kulcsok soha ne kerüljenek frontend JS-be;
- kulcsok soha ne kerüljenek HTML source-ba;
- debug logban maszkolt kulcs;
- path traversal védelem;
- csak `bunny://` pathokra avatkozzon be;
- más WooCommerce download URL-eket hagyjon érintetlenül;
- uninstallkor opcionálisan törölje a beállításokat, de csak ha külön opció engedélyezett.

---

## Nem cél / ne csináld meg MVP-ben

Ne építsd bele első körben:

- saját membership rendszert;
- saját előfizetéskezelést;
- saját fizetési logikát;
- fájlfeltöltést Bunny Storage-ba;
- tömeges importot;
- több Pull Zone kezelést;
- több Storage Zone kezelést;
- frontend fájllistázást;
- letöltési statisztikai dashboardot;
- külön licenckezelést.

---

## Elfogadási kritériumok

A plugin akkor kész MVP szinten, ha ezek működnek:

### Beállítás

- Admin meg tudja adni a Storage Zone-t, endpointot, Storage Access Key-t, CDN hostname-et és Token Auth Key-t.
- Kulcsok titkosítva tárolódnak.
- Mentés után a kulcsok maszkolva jelennek meg.
- Connection test működik.

### Fájlválasztó

- WooCommerce termék szerkesztőben megjelenik a Bunny Storage tallózás gomb.
- Modalban lehet mappák között navigálni.
- Fájl kiválasztásakor a WooCommerce download URL mezőbe `bunny://...` kerül.
- Nincs fájlkiterjesztés-korlát.

### Letöltés

- Egy letölthető WooCommerce terméknél a fájl URL lehet `bunny://folder/file.pdf`.
- Vásárlás után a jogosult felhasználó le tudja tölteni.
- A letöltéskor a plugin signed Bunny CDN URL-t generál.
- A WordPress 302 redirectet ad a Bunny CDN-re.
- A CDN link rövid idő után lejár.
- Kijelentkezett vagy jogosulatlan felhasználó nem kap linket.
- Más, nem `bunny://` WooCommerce letöltések továbbra is működnek.

### Biztonság

- Nincs nyers Storage Access Key frontendben.
- Nincs nyers Token Auth Key frontendben.
- Nincs publikus, állandó Bunny CDN link a WooCommerce letöltésben.
- Path traversal nem működik.
- Debug log nem ír ki secretet.

---

## Dokumentáció

Készíts README.md-t ezekkel:

- mi a plugin célja;
- szükséges Bunny beállítások;
- Bunny Storage Zone létrehozása;
- CDN Pull Zone létrehozása Storage-hoz;
- Token Authentication bekapcsolása Pull Zone-on;
- WordPress beállítások;
- WooCommerce termékhez fájl kiválasztása;
- `bunny://` URL séma magyarázata;
- biztonsági modell;
- ismert korlátok;
- fejlesztői megjegyzések.

Írd bele világosan:

```text
A plugin nem akadályozza meg 100%-osan a fájl továbbosztását, de nem ad publikus, stabil URL-t. A letöltési linkek rövid lejáratúak és Bunny CDN Token Authentication védi őket.
```

---

## Fejlesztési sorrend

1. Nézd át a `blackfit-core` plugint újrahasznosítható részekért.
2. Nézd át a WooCommerce download flow-t és válaszd ki a legstabilabb hookot.
3. Készítsd el a plugin skeletonját.
4. Készítsd el a settings oldalt.
5. Implementáld a titkosított kulcstárolást.
6. Implementáld a Bunny Storage API listázást.
7. Implementáld az admin fájlválasztó modalt.
8. Implementáld a `bunny://` path felismerést.
9. Implementáld a signed CDN URL generálást.
10. Kösd be a WooCommerce download flow-ba.
11. Teszteld normál WooCommerce digitális termékkel.
12. Teszteld jogosult / jogosulatlan / lejárt link / hibás path eseteket.
13. Írd meg a README-t.

---

## Tesztesetek

Teszteld legalább ezeket:

```text
1. bunny://test.pdf letöltés jogosult vásárlóval
2. bunny://folder/test.pdf letöltés jogosult vásárlóval
3. szóközös fájlnév
4. ékezetes fájlnév
5. .zip fájl
6. .pdf fájl
7. kiterjesztés nélküli fájl
8. ../ path próbálkozás
9. üres bunny:// path
10. hiányzó Token Auth Key
11. hiányzó Storage Access Key
12. rossz Storage Endpoint
13. lejárt signed URL
14. jogosulatlan felhasználó
15. nem bunny:// WooCommerce download változatlanul működik
```

---

## Végső eredmény

Egy telepíthető WordPress plugin ZIP-et kérek, amely WooCommerce mellett aktiválható, adminból konfigurálható, Bunny Storage fájltallózót ad a WooCommerce letölthető fájlokhoz, és vásárlói letöltéskor rövid lejáratú Bunny CDN signed URL-re irányít.

A kód legyen tiszta, karbantartható, open source publikálásra alkalmas.

## Kiemelt ellenőrzési pont

A Bunny signed URL algoritmus pontosan egyezzen a Pull Zone-on bekapcsolt Token Authentication típusával. Ez a plugin legérzékenyebb technikai része.
