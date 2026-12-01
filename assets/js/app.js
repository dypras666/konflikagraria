class GeoHelper {
  static inRing(pt, ring) {
    const [x, y] = pt;
    let ins = false;
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
      const [xi, yi] = ring[i];
      const [xj, yj] = ring[j];
      if (((yi > y) !== (yj > y)) && (x < ((xj - xi) * (y - yi)) / (yj - yi) + xi)) {
        ins = !ins;
      }
    }
    return ins;
  }

  static inGeom(pt, geometry) {
    const polys = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;
    return polys.some(poly =>
      GeoHelper.inRing(pt, poly[0]) && !poly.slice(1).some(hole => GeoHelper.inRing(pt, hole))
    );
  }

  static findKecamatan(features, lat, lng) {
    const match = features.find(f => GeoHelper.inGeom([lng, lat], f.geometry));
    return match ? match.properties.nama : null;
  }
}

class CaseApiClient {
  constructor(baseUrl) {
    this.baseUrl = baseUrl;
  }

  async create(payload) {
    const isFormData = payload instanceof FormData;
    const res = await fetch(this.baseUrl, {
      method: 'POST',
      ...(isFormData ? {} : { headers: { 'Content-Type': 'application/json' } }),
      body: isFormData ? payload : JSON.stringify(payload)
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Gagal menyimpan kasus ke server.');
    return data.case;
  }

  async remove(id) {
    const res = await fetch(`${this.baseUrl}?id=${encodeURIComponent(id)}`, { method: 'DELETE' });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Gagal menghapus kasus.');
    return data.deleted;
  }
}

class KonflikMapApp {
  constructor(appData) {
    this.bundle = appData.bundle;
    this.lampung = appData.lampung;
    this.statuses = appData.statuses;
    this.jenis = appData.jenis;
    this.session = appData.session || { loggedIn: false, canViewDetails: false, canCreate: false, canDelete: false };
    this.api = new CaseApiClient(appData.apiUrl);

    this.state = {
      cases: appData.cases.slice(),
      filter: { jenis: '', status: '', tahun: '' },
      level: 'kab',
      kec: null,
      caseId: null,
      placing: false,
      draft: null
    };

    this.kecByName = {};
    this.kecLayer = null;
    this.tbBadge = null;
    this.draftMarker = null;
    this.hintEl = null;
    this.chipEl = null;

    this.mapEl = document.getElementById('map');
    this.panelEl = document.getElementById('panel');
    this.crumbsEl = document.getElementById('crumbs');

    this.initMap();
    this.initControls();
    this.bindGlobalEvents();

    this.map.fitBounds(this.tbBounds, { padding: [24, 24] });
    this.refresh();
  }

  fmt(n) {
    return n.toLocaleString('id-ID');
  }

  css(v) {
    return getComputedStyle(document.documentElement).getPropertyValue(v).trim();
  }

  esc(s) {
    return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  statusVar(k) {
    return (this.statuses.find(s => s.k === k) || this.statuses[0]).v;
  }

  isNarrow() {
    return window.matchMedia('(max-width:860px)').matches;
  }

  initMap() {
    this.map = L.map('map', { zoomSnap: 0.25, minZoom: 7, maxZoom: 15, attributionControl: true, zoomControl: true });
    this.map.attributionControl.setPrefix(false);
    this.map.attributionControl.addAttribution('Batas © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>, BIG');

    this.provLayer = L.geoJSON(this.lampung, {
      style: f => ({
        color: this.css('--land-line'),
        weight: 1,
        fillColor: this.css('--land'),
        fillOpacity: f.properties.nama === 'Tulang Bawang' ? 0 : 1
      }),
      onEachFeature: (f, l) => {
        if (f.properties.nama === 'Tulang Bawang') {
          l.on('click', () => this.goKab());
          return;
        }
        l.bindTooltip(`${this.esc(f.properties.nama)} · belum ada data`, { sticky: true, direction: 'top' });
      }
    }).addTo(this.map);

    const tbFeature = this.lampung.features.find(f => f.properties.nama === 'Tulang Bawang');
    this.tbBounds = L.geoJSON(tbFeature).getBounds();
    this.provBounds = this.provLayer.getBounds();

    this.labelLayer = L.layerGroup().addTo(this.map);
    this.caseLayer = L.layerGroup().addTo(this.map);

    this.map.on('zoomend', () => {
      this.syncZoomClass();
      this.drawCases(this.filtered());
    });
    this.map.on('click', e => {
      if (this.state.placing) this.placeAt(e.latlng);
    });
  }

  initControls() {
    this.toMap = document.createElement('button');
    this.toMap.type = 'button';
    this.toMap.className = 'to-map';
    this.toMap.textContent = '↑ Peta';
    this.toMap.hidden = true;
    this.toMap.onclick = () => window.scrollTo({ top: 0, behavior: 'smooth' });
    document.body.appendChild(this.toMap);

    const key = L.control({ position: 'bottomleft' });
    key.onAdd = () => {
      const d = L.DomUtil.create('div', 'scale-key');
      d.id = 'scale-key';
      return d;
    };
    key.addTo(this.map);
  }

  bindGlobalEvents() {
    window.addEventListener('scroll', () => this.syncToMap(), { passive: true });
    window.addEventListener('resize', () => {
      this.syncToMap();
      this.renderChip();
    });

    const fitInitial = () => {
      this.map.invalidateSize();
      if (this.state.level === 'kab' && !this.state.kec) {
        this.map.fitBounds(this.tbBounds, { padding: [24, 24] });
      }
    };
    requestAnimationFrame(fitInitial);
    window.addEventListener('load', fitInitial, { once: true });

    if (window.ResizeObserver) {
      let first = true;
      new ResizeObserver(() => {
        if (first) {
          first = false;
          fitInitial();
        } else {
          this.map.invalidateSize();
        }
      }).observe(this.mapEl);
    }

    const updateThemeColors = () => {
      this.provLayer.setStyle(f => ({
        color: this.css('--land-line'),
        weight: 1,
        fillColor: this.css('--land'),
        fillOpacity: f.properties.nama === 'Tulang Bawang' ? 0 : 1
      }));
      this.drawKec();
    };

    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    if (mq.addEventListener) mq.addEventListener('change', updateThemeColors);
    new MutationObserver(updateThemeColors).observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['data-theme']
    });
  }

  filtered() {
    const f = this.state.filter;
    return this.state.cases.filter(c =>
      (!f.jenis || c.jenis === f.jenis) &&
      (!f.status || c.status === f.status) &&
      (!f.tahun || c.tahun >= +f.tahun)
    );
  }

  countsByKec(list) {
    const m = {};
    this.bundle.kec.features.forEach(f => { m[f.properties.nama] = 0; });
    list.forEach(c => { m[c.kec] = (m[c.kec] || 0) + 1; });
    return m;
  }

  rampColor(n, max) {
    if (!n) return this.css('--r-empty');
    const steps = ['--r0', '--r1', '--r2', '--r3', '--r4'];
    const i = Math.min(4, Math.floor((n / Math.max(max, 1)) * 4.999));
    return this.css(steps[i]);
  }

  drawKec() {
    const list = this.filtered();
    const counts = this.countsByKec(list);
    const max = Math.max(1, ...Object.values(counts));

    if (!this.kecLayer) {
      this.kecLayer = L.geoJSON(this.bundle.kec, {
        onEachFeature: (f, l) => {
          this.kecByName[f.properties.nama] = l;
          l.on('click', e => {
            if (this.state.placing) return this.placeAt(e.latlng);
            this.goKec(f.properties.nama);
          });
          l.on('mouseover', () => l.setStyle({ weight: 2.5 }));
          l.on('mouseout', () => this.styleKec());
        }
      }).addTo(this.map);
    }

    this.kecLayer._counts = counts;
    this.kecLayer._max = max;
    this.styleKec();
    this.labelLayer.clearLayers();

    if (this.state.level !== 'prov') {
      this.bundle.kec.features.forEach(f => {
        const name = f.properties.nama;
        const n = counts[name];
        if (this.state.level === 'kec' && name !== this.state.kec) return;

        L.marker(f.properties.lp, {
          interactive: true,
          keyboard: true,
          title: `Buka Kec. ${name} (${n} kasus)`,
          icon: L.divIcon({
            className: 'kec-label',
            iconSize: [0, 0],
            html: `<div><b class="${n ? '' : 'z'}">${this.state.level === 'kec' ? n + ' kasus' : n}</b><em>${this.esc(name)}</em></div>`
          })
        })
          .on('click', () => {
            if (this.state.placing) return;
            if (this.state.kec === name) this.openKecPopup(name);
            else this.goKec(name);
          })
          .addTo(this.labelLayer);
      });
    }

    if (this.tbBadge) {
      this.map.removeLayer(this.tbBadge);
      this.tbBadge = null;
    }
    if (this.state.level === 'prov') {
      this.tbBadge = L.marker(this.tbBounds.getCenter(), {
        icon: L.divIcon({
          className: 'tb-badge',
          iconSize: [0, 0],
          html: `<div>${list.length} konflik<small>Tulang Bawang · klik untuk buka</small></div>`
        })
      }).on('click', () => this.goKab()).addTo(this.map);
    }

    this.drawCases(list);
  }

  styleKec() {
    if (!this.kecLayer) return;
    const { _counts: counts, _max: max } = this.kecLayer;
    this.kecLayer.eachLayer(l => {
      const name = l.feature.properties.nama;
      const sel = this.state.kec === name;
      const dim = this.state.level === 'kec' && !sel;
      l.setStyle({
        color: sel ? this.css('--ink') : this.css('--surface'),
        weight: sel ? 2.5 : 1.2,
        fillColor: this.rampColor(counts[name], max),
        fillOpacity: (dim ? 0.35 : (this.state.level === 'prov' ? 0.75 : 0.9)) *
          (document.documentElement.classList.contains('has-basemap') ? 0.6 : 1)
      });
    });
  }

  drawCases(list) {
    this.caseLayer.clearLayers();
    const showAll = this.map.getZoom() >= 10.5 && this.state.level !== 'prov';
    const pts = this.state.level === 'kec'
      ? list.filter(c => c.kec === this.state.kec)
      : (showAll ? list : []);

    const groups = new Map();
    pts.forEach(c => {
      const key = `${Number(c.lat).toFixed(5)},${Number(c.lng).toFixed(5)}`;
      if (!groups.has(key)) groups.set(key, []);
      groups.get(key).push(c);
    });

    groups.forEach(group => {
      if (group.length === 1) {
        const c = group[0];
        const selected = c.id === this.state.caseId;
        const m = L.circleMarker([c.lat, c.lng], {
          radius: (selected ? 9 : 6.5) + (this.isNarrow() ? 2.5 : 0),
          weight: selected ? 3 : 1.5,
          color: this.css('--surface'),
          fillColor: this.css(this.statusVar(c.status)),
          fillOpacity: 1
        })
          .bindPopup(this.popupHtml(c), { maxWidth: 290 })
          .on('click', () => {
            this.state.caseId = c.id;
            this.renderPanel();
          });
        m._caseIds = [c.id];
        m.addTo(this.caseLayer);
        return;
      }

      const first = group[0];
      const hasSelected = group.some(c => c.id === this.state.caseId);
      const m = L.marker([first.lat, first.lng], {
        keyboard: true,
        title: `${group.length} kasus di lokasi ini`,
        icon: L.divIcon({
          className: `multi-pin${hasSelected ? ' sel' : ''}`,
          iconSize: [0, 0],
          html: `<div>${group.length}</div>`
        })
      });

      const showGroupList = () => {
        m.setPopupContent(this.multiPopupHtml(group));
        const el = m.getPopup()?.getElement();
        if (!el) return;
        el.querySelectorAll('[data-mcase]').forEach(btn => {
          btn.onclick = () => {
            const chosen = group.find(x => x.id === btn.dataset.mcase);
            if (!chosen) return;
            this.state.caseId = chosen.id;
            this.renderPanel();
            showSingleFromGroup(chosen);
          };
        });
      };

      const showSingleFromGroup = chosen => {
        m.setPopupContent(this.popupHtml(chosen, group.length));
        const el = m.getPopup()?.getElement();
        const backBtn = el?.querySelector('[data-pop-back]');
        if (backBtn) backBtn.onclick = showGroupList;
      };

      m.bindPopup(this.multiPopupHtml(group), { maxWidth: 310 });
      m.on('popupopen', () => {
        if (m._openSpecificCaseId) {
          const specific = group.find(x => x.id === m._openSpecificCaseId);
          m._openSpecificCaseId = null;
          if (specific) {
            showSingleFromGroup(specific);
            return;
          }
        }
        showGroupList();
      });

      m._caseIds = group.map(c => c.id);
      m._group = group;
      m.addTo(this.caseLayer);
    });
  }

  photoPreviewHtml(c) {
    if (!c.preview_image_id) return '';
    const extra = c.image_count > 1
      ? `<span class="pop-photo-badge">+${c.image_count - 1} foto</span>`
      : '';
    return `<div class="pop-photo-wrap"><img class="pop-photo" src="media.php?id=${c.preview_image_id}&amp;preview=1" alt="Preview foto ${this.esc(c.judul)}">${extra}</div>`;
  }

  multiPopupHtml(group) {
    const items = group.map(c => {
      const thumb = c.preview_image_id
        ? `<img class="pop-multi-thumb" src="media.php?id=${c.preview_image_id}&amp;preview=1" alt="">`
        : '';
      return `<li><button type="button" class="pop-multi-item" data-mcase="${this.esc(c.id)}" aria-current="${c.id === this.state.caseId ? 'true' : 'false'}">
        ${thumb}
        <span class="pop-multi-info">
          <span style="display:flex;justify-content:space-between;gap:6px;align-items:center">
            <span class="id" style="font-family:var(--f-mono);font-size:10.5px;color:var(--muted)">${this.esc(c.id)}</span>
            <span class="pill"><i class="dot" style="background:var(${this.statusVar(c.status)})"></i>${this.esc(c.status)}</span>
          </span>
          <b>${this.esc(c.judul)}</b>
          <small>Kp. ${this.esc(c.kampung)} · ${this.fmt(c.luas)} ha · ${c.tahun}</small>
        </span>
      </button></li>`;
    }).join('');

    return `<div class="pop"><span class="eyebrow">Titik Lokasi Sama</span>
      <h4>${group.length} kasus di koordinat ini</h4>
      <p style="margin:0;font-size:11.5px;color:var(--muted)">Klik salah satu kasus untuk melihat ringkasan dan preview fotonya.</p>
      <ul class="pop-multi-list">${items}</ul></div>`;
  }

  popupHtml(c, groupSize = 1) {
    const backHtml = groupSize > 1
      ? `<button type="button" class="pop-back" data-pop-back="1">← Semua ${groupSize} kasus di lokasi ini</button>`
      : '';
    const actionFooter = this.session.canViewDetails
      ? `<div style="margin-top:8px"><a href="detail.php?id=${encodeURIComponent(c.id)}" style="color:var(--accent);font-weight:600;text-decoration:none">Lihat detail lengkap →</a></div>`
      : `<div style="margin-top:8px;padding:6px 8px;border-radius:6px;background:var(--warn-bg);color:var(--warn-ink);font-size:11.5px;font-weight:600">Hubungi Operator / Admin untuk melihat detail</div>`;

    return `<div class="pop">${backHtml}
      <span class="id" style="font-family:var(--f-mono);font-size:11px;color:var(--muted)">${this.esc(c.id)}</span>
      <h4>${this.esc(c.judul)}</h4>
      <span class="pill"><i class="dot" style="background:var(${this.statusVar(c.status)})"></i>${this.esc(c.status)}</span>
      ${this.photoPreviewHtml(c)}
      <dl><dt>Lokasi</dt><dd>Kp. ${this.esc(c.kampung)}, Kec. ${this.esc(c.kec)}</dd>
      <dt>Jenis</dt><dd>${this.esc(c.jenis)}</dd><dt>Pihak</dt><dd>Warga vs ${this.esc(c.pihak)}</dd>
      <dt>Luas</dt><dd>${this.fmt(c.luas)} ha</dd><dt>Terdampak</dt><dd>${this.fmt(c.kk)} KK</dd><dt>Sejak</dt><dd>${c.tahun}</dd></dl>
      ${actionFooter}</div>`;
  }

  syncZoomClass() {
    this.mapEl.classList.toggle('lowzoom', this.map.getZoom() < 10.4);
  }

  syncToMap() {
    this.toMap.hidden = !(this.isNarrow() && this.mapEl.getBoundingClientRect().bottom < 80);
  }

  renderChip() {
    if (this.chipEl) {
      this.chipEl.remove();
      this.chipEl = null;
    }
    if (!this.isNarrow() || this.state.level !== 'kec' || this.state.draft || this.state.placing) return;
    const n = this.filtered().filter(c => c.kec === this.state.kec).length;
    this.chipEl = document.createElement('button');
    this.chipEl.type = 'button';
    this.chipEl.className = 'map-chip';
    this.chipEl.textContent = `Lihat ${n} kasus ↓`;
    L.DomEvent.disableClickPropagation(this.chipEl);
    this.chipEl.onclick = () => this.panelEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    this.mapEl.appendChild(this.chipEl);
  }

  goProv() {
    this.state.level = 'prov';
    this.state.kec = null;
    this.state.caseId = null;
    this.map.flyToBounds(this.provBounds, { padding: [20, 20], duration: 0.6 });
    this.refresh();
  }

  goKab() {
    this.state.level = 'kab';
    this.state.kec = null;
    this.state.caseId = null;
    this.map.flyToBounds(this.tbBounds, { padding: [24, 24], duration: 0.6 });
    this.refresh();
  }

  goKec(name) {
    this.state.level = 'kec';
    this.state.kec = name;
    this.state.caseId = null;
    this.map.flyToBounds(this.kecByName[name].getBounds(), { padding: [40, 40], duration: 0.6, maxZoom: 12.5 });
    this.refresh();
    this.revealPanel();
  }

  openKecPopup(name) {
    const f = this.bundle.kec.features.find(x => x.properties.nama === name);
    const list = this.filtered().filter(c => c.kec === name);
    const rows = list.map(c => {
      const thumb = c.preview_image_id
        ? `<img class="plist-thumb" src="media.php?id=${c.preview_image_id}&amp;preview=1" alt="Preview ${this.esc(c.judul)}">`
        : '';
      const photoMeta = c.image_count > 0 ? ` · ${c.image_count} foto` : '';
      return `<li><button type="button" data-pcase="${this.esc(c.id)}">
        ${thumb}
        <span class="plist-body">
          <span class="plist-top"><i class="dot" style="background:var(${this.statusVar(c.status)})"></i><span>${this.esc(c.status)}</span></span>
          <b>${this.esc(c.judul)}</b>
          <small>Kp. ${this.esc(c.kampung)} · ${c.tahun}${photoMeta}</small>
        </span>
      </button></li>`;
    }).join('');
    const hasFilter = this.state.filter.jenis || this.state.filter.status || this.state.filter.tahun;
    const html = `<div class="pop"><span class="eyebrow">Kecamatan</span><h4>${this.esc(name)}</h4><p style="margin:0 0 8px;color:var(--muted)">${list.length} kasus${hasFilter ? ' (sesuai saringan)' : ''}</p>${list.length ? `<ul class="plist">${rows}</ul>` : ''}</div>`;
    const pop = L.popup({ maxWidth: 330, offset: [0, -6], autoPanPaddingTopLeft: [60, 20], autoPanPaddingBottomRight: [20, 20] })
      .setLatLng(f.properties.lp).setContent(html).openOn(this.map);
    const el = pop.getElement();
    if (el) {
      el.querySelectorAll('[data-pcase]').forEach(b => {
        b.onclick = () => {
          this.map.closePopup();
          this.focusCase(b.dataset.pcase);
        };
      });
    }
    this.revealPanel();
  }

  revealPanel() {
    this.panelEl.scrollTop = 0;
  }

  focusCase(id) {
    const c = this.state.cases.find(x => x.id === id);
    if (!c) return;
    if (this.state.kec !== c.kec) {
      this.state.level = 'kec';
      this.state.kec = c.kec;
    }
    this.state.caseId = id;
    this.refresh();
    if (this.isNarrow()) window.scrollTo({ top: 0, behavior: 'smooth' });
    this.map.flyTo([c.lat, c.lng], Math.max(this.map.getZoom(), 12), { duration: 0.5 });
    this.caseLayer.eachLayer(m => {
      if (m._caseIds && m._caseIds.includes(id)) {
        m._openSpecificCaseId = id;
        setTimeout(() => m.openPopup(), 520);
      }
    });
  }

  renderCrumbs() {
    const parts = [
      { t: 'Lampung', on: () => this.goProv(), cur: this.state.level === 'prov' },
      { t: 'Tulang Bawang', on: () => this.goKab(), cur: this.state.level === 'kab' }
    ];
    if (this.state.kec) parts.push({ t: 'Kec. ' + this.state.kec, cur: true });

    this.crumbsEl.innerHTML = '';
    parts.forEach((p, i) => {
      if (i) {
        const s = document.createElement('span');
        s.className = 'sep';
        s.textContent = '›';
        this.crumbsEl.appendChild(s);
      }
      const b = document.createElement('button');
      b.textContent = p.t;
      b.setAttribute('aria-current', p.cur ? 'true' : 'false');
      if (!p.cur && p.on) b.onclick = p.on;
      this.crumbsEl.appendChild(b);
    });
  }

  statusBlock(list) {
    const total = list.length || 1;
    const bars = this.statuses.map(s => {
      const n = list.filter(c => c.status === s.k).length;
      return n ? `<i style="width:${(n / total) * 100}%;background:var(${s.v})" title="${s.k}: ${n}"></i>` : '';
    }).join('');
    const leg = this.statuses.map(s =>
      `<span><i class="dot" style="background:var(${s.v})"></i>${s.k} ${list.filter(c => c.status === s.k).length}</span>`
    ).join('');
    return `<div><div class="eyebrow" style="margin-bottom:6px">Status penanganan</div><div class="status-bar">${bars}</div><div class="legend">${leg}</div></div>`;
  }

  kpis(list) {
    const luas = list.reduce((a, c) => a + c.luas, 0);
    const kk = list.reduce((a, c) => a + c.kk, 0);
    return `<div class="kpis"><div class="kpi"><b>${this.fmt(list.length)}</b><span>kasus</span></div>
      <div class="kpi"><b>${this.fmt(luas)}</b><span>hektare</span></div><div class="kpi"><b>${this.fmt(kk)}</b><span>KK terdampak</span></div></div>`;
  }

  filtersHtml() {
    const f = this.state.filter;
    const years = [...new Set(this.state.cases.map(c => c.tahun))].sort();
    return `<div class="filters" role="group" aria-label="Saring kasus">
      <select id="f-jenis" aria-label="Jenis konflik"><option value="">Semua jenis</option>${this.jenis.map(j => `<option ${f.jenis === j ? 'selected' : ''}>${j}</option>`).join('')}</select>
      <select id="f-status" aria-label="Status"><option value="">Semua status</option>${this.statuses.map(s => `<option ${f.status === s.k ? 'selected' : ''}>${s.k}</option>`).join('')}</select>
      <select id="f-tahun" aria-label="Tahun mulai"><option value="">Semua tahun</option>${years.map(y => `<option value="${y}" ${+f.tahun === y ? 'selected' : ''}>Sejak ${y}</option>`).join('')}</select>
    </div>`;
  }

  caseCard(c) {
    const badge = c.saved ? '<span class="local">TERSIMPAN</span>' : '';
    const photoBadge = (c.image_count > 0) ? `<span class="local" style="color:var(--muted)">${c.image_count} FOTO</span>` : '';
    const thumbHtml = c.preview_image_id
      ? `<img class="case-thumb" src="media.php?id=${c.preview_image_id}&amp;preview=1" alt="">`
      : '';
    const detailAction = this.session.canViewDetails
      ? `<a class="btn" href="detail.php?id=${encodeURIComponent(c.id)}" style="text-decoration:none;display:inline-flex;align-items:center;padding:0 10px;font-size:12px" title="Lihat detail kasus">Detail</a>`
      : `<button class="btn" type="button" data-restricted-detail="1" style="padding:0 10px;font-size:12px;opacity:.75" title="Hubungi Operator / Admin untuk melihat detail">🔒 Detail</button>`;
    const delBtn = (this.session.canDelete && c.saved)
      ? `<button class="case-del" type="button" data-del="${this.esc(c.id)}" title="Hapus kasus tersimpan">Hapus</button>`
      : '';
    return `<div class="case-wrap"><button class="case" data-case="${this.esc(c.id)}" aria-pressed="${c.id === this.state.caseId}">
      ${thumbHtml}
      <span class="case-body">
        <span class="row"><span class="id">${this.esc(c.id)}${badge}${photoBadge}</span>
          <span class="pill"><i class="dot" style="background:var(${this.statusVar(c.status)})"></i>${this.esc(c.status)}</span></span>
        <span class="t">${this.esc(c.judul)}</span>
        <span class="meta">${this.esc(c.jenis)} · ${this.fmt(c.luas)} ha · ${this.fmt(c.kk)} KK · sejak ${c.tahun}</span>
      </span></button>${detailAction}${delBtn}</div>`;
  }

  async deleteCase(id) {
    if (!confirm(`Hapus kasus ${id}?`)) return;
    try {
      await this.api.remove(id);
      this.state.cases = this.state.cases.filter(c => c.id !== id);
      if (this.state.caseId === id) this.state.caseId = null;
      this.refresh();
    } catch (err) {
      alert(err.message || 'Gagal menghapus kasus.');
    }
  }

  renderPanel() {
    const list = this.filtered();
    if (this.state.draft) {
      this.panelEl.innerHTML = this.formHtml();
      this.bindForm();
      return;
    }

    let html = '';
    if (this.state.level === 'kec') {
      const kl = list.filter(c => c.kec === this.state.kec);
      const kps = this.bundle.kampung[this.state.kec] || [];
      const byKp = {};
      kl.forEach(c => { (byKp[c.kampung] ||= []).push(c); });
      const quiet = kps.filter(k => !byKp[k]);
      const restrictedBanner = !this.session.canViewDetails
        ? `<div id="restricted-notice" style="background:var(--warn-bg);color:var(--warn-ink);padding:9px 12px;border-radius:8px;font-size:12px;font-weight:600">Hubungi Operator / Admin untuk melihat detail</div>`
        : '';

      const detailSection = `${restrictedBanner}
        <div>${Object.keys(byKp).sort((a, b) => byKp[b].length - byKp[a].length).map(k => `
          <div class="kampung"><h3>Kampung ${this.esc(k)}<span>${byKp[k].length} kasus</span></h3>${byKp[k].map(c => this.caseCard(c)).join('')}</div>`).join('')
          || '<p class="hint">Tidak ada kasus yang cocok dengan saringan di kecamatan ini.</p>'}</div>
        <p class="hint">Angka di tengah peta adalah jumlah kasus. Titik berwarna adalah lokasi tiap kasus; klik titik untuk ringkasannya.</p>
        ${quiet.length ? `<p class="hint">Belum ada laporan: ${quiet.map(k => this.esc(k)).join(', ')}.</p>` : ''}`;

      const addBtnHtml = this.session.canCreate ? '<button class="btn primary" id="add">Catat kasus baru</button>' : '';
      html += `<div><div class="eyebrow">Kecamatan · ${kps.length} kampung</div><h2 class="scope">${this.esc(this.state.kec)}</h2></div>
        ${this.kpis(kl)}${this.filtersHtml()}${kl.length ? this.statusBlock(kl) : ''}
        ${detailSection}
        <div class="actions">${addBtnHtml}<button class="btn" id="back">Kembali ke kabupaten</button></div>`;
    } else {
      const counts = this.countsByKec(list);
      const rows = Object.entries(counts).sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]));
      const max = Math.max(1, ...rows.map(r => r[1]));
      const addBtnHtml = this.session.canCreate ? '<div class="actions"><button class="btn primary" id="add">Catat kasus baru</button></div>' : '';
      html += `<div><div class="eyebrow">Kabupaten · 15 kecamatan · ${Object.values(this.bundle.kampung).flat().length} kampung</div><h2 class="scope">Tulang Bawang</h2></div>
        ${this.kpis(list)}${this.filtersHtml()}${this.statusBlock(list)}
        <div><div class="eyebrow" style="margin-bottom:4px">Kasus per kecamatan</div>
        <ul class="rank">${rows.map(([k, n]) => `<li><button data-kec="${this.esc(k)}"><span class="${n ? '' : 'zero'}">${this.esc(k)}</span>
          <span class="bar"><i style="width:${(n / max) * 100}%"></i></span><span class="n ${n ? '' : 'zero'}">${n}</span></button></li>`).join('')}</ul></div>
        ${addBtnHtml}
        <p class="hint">Angka di peta adalah jumlah kasus per kecamatan; klik angka atau wilayahnya untuk membuka kecamatan. Di dalam kecamatan, titik berwarna adalah lokasi tiap kasus.</p>`;
    }

    html += `<p class="note">Kasus bawaan di halaman ini adalah <b>data contoh</b> untuk purwarupa. Nama kecamatan dan kampung serta batas wilayah adalah data asli. Seluruh data kasus kini tersimpan di database SQLite (<code>storage/konflik.sqlite</code>) dan dapat dikelola lewat <a href="admin.php">Admin Panel</a>.</p>`;
    this.panelEl.innerHTML = html;

    this.panelEl.querySelectorAll('[data-kec]').forEach(b => { b.onclick = () => this.goKec(b.dataset.kec); });
    this.panelEl.querySelectorAll('[data-case]').forEach(b => { b.onclick = () => this.focusCase(b.dataset.case); });
    this.panelEl.querySelectorAll('[data-del]').forEach(b => { b.onclick = () => this.deleteCase(b.dataset.del); });
    this.panelEl.querySelectorAll('[data-restricted-detail]').forEach(b => {
      b.onclick = () => alert('Hubungi Operator / Admin untuk melihat detail');
    });

    const back = this.panelEl.querySelector('#back');
    if (back) back.onclick = () => this.goKab();
    const addBtn = this.panelEl.querySelector('#add');
    if (addBtn) addBtn.onclick = () => this.startPlacing();

    ['jenis', 'status', 'tahun'].forEach(k => {
      const s = this.panelEl.querySelector('#f-' + k);
      s.onchange = () => {
        this.state.filter[k] = s.value;
        this.refresh();
      };
    });
  }

  startPlacing() {
    this.state.placing = true;
    this.mapEl.classList.add('placing');
    this.renderChip();

    this.hintEl = document.createElement('div');
    this.hintEl.className = 'map-hint';
    this.hintEl.innerHTML = '<span>Klik lokasi kasus di peta</span><button type="button">atau ketik koordinat</button>';
    L.DomEvent.disableClickPropagation(this.hintEl);

    this.hintEl.querySelector('button').onclick = () => {
      const feat = this.state.kec
        ? this.bundle.kec.features.find(f => f.properties.nama === this.state.kec)
        : this.bundle.kec.features[0];
      this.placeAt(L.latLng(feat.properties.lp));
      setTimeout(() => {
        const el = document.getElementById('n-lat');
        if (el) { el.select(); el.focus(); }
      }, 0);
    };

    this.mapEl.appendChild(this.hintEl);
    if (this.state.level === 'prov') this.goKab();
    if (this.isNarrow()) this.mapEl.scrollIntoView({ behavior: 'smooth' });
  }

  stopPlacing() {
    this.state.placing = false;
    this.mapEl.classList.remove('placing');
    if (this.hintEl) {
      this.hintEl.remove();
      this.hintEl = null;
    }
  }

  placeAt(latlng) {
    const kec = GeoHelper.findKecamatan(this.bundle.kec.features, latlng.lat, latlng.lng);
    if (!kec) {
      if (this.hintEl) this.hintEl.querySelector('span').textContent = 'Di luar Tulang Bawang. Klik di dalam batas kecamatan';
      return;
    }
    this.stopPlacing();
    this.state.draft = { lat: +latlng.lat.toFixed(6), lng: +latlng.lng.toFixed(6), kec };
    this.putDraftMarker(latlng);
    this.renderPanel();
    this.renderChip();
    if (this.isNarrow()) this.panelEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  putDraftMarker(latlng) {
    if (this.draftMarker) this.map.removeLayer(this.draftMarker);
    this.draftMarker = L.marker(latlng, {
      draggable: true,
      autoPan: true,
      title: 'Geser untuk memindahkan lokasi',
      icon: L.divIcon({ className: 'draft-pin', iconSize: [22, 22], iconAnchor: [11, 11], html: '<span></span>' })
    }).addTo(this.map);

    this.draftMarker.on('dragend', () => {
      const ll = this.draftMarker.getLatLng();
      this.setDraftLocation(ll.lat, ll.lng, 'drag');
    });
  }

  setDraftLocation(lat, lng, source) {
    const d = this.state.draft;
    if (!d) return;
    const q = id => document.getElementById(id);
    const msg = q('n-loc');

    if (!isFinite(lat) || !isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
      msg.textContent = 'Koordinat tidak valid. Contoh: -4.4123, 105.6789';
      msg.dataset.bad = '1';
      d.valid = false;
      return;
    }

    const kec = GeoHelper.findKecamatan(this.bundle.kec.features, lat, lng);
    d.lat = +lat.toFixed(6);
    d.lng = +lng.toFixed(6);
    if (source !== 'input') {
      q('n-lat').value = d.lat;
      q('n-lng').value = d.lng;
    }
    if (source !== 'drag') {
      if (this.draftMarker) this.draftMarker.setLatLng([d.lat, d.lng]);
      else this.putDraftMarker([d.lat, d.lng]);
    }
    if (!kec) {
      msg.textContent = 'Titik ini di luar Kabupaten Tulang Bawang.';
      msg.dataset.bad = '1';
      d.valid = false;
      return;
    }

    d.valid = true;
    msg.dataset.bad = '';
    msg.textContent = 'Kec. ' + kec;
    if (kec !== d.kec) {
      d.kec = kec;
      q('n-kampung').innerHTML = (this.bundle.kampung[kec] || []).map(k => `<option>${this.esc(k)}</option>`).join('');
    }
  }

  formHtml() {
    const d = this.state.draft;
    const kps = this.bundle.kampung[d.kec] || [];
    return `<div><div class="eyebrow">Kasus baru</div><h2 class="scope">Catat konflik agraria</h2>
      <p class="hint" style="margin-top:4px">Geser pin di peta, atau ketik koordinatnya. Bisa juga tempel "lat, lng" dari Google Maps ke kolom Latitude.</p></div>
    <form class="add" id="addform" novalidate>
      <label>Latitude<input id="n-lat" inputmode="decimal" autocomplete="off" value="${d.lat}"></label>
      <label>Longitude<input id="n-lng" inputmode="decimal" autocomplete="off" value="${d.lng}"></label>
      <p class="hint full" id="n-loc">Kec. ${this.esc(d.kec)}</p>
      <label class="full">Kampung<select id="n-kampung">${kps.map(k => `<option>${this.esc(k)}</option>`).join('')}</select></label>
      <label class="full">Ringkasan konflik<input id="n-judul" maxlength="120" placeholder="mis. Klaim lahan kebun warga di dalam HGU"></label>
      <label class="full">Detail konflik<textarea id="n-detail" rows="3" maxlength="5000" placeholder="Kronologi lengkap, batas sengketa, atau catatan lapangan..."></textarea></label>
      <label>Jenis<select id="n-jenis">${this.jenis.map(j => `<option>${j}</option>`).join('')}</select></label>
      <label>Status<select id="n-status">${this.statuses.map(s => `<option>${s.k}</option>`).join('')}</select></label>
      <label class="full">Pihak lawan<input id="n-pihak" maxlength="80" placeholder="mis. Perusahaan perkebunan"></label>
      <label>Luas (ha)<input id="n-luas" type="number" min="0" step="1" inputmode="numeric"></label>
      <label>KK terdampak<input id="n-kk" type="number" min="0" step="1" inputmode="numeric"></label>
      <label>Tahun mulai<input id="n-tahun" type="number" min="1960" max="2026" value="2026" inputmode="numeric"></label>
      <label class="full">Upload gambar (bisa pilih banyak · maks. 10 foto)<input id="n-images" type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple></label>
      <p class="hint full" id="n-img-info" hidden></p>
      <p class="err" id="n-err" hidden></p>
      <div class="actions full"><button class="btn primary" id="n-submit" type="submit">Simpan kasus</button><button class="btn" type="button" id="n-cancel">Batal</button></div>
    </form>`;
  }

  bindForm() {
    const q = id => document.getElementById(id);
    const onCoord = () => {
      let la = q('n-lat').value.trim();
      let lo = q('n-lng').value.trim();
      const pair = la.match(/^(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)$/);
      if (pair) {
        la = pair[1];
        lo = pair[2];
        q('n-lat').value = la;
        q('n-lng').value = lo;
      }
      this.setDraftLocation(parseFloat(la.replace(',', '.')), parseFloat(lo.replace(',', '.')), 'input');
    };

    q('n-lat').addEventListener('input', onCoord);
    q('n-lng').addEventListener('input', onCoord);
    q('n-lat').addEventListener('change', () => { if (this.state.draft && this.state.draft.valid !== false) this.map.panTo([this.state.draft.lat, this.state.draft.lng]); });
    q('n-lng').addEventListener('change', () => { if (this.state.draft && this.state.draft.valid !== false) this.map.panTo([this.state.draft.lat, this.state.draft.lng]); });
    q('n-cancel').onclick = () => {
      this.state.draft = null;
      if (this.draftMarker) {
        this.map.removeLayer(this.draftMarker);
        this.draftMarker = null;
      }
      this.renderPanel();
    };
    q('n-images').addEventListener('change', () => {
      const files = Array.from(q('n-images').files || []);
      const info = q('n-img-info');
      if (files.length) {
        info.textContent = `${files.length} gambar dipilih: ${files.map(f => f.name).join(', ')}`;
        info.hidden = false;
      } else {
        info.textContent = '';
        info.hidden = true;
      }
    });

    q('addform').addEventListener('submit', async e => {
      e.preventDefault();
      const judul = q('n-judul').value.trim();
      const detail = q('n-detail').value.trim();
      const pihak = q('n-pihak').value.trim();
      const luas = Math.round(+q('n-luas').value) || 0;
      const kk = Math.round(+q('n-kk').value) || 0;
      const tahun = Math.round(+q('n-tahun').value);
      const err = q('n-err');

      if (!judul || !pihak) {
        err.textContent = 'Isi ringkasan konflik dan pihak lawan.';
        err.hidden = false;
        return;
      }
      if (!(tahun >= 1960 && tahun <= 2026)) {
        err.textContent = 'Tahun mulai harus antara 1960 dan 2026.';
        err.hidden = false;
        return;
      }
      const d = this.state.draft;
      if (d.valid === false) {
        err.textContent = 'Perbaiki lokasi dulu: koordinat harus berada di dalam Tulang Bawang.';
        err.hidden = false;
        return;
      }

      const submitBtn = q('n-submit');
      submitBtn.disabled = true;
      err.hidden = true;

      try {
        const fd = new FormData();
        fd.append('kampung', q('n-kampung').value);
        fd.append('jenis', q('n-jenis').value);
        fd.append('judul', judul);
        fd.append('detail', detail);
        fd.append('pihak', pihak);
        fd.append('luas', String(luas));
        fd.append('kk', String(kk));
        fd.append('status', q('n-status').value);
        fd.append('tahun', String(tahun));
        fd.append('lat', String(d.lat));
        fd.append('lng', String(d.lng));

        const files = Array.from(q('n-images').files || []);
        files.forEach(file => fd.append('images[]', file));

        const c = await this.api.create(fd);

        this.state.cases.push(c);
        this.state.draft = null;
        if (this.draftMarker) {
          this.map.removeLayer(this.draftMarker);
          this.draftMarker = null;
        }
        this.state.level = 'kec';
        this.state.kec = c.kec;
        this.state.caseId = c.id;
        this.refresh();
        this.focusCase(c.id);
      } catch (ex) {
        err.textContent = ex.message || 'Gagal menyimpan kasus.';
        err.hidden = false;
        submitBtn.disabled = false;
      }
    });

    q('n-judul').focus();
  }

  renderKey() {
    const counts = this.countsByKec(this.filtered());
    const max = Math.max(1, ...Object.values(counts));
    document.getElementById('scale-key').innerHTML =
      `Kasus per kecamatan<div class="ramp">${['--r-empty', '--r0', '--r1', '--r2', '--r3', '--r4'].map(v => `<i style="background:var(${v})"></i>`).join('')}</div><div class="ticks"><span>0</span><span>${max}</span></div>`;
  }

  refresh() {
    this.renderCrumbs();
    this.drawKec();
    this.renderPanel();
    this.renderKey();
    this.renderChip();
    this.syncZoomClass();
  }
}

const app = new KonflikMapApp(window.__APP_DATA__);
const map = app.map;
const provLayer = app.provLayer;
const styleKec = () => app.styleKec();
