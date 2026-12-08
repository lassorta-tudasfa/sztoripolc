# sztoripolc
Mesék feltöltése a saját weboldalra

A Regélő oldal (Sztoripolc) meséi, kártyái és borítóképei, az élő oldalból kiexportálva. A mesék szövege változtatás nélkül, karakterre pontosan került át.

## Mappák

| Útvonal | Tartalom |
|---|---|
| `kartyak.json` | Az összes kártya (136 db) és a kategóriák listája |
| `mesek/<azonosító>.json` | Egy-egy olvasható, elágazó mese (32 db) |
| `kepek/` | A kártyák borítóképei (`<azonosító>.jpg`) |

Nem minden kártyához tartozik mese: a többi kártya egyelőre csak ajánló a polcon (`"olvashato": false`).

## `kartyak.json`

```json
{
  "kategoriak": [
    { "azonosito": "nepmese", "nev": "Népmese", "szin": "linear-gradient(...)" }
  ],
  "kartyak": [
    {
      "azonosito": "utolso-tanu",
      "cim": "Utolsó Tanú",
      "kategoria": "rejtely",
      "leiras": "A kártyán megjelenő rövid felvezető",
      "meselok_szama": 22,
      "olvasasi_ido_perc": 6,
      "kep": "kepek/utolso-tanu.jpg",
      "megjegyzes": "…",
      "olvashato": true,
      "mese": "mesek/utolso-tanu.json"
    }
  ]
}
```

- `kategoria`: a `kategoriak` lista egyik `azonosito`-ja.
- `meselok_szama`, `olvasasi_ido_perc`: a kártyán látható „N mesélő · ~P perc” adatai.
- `kep`: relatív útvonal a `kepek/` mappába; `null`, ha a kártyának nincs képe (4 ilyen van).
- `regi_kep`: csak két kártyán van, a lecserélt korábbi borítókép.
- `megjegyzes`: belső szerkesztői jegyzet (alaphelyzet, hangulat), csak egyes kártyákon; az oldalon nem jelenik meg.
- `mese`: a mese fájlja, vagy `null`, ha a kártya még nem olvasható.
- A kártyák sorrendje az oldal feltöltési sorrendje (ezt használja „A hét kedvence”).

## `mesek/<azonosító>.json`

Egy mese szakaszokból álló gráf. Az olvasás a `kezdopont` szakasznál indul, a döntések a következő szakaszra visznek, a `befejezes: true` szakaszoknál ér véget.

```json
{
  "azonosito": "utolso-tanu",
  "cim": "Utolsó Tanú",
  "kategoria": "rejtely",
  "kezdopont": "opening",
  "befejezesek": ["zaras_napkelte", "..."],
  "szakaszok": {
    "opening": {
      "haladas": 15,
      "fejezetcim": "…",
      "bekezdesek": ["Első bekezdés…", "Második bekezdés…"],
      "dontes": {
        "felirat": "Válassz! · A végrendelet",
        "kerdes": "Te mit tennél Vivien helyében?",
        "valasztasok": [
          { "szoveg": "Elmondanád Raffaelénak az igazságot", "kovetkezo": "megmutatja", "cimke": "bizalom" },
          { "szoveg": "Eldugnád a papírt, és hazudnál neki", "kovetkezo": "eldugja", "cimke": "gyanakvas" }
        ]
      }
    },
    "zaras_napkelte": {
      "haladas": 100,
      "bekezdesek": ["…"],
      "befejezes": true
    }
  }
}
```

Szakasz mezői:

- `haladas`: hány százaléknál tart az olvasó (0–100), a haladásjelzőhöz.
- `fejezetcim`: nem kötelező.
- `bekezdesek`: a szöveg bekezdésenként, sima szövegként.
- `dontes`: elágazási pont; nincs a befejező szakaszokon. A `felirat` nem mindenhol van meg.
- `valasztasok[].kovetkezo`: annak a szakasznak a kulcsa, ahová a választás visz.
- `valasztasok[].cimke`: a választás jellemvonás-címkéje (pl. `bizalom`, `gyanakvas`, `batorsag`, `ovatossag`); az oldal ezekből rakja össze a mese végén az olvasó profilját.
- `befejezes`: `true`, ha itt a mese egyik vége.

A `befejezesek` lista a mese összes befejező szakaszának kulcsa, a gyors áttekintéshez.

## WordPress

A Regélő WordPress bővítménye és témája, valamint a telepítési útmutató: [WORDPRESS.md](WORDPRESS.md).
