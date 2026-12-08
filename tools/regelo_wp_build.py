#!/usr/bin/env python3
"""A Regélő oldal (artifact index.html) átalakítása a WordPress pluginhoz.

Használat:
    python3 -I tools/regelo_wp_build.py <artifact index.html> <képek mappa>

- A /_blob/<id> képhivatkozásokat a kártya azonosítója alapján lecseréli
  `kepek/<azonosító>.jpg`-re, és a képet webre méretezve átmásolja a
  wordpress/regelo/app/kepek/ mappába (a <képek mappa>-ból: <azonosító>.jpg).
- A data: URI-s (beágyazott) képek változatlanok maradnak.
- A kártyasorok teljes szélességűek lesznek (WP_CSS).
- Tiszta URL-ek: router (tools/regelo_wp/router.html) + app/routes.json a WordPressnek.
- „A hét kedvence” helyett „A nap kedvence” (naponta másik olvasható mese).
- Felirat nélküli döntéseknél „A döntés a tiéd” jelenik meg „undefined” helyett.
- A mesék szövege (readerStories) kikerül az oldalból: mesénként a
  wordpress/regelo/adat/mesek/<azonosító>.php fájlba kerül (közvetlenül nem
  tölthető le), és a WordPress szakaszonként, jogosultság-ellenőrzéssel adja ki.
  A szkript ehhez a `node` programot használja.
- Másolásvédelem a meséken (kijelölés, másolás, jobb klikk, nyomtatás).
- Az eredmény: wordpress/regelo/app/index.html
"""
import json
import os
import re
import subprocess
import sys

from PIL import Image

MAX_WIDTH = 1400
QUALITY = 82

# A weboldalon a kártyasorok (polcok) a teljes képernyőszélességet kitöltik,
# a címek és szövegek maradnak az olvasható, középre igazított hasábban.
# A </body> elé kerül, hogy felülírja az oldal saját stílusát.
WP_CSS = """<style id="regelo-wp">
  html,body{overflow-x:clip;}
  .shelf{
    width:100vw;
    margin-inline:calc(50% - 50vw);
    padding-inline:max(20px, calc(50vw - 50%));
    scroll-padding-inline:max(20px, calc(50vw - 50%));
  }
  /* A Sztoripolc tetején lévő mozivászon is kifut a képernyő széléig; a szöveg,
     a gomb és a bélyegsor a cím vonalához igazodik. */
  .cinema{
    width:100vw;
    margin-inline:calc(50% - 50vw);
  }
  .cinema-inner{max-width:1120px;}
  /* Szellősebb kártyasorok: nagyobb térköz a kártyák között, lazább sorköz. */
  .shelf{gap:28px;}
  .story-card{gap:12px;}
  .story-card .hook{line-height:1.65;}
  /* Döntés után nyugodtabban úsznak be a bekezdések (kb. 1 mp-cel lassabban). */
  .reader-content p[data-p]{transition:opacity .9s ease, transform .9s ease;}
  @media (prefers-reduced-motion: reduce){
    .reader-content p[data-p]{transition:none;transform:none;}
  }
  /* A „Miről szóljon a történeted?” doboz nem kell a weboldalon. (Csak elrejtve,
     mert az oldal szkriptje hivatkozik az elemeire.) */
  #kezdes{display:none!important;}
  /* Másolásvédelem: a mese szövege nem jelölhető ki és nem nyomtatható. */
  #readerView{-webkit-user-select:none;user-select:none;-webkit-touch-callout:none;}
  #readerView input{-webkit-user-select:text;user-select:text;}
  .regelo-betoltes{opacity:.6;text-align:center;padding:48px 0;}
  @media print{
    body:has(#readerView:not([hidden])) > *{display:none!important;}
    body:has(#readerView:not([hidden]))::before{
      content:"A mesék nem nyomtathatók. A saját történetedet a mese végén PDF-ben mentheted.";
      display:block;padding:48px;font:16px/1.5 Georgia,serif;
    }
  }
</style>
"""

# „A hét kedvence” helyett „A nap kedvence”: minden nap (budapesti idő szerint)
# másik olvasható mese. Egy körben minden mese pontosan egyszer szerepel, a kör
# sorrendje a kör sorszámából kevert (mindenkinek ugyanaz), és két egymást
# követő napon soha nem ugyanaz a mese.
OLD_WEEKLY = """  function weeklyFavoriteStory(){
    var week = isoWeekNumber(budapestDateAtMidnightUTC());
    var idx = (week - 1) % storyData.length;
    return storyData[idx];
  }"""
