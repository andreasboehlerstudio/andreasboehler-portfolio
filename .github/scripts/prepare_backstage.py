from __future__ import annotations

import json
import re
from pathlib import Path


def prepare_backstage(root: Path, case_pages: set[str]) -> None:
    private = root / 'backstage-private'
    private.mkdir(exist_ok=True)
    pages = sorted(case_pages | {'works.html', 'photography.html'})
    media: set[str] = set()
    for name in pages:
        html = (root / name).read_text(encoding='utf-8')
        for value in re.findall(r'(?:src|srcset|poster)=["\'](assets/[^"\']+)["\']', html):
            for candidate in value.split(','):
                path = candidate.strip().split()[0].split('?')[0]
                if re.search(r'\.(?:webp|jpe?g|png|mp4)$', path, re.I) and (root / path).is_file():
                    media.add(path)
    media.update(str(p.relative_to(root)).replace('\\', '/') for p in (root / 'assets/cases').rglob('*') if p.is_file() and 'evia' not in str(p).lower())
    # Private originals are never left next to their public entry points.
    gate = (root / 'backstage.html').read_text(encoding='utf-8')
    for name in pages:
        (root / name).replace(private / name)
        (root / name).write_text(gate, encoding='utf-8')
    for name in sorted(media):
        source = root / name
        target = private / name
        target.parent.mkdir(parents=True, exist_ok=True)
        source.replace(target)
    (private / 'manifest.json').write_text(json.dumps({'pages':['/'+p for p in pages], 'media':['/'+p for p in sorted(media)]}), encoding='utf-8')
    # Prevent legacy EVIA stills from surviving in the published bundle.
    for file in (root / 'assets').rglob('*'):
        if file.is_file() and 'evia' in file.name.lower():
            file.unlink()
    specific = '|'.join(re.escape(p.removeprefix('assets/')) for p in sorted(media) if not p.startswith('assets/cases/'))
    media_rule = r'assets/(?:cases/.*' + ('|'+specific if specific else '') + ')'
    route = r'(?:.*\.html|llms\.txt|api/backstage/(?:login|logout)|' + media_rule + ')'
    (root / '.htaccess').write_text('Options -Indexes\nRewriteEngine On\nRewriteRule ^backstage-private(?:/|$) - [F,END,NC]\nRewriteRule ^'+route+'$ backstage.php [END,QSA,NC]\n', encoding='utf-8')
    # The parent entry point also covers existing files and physical folder URLs.
    parent = root / '.github/deploy-root/.htaccess'
    parent_text = parent.read_text(encoding='utf-8')
    marker = '# Keep the physical production folder reachable on the live hostname.'
    assert marker in parent_text
    rules = '# Private screening: protect clean and physical URLs before static files.\nRewriteRule ^(?:andreasboehlerportfolio/)?backstage-private(?:/|$) - [F,END,NC]\nRewriteRule ^(?:andreasboehlerportfolio/)?'+route+'$ andreasboehlerportfolio/backstage.php [END,QSA,NC]\n\n'
    parent.write_text(parent_text.replace(marker, rules+marker), encoding='utf-8')
    # Confidential detail pages are no longer advertised to crawlers.
    sitemap = root / 'sitemap.xml'
    sitemap.write_text(re.sub(r'<url>.*?</url>', lambda m: '' if any('/'+p+'<' in m.group(0) for p in pages) else m.group(0), sitemap.read_text(encoding='utf-8'), flags=re.S), encoding='utf-8')
    (root / 'llms.txt').write_text('# Andreas Boehler Studio\n\nFilmprojekte für Marken und Agenturen.\n\nPortfolio: vertraulich, Zugang auf Anfrage unter https://andreasboehler.com/works.html\nKontakt: https://andreasboehler.com/contact.html\n', encoding='utf-8')
    print(f'Backstage bundle: {len(pages)} protected pages, {len(media)} private media files.')
