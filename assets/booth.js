(() => {
  'use strict';
  const C = window.PB;
  // 9x13 photo paper = 89x127 mm at 300 DPI
  const W = 1051, H = 1500, M = 50, SW0 = W - 2 * M, SH0 = Math.round(SW0 * 2 / 3), TOP = 60, GAP = 30;
  // Photo size from admin (percent): both photos shrink around their original centres; footer area stays at FOOT_Y.
  const SCALE = Math.max(0.3, Math.min(1, (C.photoScale || 100) / 100));
  const SW = Math.round(SW0 * SCALE / 2) * 2, SH = Math.round(SW * 2 / 3), FOOT_Y = TOP + 2 * SH0 + GAP + 16;
  const SLOTS = [TOP + SH0 / 2, TOP + SH0 + GAP + SH0 / 2].map(cy => ({ x: Math.round(W / 2 - SW / 2), y: Math.round(cy - SH / 2) }));
  const BW = 540, BH = 360; // boomerang size
  const CODE_ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';
  const $ = id => document.getElementById(id);
  const v = $('v');
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set(k, x) { try { localStorage.setItem(k, x); } catch (e) {} }
  };
  const FILTERS = Object.fromEntries(C.filters.map(f => [f.key, f.css]));
  let filter = C.defaultFilter;
  let busy = false, current = null, idleT = null, backT = null;
  const assets = { bg: null, logo: null, overlay: null };
  function loadImg(src) {
    return new Promise(r => { if (!src) return r(null); const i = new Image(); i.onload = () => r(i); i.onerror = () => r(null); i.src = src; });
  }
  function show(id) { for (const s of document.querySelectorAll('.screen')) s.hidden = s.id !== id; }
  function hint(t) { $('hint').textContent = t || ''; }
  function newCode() {
    const a = new Uint8Array(10); crypto.getRandomValues(a);
    return Array.from(a, x => CODE_ALPHABET[x % CODE_ALPHABET.length]).join('');
  }
  /* ---------- offline queue (IndexedDB, memory fallback) ---------- */
  const Q = {
    db: null, mem: [], memId: 1,
    open() {
      return new Promise(res => {
        try {
          const r = indexedDB.open('pb-queue', 1);
          r.onupgradeneeded = () => r.result.createObjectStore('ops', { keyPath: 'id', autoIncrement: true });
          r.onsuccess = () => { Q.db = r.result; res(); };
          r.onerror = () => res();
        } catch (e) { res(); }
      });
    },
    req(mode, fn) {
      return new Promise((res, rej) => {
        const r = fn(Q.db.transaction('ops', mode).objectStore('ops'));
        r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error);
      });
    },
    async add(op) {
      if (Q.db) { try { return await Q.req('readwrite', s => s.add(op)); } catch (e) { console.warn('IndexedDB add failed', e); } }
      op.id = 'm' + Q.memId++; Q.mem.push(op); return op.id;
    },
    async all() {
      let list = [];
      if (Q.db) { try { list = await Q.req('readonly', s => s.getAll()); } catch (e) {} }
      return list.concat(Q.mem);
    },
    async del(id) {
      if (typeof id === 'string' && id[0] === 'm') { Q.mem = Q.mem.filter(o => o.id !== id); return; }
      if (Q.db) { try { await Q.req('readwrite', s => s.delete(id)); } catch (e) {} }
    }
  };
  const uploaded = new Set();
  let flushing = false, flushAgain = false, retryT = null;
  async function send(op) {
    const fd = new FormData();
    fd.append('e', C.slug); fd.append('code', op.code);
    let url;
    if (op.op === 'upload') {
      url = C.api + 'upload.php';
      fd.append('kind', op.kind); fd.append('filter', op.filter); fd.append('taken_at', op.takenAt);
      fd.append('file', op.blob, op.code + '.' + op.ext);
    } else if (op.op === 'delete') {
      url = C.api + 'delete.php';
    } else {
      url = C.api + 'printed.php'; fd.append('n', op.n);
    }
    try {
      const r = await fetch(url, { method: 'POST', body: fd, cache: 'no-store' });
      if (r.ok) return 'ok';
      if ([400, 409, 413, 415, 422].includes(r.status)) return 'drop'; // will never succeed
      return 'retry';
    } catch (e) { return 'retry'; }
  }
  async function flush() {
    if (flushing) { flushAgain = true; return; }
    flushing = true; flushAgain = false; clearTimeout(retryT);
    try {
      const ops = await Q.all();
      for (const op of ops) {
        const res = await send(op);
        if (res === 'retry') { retryT = setTimeout(() => { retryT = null; flush(); }, 15000); break; }
        if (res === 'drop') console.warn('Dropped queue item', op.op, op.code);
        await Q.del(op.id);
        if (op.op === 'upload' && res === 'ok') { uploaded.add(op.code); if (current && current.code === op.code) $('qrNote').hidden = true; }
      }
    } finally {
      flushing = false; updateStatus();
      if (flushAgain && !retryT) setTimeout(flush, 0);
    }
  }
  async function updateStatus() {
    const n = (await Q.all()).length;
    const el = $('status');
    el.className = navigator.onLine ? '' : 'off';
    el.textContent = !navigator.onLine ? 'ოფლაინ' + (n ? ' · რიგში ' + n : '') : n ? 'რიგში ' + n : '';
  }
  window.addEventListener('online', () => { updateStatus(); flush(); });
  window.addEventListener('offline', updateStatus);
  /* ---------- camera ---------- */
  async function listCams() {
    const devs = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput');
    const sel = $('cam'), saved = store.get('pb_cam');
    sel.innerHTML = '';
    devs.forEach((d, i) => { const o = document.createElement('option'); o.value = d.deviceId; o.textContent = d.label || ('კამერა ' + (i + 1)); sel.appendChild(o); });
    const active = v.srcObject && v.srcObject.getVideoTracks()[0];
    const activeId = active && active.getSettings().deviceId;
    if (activeId) sel.value = activeId; else if (saved && devs.some(d => d.deviceId === saved)) sel.value = saved;
  }
  async function startCam(id) {
    if (v.srcObject) v.srcObject.getTracks().forEach(t => t.stop());
    try {
      const s = await navigator.mediaDevices.getUserMedia({ video: { deviceId: id ? { exact: id } : undefined, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
      v.srcObject = s; await listCams(); hint('');
    } catch (e) {
      if (id) return startCam(null);
      hint('კამერა ვერ ჩაირთო: ' + e.name + '. საჭიროა https და კამერის ნებართვა.');
    }
  }
  /* ---------- capture and compose ---------- */
  // Brightness from admin, separately for photos and boomerang (1.2 = +20%); the live preview shows the active one.
  const B_PHOTO = typeof C.brightness === 'number' ? C.brightness : 1.2;
  const B_GIF = typeof C.gifBrightness === 'number' ? C.gifBrightness : 1.2;
  let BRIGHTNESS = B_PHOTO;
  function previewBrightness(b) { BRIGHTNESS = b; applyPreviewFilter(); }
  function grab(w, h) {
    const raw = grabRaw(w, h), c = document.createElement('canvas'); c.width = w; c.height = h;
    const x = c.getContext('2d'); x.filter = 'brightness(' + BRIGHTNESS + ')'; x.drawImage(raw, 0, 0);
    return c;
  }
  function grabRaw(w, h) {
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    const x = c.getContext('2d');
    const vw = v.videoWidth || 1280, vh = v.videoHeight || 720, r = w / h;
    let sw = vw, sh = vw / r; if (sh > vh) { sh = vh; sw = vh * r; }
    if (C.mirrorOutput) { x.translate(w, 0); x.scale(-1, 1); }
    if (isFx(filter) && cyOn()) {
      const P = window.PBFx; let faces = P.detect(v);
      if (!faces.length && !P.inWorker) { P.warm(v); faces = P.detect(v); }
      P.render(x, v, faces, { sx: (vw - sw) / 2, sy: (vh - sh) / 2, sw, sh }, w, h, performance.now(), filter);
      return c;
    }
    x.filter = FILTERS[filter] || 'none';
    x.drawImage(v, (vw - sw) / 2, (vh - sh) / 2, sw, sh, 0, 0, w, h);
    return c;
  }
  function drawCover(x, img, w, h) {
    const r = Math.max(w / img.width, h / img.height), iw = img.width * r, ih = img.height * r;
    x.drawImage(img, (w - iw) / 2, (h - ih) / 2, iw, ih);
  }
  function compose(shots) {
    const c = document.createElement('canvas'); c.width = W; c.height = H;
    const x = c.getContext('2d');
    if (assets.bg) drawCover(x, assets.bg, W, H); else { x.fillStyle = '#fff'; x.fillRect(0, 0, W, H); } // no background uploaded: plain white
    shots.forEach((s, i) => { const p = SLOTS[i]; if (C.photoFrame !== false) { x.fillStyle = '#fff'; x.fillRect(p.x - 8, p.y - 8, SW + 16, SH + 16); } x.drawImage(s, p.x, p.y); });
    const by = FOOT_Y, bh = H - by;
    const txt = (C.footerText || '').trim();
    x.textBaseline = 'middle';
    if (txt) { x.fillStyle = C.footerColor; x.font = '700 56px system-ui,"Noto Sans Georgian",sans-serif'; x.textAlign = 'left'; x.fillText(txt, M, by + bh / 2, W - 2 * M - 300); }
    if (assets.logo) {
      let lh = bh - 40, lw = assets.logo.width * lh / assets.logo.height;
      if (lw > 300) { lw = 300; lh = assets.logo.height * lw / assets.logo.width; }
      x.drawImage(assets.logo, W - M - lw, by + (bh - lh) / 2, lw, lh);
    }
    if (assets.overlay) drawCover(x, assets.overlay, W, H); // overlay PNG over the whole print
    return c;
  }
  /* 1-photo layout. The print sheet is portrait (W x H) with the photo rotated 90° clockwise inside the
     overlay window; the picture shown on screen, saved and uploaded is the same sheet turned landscape
     (rotated 90° counter-clockwise), so the photo and the design read upright. Slot is in portrait px. */
  // scale < 1 renders a smaller copy (used for boomerang GIF frames)
  function composeSingle(shot, scale = 1, slot = C.single.slot, overlay = assets.singleOverlay) {
    const s = slot, c = document.createElement('canvas'); c.width = Math.round(H * scale); c.height = Math.round(W * scale);
    const x = c.getContext('2d');
    x.setTransform(scale, 0, 0, scale, 0, 0);
    x.fillStyle = '#fff'; x.fillRect(0, 0, H, W);
    const portrait = img => { x.save(); x.translate(0, W); x.rotate(-Math.PI / 2); drawCover(x, img, W, H); x.restore(); };
    if (assets.singleBg) portrait(assets.singleBg);
    // slot (x, y, w, h) on the portrait sheet -> landscape rect (y, W - x - w, h, w)
    const rx = s.y, ry = W - s.x - s.w, rw = s.h, rh = s.w;
    x.save(); x.beginPath(); x.rect(rx, ry, rw, rh); x.clip();
    const k = Math.max(rw / shot.width, rh / shot.height), dw = shot.width * k, dh = shot.height * k;
    x.drawImage(shot, rx + (rw - dw) / 2, ry + (rh - dh) / 2, dw, dh);
    x.restore();
    if (overlay) portrait(overlay);
    return c;
  }
  async function countdown(n) {
    const cnt = $('count');
    for (let i = n; i > 0; i--) { cnt.textContent = i; await sleep(1000); }
    cnt.textContent = '';
  }
  // Short white pulse that does not wait (used as a burst during boomerang recording)
  function flashPulse(strength) {
    const f = $('flash');
    f.style.transition = 'none'; f.style.opacity = strength;
    requestAnimationFrame(() => requestAnimationFrame(() => { f.style.transition = 'opacity .25s ease-out'; f.style.opacity = 0; }));
  }
  async function flashFx() {
    const f = $('flash');
    f.style.transition = 'none'; f.style.opacity = 1; await sleep(60);
    f.style.transition = 'opacity .4s'; f.style.opacity = 0; await sleep(400);
  }
  async function runPhoto() {
    if (busy || !v.videoWidth) return;
    busy = true; goFullscreen(); show(null); previewBrightness(B_PHOTO);
    try {
      const shots = [], single = C.photoCount === 1, N = single ? 1 : 2;
      for (let k = 0; k < N; k++) {
        hint(N > 1 ? T('ფოტო ') + (k + 1) + ' / ' + N : '');
        await countdown(C.countdown);
        if (isFx(filter) && cyOn()) await window.PBFx.fresh(v); // face effects: latest face positions for the photo
        // 1-photo layout: landscape shot sized to the (rotated) photo area
        shots.push(single ? grab(C.single.slot.h, C.single.slot.w) : grab(SW, SH));
        await flashFx();
        if (k < N - 1 && C.between > 0) { hint(T('მოემზადე!')); await sleep(C.between * 1000); }
      }
      hint(''); $('busyText').textContent = T('მზადდება...'); show('busy');
      const canvas = single ? composeSingle(shots[0]) : compose(shots);
      const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', 0.92));
      await finish({ kind: 'photo', blob, ext: 'jpg' });
    } catch (e) { console.error(e); reset(); }
  }
  // Animated overlay (APNG, GIF, WebP): all frames decoded with ImageDecoder; a still image becomes one frame.
  async function loadAnimated(url) {
    if (!url) return null;
    try {
      if (!('ImageDecoder' in window)) throw new Error('no ImageDecoder');
      const res = await fetch(url);
      const type = (res.headers.get('content-type') || '').split(';')[0] || (/\.gif(\?|$)/i.test(url) ? 'image/gif' : /\.webp(\?|$)/i.test(url) ? 'image/webp' : 'image/png');
      const dec = new ImageDecoder({ data: await res.arrayBuffer(), type });
      await dec.tracks.ready;
      const count = dec.tracks.selectedTrack ? dec.tracks.selectedTrack.frameCount : 1, frames = [];
      let t = 0;
      for (let i = 0; i < count; i++) {
        const { image } = await dec.decode({ frameIndex: i });
        const c = document.createElement('canvas'); c.width = image.displayWidth; c.height = image.displayHeight;
        c.getContext('2d').drawImage(image, 0, 0);
        const dur = image.duration ? image.duration / 1000 : 100;
        frames.push({ img: c, start: t }); t += Math.max(20, dur);
        image.close();
      }
      dec.close();
      return { frames, total: t };
    } catch (e) {
      const img = await loadImg(url);
      return img ? { frames: [{ img, start: 0 }], total: 100 } : null;
    }
  }
  function animFrameAt(anim, ms) {
    const t = ms % anim.total; let f = anim.frames[0];
    for (const fr of anim.frames) { if (fr.start <= t) f = fr; else break; }
    return f.img;
  }
  async function runBoomerang() {
    if (busy || !v.videoWidth) return;
    busy = true; goFullscreen(); show(null); previewBrightness(B_GIF);
    try {
      hint(T('GIF - იმოძრავე!'));
      await countdown(C.countdown);
      if (isFx(filter) && cyOn()) await window.PBFx.fresh(v);
      hint('● REC');
      const frames = [], shots = [];
      // With a 1-photo design (background/overlay, or the GIF's own overlay) the GIF uses that frame, landscape, at half size.
      const anim = assets.gifAnim, design = !!(anim || assets.singleOverlay || assets.singleBg), GS = 0.5, sl = C.gifSlot || C.single.slot;
      let lastPulse = 0;
      for (let i = 0; i < C.boomFrames; i++) {
        const t0 = performance.now();
        if (design) {
          shots.push(grab(Math.round(sl.h * GS), Math.round(sl.w * GS)));
        } else {
          const c = grab(BW, BH), x = c.getContext('2d');
          if (assets.logo) { const lh = 44, lw = Math.min(160, assets.logo.width * lh / assets.logo.height); x.drawImage(assets.logo, BW - lw - 12, BH - lh - 10, lw, lh); }
          frames.push(x.getImageData(0, 0, BW, BH));
        }
        // burst of white flashes while recording: every 4th frame, so at most ~3 per second (photosensitivity guideline)
        if (i % 4 === 0) { flashPulse(0.85); lastPulse = performance.now(); }
        await sleep(Math.max(0, 90 - (performance.now() - t0)));
      }
      await sleep(Math.max(0, lastPulse + 350 - performance.now())); // keep flashes at most ~3 per second
      await flashFx();
      hint(''); show('busy');
      let order;
      if (design) {
        // boomerang sequence of the shots; the overlay (animated if it has frames) advances with time
        const seq = shots.map((_, i) => i).concat(shots.map((_, i) => i).slice(1, -1).reverse());
        seq.forEach((si, k) => {
          const f = composeSingle(shots[si], GS, sl, anim ? animFrameAt(anim, k * 70) : assets.singleOverlay);
          frames.push(f.getContext('2d').getImageData(0, 0, f.width, f.height));
        });
        order = frames.map((_, i) => i);
      } else order = frames.map((_, i) => i).concat(frames.map((_, i) => i).slice(1, -1).reverse());
      const bytes = await GIFEnc.encode(frames, { delay: 70, order, onProgress: p => { $('busyText').textContent = T('მზადდება... ') + Math.round(p * 100) + '%'; } });
      await finish({ kind: 'boomerang', blob: new Blob([bytes], { type: 'image/gif' }), ext: 'gif' });
    } catch (e) { console.error(e); reset(); }
  }
  // Save on the device: through the print helper (no browser download popup), else a normal download.
  async function saveLocal(blob, name) {
    if (C.agentUrl) {
      try {
        const r = await fetch(C.agentUrl + '/save?event=' + encodeURIComponent(C.slug) + '&name=' + encodeURIComponent(name), { method: 'POST', headers: { 'Content-Type': blob.type || 'application/octet-stream', 'X-PB-Token': C.agentToken }, body: blob });
        if (r.ok) return;
      } catch (e) {}
    }
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = name;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 10000);
  }
  function blobToDataURL(blob) {
    return new Promise((res, rej) => { const fr = new FileReader(); fr.onload = () => res(fr.result); fr.onerror = () => rej(fr.error); fr.readAsDataURL(blob); });
  }
  function drawQR(text) {
    const q = qrcode(0, 'M'); q.addData(text); q.make();
    const n = q.getModuleCount(), cv = $('qr'), x = cv.getContext('2d'), quiet = 2;
    const cell = Math.floor(cv.width / (n + quiet * 2)), off = Math.floor((cv.width - cell * n) / 2);
    x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.fillStyle = '#000';
    for (let r = 0; r < n; r++) for (let col = 0; col < n; col++) if (q.isDark(r, col)) x.fillRect(off + col * cell, off + r * cell, cell, cell);
  }
  async function finish(r) {
    const code = newCode();
    // data: URL, not blob: - the site's Content-Security-Policy allows img-src data: but not blob:
    current = { ...r, code, url: await blobToDataURL(r.blob), printed: false, fresh: true };
    await Q.add({ op: 'upload', code, kind: r.kind, filter, takenAt: Date.now(), blob: r.blob, ext: r.ext });
    if (C.saveToDevice) saveLocal(r.blob, C.slug + '-' + code + '.' + r.ext);
    showResult();
    busy = false;
    await flush();
    if (current && current.code === code && !uploaded.has(code)) $('qrNote').hidden = false;
  }
  // Result screen for `current` (new photo or one opened from the gallery)
  // Download / share buttons under the picture, only when the booth runs on a phone
  const IS_PHONE = /iPhone|iPod|Android.+Mobile|Windows Phone/i.test(navigator.userAgent) || (matchMedia('(pointer: coarse)').matches && Math.min(screen.width, screen.height) < 600);
  function fileName() { return C.slug + '-' + current.code + '.' + (current.ext || (current.kind === 'boomerang' ? 'gif' : 'jpg')); }
  function phoneDownload() {
    if (!current) return;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(current.blob); a.download = fileName();
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 10000);
    armIdle();
  }
  async function phoneShare() {
    if (!current) return;
    armIdle();
    const file = new File([current.blob], fileName(), { type: current.blob.type || (current.kind === 'boomerang' ? 'image/gif' : 'image/jpeg') });
    try {
      if (navigator.canShare && navigator.canShare({ files: [file] })) await navigator.share({ files: [file], title: C.eventName });
      else if (navigator.share) await navigator.share({ title: C.eventName, url: C.guestUrl + current.code });
      else phoneDownload();
    } catch (e) { /* share sheet closed */ }
  }
  function showResult() {
    const r = current;
    $('phoneActions').hidden = !IS_PHONE;
    $('out').src = r.url;
    drawQR(C.guestUrl + r.code);
    $('qrNote').hidden = true;
    $('print').hidden = r.kind !== 'photo';
    $('print').disabled = false;
    $('copyPick').hidden = r.kind !== 'photo';
    r.copies = Math.min(MAX_COPIES, C.printCopies);
    drawCopies();
    $('resultMsg').textContent = '';
    $('delBtn').hidden = !r.fresh; // only right after taking, not when opened from the gallery
    $('delPanel').hidden = true;
    clearTimeout(backT);
    show('result');
    armIdle();
  }
  /* ---------- booth gallery (no PIN): newest first, tap to reopen the result screen ---------- */
  let galItems = [];
  async function openGallery() {
    $('settings').hidden = true; $('pinPanel').hidden = true;
    $('galleryPanel').hidden = false;
    const list = $('galleryList'), note = $('galleryNote');
    list.innerHTML = ''; note.textContent = T('იტვირთება...');
    const items = [];
    for (const op of await Q.all()) if (op.op === 'upload') items.push({ code: op.code, kind: op.kind, taken: op.takenAt, blob: op.blob, ext: op.ext, local: true });
    let offline = false;
    try {
      const r = await fetch(C.api + 'photos.php?e=' + encodeURIComponent(C.slug), { cache: 'no-store' });
      const j = await r.json();
      for (const p of (j.photos || [])) if (!items.some(i => i.code === p.code)) items.push(p);
    } catch (e) { offline = true; }
    items.sort((a, b) => (b.taken || 0) - (a.taken || 0));
    galItems = items;
    note.textContent = items.length ? (offline ? T('ოფლაინ: ჩანს მხოლოდ აუტვირთავი ფოტოები.') : items.length + T(' ფაილი')) : (offline ? T('ოფლაინ რეჟიმი, ფოტოები ვერ ჩაიტვირთა.') : T('ჯერ ფოტოები არ არის.'));
    items.forEach((it, idx) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'gal-item ghost';
      const img = document.createElement('img'); img.loading = 'lazy'; img.alt = '';
      if (it.local) blobToDataURL(it.blob).then(u => { img.src = u; }); else img.src = it.thumb;
      const cap = document.createElement('span');
      const d = it.taken ? new Date(it.taken) : null;
      cap.textContent = (it.kind === 'boomerang' ? '🔁 ' : '📸 ') + (d ? [d.getHours(), d.getMinutes()].map(n => String(n).padStart(2, '0')).join(':') + ' · ' + [d.getDate(), d.getMonth() + 1].map(n => String(n).padStart(2, '0')).join('.') + '.' + d.getFullYear() : '') + (it.local ? T(' · ატვირთვის მოლოდინში') : '');
      b.append(img, cap);
      b.addEventListener('click', () => openFromGallery(idx));
      list.appendChild(b);
    });
  }
  async function openFromGallery(idx) {
    const it = galItems[idx]; if (!it || busy) return;
    let blob = it.blob;
    try { if (!blob) blob = await (await fetch(it.url, { cache: 'no-store' })).blob(); } catch (e) { $('galleryNote').textContent = T('ფოტო ვერ ჩაიტვირთა.'); return; }
    current = { kind: it.kind, blob, ext: it.kind === 'boomerang' ? 'gif' : 'jpg', code: it.code, url: await blobToDataURL(blob), printed: false };
    $('galleryPanel').hidden = true;
    showResult();
    if (it.local && !uploaded.has(it.code)) $('qrNote').hidden = false;
  }
  // Small countdown on the result screen until it returns to the start screen.
  let backDeadline = 0, backTick = 0;
  function showBackTimer(seconds) {
    backDeadline = Date.now() + seconds * 1000;
    clearInterval(backTick);
    const el = $('backTimer'), txt = $('backText'), bar = $('backBar');
    const draw = () => { const left = Math.max(0, Math.ceil((backDeadline - Date.now()) / 1000)); txt.textContent = T('⏱ საწყის ეკრანზე დაბრუნება: ') + left + T(' წმ'); };
    draw(); el.hidden = false;
    backTick = setInterval(draw, 250);
    // line shrinks from the right to the left over the remaining time; starts full again on every reset
    bar.style.transition = 'none'; bar.style.width = '100%';
    void bar.offsetWidth;
    bar.style.transition = 'width ' + seconds + 's linear'; bar.style.width = '0%';
  }
  function hideBackTimer() { clearInterval(backTick); backTick = 0; $('backTimer').hidden = true; }
  function armIdle() {
    clearTimeout(idleT);
    idleT = setTimeout(reset, C.idle * 1000);
    showBackTimer(C.idle);
  }
  /* ---------- Georgian / English for guests (start screen switch; back to Georgian for every new guest) ---------- */
  const EN = {"ფოტო": "Photo", "გადმოწერა": "Download", "გაზიარება": "Share", "დაასკანერე და გადმოწერე ფოტო": "Scan to download your photo", "ფოტო ბმულზე გამოჩნდება ინტერნეტის აღდგენისთანავე": "The photo will appear at the link once the internet is back", "ასლები": "Copies", "ბეჭდვა": "Print", "თავიდან": "Start over", "წაშლა": "Delete", "გალერეა": "Gallery", "დახურვა": "Close", "წავშალოთ?": "Delete this?", "ფოტო სამუდამოდ წაიშლება და QR ბმულიც აღარ იმუშავებს.": "The photo will be deleted forever and the QR link will stop working.", "მოემზადე!": "Get ready!", "მზადდება...": "Preparing...", "მზადდება... ": "Preparing... ", "GIF - იმოძრავე!": "GIF - move around!", "იტვირთება...": "Loading...", "ოფლაინ: ჩანს მხოლოდ აუტვირთავი ფოტოები.": "Offline: only photos not yet uploaded are shown.", " ფაილი": " files", "ოფლაინ რეჟიმი, ფოტოები ვერ ჩაიტვირთა.": "Offline, photos could not be loaded.", "ჯერ ფოტოები არ არის.": "No photos yet.", " · ატვირთვის მოლოდინში": " · waiting to upload", "ფოტო ვერ ჩაიტვირთა.": "Photo could not be loaded.", "⏱ საწყის ეკრანზე დაბრუნება: ": "⏱ Back to start in: ", " წმ": " s", "გააღე პირი და ცისარტყელა წამოვა! 🌈": "Open your mouth for a rainbow! 🌈", "ფოტო ": "Photo ", "იბეჭდება...": "Printing...", "ფოტო იბეჭდება! 🎉": "Your photo is printing! 🎉", "შეეხე ეკრანს სრულ ეკრანზე გადასასვლელად": "Touch the screen for full screen"};
  const FILTER_EN = {"none": "Original", "bw": "Black & white", "vintage": "Vintage", "warm": "Warm", "cool": "Cool", "vivid": "Vivid", "soft": "Soft", "cyborg": "Cyborg", "rainbow": "Rainbow", "bigmouth": "Big smile", "neon": "Cyberpunk", "cartoon": "Cartoon"};
  let LANG = 'ka';
  const T = s => (LANG === 'en' && EN[s] !== undefined ? EN[s] : s);
  function setLang(l) {
    LANG = l === 'en' ? 'en' : 'ka';
    document.documentElement.lang = LANG;
    document.querySelectorAll('[data-i18n]').forEach(el => { if (el.dataset.ka === undefined) el.dataset.ka = el.textContent; el.textContent = T(el.dataset.ka); });
    $('startTitle').textContent = LANG === 'en' ? C.startTextEn : C.startText;
    $('filters').querySelectorAll('button').forEach(b => { if (b.dataset.ka === undefined) b.dataset.ka = b.textContent; b.textContent = LANG === 'en' ? (FILTER_EN[b.dataset.key] || b.dataset.ka) : b.dataset.ka; });
    document.querySelectorAll('.lang-switch button').forEach(b => b.classList.toggle('on', b.dataset.lang === LANG));
    if ($('fxNote')) $('fxNote').textContent = T(FX_NOTE[filter] || '');
  }
  function reset() {
    clearTimeout(idleT); clearTimeout(backT);
    hideBackTimer();
    previewBrightness(B_PHOTO);
    current = null; busy = false;
    $('printArea').innerHTML = '';
    $('delPanel').hidden = true;
    hint(''); $('count').textContent = '';
    setLang('ka');
    show('start');
  }
  /* ---------- printing ---------- */
  // The paper is portrait: a landscape picture (1-photo layout) is turned 90° clockwise for printing.
  async function printVersion() {
    if (current.print) return current.print;
    const img = new Image(); img.src = current.url; await img.decode();
    if (img.naturalWidth <= img.naturalHeight) return (current.print = { blob: current.blob, url: current.url });
    const c = document.createElement('canvas'); c.width = img.naturalHeight; c.height = img.naturalWidth;
    const x = c.getContext('2d'); x.translate(c.width, 0); x.rotate(Math.PI / 2); x.drawImage(img, 0, 0);
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.92));
    return (current.print = { blob, url: c.toDataURL('image/jpeg', 0.92) });
  }
  /* ---------- number of copies, chosen on the result screen (1-5, starts at the admin value) ---------- */
  const MAX_COPIES = 5;
  function copies() { return current && current.copies ? current.copies : Math.min(MAX_COPIES, C.printCopies); }
  function drawCopies() {
    const n = copies(), locked = !current || current.printed;
    $('copyN').textContent = n;
    $('copyMinus').disabled = locked || n <= 1;
    $('copyPlus').disabled = locked || n >= MAX_COPIES;
  }
  function changeCopies(d) {
    if (!current || current.printed) return;
    current.copies = Math.max(1, Math.min(MAX_COPIES, copies() + d));
    drawCopies();
  }
  async function browserPrint() {
    const area = $('printArea'); area.innerHTML = '';
    const loads = [], pv = await printVersion();
    for (let i = 0; i < copies(); i++) {
      const img = new Image(); img.src = pv.url; area.appendChild(img);
      loads.push(img.decode().catch(() => {}));
    }
    await Promise.all(loads);
    window.print(); // with --kiosk-printing it prints directly; on ChromeOS a dialog appears
    if (!current.job) await Q.add({ op: 'printed', code: current.code, n: copies() }); // admin reprints are counted by the server
  }
  async function epsonPrint() {
    await flush();
    if (!current.job && !uploaded.has(current.code)) return false; // admin reprints are on the server already
    const fd = new FormData();
    fd.append('e', C.slug); fd.append('code', current.code); fd.append('copies', copies());
    try { const r = await fetch(C.api + 'print.php', { method: 'POST', body: fd }); return r.ok; } catch (e) { return false; }
  }
  // Silent USB printing through the local print helper (tools/print-agent) on the booth device.
  async function agentPrint() {
    try {
      const pv = await printVersion();
      const r = await fetch(C.agentUrl + '/print?copies=' + copies() + '&quality=' + encodeURIComponent(C.printQuality || 'high'), { method: 'POST', headers: { 'Content-Type': 'image/jpeg', 'X-PB-Token': C.agentToken }, body: pv.blob });
      if (!r.ok) { console.warn('Print helper error', r.status, await r.text().catch(() => '')); return false; }
      if (!current.job) await Q.add({ op: 'printed', code: current.code, n: copies() }); // admin reprints are counted by the server
      return true;
    } catch (e) { console.warn('Print helper unreachable', e); return false; }
  }
  // Print helper status + printer dropdown: "auto" uses the printer that is plugged in by USB.
  function showAgent(j) {
    const el = $('agentStatus'), sel = $('printerSel'), list = j.printers || [];
    el.textContent = j.ready ? '🟢 პრინტერი მზადაა (' + j.printer + ')' : '🟠 დამხმარე მუშაობს, მაგრამ პრინტერი არ არის მზად: ' + (j.detail || j.printer);
    if (!list.length) { $('printerPick').hidden = true; return; }
    const mark = p => p.connected === true ? ' ✅ შეერთებულია' : p.connected === false ? ' (არ არის შეერთებული)' : '';
    sel.innerHTML = '';
    const auto = document.createElement('option');
    auto.value = 'auto'; auto.textContent = 'ავტომატური' + (j.choice === 'auto' ? ': ' + j.printer : ' (შეერთებული)');
    sel.appendChild(auto);
    for (const p of list) { const o = document.createElement('option'); o.value = p.name; o.textContent = p.name + mark(p); sel.appendChild(o); }
    sel.value = list.some(p => p.name === j.choice) ? j.choice : 'auto';
    $('printerPick').hidden = !j.printers; // older helper versions have no printer list
  }
  async function agentStatus() {
    const el = $('agentStatus'); if (!C.agentUrl) return;
    el.hidden = false; el.textContent = 'პრინტერი: მოწმდება...';
    try {
      const r = await fetch(C.agentUrl + '/status', { cache: 'no-store' }), j = await r.json();
      showAgent(j);
      if (!j.printers) el.textContent += ' · პრინტერის ასარჩევად განაახლე დამხმარე (ბრძანება ქვემოთ).';
    } catch (e) { $('printerPick').hidden = true; el.textContent = '🔴 ბეჭდვის დამხმარე ვერ მოიძებნა. გახსენი Linux-ის Terminal ერთხელ და სცადე თავიდან. სანამ არ მუშაობს, ბეჭდვა დიალოგით მოხდება.'; }
  }
  async function choosePrinter() {
    const sel = $('printerSel'); sel.disabled = true;
    try {
      const r = await fetch(C.agentUrl + '/select?printer=' + encodeURIComponent(sel.value), { method: 'POST', headers: { 'X-PB-Token': C.agentToken }, body: 'x' });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.error || r.status);
      showAgent(j);
    } catch (e) { $('agentStatus').textContent = '🔴 პრინტერი ვერ შეიცვალა: ' + e.message; }
    sel.disabled = false;
  }
  async function doPrint() {
    if (!current || current.kind !== 'photo' || current.printed) return;
    clearTimeout(idleT);
    current.printed = true;
    $('print').disabled = true;
    drawCopies();
    $('resultMsg').textContent = T('იბეჭდება...');
    let done = false;
    if (C.printMode === 'epson_email') done = await epsonPrint();
    if (C.printMode === 'local_agent') done = await agentPrint();
    if (!done) await browserPrint();
    flush();
    $('resultMsg').textContent = T('ფოტო იბეჭდება! 🎉');
    backT = setTimeout(reset, C.afterPrint * 1000);
    showBackTimer(C.afterPrint);
  }
  /* ---------- delete (only on the result screen right after taking) ---------- */
  function openDelete() {
    if (!current || !current.fresh) return;
    clearTimeout(idleT); clearTimeout(backT); hideBackTimer(); // timer stops while the question is open
    $('delPanel').hidden = false;
  }
  function closeDelete() {
    $('delPanel').hidden = true;
    if (!current) return;
    if (current.printed) { backT = setTimeout(reset, C.afterPrint * 1000); showBackTimer(C.afterPrint); }
    else armIdle();
  }
  async function confirmDelete() {
    if (!current) return;
    const code = current.code;
    $('delOk').disabled = true;
    try {
      // drop the not-yet-sent upload (and print count) from the queue, then ask the server to delete it too
      for (const op of await Q.all()) if (op.code === code && op.op !== 'delete') await Q.del(op.id);
      uploaded.delete(code);
      await Q.add({ op: 'delete', code });
    } finally { $('delOk').disabled = false; }
    reset();
    flush();
  }
  /* ---------- reprints from the admin: printed here while the booth waits on the start screen ---------- */
  let jobBusy = false;
  async function runPrintJob() {
    if (jobBusy || busy || current || $('start').hidden || !navigator.onLine || !C.printMode) return;
    jobBusy = true;
    let job = null;
    try {
      const r = await fetch(C.api + 'print_jobs.php?e=' + encodeURIComponent(C.slug), { cache: 'no-store' });
      job = (await r.json()).job;
      if (!job) return;
      const blob = await (await fetch(job.url, { cache: 'no-store' })).blob();
      // use the normal print path with this photo, without showing it
      current = { kind: 'photo', blob, ext: 'jpg', code: job.code, url: await blobToDataURL(blob), printed: false, copies: job.copies, job: true };
      hint('🖨 ადმინიდან დაბეჭდვა...');
      let done = false;
      if (C.printMode === 'epson_email') done = await epsonPrint();
      else if (C.printMode === 'local_agent') done = await agentPrint();
      if (!done && C.printMode !== 'epson_email') { await browserPrint(); done = true; }
      await report(job, done, done ? '' : 'printer error', C.printMode === 'epson_email');
    } catch (e) {
      if (job) await report(job, false, String(e.message || e).slice(0, 200), false);
    } finally {
      if (current && current.job) { current = null; $('printArea').innerHTML = ''; hint(''); }
      jobBusy = false;
    }
  }
  async function report(job, ok, detail, counted) {
    const fd = new FormData();
    fd.append('e', C.slug); fd.append('id', job.id); fd.append('ok', ok ? '1' : '0'); fd.append('detail', detail); fd.append('counted', counted ? '1' : '0');
    try { await fetch(C.api + 'print_jobs.php', { method: 'POST', body: fd }); } catch (e) {}
  }
  function askFullscreen() {
    goFullscreen();
    if (document.fullscreenElement || $('fsAsk')) return;
    const d = document.createElement('div'); d.id = 'fsAsk'; d.innerHTML = '<div>⛶<p>' + T('შეეხე ეკრანს სრულ ეკრანზე გადასასვლელად') + '</p></div>';
    const go = e => { e.preventDefault(); e.stopPropagation(); goFullscreen(); d.remove(); };
    d.addEventListener('pointerdown', go, { once: true });
    document.body.appendChild(d);
    setTimeout(() => { if (document.fullscreenElement) d.remove(); }, 400);
  }
  function goFullscreen() {
    if (!document.fullscreenElement && document.documentElement.requestFullscreen) document.documentElement.requestFullscreen().catch(() => {});
  }
  /* ---------- UI ---------- */
  /* ---------- face effects (assets/fx.js): live preview on a canvas over the video ---------- */
  const FX_KEYS = ['cyborg', 'rainbow', 'bigmouth', 'neon', 'cartoon'];
  const isFx = k => FX_KEYS.includes(k);
  const PIXEL_FX = ['neon', 'cartoon']; // per-pixel effects run the preview at a lower resolution
  const FX_NOTE = { rainbow: 'გააღე პირი და ცისარტყელა წამოვა! 🌈' };
  const cyOn = () => !!(window.PBFx && window.PBFx.ready);
  // Live preview: draws only when the camera delivers a new frame, finds faces about 10 times a second,
  // and lowers the preview resolution by itself if the device can't keep up (the photo itself stays full size).
  let cyRaf = 0, cyVf = 0, cyFaces = [], cyLastDet = 0, cyDetN = 0, cyQ = 1, cyMs = 0, cyAdj = 0;
  const cyNext = () => {
    if (v.requestVideoFrameCallback) cyVf = v.requestVideoFrameCallback(() => { cyVf = 0; cyLoop(); });
    else cyRaf = requestAnimationFrame(cyLoop);
  };
  function cyLoop() {
    cyRaf = 0;
    if (!isFx(filter) || !cyOn() || $('cy').hidden) return;
    const cv = $('cy');
    if (v.videoWidth && $('result').hidden && $('busy').hidden) {
      const t0 = performance.now();
      const base = PIXEL_FX.includes(filter) ? 560 : 960; // per-pixel effects (cyberpunk, cartoon) are heavier
      const k = Math.min(1, base * cyQ / v.videoWidth), W = Math.round(v.videoWidth * k), H = Math.round(v.videoHeight * k);
      if (cv.width !== W || cv.height !== H) { cv.width = W; cv.height = H; }
      // face tracking runs in the background worker (or, without it, here at most ~10 times a second)
      if (t0 - cyLastDet > (window.PBFx.inWorker ? 30 : 90)) {
        cyLastDet = t0;
        const o = { scan: cyDetN++ % 3 === 0 || !cyFaces.length }; // look for new faces on every 3rd run when someone is tracked
        if (window.PBFx.inWorker) window.PBFx.track(v, o).then(f => { cyFaces = f; });
        else cyFaces = window.PBFx.detect(v, o);
      }
      window.PBFx.render(cv.getContext('2d', { willReadFrequently: PIXEL_FX.includes(filter) }), v, cyFaces, { sx: 0, sy: 0, sw: v.videoWidth, sh: v.videoHeight }, W, H, t0, filter);
      const ms = performance.now() - t0;
      cyMs = cyMs ? cyMs * 0.85 + ms * 0.15 : ms;
      if (t0 - cyAdj > 1000) {
        cyAdj = t0;
        if (cyMs > 40) cyQ = Math.max(0.5, cyQ * 0.85);
        else if (cyMs < 20) cyQ = Math.min(1, cyQ * 1.08);
      }
    }
    cyNext();
  }
  function cyPreview(on) {
    $('cy').hidden = !on;
    v.style.opacity = on ? '0' : '';
    if (on && !cyRaf && !cyVf) { if (window.PBFx && window.PBFx.restart) window.PBFx.restart(); cyLastDet = 0; cyNext(); }
    if (!on) {
      if (cyRaf) { cancelAnimationFrame(cyRaf); cyRaf = 0; }
      if (cyVf && v.cancelVideoFrameCallback) { v.cancelVideoFrameCallback(cyVf); cyVf = 0; }
    }
  }
  function cyPrepare() {
    if (!window.PBFx || !C.filters.some(f => isFx(f.key))) return;
    window.PBFx.load(C.mpBase, C.mpModel, C.fxBase).then(async () => {
      if (isFx(filter)) cyPreview(true);
      // warm-up: the model's first runs are slow (seconds); do them now, before a guest taps a face filter
      for (let i = 0; i < 40 && !v.videoWidth; i++) await sleep(250);
      for (let i = 0; i < 4 && !isFx(filter); i++) { try { if (window.PBFx.inWorker) await window.PBFx.track(v); else window.PBFx.detect(v); } catch (e) {} await sleep(150); }
    }).catch(e => {
      console.warn('Face effects unavailable', e);
      for (const k of FX_KEYS) { const b = $('filters').querySelector('[data-key="' + k + '"]'); if (b) b.remove(); }
      if (isFx(filter)) setFilter(C.filters.find(f => !isFx(f.key))?.key || 'none');
    });
  }
  function applyPreviewFilter() {
    const css = FILTERS[filter] && FILTERS[filter] !== 'none' && !isFx(filter) ? ' ' + FILTERS[filter] : '';
    v.style.filter = 'brightness(' + BRIGHTNESS + ')' + css;
    $('cy').style.filter = 'brightness(' + BRIGHTNESS + ')';
  }
  function setFilter(key) {
    filter = FILTERS[key] ? key : 'none';
    applyPreviewFilter();
    cyPreview(isFx(filter) && cyOn());
    if ($('fxNote')) $('fxNote').textContent = T(FX_NOTE[filter] || '');
    for (const b of $('filters').children) b.setAttribute('aria-checked', String(b.dataset.key === filter));
  }
  function buildFilters() {
    const box = $('filters');
    if (C.filters.length < 2) { box.hidden = true; return; }
    for (const f of C.filters) {
      const b = document.createElement('button');
      b.type = 'button'; b.dataset.key = f.key; b.textContent = f.label; b.setAttribute('role', 'radio');
      b.addEventListener('click', () => setFilter(f.key));
      box.appendChild(b);
    }
  }
  $('goPhoto').addEventListener('click', runPhoto);
  if ($('goBoom')) $('goBoom').addEventListener('click', runBoomerang);
  $('print').addEventListener('click', doPrint);
  $('again').addEventListener('click', reset);
  document.querySelectorAll('.lang-switch button').forEach(b => b.addEventListener('click', () => setLang(b.dataset.lang)));
  $('delBtn').addEventListener('click', openDelete);
  $('copyMinus').addEventListener('click', () => changeCopies(-1));
  $('copyPlus').addEventListener('click', () => changeCopies(1));
  $('delOk').addEventListener('click', confirmDelete);
  $('delCancel').addEventListener('click', closeDelete);
  $('delX').addEventListener('click', closeDelete);
  $('result').addEventListener('pointerdown', () => { if (!current || !current.printed) armIdle(); });
  /* ---------- settings panel (optional PIN) ---------- */
  let pinFails = 0, pinLockUntil = 0;
  async function sha256hex(text) {
    const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return Array.from(new Uint8Array(buf), b => b.toString(16).padStart(2, '0')).join('');
  }
  /* ---------- camera preview size and position (start screen and countdown) ---------- */
  let pv = Object.assign({ on: false, x: 0, y: 0, w: 100 }, C.preview || {});
  function applyPreview(p) {
    [v, $('cy')].forEach(el => {
      const s = el.style;
      if (p.on) { s.position = 'absolute'; s.inset = 'auto'; s.left = p.x + '%'; s.top = p.y + '%'; s.width = p.w + '%'; s.height = 'auto'; s.aspectRatio = '16 / 9'; }
      else { s.position = s.inset = s.left = s.top = s.width = s.height = s.aspectRatio = ''; }
    });
  }
  function pvForm(p) {
    $('pvOn').checked = p.on; $('pvW').value = p.w; $('pvX').value = p.x; $('pvY').value = p.y;
    $('pvWv').textContent = p.w + '%'; $('pvXv').textContent = p.x + '%'; $('pvYv').textContent = p.y + '%';
    ['pvW', 'pvX', 'pvY'].forEach(id => { $(id).disabled = !p.on; });
  }
  function pvRead() { return { on: $('pvOn').checked, w: +$('pvW').value, x: +$('pvX').value, y: +$('pvY').value }; }
  function pvLive() { const p = pvRead(); pvForm(p); applyPreview(p); }
  async function pvSave() {
    const p = pvRead(), fd = new FormData();
    fd.append('e', C.slug); fd.append('on', p.on ? '1' : '0'); fd.append('x', p.x); fd.append('y', p.y); fd.append('w', p.w);
    $('pvSave').disabled = true;
    try {
      const r = await fetch(C.api + 'preview.php', { method: 'POST', body: fd, cache: 'no-store' });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.error || r.status);
      pv = j.preview; pvForm(pv); applyPreview(pv);
      $('pvNote').textContent = '✅ შენახულია.';
    } catch (e) { $('pvNote').textContent = 'ვერ შეინახა (ინტერნეტი?). ეკრანზე ცვლილება დარჩება გვერდის განახლებამდე.'; }
    $('pvSave').disabled = false;
  }
  function openSettings() { const rs = $('remoteStatus'); if (rs) rs.textContent = '📡 დისტანციური მართვა: ბოლო შემოწმება ' + ((window.pbRemoteStatus && window.pbRemoteStatus()) || '—'); $('pinPanel').hidden = true; $('galleryPanel').hidden = true; $('settings').hidden = false; listCams(); agentStatus(); }
  function closePin() { $('pinPanel').hidden = true; $('setPin').value = ''; $('setPinErr').hidden = true; }
  // after a correct PIN the menu opens without asking again for 2 minutes (kept across a page reload)
  const PIN_GRACE = 2 * 60 * 1000;
  const pinFresh = () => { try { return Date.now() - (+sessionStorage.getItem('pb_pin_ok') || 0) < PIN_GRACE; } catch (e) { return false; } };
  $('gear').addEventListener('click', () => {
    if (!C.settingsPin || pinFresh()) return openSettings();
    $('pinPanel').hidden = false; $('setPinErr').hidden = true; $('setPin').value = ''; $('setPin').focus();
  });
  $('pinCancel').addEventListener('click', closePin);
  $('pinForm').addEventListener('submit', async e => {
    e.preventDefault();
    const err = $('setPinErr'), now = Date.now();
    if (now < pinLockUntil) { err.textContent = 'სცადე ' + Math.ceil((pinLockUntil - now) / 1000) + ' წამში'; err.hidden = false; return; }
    const ok = (await sha256hex(C.settingsPin.salt + $('setPin').value)) === C.settingsPin.hash;
    if (ok) { pinFails = 0; $('setPin').value = ''; try { sessionStorage.setItem('pb_pin_ok', String(Date.now())); } catch (e2) {} openSettings(); return; }
    pinFails++;
    if (pinFails >= 3) { pinLockUntil = now + 30000; pinFails = 0; }
    err.textContent = 'PIN არასწორია'; err.hidden = false; $('setPin').value = ''; $('setPin').focus();
  });
  $('closeSet').addEventListener('click', () => { $('settings').hidden = true; });
  $('fs').addEventListener('click', goFullscreen);
  // Settings PIN on/off from the menu (the PIN itself is set in the admin)
  (function () {
    const t = $('pinToggle'), note = $('pinToggleNote');
    const say = m => { note.textContent = m || ''; note.hidden = !m; };
    t.checked = !!C.settingsPin;
    if (!C.settingsPinSet) { t.disabled = true; say('PIN ადმინში არ არის დაყენებული (ღონისძიება → ბუთის პარამეტრების PIN).'); }
    t.addEventListener('change', async () => {
      const want = t.checked; t.disabled = true; say('ინახება...');
      try {
        const fd = new FormData(); fd.append('e', C.slug); fd.append('enabled', want ? '1' : '0');
        const r = await fetch(C.api + 'settings_pin.php', { method: 'POST', body: fd, cache: 'no-store' }), j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.error || r.status);
        C.settingsPin = j.settingsPin;
        say(want ? 'PIN ჩართულია: ⚙ შემდეგ ჯერზე PIN-ს მოითხოვს.' : 'PIN გამორთულია.');
      } catch (e) { t.checked = !want; say('ვერ შეინახა (საჭიროა ინტერნეტი). სცადე თავიდან.'); }
      t.disabled = !C.settingsPinSet;
    });
  })();
  $('dlBtn').addEventListener('click', phoneDownload);
  $('shareBtn').addEventListener('click', phoneShare);
  $('galleryBtn').addEventListener('click', openGallery);
  $('galleryClose').addEventListener('click', () => { $('galleryPanel').hidden = true; });
  if ($('agentCmdCopy')) $('agentCmdCopy').addEventListener('click', () => {
    const t = $('agentCmd').value, b = $('agentCmdCopy'), done = () => { b.textContent = 'დაკოპირდა ✓'; setTimeout(() => { b.textContent = 'კოპირება'; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, () => { $('agentCmd').select(); document.execCommand('copy'); done(); });
    else { $('agentCmd').select(); document.execCommand('copy'); done(); }
  });
  if (C.agentUrl) { $('agentTest').hidden = false; $('agentTest').addEventListener('click', agentStatus); $('printerSel').addEventListener('change', choosePrinter); }
  $('fsExit').addEventListener('click', () => { if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(() => {}); });
  // only the button that applies right now is active
  const fsState = () => { const on = !!document.fullscreenElement; $('fs').disabled = on; $('fsExit').disabled = !on; };
  document.addEventListener('fullscreenchange', fsState);
  fsState();
  $('flushNow').addEventListener('click', flush);
  $('reloadPage').addEventListener('click', () => location.reload());
  ['pvOn', 'pvW', 'pvX', 'pvY'].forEach(id => $(id).addEventListener('input', pvLive));
  $('pvSave').addEventListener('click', pvSave);
  $('pvReset').addEventListener('click', () => { pvForm(pv); applyPreview(pv); $('pvNote').textContent = 'დაბრუნდა შენახულ მნიშვნელობებზე.'; });
  pvForm(pv); applyPreview(pv);
  // whole start background shown: pad the image to the screen shape and fill only the empty edges
  // with its top-left pixel colour (the transparent camera window stays see-through)
  (function () {
    const lf = $('liveFrame'); if (!lf || !lf.classList.contains('fit-contain')) return;
    const img = new Image();
    const build = () => {
      try {
        const iw = img.naturalWidth, ih = img.naturalHeight, ar = innerWidth / innerHeight;
        const W = Math.round(Math.max(iw, ih * ar)), H = Math.round(Math.max(ih, iw / ar));
        const c = document.createElement('canvas'); c.width = W; c.height = H;
        const g = c.getContext('2d'), ox = Math.round((W - iw) / 2), oy = Math.round((H - ih) / 2);
        g.drawImage(img, 0, 0, 1, 1, 0, 0, 1, 1);
        const d = g.getImageData(0, 0, 1, 1).data; g.clearRect(0, 0, 1, 1);
        if (d[3] > 20) {
          g.fillStyle = 'rgb(' + d[0] + ',' + d[1] + ',' + d[2] + ')';
          g.fillRect(0, 0, W, oy + 1); g.fillRect(0, oy + ih - 1, W, H); g.fillRect(0, 0, ox + 1, H); g.fillRect(ox + iw - 1, 0, W, H);
        }
        g.drawImage(img, ox, oy);
        lf.style.backgroundImage = 'url(' + c.toDataURL('image/png') + ')'; // data: URL, the site's CSP blocks blob:
      } catch (e) { /* keep the plain image */ }
    };
    let t = 0;
    img.onload = () => { build(); addEventListener('resize', () => { clearTimeout(t); t = setTimeout(build, 300); }); };
    img.src = lf.dataset.src;
  })();
  $('cam').addEventListener('change', e => { store.set('pb_cam', e.target.value); startCam(e.target.value); });
  document.addEventListener('contextmenu', e => e.preventDefault());
  (async () => {
    buildFilters(); setFilter(filter);
    [assets.bg, assets.logo, assets.overlay, assets.singleBg, assets.singleOverlay, assets.gifAnim] = await Promise.all([loadImg(C.background), loadImg(C.logo), loadImg(C.overlay), loadImg(C.single.background), loadImg(C.single.overlay), loadAnimated(C.gifOverlay)]);
    await Q.open();
    updateStatus();
    startCam(store.get('pb_cam'));
    cyPrepare();
    // live camera mirrored on screen (admin setting)
    if (C.mirrorPreview === false) { v.style.transform = 'none'; $('cy').style.transform = 'none'; }
    flush();
    setInterval(flush, 60000);
    setInterval(runPrintJob, 15000);
    // commands from the admin: refresh / refresh + full screen / full screen (only on the start screen)
    // each device remembers the last command it ran (kept across reloads), so every open booth runs every command once
    const CMD_KEY = 'pb_cmd_' + C.slug;
    let lastCmd = null; try { const v0 = localStorage.getItem(CMD_KEY); if (v0 !== null) lastCmd = +v0; } catch (e) {}
    const saveCmd = id => { lastCmd = id; try { localStorage.setItem(CMD_KEY, String(id)); } catch (e) {} };
    const ack = id => { const fd = new FormData(); fd.append('e', C.slug); fd.append('ack', id); return fetch(C.api + 'remote.php', { method: 'POST', body: fd }).catch(() => {}); };
    const pageStart = Date.now();
    let cmdCheckedAt = '';
    async function pollRemote() {
      if (busy || $('start').hidden || !navigator.onLine) return;
      try {
        const j = await (await fetch(C.api + 'remote.php?e=' + encodeURIComponent(C.slug), { cache: 'no-store' })).json();
        cmdCheckedAt = new Date().toLocaleTimeString();
        // first time on this device: run only a command sent after this page opened (not older ones)
        if (lastCmd === null) {
          const sentAfterOpen = j.cmd && j.age !== null && j.age * 1000 <= Date.now() - pageStart + 2000;
          if (!sentAfterOpen) { saveCmd(j.id); return; }
        }
        if (!j.cmd || j.id <= lastCmd) return;
        saveCmd(j.id);
        await ack(j.id);
        if (j.cmd === 'fs') askFullscreen();
        else { if (j.cmd === 'reload_fs') try { sessionStorage.setItem('pb_fs', '1'); } catch (e) {} location.reload(); }
      } catch (e) { cmdCheckedAt = 'შეცდომა ' + new Date().toLocaleTimeString(); }
    }
    pollRemote();
    setInterval(pollRemote, 10000);
    window.pbRemoteStatus = () => cmdCheckedAt;
    // Camera watchdog: every 60 s, if the camera is off (unplugged, stopped, frozen), reload the page.
    // Only on the start screen with nothing open, so a guest is never interrupted.
    let lastT = -1, reloading = false, snoozeUntil = 0;
    // 5 second countdown on screen before the reload; stops if a guest starts a photo meanwhile
    async function reloadCountdown() {
      reloading = true;
      const box = document.createElement('div'); box.id = 'reloadCd'; box.setAttribute('role', 'status');
      box.innerHTML = '<div class="rc-num"></div><p></p><button type="button" class="rc-cancel">✕ გაუქმება</button>';
      document.body.appendChild(box);
      const num = box.querySelector('.rc-num'), txt = box.querySelector('p');
      let cancelled = false;
      // cancel: no automatic reload for the next 5 minutes
      box.querySelector('.rc-cancel').addEventListener('click', () => { cancelled = true; snoozeUntil = Date.now() + 5 * 60000; });
      for (let i = 5; i > 0; i--) {
        if (busy || cancelled) { box.remove(); reloading = false; return; }
        txt.textContent = '📷 კამერა არ ჩანს · გვერდი განახლდება ' + i + '...';
        num.textContent = i; num.classList.remove('pop'); void num.offsetWidth; num.classList.add('pop');
        for (let k = 0; k < 10 && !cancelled; k++) await sleep(100);
      }
      if (cancelled) { box.remove(); reloading = false; return; }
      try { sessionStorage.setItem('pb_fs', '1'); } catch (e) {}
      location.reload();
    }
    setInterval(() => {
      const tr = v.srcObject && v.srcObject.getVideoTracks()[0];
      const frozen = v.currentTime === lastT; lastT = v.currentTime;
      const off = !tr || tr.readyState === 'ended' || tr.muted || !v.videoWidth || frozen;
      const idle = !busy && !$('start').hidden && $('settings').hidden && $('galleryPanel').hidden && $('pinPanel').hidden && $('delPanel').hidden;
      if (off && idle && !reloading && Date.now() > snoozeUntil) reloadCountdown();
    }, 60000);
    // after such a reload: browsers allow full screen only after a tap, so the first tap anywhere turns it on
    try {
      if (sessionStorage.getItem('pb_fs')) {
        sessionStorage.removeItem('pb_fs');
        askFullscreen();
      }
    } catch (e) {}
    if ('serviceWorker' in navigator) navigator.serviceWorker.register(C.sw).catch(() => {});
  })();
})();