NEW_DAILY = """  function weeklyFavoriteStory(){
    // „A nap kedvence” (WordPress-változat): minden nap másik olvasható mese.
    var pool = storyData.filter(function(s){ return !!s.reader; });
    if(!pool.length) pool = storyData.slice();
    var n = pool.length;
    if(n === 1) return pool[0];
    var day = Math.floor(budapestDateAtMidnightUTC().getTime() / 86400000);
    function seeded(seed){
      var a = seed >>> 0;
      return function(){
        a = (a + 0x6D2B79F5) >>> 0;
        var t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
      };
    }
    function shuffled(cycle){
      var order = pool.map(function(_, i){ return i; });
      var rnd = seeded(Math.imul(cycle + 1, 2654435761) ^ 0x5EED);
      for(var i = n - 1; i > 0; i--){
        var j = Math.floor(rnd() * (i + 1));
        var tmp = order[i]; order[i] = order[j]; order[j] = tmp;
      }
      return order;
    }
    var cycle = Math.floor(day / n);
    var order = shuffled(cycle);
    // A kör első napja ne egyezzen az előző kör utolsó napjával.
    if(order[0] === shuffled(cycle - 1)[n - 1]){
      var t0 = order[0]; order[0] = order[1]; order[1] = t0;
    }
    return pool[order[day % n]];
  }"""
CINEMA_DAILY_JS = """  // Mozivászon (WordPress-változat): naponta (budapesti idő szerint) 10 mese a
  // kiemelt listából, mindenkinek ugyanaz. Egy körben minden mese egyszer kerül
  // sorra, és két egymást követő nap között nincs ismétlődés.
  function regeloDailyCinema(pool, size){
    var n = pool.length;
    if(n <= size) return pool;
    var days = Math.floor(n / size);
    var day = Math.floor(budapestDateAtMidnightUTC().getTime() / 86400000);
    function seeded(seed){
      var a = seed >>> 0;
      return function(){
        a = (a + 0x6D2B79F5) >>> 0;
        var t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
      };
    }
    function shuffled(cycle){
      var order = pool.map(function(_, i){ return i; });
      var rnd = seeded(Math.imul(cycle + 7, 2246822519) ^ 0xC1E3A);
      for(var i = n - 1; i > 0; i--){
        var j = Math.floor(rnd() * (i + 1));
        var t = order[i]; order[i] = order[j]; order[j] = t;
      }
      return order;
    }
    function lastChunk(order){ return order.slice((days - 1) * size, days * size); }
    function cycleOrder(cycle){
      // A kör utolsó napja a tiszta keverésből jön; a kör első napja kerüli az
      // előző kör utolsó napjának meséit, így két egymást követő nap nem ismétel.
      var order = shuffled(cycle);
      var last = lastChunk(order);
      var prevLast = lastChunk(shuffled(cycle - 1));
      var rest = order.filter(function(i){ return last.indexOf(i) === -1; });
      var fresh = rest.filter(function(i){ return prevLast.indexOf(i) === -1; });
      var seen = rest.filter(function(i){ return prevLast.indexOf(i) !== -1; });
      return fresh.concat(seen).slice(0, (days - 1) * size).concat(last);
    }
    var cycle = Math.floor(day / days);
    var k = ((day % days) + days) % days;
    return cycleOrder(cycle).slice(k * size, (k + 1) * size).map(function(i){ return pool[i]; });
  }

"""

PDF_BTN_OLD = """      afterHtml += '<button type="button" id="readerPdfBtn" class="reader-pdf-btn">"""
PDF_BTN_NEW = """      if(!regeloPdfAllowed()){ afterHtml += '<div class="reader-pdf-note regelo-pdf-zarolt">A történeted PDF-ben mentése és e-mailben küldése az előfizetők extrája.</div>'; }
      else afterHtml += '<button type="button" id="readerPdfBtn" class="reader-pdf-btn">"""

