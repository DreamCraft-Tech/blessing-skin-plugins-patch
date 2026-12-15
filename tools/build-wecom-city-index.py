"""Run beside provinces/cities/areas/streets.csv from modood/Administrative-divisions-of-China. Requires ICU uconv."""
import csv, gzip, json, re, subprocess, sys
from collections import defaultdict
from pathlib import Path

def rows(table):
    with open(table + '.csv', encoding='utf8') as source:
        yield from csv.DictReader(source)

provinces = {row['code']: row['name'] for row in rows('provinces')}
cities = {}
names = defaultdict(set)
for row in rows('cities'):
    code = row['code']
    if '直辖' in row['name']:
        continue
    city = provinces[code[:2]] if code[:2] in ('11','12','31','50') else row['name']
    cities[code] = city
    names[city].add(city)
for table in ('areas', 'streets'):
    for row in rows(table):
        city = cities.get(row['cityCode'])
        if city and row['name'] != '市辖区':
            names[row['name']].add(city)

roman = subprocess.check_output([sys.argv[1], '-x', 'Han-Latin; Latin-ASCII; Lower'], input='\n'.join(names), text=True)
aliases = defaultdict(set)
for name, latin in zip(names, roman.splitlines(), strict=True):
    targets = names[name]
    aliases[name].update(targets)
    base = re.sub(r'(市|区|县|街道|镇|乡)$', '', name)
    if len(base) >= 2:
        aliases[base].update(targets)
    latin = latin.replace(' ', '')
    aliases[latin].update(targets)
    suffix = {'市':'shi', '区':'qu', '县':'xian', '街道':'jiedao', '镇':'zhen', '乡':'xiang'}.get(name[len(base):])
    if suffix and latin.endswith(suffix):
        aliases[latin[:-len(suffix)]].update(targets)
index = {k: next(iter(v)) for k,v in aliases.items() if k and len(v)==1}
Path('cities.json.gz').write_bytes(gzip.compress(json.dumps(index,ensure_ascii=False,sort_keys=True,separators=(',',':')).encode(),mtime=0))
print(len(index))
