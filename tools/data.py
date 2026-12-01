import json,sys,random
from shapely.geometry import shape, Point
G=sys.argv[1]; random.seed(7)
kec=json.load(open(G+'/kec_tb.json'))
kamp=json.load(open(G+'/kampung.json'))
alias={'Rawajitu Timur':'Rawa Jitu Timur','Rawajitu Selatan':'Rawa Jitu Selatan'}
for f in kec['features']:
    n=f['properties']['nama']
    if n.startswith('?'): n='Penawar Tama'
    f['properties']['nama']=alias.get(n,n)
    g=shape(f['geometry']); c=g.representative_point()
    f['properties']['lp']=[round(c.y,4),round(c.x,4)]
    f['properties']['luas_km2']=round(g.area*12300)
names=[f['properties']['nama'] for f in kec['features']]
assert set(names)==set(kamp), (set(names)^set(kamp))
# weights: where conflicts plausibly concentrate (plantation / coastal tambak / forest)
W={'Gedung Meneng':9,'Dente Teladas':8,'Rawa Jitu Timur':6,'Menggala':5,'Banjar Agung':4,'Penawar Tama':3,'Gedung Aji':3,'Rawa Pitu':3,'Menggala Timur':3,'Banjar Margo':2,'Penawar Aji':2,'Rawa Jitu Selatan':2,'Meraksa Aji':1,'Gedung Aji Baru':1,'Banjar Baru':1}
JEN={'Perkebunan':['Klaim lahan di dalam HGU perkebunan tebu','Tumpang tindih HGU sawit dengan kebun warga','Plasma kebun tidak direalisasikan','Perpanjangan HGU tanpa persetujuan warga'],
 'Tambak & pesisir':['Sengketa kemitraan tambak udang','Penguasaan lahan tambak eks-inti plasma','Akses warga ke sungai dan pesisir ditutup'],
 'Kehutanan':['Kebun warga masuk klaim kawasan hutan produksi','Penetapan batas kawasan register'],
 'Tanah ulayat':['Klaim tanah ulayat marga','Batas tanah adat dengan kampung transmigrasi'],
 'Infrastruktur':['Ganti rugi pembebasan lahan jalan tol','Pembebasan lahan saluran irigasi'],
 'Antar-warga':['Sengketa batas antar-kampung','Sertifikat ganda di lahan yang sama']}
JW={'Perkebunan':10,'Tambak & pesisir':4,'Kehutanan':4,'Tanah ulayat':4,'Infrastruktur':3,'Antar-warga':4}
PIHAK={'Perkebunan':['Perusahaan perkebunan A','Perusahaan perkebunan B','Perusahaan perkebunan C'],'Tambak & pesisir':['Perusahaan tambak D'],'Kehutanan':['Pengelola kawasan hutan'],'Tanah ulayat':['Kampung transmigrasi tetangga','Perusahaan perkebunan B'],'Infrastruktur':['Pelaksana proyek jalan','Pelaksana proyek irigasi'],'Antar-warga':['Warga kampung tetangga']}
ST=[('Dilaporkan',5),('Verifikasi',4),('Mediasi',6),('Proses hukum',3),('Selesai',4)]
def pick(d): 
    k=list(d); return random.choices(k,[d[x] for x in k])[0]
cases=[]
for i in range(50):
    n=pick(W)
    if n in ('Rawa Jitu Timur','Rawa Jitu Selatan') and random.random()<.7: j='Tambak & pesisir'
    else: j=pick(JW)
    f=next(x for x in kec['features'] if x['properties']['nama']==n); g=shape(f['geometry']); b=g.bounds
    while True:
        p=Point(random.uniform(b[0],b[2]),random.uniform(b[1],b[3]))
        if g.buffer(-0.01).contains(p): break
    th=random.choice([2018,2019,2020,2021,2022,2023,2024,2025,2026])
    st=random.choices([s for s,_ in ST],[w for _,w in ST])[0]
    if th>=2026 and st=='Selesai': st='Mediasi'
    luas=int(random.choice([random.uniform(5,80),random.uniform(80,600),random.uniform(600,4000)]) )
    kk=max(3,int(luas*random.uniform(.05,.4)))
    cases.append({'id':f'KA-{th}-{i+1:03d}','kec':n,'kampung':random.choice(kamp[n]),'jenis':j,'judul':random.choice(JEN[j]),'pihak':random.choice(PIHAK[j]),'luas':luas,'kk':kk,'status':st,'tahun':th,'lat':round(p.y,5),'lng':round(p.x,5)})
cases.sort(key=lambda c:(c['kec'],c['kampung']))
json.dump({'kec':kec,'kampung':kamp,'cases':cases},open(G+'/bundle.json','w'),separators=(',',':'),ensure_ascii=False)
from collections import Counter; print(Counter(c['kec'] for c in cases)); print(Counter(c['jenis'] for c in cases)); print(Counter(c['status'] for c in cases))