TEXT_PATCHES = [
    # Tiszta URL-ek: a router a hash helyett az útvonalból is ki tudja olvasni a helyet.
    ("    var mSztoripolc = location.hash.match(", "    var mSztoripolc = regeloRouteHash().match("),
    ("    var mOlvas = location.hash.match(", "    var mOlvas = regeloRouteHash().match("),
    ("    if(location.hash === '#/sztorijaim'){ return { type:'sztorijaim' }; }",
     "    if(regeloRouteHash() === '#/sztorijaim'){ return { type:'sztorijaim' }; }"),
    ("  function parseRoute(){",
     "  function regeloRouteHash(){ return window.REGELO_ROUTER ? window.REGELO_ROUTER.hash() : location.hash; }\n  function parseRoute(){"),
    ("  window.addEventListener('hashchange', renderRoute);\n",
     "  window.addEventListener('hashchange', renderRoute);\n  window.addEventListener('popstate', renderRoute);\n  window.regeloRenderRoute = renderRoute;\n"),
    ("      location.hash = '#/sztoripolc';\n      setTimeout(function(){\n        if(titleSearchInput)",
     "      if(window.REGELO_ROUTER){ window.REGELO_ROUTER.go('#/sztoripolc'); } else { location.hash = '#/sztoripolc'; }\n      setTimeout(function(){\n        if(titleSearchInput)"),
    (OLD_WEEKLY, NEW_DAILY),
    ('<span class="eyebrow">Minden héten új ajánlat</span>', '<span class="eyebrow">Minden nap új ajánlat</span>'),
    ('<h2>A hét kedvence</h2>', '<h2>A nap kedvence</h2>'),
    ('<span class="eyebrow">AI Regélő · magyar nyelven</span>',
     '<span class="eyebrow">Sztoripolc mesék. Magyar nyelven. A te döntéseid alapján</span>'),
    ('<p class="lede">A Regélő egy online szöveges kalandjáték, ahol nemcsak olvasod a történeteket, hanem <strong>alakítod is</strong>. Irányítsd a meséket a válaszaiddal, a Regélő algoritmusa pedig arra viszi a folytatást, ahova te szeretnéd.</p>',
     '<p class="lede">Ezen az oldalon igazi online szöveges kalandjátékokban lehet részed, ahol nemcsak végigolvashatod a történeteket, hanem a választásaiddal <strong>alakíthatod is</strong>. Irányítsd a meséket a döntéseiddel és éld bele magad a történetbe! Nemcsak olvasod, hanem egy kicsit részese is lehetsz.</p>'),
    ('<h1>Meséld el a történetet,<br>amit mindig is <em>hallani</em> akartál.</h1>',
     '<h1>Játszd úgy végig a történetet,<br>ahogy <em>neked tetszik</em>.</h1>'),
    # A „Kezdés” és „Kezdj mesélni” linkek a rejtett doboz helyett a Történetekhez visznek.
    ('<a href="#kezdes">Kezdés</a>', '<a href="#/sztoripolc">Kezdés</a>'),
    ('<a href="#kezdes" class="btn btn-primary">Kezdj mesélni</a>', '<a href="#/sztoripolc" class="btn btn-primary">Kezdj mesélni</a>'),
    # Mozivászon: a 30 kiemelt mese közül naponta 10, ami előző nap nem szerepelt.
    ("    var SLIDES = CINEMA_IDS.map(function(id){ return byId[id]; }).filter(Boolean);",
     """    var SLIDES = regeloDailyCinema(CINEMA_IDS.map(function(id){ return byId[id]; }).filter(Boolean), 10);"""),
    ("  function initCinema(){", CINEMA_DAILY_JS + "  function initCinema(){"),
    # Mesék a szerverről: az eredeti olvasó a letöltött szakaszokkal dolgozik.
    ("  function renderReader(storyId, nodeId){\n    if(readerTypewriterTimer)",
     "@@MESEK_SZERVERROL@@  function renderReaderNow(storyId, nodeId){\n    if(readerTypewriterTimer)"),
    ("  function buildReaderPdfBlob(storyId, story){\n    return new Promise(",
     "  function buildReaderPdfBlobNow(storyId, story){\n    return new Promise("),
    (PDF_BTN_OLD, PDF_BTN_NEW),
    # Vízjel és a Sztoripolc aláírás a PDF-ben.
    ("        writeParagraph('— Regélő · regelo', { size: 9, gapAfter: 0 });\n\n        var blob = doc.output('blob');",
     "        writeParagraph('— Sztoripolc · sztoripolc.hu', { size: 9, gapAfter: 0 });\n        regeloPdfWatermark(doc, fontName, pageWidth, pageHeight);\n\n        var blob = doc.output('blob');"),
    # Lassabb bekezdés-megjelenés döntés után; mozgáscsökkentésnél azonnali.
    ("    var stepDelay = 440;",
     "    var stepDelay = (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ? 0 : 720;"),
    # A Sztoripolc oldalon nem kell a „Vissza a főoldalra” link a mozivászon fölött.
    ("""  <div style="padding-block:24px 0;">
    <a href="#kezdes" class="ui" style="color:var(--text-muted);font-size:.85rem;text-decoration:none;">← Vissza a főoldalra</a>
  </div>

  <div class="cinema" id="cinema\"""",
     """  <div class="cinema" id="cinema\""""),
]


