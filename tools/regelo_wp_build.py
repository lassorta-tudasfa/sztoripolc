#!/usr/bin/env python3
"""A Regélő oldal (artifact index.html) átalakítása a WordPress pluginhoz.

Használat:
    python3 -I tools/regelo_wp_build.py <artifact index.html> <képek mappa>

- A /_blob/<id> képhivatkozásokat a kártya azonosítója alapján lecseréli
  `kepek/<azonosító>.jpg`-re, és a képet webre méretezve átmásolja a
  wordpress/regelo/app/kepek/ mappába (a <képek mappa>-ból: <azonosító>.jpg).
- A data: URI-s (beágyazott) képek változatlanok maradnak.
- Az eredmény: wordpress/regelo/app/index.html
"""
import os
import re
import sys

from PIL import Image

MAX_WIDTH = 1400
QUALITY = 82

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
