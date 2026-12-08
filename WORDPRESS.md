# A Regélő közzététele WordPressen

Két részből áll, mindkettő ebben a tárolóban van:

- **Regélő bővítmény** (`wordpress/regelo/`): maga a Regélő oldal, a mesékkel és a képekkel.
- **Regélő téma** (`wordpress/regelo-tema/`): a weboldal kinézete a Regélő színeivel, betűivel, fejlécével és láblécével. A kezdőlapon a Regélő jelenik meg, a többi oldal (pl. Rólunk, Adatvédelem, blog) ugyanebben a stílusban.

Az új vagy befejezett mesék és a dizájn változásai a GitHubról érkeznek, a WordPressben szokásos frissítésként.

## Mi kell hozzá?

- Saját tárhelyen futó WordPress 6.1 vagy újabb (vagy wordpress.com **Business / Creator** csomag; az ingyenes és az olcsóbb wordpress.com csomagokon nem lehet bővítményt telepíteni).
- Adminisztrátori belépés a `/wp-admin` felületre.
- Jelszót, kulcsot nem kell sehova beírni: a frissítéseket a bővítmény magától letölti a nyilvános GitHub tárolóból.

## Telepítés (egyszer kell)

1. Nyisd meg a tároló **Releases** oldalát: <https://github.com/lassorta-tudasfa/sztoripolc/releases>, és a legfrissebb kiadásnál töltsd le a **`regelo.zip`** és a **`regelo-tema.zip`** fájlt. (Ne a „Source code” zipet!)
2. **Bővítmény:** WordPress admin → **Bővítmények → Új bővítmény → Bővítmény feltöltése** → `regelo.zip` → **Telepítés most** → **Bővítmény bekapcsolása**.
3. **Téma:** **Megjelenés → Témák → Új téma → Téma feltöltése** → `regelo-tema.zip` → **Telepítés most** → **Bekapcsolás**.
4. **Automatikus frissítés:** a Bővítmények listájában a Regélő sorában kattints az **Automatikus frissítések engedélyezése** linkre, és a Megjelenés → Témák alatt a Regélő témánál is kapcsold be ugyanezt. Így az új mesék kérés nélkül megjelennek.
5. **Menük:** **Megjelenés → Menük** alatt két helyre tehetsz menüt: *Főmenü (fejléc)* és *Lábléc*. A Lábléc menü pontjai (pl. Rólunk, Adatvédelem, Kapcsolat) a Regélő kezdőlap láblécében is megjelennek. A Regélő saját részeire egyéni hivatkozással mutathatsz: `https://sztoripolc.hu/#/sztoripolc`, `https://sztoripolc.hu/#/sztorijaim`.

Ezzel kész: a `https://sztoripolc.hu/` kezdőlapon a Regélő jelenik meg.

### Címek (URL-ek)

A Regélő tiszta címeket használ, hashtag nélkül:

| Cím | Mi van ott |
|---|---|
| `/` | Kezdőlap |
| `/tortenetek` | A teljes Sztoripolc |
| `/tortenetek/kategoria/rejtely` | Egy kategória |
| `/tortenetek/tokeletes-falu` | Egy mese (a mese azonosítója ékezet nélkül, kötőjellel) |
| `/sztorijaim` | Az olvasó elkezdett meséi |

A régi, `#/...` formájú linkek (pl. `/#/olvas/tokeletes-falu`) maguktól átirányítanak az újakra. Minden mese saját címet, leírást és megosztási képet kap, és bekerül a WordPress oldaltérképébe (`/wp-sitemap.xml`), ezt add meg a Google Search Console-ban.

Ehhez a **Beállítások → Közvetlen hivatkozások** alatt ne az „Egyszerű” beállítás legyen kiválasztva (a „Bejegyzés neve” jó). Ne hozz létre `tortenetek` vagy `sztorijaim` című WordPress-oldalt, mert ezeket a címeket a Regélő használja.

> Ha a feltöltésnél azt írja, hogy a fájl túl nagy (a `regelo.zip` kb. 13 MB), a tárhely feltöltési korlátja kicsi. Ilyenkor csomagold ki a zipet a gépeden, és a `regelo` mappát a tárhely fájlkezelőjével (vagy FTP-vel) másold a `wp-content/plugins/` mappába, majd kapcsold be a Bővítmények oldalon. A későbbi frissítésekre ez a korlát nem vonatkozik.

