const basemaps = {
  'Polos': L.layerGroup(),
  'OpenStreetMap': L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'}),
  'Citra satelit': L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxZoom: 18, attribution: 'Citra © Esri, Maxar, Earthstar Geographics'})
};
basemaps['Polos'].addTo(map);
L.control.layers(basemaps, null, {collapsed: window.matchMedia('(max-width:860px)').matches, position: 'topright'}).addTo(map);
map.on('baselayerchange', e => {
  const plain = e.name === 'Polos';
  provLayer.setStyle(f => ({fillOpacity: f.properties.nama === 'Tulang Bawang' ? 0 : (plain ? 1 : 0.35)}));
  document.documentElement.classList.toggle('has-basemap', !plain);
  styleKec();
});