def _js_str(line, key):
    m = re.search(key + r":'((?:[^'\\]|\\.)*)'", line)
    return m.group(1).replace("\\'", "'") if m else None


def extract_routes(html):
    """Kártyák és kategóriák kiolvasása a storyData / CATEGORY_LABELS részből."""
    start = html.find("var storyData = [")
    end = html.find("\n  ];", start)
    if start == -1 or end == -1:
        sys.exit("Nem található a storyData")
    stories = []
    seen = {}
    for line in html[start:end].split("\n")[1:]:
        line = line.strip()
        if not line.startswith("{id:"):
            continue  # megjegyzés vagy üres sor
        sid = _js_str(line, "id")
        readable = bool(re.search(r"\breader\s*:\s*true", line))
        if sid in seen:  # duplikált kártya: az első marad, de olvasható, ha bármelyik az
            seen[sid]["olvashato"] = seen[sid]["olvashato"] or readable
            continue
        img = _js_str(line, "img") or ""
        stories.append({
            "id": sid,
            "cim": _js_str(line, "title"),
            "kategoria": _js_str(line, "cat"),
            "leiras": _js_str(line, "hook") or "",
            "kep": img if img.startswith("kepek/") else None,
            "olvashato": readable,
        })
        seen[sid] = stories[-1]
    cstart = html.find("var CATEGORY_LABELS = {")
    cend = html.find("};", cstart)
    cats = dict(re.findall(r"'([a-z0-9-]+)'\s*:\s*'([^']*)'", html[cstart:cend]))
    return {"kategoriak": cats, "mesek": stories}


def extract_reader_stories(html, out_dir):
    """A readerStories objektum kiszedése az oldalból, mesénként külön fájlba.

    A fájlok PHP-ként kezdődnek (<?php exit; ?>), így a böngészőből közvetlenül
    megnyitva üresek; a WordPress beolvassa és szakaszonként adja ki őket.
    """
    marker = "var readerStories = {"
    start = html.find(marker)
    if start == -1:
        sys.exit("Nem található a readerStories")
    if html.startswith("var readerStories = {};", start):
        return html, None  # már kiszedve (korábbi build)
    end = html.find("\n  };", start)
    if end == -1:
        sys.exit("Nem található a readerStories vége")
    end += len("\n  };")
    block = html[start:end]
    js = block + "\nprocess.stdout.write(JSON.stringify(readerStories));\n"
    res = subprocess.run(["node", "-"], input=js, capture_output=True, text=True, check=False)
    if res.returncode != 0:
        sys.exit("A mesék beolvasása nem sikerült (node):\n" + res.stderr[:2000])
    stories = json.loads(res.stdout)
    os.makedirs(out_dir, exist_ok=True)
    for sid, book in stories.items():
        if not re.fullmatch(r"[a-z0-9-]+", sid):
            sys.exit(f"Érvénytelen mese-azonosító: {sid!r}")
        if book.get("start") not in book.get("nodes", {}):
            sys.exit(f"Hiányzó kezdő szakasz: {sid}")
        with open(os.path.join(out_dir, f"{sid}.php"), "w", encoding="utf-8") as f:
            f.write("<?php exit; ?>\n")
            json.dump(book, f, ensure_ascii=False, separators=(",", ":"))
            f.write("\n")
    for name in os.listdir(out_dir):
        if name.endswith(".php") and name[:-4] not in stories:
            os.remove(os.path.join(out_dir, name))
    html = html[:start] + "var readerStories = {};" + html[end:]
    return html, len(stories)


def move_kepzelet_section(html):
    """A „Képzelet, nem képernyő” szekció „A nap kedvence” fölé kerül."""
    marker = '<span class="eyebrow">Képzelet, nem képernyő</span>'
    target = '  <section id="hetKedvence">'
    m = html.find(marker)
    t = html.find(target)
    if m == -1 or t == -1:
        print("Figyelem: a Képzelet szekció vagy a nap kedvence nem található, kihagyva")
        return html
    start = html.rfind("  <section>", 0, m)
    end = html.find("</section>", m) + len("</section>\n")
    if start < t:
        return html  # már előrébb van
    block = html[start:end]
    html = html[:start] + html[end:]
    html = html.replace(target, block + "\n" + target, 1)
    return html


