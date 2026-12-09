"""
----------------------------------------------------------------
Rebuild the Lineicons subset (assets/css/lineicons/) from the icons the theme uses
----------------------------------------------------------------
lineicons.css used to carry the whole icon font inline (~120 KB, render-blocking,
616 icons for the ~50 we use). It now ships only the used icons: a few-KB
lineicons-subset.woff2 plus one ::before rule per icon.

The catch: an `lni-*` class that isn't in the subset renders as a blank box, with
no error. So after adding or changing an icon class anywhere in a .php/.js file,
run this from the theme root and commit both outputs:

    pip install fonttools brotli
    python scripts/subset-lineicons.py

It scans every .php/.js file for `lni-...` class names, looks their codepoints up
in source/lineicons-full.css, cuts those glyphs out of source/lineicons-full.woff2
(the font the old lineicons.css had inlined), and rewrites the icons section of
lineicons.css and lineicons-subset.woff2. The rest of lineicons.css (@font-face,
base class, helpers) is kept as it is.

Class names built at runtime from pieces (e.g. 'lni-' + name) can't be found by
the scan -- keep icon classes as whole strings in the code.
----------------------------------------------------------------
"""
import os
import re
import sys

from fontTools import subset
from fontTools.ttLib import TTFont

THEME = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DIR = os.path.join(THEME, 'assets', 'css', 'lineicons')
SKIP_DIRS = {'.git', 'node_modules', 'lineicons'}

# helper classes defined in the base part of lineicons.css, not glyphs
HELPERS = {'lni-sm', 'lni-lg', 'lni-16', 'lni-32', 'lni-is-spinning', 'lni-spin',
           'lni-rotate-90', 'lni-rotate-180', 'lni-rotate-270', 'lni-flip-y', 'lni-flip-x'}

used = set()
for root, dirs, files in os.walk(THEME):
    dirs[:] = [d for d in dirs if d not in SKIP_DIRS]
    for f in files:
        if f.endswith(('.php', '.js')):
            with open(os.path.join(root, f), encoding='utf-8', errors='ignore') as fh:
                used.update(re.findall(r'lni-[a-z0-9-]+', fh.read()))
used -= HELPERS

full_css = open(os.path.join(DIR, 'source', 'lineicons-full.css'), encoding='utf-8').read()
codes = dict(re.findall(r'\.(lni-[a-z0-9-]+)::before\s*\{\s*content:\s*"\\([0-9a-f]+)";\s*\}', full_css))

missing = sorted(n for n in used if n not in codes)
icons = sorted(n for n in used if n in codes)
if missing:
    print('Not in Lineicons (these render blank -- check the class name):', ', '.join(missing))

font = TTFont(os.path.join(DIR, 'source', 'lineicons-full.woff2'))
opts = subset.Options()
opts.flavor = 'woff2'
opts.layout_features = ['*']
opts.name_IDs = ['*']
opts.notdef_outline = True
subsetter = subset.Subsetter(opts)
subsetter.populate(unicodes={int(codes[n], 16) for n in icons})
subsetter.subset(font)
font.flavor = 'woff2'
font.save(os.path.join(DIR, 'lineicons-subset.woff2'))

css_path = os.path.join(DIR, 'lineicons.css')
head = open(css_path, encoding='utf-8').read().split('/* icons */')[0]
body = head + '/* icons */\n' + '\n'.join(
    '.%s::before {\n  content: "\\%s";\n}\n' % (n, codes[n]) for n in icons)
with open(css_path, 'w', encoding='utf-8', newline='\n') as fh:
    fh.write(body)

print('%d icons -> lineicons.css (%d B), lineicons-subset.woff2 (%d B)' % (
    len(icons), os.path.getsize(css_path), os.path.getsize(os.path.join(DIR, 'lineicons-subset.woff2'))))
sys.exit(1 if missing else 0)