## Megjelenítés más témával

Ha a Regélő témát használod, ez a rész nem kell. Más téma mellett két lehetőséged van:

**A) Beágyazás egy oldalba.** Hozz létre egy új oldalt (pl. „Mesék”), adj hozzá egy **Rövidkód** blokkot, és írd bele:

```
[regelo]
```

A magasság állítható, pl. `[regelo magassag="900px"]`. Alapból a képernyő teljes magassága.

**B) Önálló, teljes képernyős oldal.** **Beállítások → Regélő** alatt add meg a címet, pl. `regelo`. Ezután a Regélő a `https://oldalad.hu/regelo/` címen, a téma fejléce és lábléce nélkül, teljes képernyőn nyílik meg. A menübe egyéni hivatkozásként teheted be.

## Hogyan kerülnek fel az új mesék?

1. A meséket továbbra is a Regélő oldalon (Claude-dal) írjuk és fejezzük be.
2. Amikor kész egy adag, Claude átviszi az aktuális oldalt ide a tárolóba (`tools/regelo_wp_build.py`) egy pull requestben.
3. Ha jóváhagyod és beolvasztod (merge) a `main` ágba, a GitHub magától új kiadást készít (`.github/workflows/regelo-plugin.yml`) a bővítménnyel és a témával, új verziószámmal.
4. A WordPress naponta kétszer magától keres frissítést. Azonnal: **Beállítások → Regélő → Frissítések keresése most**, vagy **Vezérlőpult → Frissítések → Ellenőrzés újra**. Bekapcsolt automatikus frissítésnél semmit nem kell tenni.

## Privát GitHub-tároló

Ha a tároló privát, a WordPressnek egy csak olvasási jogú token kell a frissítésekhez:

1. GitHub → Settings → Developer settings → **Fine-grained tokens** → Generate new token. Repository access: *Only select repositories* → `sztoripolc`. Permissions: **Contents: Read-only**.
2. WordPress: **Beállítások → Regélő → GitHub-hozzáférés**: illeszd be, és mentsd. Ha alatta megjelenik a legújabb kiadás verziószáma, a token működik.
3. Csak ezután állítsd a tárolót privátra (GitHub → a tároló Settings → Danger Zone → Change visibility).

A token lejárata előtt készíts újat, és cseréld le ugyanitt. A tokent a `wp-config.php`-ban is megadhatod: `define( 'REGELO_GITHUB_TOKEN', '...' );`.

## Hasznos tudnivalók

- Az olvasók „Sztorijaim” mentései a saját böngészőjükben tárolódnak, a WordPress oldalon is működnek.
- A PDF letöltés működik; a „PDF küldése e-mailben” gomb csak akkor, ha később bekötünk hozzá egy küldő szolgáltatást.
- A borítóképek webre kicsinyítve (max. 1400 px széles) kerülnek a bővítménybe, hogy gyorsabban töltsön az oldal.

## Fejlesztőknek

- `wordpress/regelo/regelo.php`: rövidkód (`[regelo]`), önálló oldal, beállítások, frissítés a GitHub Releases `regelo.zip` csatolmányából (`Update URI` + `update_plugins_github.com` szűrő, WordPress 5.8+).
- `wordpress/regelo-tema/`: klasszikus PHP téma (`style.css`, `functions.php`, sablonok). A `front-page.php` a bővítmény `regelo_standalone_html()` kimenetét adja vissza; a `regelo_html` szűrővel teszi be a Lábléc menüt. Frissítés: `update_themes_github.com` szűrő, `regelo-tema.zip` (WordPress 6.1+).
- `wordpress/regelo/app/`: a Regélő oldal (`index.html`) és a borítóképek (`kepek/`).
- Az oldal frissítése az artifactból:
  ```
  python3 -I tools/regelo_wp_build.py <letöltött index.html> <képek mappa, pl. kepek/>
  ```
  A szkript a `/_blob/...` képhivatkozásokat `kepek/<azonosító>.jpg`-re cseréli, és a képeket webméretre konvertálja.
- A verziószámot a GitHub Action állítja be kiadáskor (`1.0.<futás száma>`) a bővítményben és a témában is; a forrásban maradhat `1.0.0`.
