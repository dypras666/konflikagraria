import sys,re
S=sys.argv[1]
t=open(S+'/template.html').read()
css=re.sub(r'url\(images/[^)]*\)','none',open(S+'/geo/leaflet.css').read())
extra_css='.leaflet-control-layers{background:var(--surface);color:var(--ink);border:1px solid var(--line)!important;font-size:12px}.leaflet-control-layers-expanded{padding:6px 10px}'
import datetime,os
V=open(os.path.join(S,'VERSION')).read().strip()
BUL=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];d=datetime.date.today()
t=t.replace('__VERSION__',V).replace('__BUILD_DATE__',f'{d.day} {BUL[d.month-1]} {d.year}')
t=t.replace('__LEAFLET_CSS__',css+'\n'+extra_css).replace('__DATA__',open(S+'/geo/bundle.json').read()).replace('__LAMPUNG__',open(S+'/geo/kab_lampung.json').read())
open('peta-konflik-agraria.html','w').write(t.replace('/*__BASEMAP__*/',''))
site=t.replace('/*__BASEMAP__*/',open(S+'/basemap.js').read())
head='<!doctype html>\n<html lang="id">\n<head>\n<meta charset="utf-8">\n<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">\n<meta name="description" content="Sistem informasi geografis konflik agraria Kabupaten Tulang Bawang, Lampung (purwarupa).">\n<style>:root{color-scheme:light;padding-top:env(safe-area-inset-top,0px);padding-bottom:env(safe-area-inset-bottom,0px)}body{margin:0}img{max-width:100%}[hidden]{display:none!important}</style>\n'
i=site.index('<div class="app">')
open('site/index.html','w').write(head+site[:i]+'</head>\n<body>\n'+site[i:]+'\n</body>\n</html>\n')
open(S+'/app.js','w').write(re.findall(r'<script>(.*?)</script>',site,re.S)[-1])
