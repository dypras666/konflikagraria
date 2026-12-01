import json,sys
from shapely.geometry import LineString, shape, mapping, Polygon, MultiPolygon
from shapely.ops import polygonize, unary_union
G=sys.argv[1]
d=json.load(open(G+'/osm6.json'))
kab=json.load(open(G+'/kab.json'))
lamp=[f for f in kab['features'] if f['properties']['WADMPR']=='Lampung']
tb=[shape(f['geometry']) for f in lamp if f['properties']['WADMKK']=='Tulang Bawang'][0]
out=[]
for e in d['elements']:
    lines=[LineString([(p['lon'],p['lat']) for p in m['geometry']]) for m in e.get('members',[]) if m['type']=='way' and m.get('geometry') and m.get('role') in ('outer','')]
    polys=list(polygonize(unary_union(lines)))
    if not polys: continue
    g=unary_union(polys)
    inner=[LineString([(p['lon'],p['lat']) for p in m['geometry']]) for m in e.get('members',[]) if m['type']=='way' and m.get('geometry') and m.get('role')=='inner']
    if inner:
        holes=list(polygonize(unary_union(inner)))
        if holes: g=g.difference(unary_union(holes)); print('  holes cut:',e['tags'].get('name'),len(holes))
    c=g.representative_point()
    inter=g.intersection(tb).area/g.area
    if inter<0.5: continue
    if 'name' not in e['tags']: print('NONAME',e['id'],e['tags']); 
    gs=g.simplify(0.0015,preserve_topology=True)
    out.append({'type':'Feature','properties':{'nama':e['tags'].get('name','?'+str(e['id'])),'ref':e['tags'].get('ref')},'geometry':json.loads(json.dumps(mapping(gs)))})
    print(e['tags'].get('name','?'+str(e['id'])), round(inter,2), round(g.area*12300,1),'km2')
def rnd(o):
    if isinstance(o,float): return round(o,4)
    if isinstance(o,(list,tuple)): return [rnd(x) for x in o]
    if isinstance(o,dict): return {k:rnd(v) for k,v in o.items()}
    return o
geoms=[shape(f['geometry']) for f in out]
order=sorted(range(len(out)),key=lambda i:geoms[i].area)
for a in range(len(out)):
    for b in range(len(out)):
        if a!=b and geoms[a].area>geoms[b].area and geoms[a].intersection(geoms[b]).area>1e-6:
            print('  overlap fixed:',out[a]['properties']['nama'],'minus',out[b]['properties']['nama'])
            geoms[a]=geoms[a].difference(geoms[b])
for f,g in zip(out,geoms): f['geometry']=mapping(g.simplify(0.0003,preserve_topology=True)) if not g.is_empty else f['geometry']
kec={'type':'FeatureCollection','features':rnd(json.loads(json.dumps(out)))}
prov={'type':'FeatureCollection','features':rnd([{'type':'Feature','properties':{'nama':f['properties']['WADMKK']},'geometry':mapping(shape(f['geometry']).simplify(0.004,preserve_topology=True))} for f in lamp])}
json.dump(kec,open(G+'/kec_tb.json','w'),separators=(',',':'))
json.dump(prov,open(G+'/kab_lampung.json','w'),separators=(',',':'))
print(len(out))
