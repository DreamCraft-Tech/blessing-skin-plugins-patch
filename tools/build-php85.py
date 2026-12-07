#!/usr/bin/env python3
"""Rebuild the PHP 8.5 plugin packages from the supplied dependency locks."""
from pathlib import Path
import argparse,json,shutil,subprocess,zipfile,hashlib,os
p=argparse.ArgumentParser()
p.add_argument('--php',default='php')
p.add_argument('--composer',default='composer')
p.add_argument('--pnpm',default='pnpm')
p.add_argument('--output',default='build-php85')
a=p.parse_args()
repo=Path(__file__).resolve().parents[1]
out=Path(a.output).resolve()
if out.exists():raise SystemExit('Use a new output directory; it must not already exist.')
php=shutil.which(a.php) or str(Path(a.php).resolve())
composer=shutil.which(a.composer) or str(Path(a.composer).resolve())
def run(cmd,cwd=repo):subprocess.run(cmd,cwd=cwd,check=True)
run([php,'-r','exit(PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 80600 ? 0 : 1);'])
run([a.pnpm,'install','--frozen-lockfile'])
run([a.pnpm,'audit','--audit-level','high'])
run([a.pnpm,'build'])
run([a.pnpm,'lint'])
run([a.pnpm,'exec','jest','--runInBand'])
stage=out/'plugins'
shutil.copytree(repo/'plugins',stage,ignore=shutil.ignore_patterns('node_modules','vendor'))
for recipe in sorted((repo/'build-locks').glob('*/composer.lock')):
 target=stage/recipe.parent.name
 shutil.copy2(recipe,target/'composer.lock')
 shutil.copy2(recipe.with_name('composer.json'),target/'composer.json')
 run([php,composer,'install','--no-dev','--no-scripts','--no-interaction','--prefer-dist','--optimize-autoloader'],target)
for name in ['wecom-login','login-history','two-factor','cdn-real-ip','daily-luck']:
 target=stage/name
 if (target/'composer.json').exists():
  run([php,composer,'install','--no-dev','--no-scripts','--no-interaction','--prefer-dist','--optimize-autoloader'],target)
run(['patch','-p1','-i',str(repo/'patches/php85/qiniu-php-sdk.patch')],stage/'textures-qiniu-storage/vendor/qiniu/php-sdk')
for file in stage.rglob('*'):
 if 'vendor' in file.relative_to(stage).parts:continue
 if file.is_file() and 'tests' in file.relative_to(stage).parts:file.unlink();continue
 if file.is_file() and (file.suffix in {'.ts','.tsx','.svelte','.scss'} or file.name in {'.gitignore','phpunit.xml'}):file.unlink()
host=Path(os.environ.get('BLESSING_SERVER_PATH',str(repo.parent/'blessing-skin-server-patch')))
metadata=json.loads(subprocess.check_output([php,str(repo/'tools/plugin-metadata.php'),str(stage),str(host/'vendor/autoload.php')],text=True))
packages=out/'packages';packages.mkdir();entries=[]
for manifest in sorted(stage.glob('*/package.json')):
 plugin=manifest.parent
 for file in plugin.rglob('*.php'):run([php,'-l',str(file)])
 if (plugin/'composer.json').exists():run([php,composer,'check-platform-reqs','--no-dev'],plugin)
 data=json.loads(manifest.read_text());version=data['version'].split('+')[0]
 with zipfile.ZipFile(packages/f"{data['name']}_{version}_php85.zip",'w',zipfile.ZIP_DEFLATED) as z:
  for file in sorted(plugin.rglob('*')):
   if file.is_file() and file.name!='.DS_Store':z.write(file,file.relative_to(stage))
 filename=f"{data['name']}_{version}_php85.zip"
 entries.append({'name':data['name'],'version':data['version'],'filename':filename,'sha256':hashlib.sha256((packages/filename).read_bytes()).hexdigest()})
for row in entries:row['metadata']=metadata[row['name']]
entries.sort(key=lambda row:row['name'])
assert len(entries)==len(list((repo/'plugins').glob('*/package.json'))),'Every plugin must be built'
catalog=hashlib.sha256(json.dumps({row['name']:row['version'] for row in entries},sort_keys=True).encode()).hexdigest()
inputs=hashlib.sha256();records=[]
for source in [repo/'package.json',repo/'pnpm-lock.yaml',repo/'rollup.config.ts',repo/'tsconfig.json',*stage.glob('*/composer.json'),*stage.glob('*/composer.lock')]:
 label=('php/'+source.relative_to(stage).as_posix()) if source.is_relative_to(stage) else ('js/'+source.relative_to(repo).as_posix())
 records.append((label,source.read_bytes()))
for label,contents in sorted(records):inputs.update(label.encode()+b'\0'+contents+b'\0')
manifest={'build_inputs_sha256':inputs.hexdigest(),'commit':os.environ.get('GITHUB_SHA') or subprocess.check_output(['git','rev-parse','HEAD'],cwd=repo,text=True).strip(),'php':'8.5','catalog_sha256':catalog,'packages':entries}
(packages/'manifest.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
(packages/'SHA256SUMS').write_text(''.join(hashlib.sha256(f.read_bytes()).hexdigest()+'  '+f.name+'\n' for f in sorted(packages.iterdir()) if f.is_file() and f.name!='SHA256SUMS'))
print(packages)
