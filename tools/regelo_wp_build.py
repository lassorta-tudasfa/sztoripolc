#!/usr/bin/env python3
"""A Regélő oldal (artifact index.html) átalakítása a WordPress pluginhoz.

Használat:
    python3 -I tools/regelo_wp_build.py <artifact index.html> <képek mappa>

- A /_blob/<id> képhivatkozásokat a kártya azonosítója alapján lecseréli
  `kepek/<azonosító>.jpg`-re, és a képet webre méretezve átmásolja a
  wordpress/regelo/app/kepek/ mappába (a <képek mappa>-ból: <azonosító>.jpg).
- A data: URI-s (beágyazott) képek változatlanok maradnak.
- A kártyasorok teljes szélességűek lesznek (WP_CSS).
- „A hét kedvence” helyett „A nap kedvence” (naponta másik olvasható mese).
- Felirat nélküli döntéseknél „A döntés a tiéd” jelenik meg „undefined” helyett.
- Az eredmény: wordpress/regelo/app/index.html
"""
import os
import re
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
TEXT_PATCHES = [
    (OLD_WEEKLY, NEW_DAILY),
    ('<span class="eyebrow">Minden héten új ajánlat</span>', '<span class="eyebrow">Minden nap új ajánlat</span>'),
    ('<h2>A hét kedvence</h2>', '<h2>A nap kedvence</h2>'),
]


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

    for old, new in TEXT_PATCHES:
        if old in html:
            html = html.replace(old, new)
        elif new not in html:
            print(f"Figyelem: nem található, kihagyva: {old[:60]!r}")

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

    # A már nem használt képek törlése
    for name in os.listdir(out_img):
        if name.endswith(".jpg") and name[:-4] not in used:
            os.remove(os.path.join(out_img, name))

    with open(os.path.join(app, "index.html"), "w", encoding="utf-8") as f:
        f.write(html)
    print(f"Kész: {len(used)} kép, index.html {len(html.encode('utf-8')) // 1024} KB")

if __name__ == "__main__":
    main()
