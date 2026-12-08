# A Regélő közzététele WordPressen

A `wordpress/regelo/` mappában egy WordPress bővítmény (plugin) van, ami a Regélő oldalt megjeleníti a saját weboldaladon. Az új vagy befejezett mesék a GitHubról érkeznek, a WordPressben szokásos bővítményfrissítésként.

## Mi kell hozzá?

- Saját tárhelyen futó WordPress (vagy wordpress.com **Business / Creator** csomag; az ingyenes és az olcsóbb wordpress.com csomagokon nem lehet bővítményt telepíteni).
- Adminisztrátori belépés a `/wp-admin` felületre.
- Jelszót, kulcsot nem kell sehova beírni: a frissítéseket a bővítmény magától letölti a nyilvános GitHub tárolóból.

## Telepítés (egyszer kell)

1. Nyisd meg a tároló **Releases** oldalát: <https://github.com/lassorta-tudasfa/sztoripolc/releases>, és a legfrissebb kiadásnál töltsd le a **`regelo.zip`** fájlt. (Ne a „Source code” zipet!)
2. WordPress admin → **Bővítmények → Új bővítmény → Bővítmény feltöltése** → válaszd ki a `regelo.zip`-et → **Telepítés most** → **Bővítmény bekapcsolása**.
3. Bővítmények listájában a Regélő sorában kattints az **Automatikus frissítések engedélyezése** linkre. Így az új mesék kérés nélkül megjelennek.

> Ha a feltöltésnél azt írja, hogy a fájl túl nagy (a zip kb. 13 MB), a tárhely feltöltési korlátja kicsi. Ilyenkor csomagold ki a zipet a gépeden, és a `regelo` mappát a tárhely fájlkezelőjével (vagy FTP-vel) másold a `wp-content/plugins/` mappába, majd kapcsold be a Bővítmények oldalon. A későbbi frissítésekre ez a korlát nem vonatkozik.

## Megjelenítés az oldalon

Két lehetőséged van, akár mindkettő egyszerre:

**A) Beágyazás egy oldalba.** Hozz létre egy új oldalt (pl. „Mesék”), adj hozzá egy **Rövidkód** blokkot, és írd bele:

```
[regelo]
```

A magasság állítható, pl. `[regelo magassag="900px"]`. Alapból a képernyő teljes magassága.

**B) Önálló, teljes képernyős oldal.** **Beállítások → Regélő** alatt add meg a címet, pl. `regelo`. Ezután a Regélő a `https://oldalad.hu/regelo/` címen, a téma fejléce és lábléce nélkül, teljes képernyőn nyílik meg. A menübe egyéni hivatkozásként teheted be.

## Hogyan kerülnek fel az új mesék?

1. A meséket továbbra is a Regélő oldalon (Claude-dal) írjuk és fejezzük be.
2. Amikor kész egy adag, Claude átviszi az aktuális oldalt ide a tárolóba (`tools/regelo_wp_build.py`) egy pull requestben.
3. Ha jóváhagyod és beolvasztod (merge) a `main` ágba, a GitHub magától új kiadást készít (`.github/workflows/regelo-plugin.yml`), új verziószámmal.
4. A WordPress naponta kétszer magától keres frissítést. Azonnal: **Beállítások → Regélő → Frissítések keresése most**, vagy **Vezérlőpult → Frissítések → Ellenőrzés újra**. Bekapcsolt automatikus frissítésnél semmit nem kell tenni.

## Hasznos tudnivalók

- Az olvasók „Sztorijaim” mentései a saját böngészőjükben tárolódnak, a WordPress oldalon is működnek.
- A PDF letöltés működik; a „PDF küldése e-mailben” gomb csak akkor, ha később bekötünk hozzá egy küldő szolgáltatást.
- A borítóképek webre kicsinyítve (max. 1400 px széles) kerülnek a bővítménybe, hogy gyorsabban töltsön az oldal.

## Fejlesztőknek

- `wordpress/regelo/regelo.php`: rövidkód (`[regelo]`), önálló oldal, beállítások, frissítés a GitHub Releases `regelo.zip` csatolmányából (`Update URI` + `update_plugins_github.com` szűrő, WordPress 5.8+).
- `wordpress/regelo/app/`: a Regélő oldal (`index.html`) és a borítóképek (`kepek/`).
- Az oldal frissítése az artifactból:
  ```
  python3 -I tools/regelo_wp_build.py <letöltött index.html> <képek mappa, pl. kepek/>
  ```
  A szkript a `/_blob/...` képhivatkozásokat `kepek/<azonosító>.jpg`-re cseréli, és a képeket webméretre konvertálja.
- A verziószámot a GitHub Action állítja be kiadáskor (`1.0.<futás száma>`), a forrásban maradhat `1.0.0`.
