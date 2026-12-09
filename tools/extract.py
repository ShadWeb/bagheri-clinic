import re, base64, io, os, sys
from PIL import Image

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, "bagheri-clinic.html")
OUT = os.path.join(ROOT, "_build")
IMG = os.path.join(OUT, "assets", "img")
CSS = os.path.join(OUT, "assets", "css")
JS = os.path.join(OUT, "assets", "js")
for d in (IMG, CSS, JS):
    os.makedirs(d, exist_ok=True)

html = open(SRC, encoding="utf-8").read()

# Extract CSS block
style_m = re.search(r"<style>(.*?)</style>", html, re.S)
css = style_m.group(1).strip() if style_m else ""
open(os.path.join(CSS, "style.css"), "w", encoding="utf-8").write(css + "\n")

# Extract JS block
script_m = re.search(r"<script>(.*?)</script>", html, re.S)
js = script_m.group(1).strip() if script_m else ""
open(os.path.join(JS, "main.js"), "w", encoding="utf-8").write(js + "\n")

# Replace data URIs
counter = {"n": 0, "svg": 0, "raster": 0, "failed": 0}
MAXW = 1400

def raster_repl(m):
    b64 = m.group(1)
    try:
        raw = base64.b64decode(b64)
    except Exception as e:
        counter["failed"] += 1
        print("decode fail", e)
        return m.group(0)
    counter["n"] += 1
    counter["raster"] += 1
    idx = counter["n"]
    try:
        im = Image.open(io.BytesIO(raw))
        if im.width > MAXW:
            h = int(im.height * MAXW / im.width)
            im = im.resize((MAXW, h), Image.LANCZOS)
        if im.mode in ("RGBA", "LA", "P"):
            im = im.convert("RGBA")
            bg = Image.new("RGB", im.size, (245, 245, 245))
            bg.paste(im, mask=im.split()[-1])
            im = bg
        else:
            im = im.convert("RGB")
        name = f"img-{idx:02d}.webp"
        im.save(os.path.join(IMG, name), "WEBP", quality=80, method=6)
        return f"assets/img/{name}"
    except Exception as e:
        counter["failed"] += 1
        print("image fail", idx, e)
        return m.group(0)

def svg_repl(m):
    counter["n"] += 1
    counter["svg"] += 1
    idx = counter["n"]
    name = f"img-{idx:02d}.svg"
    try:
        raw = base64.b64decode(m.group(1))
        open(os.path.join(IMG, name), "wb").write(raw)
        return f"assets/img/{name}"
    except Exception as e:
        counter["failed"] += 1
        print("svg fail", e)
        return m.group(0)

# data URI in attributes and CSS: replace whole "data:image/...;base64,..." token
html = re.sub(r"data:image/svg\+xml;base64,([A-Za-z0-9+/=]+)", svg_repl, html)
html = re.sub(r"data:image/(?:png|jpe?g|webp|gif);base64,([A-Za-z0-9+/=]+)", raster_repl, html)

# Swap style and script to external files
html = html.replace(style_m.group(0), '<link rel="stylesheet" href="assets/css/style.css">')
html = html.replace(script_m.group(0), '<script src="assets/js/main.js" defer></script>')

open(os.path.join(OUT, "stripped.html"), "w", encoding="utf-8").write(html)
print("done", counter, "html bytes", len(html))
