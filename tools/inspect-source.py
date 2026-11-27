"""Development helper: inspect a few representative public pages, never crawl."""
from pathlib import Path
from urllib.request import Request, urlopen
import sys

root = Path(__file__).resolve().parents[1] / 'var' / 'samples'
root.mkdir(parents=True, exist_ok=True)
for name, path in {
    'film': '/film/17565',
    'episode': '/serie/14603/episode/20666',
    'episodes': '/serie/14603/episode',
    'role': '/serie/14603/rolle/17458',
    'speaker': '/person/ahnQnFOfb/sprecher',
}.items():
    target = root / (name + '.html')
    if not target.exists():
        req = Request('https://www.synchronkartei.de' + path, headers={'User-Agent': 'TraktSynchron/1.0 private development'})
        target.write_bytes(urlopen(req, timeout=30).read())
    print(name, target.stat().st_size)