def main():
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    src_html, img_dir = sys.argv[1], sys.argv[2]
    repo = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    app = os.path.join(repo, "wordpress", "regelo", "app")
    out_img = os.path.join(app, "kepek")
    os.makedirs(out_img, exist_ok=True)

    html = open(src_html, encoding="utf-8").read()
    pattern = re.compile(r"(\{id:'([^']+)'[^\n]*?img:')/_blob/[0-9a-f]+(')")
    used = []

    def repl(m):
        card_id = m.group(2)
        used.append(card_id)
        return f"{m.group(1)}kepek/{card_id}.jpg{m.group(3)}"

    html = pattern.sub(repl, html)
    left = re.findall(r"/_blob/[0-9a-f]+", html)
    if left:
        sys.exit(f"Maradt feloldatlan /_blob/ hivatkozás: {left[:5]}")

    # Hibajavítás: 17 mesénél a döntéseknek nincs felirata (decision.label),
    # ilyenkor az oldal „undefined”-ot írt ki. Alapfelirat: „A döntés a tiéd”.
    html = html.replace(
        "'<div class=\"decision-label\">' + node.decision.label + '</div>'",
        "'<div class=\"decision-label\">' + (node.decision.label || 'A döntés a tiéd') + '</div>'",
    )

    html, story_count = extract_reader_stories(html, os.path.join(repo, "wordpress", "regelo", "adat", "mesek"))
    if story_count is None and "function renderReaderNow" not in html:
        sys.exit("A readerStories már üres, de az olvasó nincs átállítva a szerverre")

    mesek_js = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "regelo_wp", "mesek_szerverrol.js"), encoding="utf-8").read()
    for old, new in TEXT_PATCHES:
        new = new.replace("@@MESEK_SZERVERROL@@", mesek_js)
        if old in html:
            html = html.replace(old, new)
        elif new not in html:
            print(f"Figyelem: nem található, kihagyva: {old[:60]!r}")

    html = move_kepzelet_section(html)

    if 'id="regelo-router"' not in html:
        router = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "regelo_wp", "router.html"), encoding="utf-8").read()
        pos = html.find("</head>")
        if pos == -1:
            sys.exit("Nem található </head> az oldalban")
        html = html[:pos] + router + html[pos:]

    if 'id="regelo-wp"' not in html:
        pos = html.rfind("</body>")
        html = html[:pos] + WP_CSS + html[pos:] if pos != -1 else html + WP_CSS

    for card_id in used:
        src = os.path.join(img_dir, f"{card_id}.jpg")
        if not os.path.exists(src):
            sys.exit(f"Hiányzó kép: {src}")
        im = Image.open(src).convert("RGB")
        if im.width > MAX_WIDTH:
            im = im.resize((MAX_WIDTH, round(im.height * MAX_WIDTH / im.width)), Image.LANCZOS)
        im.save(os.path.join(out_img, f"{card_id}.jpg"), "JPEG", quality=QUALITY, optimize=True, progressive=True)

    # A már nem használt képek törlése (a korábbi buildből már átírt
    # kepek/<id>.jpg hivatkozások is használtnak számítanak)
    referenced = set(used) | set(re.findall(r"img:'kepek/([a-z0-9-]+)\.jpg'", html))
    for name in os.listdir(out_img):
        if name.endswith(".jpg") and name[:-4] not in referenced:
            os.remove(os.path.join(out_img, name))

    # A WordPress-útvonalakhoz (cím, leírás, kép, sitemap) csak a kártyaadatok
    # kellenek; a mesék szövege szándékosan nem kerül ide.
    with open(os.path.join(app, "routes.json"), "w", encoding="utf-8") as f:
        json.dump(extract_routes(html), f, ensure_ascii=False, indent=1)
        f.write("\n")

    with open(os.path.join(app, "index.html"), "w", encoding="utf-8") as f:
        f.write(html)
    if story_count is not None:
        print(f"Mesék: {story_count} db → wordpress/regelo/adat/mesek/")
    print(f"Kész: {len(used)} kép, index.html {len(html.encode('utf-8')) // 1024} KB")

if __name__ == "__main__":
    main()
