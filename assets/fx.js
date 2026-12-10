/* Face effects for the booth: cyborg (terminator texture), rainbow, big smile, cyberpunk neon, cartoon.
   Every effect is applied to every tracked face. Face tracking: MediaPipe Face Landmarker (Apache-2.0),
   served from this site and run on the device (works offline). */
(function () {
  'use strict';
  const OVAL_L = [10, 338, 297, 332, 284, 251, 389, 356, 454, 323, 361, 288, 397, 365, 379, 378, 400, 377, 152];
  const OVAL_R = [10, 109, 67, 103, 54, 21, 162, 127, 234, 93, 132, 58, 172, 136, 150, 149, 176, 148, 152];
  const MID = [10, 151, 9, 8, 168, 6, 197, 195, 5, 4, 1, 19, 94, 2, 164, 0, 11, 12, 13, 14, 15, 16, 17, 18, 200, 199, 175, 152];
  // Robot half-face texture (assets/fx/terminator.png, 414x900): its midline (skin edge) and outer contour, top to chin.
  const TEX_MID = [[115, 0], [60, 80], [42, 200], [38, 330], [45, 450], [70, 540], [58, 650], [48, 780], [55, 895]];
  const TEX_EDGE = [[115, 0], [250, 8], [330, 60], [360, 130], [375, 220], [378, 300], [385, 370], [390, 440], [380, 510], [355, 570], [330, 640], [310, 700], [270, 760], [220, 810], [160, 860], [100, 890], [55, 895]];
  const S = { frame: null, worker: null, wait: {}, reqId: 0, busy: false, last: [], lm: null, ready: false, loading: null, tracks: [], scan: 0, tiles: null, tw: 0, cv: null, tex: null, tmp: null };
  function loadImage(src) { return new Promise(r => { const i = new Image(); i.onload = () => r(i); i.onerror = () => r(null); i.src = src; }); }
  // Model in a background worker (smooth screen); if that can't start, the same model runs on the page as before.
  function startWorker(base, model, fxBase) {
    return new Promise((resolve, reject) => {
      let w;
      try { w = new Worker(fxBase + '../fx-worker.js'); } catch (e) { reject(e); return; }
      const fail = err => { clearTimeout(to); try { w.terminate(); } catch (e) {} reject(err); };
      const to = setTimeout(() => fail(new Error('worker timeout')), 30000);
      w.onerror = ev => fail(new Error(ev.message || 'worker error'));
      w.onmessage = ev => {
        const m = ev.data;
        if (m.type === 'ready') {
          clearTimeout(to);
          w.onerror = null;
          w.onmessage = e2 => { const r = e2.data; if (r.type === 'result' && S.wait[r.id]) { S.wait[r.id](r.out); delete S.wait[r.id]; } };
          resolve(w);
        } else if (m.type === 'error') fail(new Error(m.error));
      };
      w.postMessage({ type: 'init', base: new URL(base, location.href).href, model: new URL(model, location.href).href });
    });
  }
  function load(base, model, fxBase) {
    if (S.loading) return S.loading;
    S.loading = (async () => {
      try { S.worker = await startWorker(base, model, fxBase); } catch (e) {
        console.warn('Face tracking worker unavailable, running on the page', e);
        const mp = await import(base + 'vision_bundle.js');
        const files = await mp.FilesetResolver.forVisionTasks(base + 'wasm');
        const opts = d => ({ baseOptions: { modelAssetPath: model, delegate: d }, runningMode: 'IMAGE', numFaces: 3, minFaceDetectionConfidence: 0.45, minFacePresenceConfidence: 0.45 });
        try { S.lm = await mp.FaceLandmarker.createFromOptions(files, opts('GPU')); } catch (e2) { S.lm = await mp.FaceLandmarker.createFromOptions(files, opts('CPU')); }
      }
      S.cv = document.createElement('canvas'); S.cv.width = S.cv.height = 256;
      S.tmp = document.createElement('canvas');
      S.tex = await loadImage(fxBase + 'terminator.png');
      S.ready = true;
    })();
    return S.loading;
  }
  /* ---------- multi-face tracking ----------
     The model finds a face only when it fills a good part of its input, so group shots are handled by scanning
     one zoomed tile of the frame per call (new faces) and re-detecting each known face in its own crop. */
  function tilesFor(W, H) {
    const s = Math.round(Math.min(W, H) * 0.62), st = Math.round(s / 2), t = [{ x: 0, y: 0, w: W, h: H }];
    for (let y = 0; ; y += st) { const yy = Math.min(y, H - s); for (let x = 0; ; x += st) { const xx = Math.min(x, W - s); t.push({ x: xx, y: yy, w: s, h: s }); if (xx >= W - s) break; } if (yy >= H - s) break; }
    const cx = W / 2, cy = H / 2, d = r => Math.hypot(r.x + r.w / 2 - cx, r.y + r.h / 2 - cy);
    return [t[0]].concat(t.slice(1).sort((a, b) => d(a) - d(b)));
  }
  function runCrop(video, r) {
    const c = S.cv, k = 256 / Math.max(r.w, r.h), w = Math.round(r.w * k), h = Math.round(r.h * k);
    if (c.width !== w || c.height !== h) { c.width = w; c.height = h; }
    c.getContext('2d').drawImage(video, r.x, r.y, r.w, r.h, 0, 0, w, h);
    let res; try { res = S.lm.detect(c).faceLandmarks || []; } catch (e) { return []; }
    const VW = video.videoWidth, VH = video.videoHeight;
    return res.map(lm => lm.map(p => ({ x: (r.x + p.x * r.w) / VW, y: (r.y + p.y * r.h) / VH })));
  }
  function boxOf(lm, VW, VH) {
    let x0 = 1, y0 = 1, x1 = 0, y1 = 0;
    for (const p of lm) { if (p.x < x0) x0 = p.x; if (p.y < y0) y0 = p.y; if (p.x > x1) x1 = p.x; if (p.y > y1) y1 = p.y; }
    return { cx: (x0 + x1) / 2 * VW, cy: (y0 + y1) / 2 * VH, s: Math.max((x1 - x0) * VW, (y1 - y0) * VH) };
  }
  function prep(video) {
    const VW = video.videoWidth, VH = video.videoHeight;
    if (S.tw !== VW * 10000 + VH) { S.tiles = tilesFor(VW, VH); S.tw = VW * 10000 + VH; S.tracks = []; S.last = []; }
    // crop around every known face, plus (when scanning) the next tile of the frame to find new faces
    const rects = S.tracks.map(t => {
      const b = t.box, s = Math.min(Math.max(VW, VH), b.s * 2.1);
      return { x: Math.max(0, Math.min(VW - s, b.cx - s / 2)), y: Math.max(0, Math.min(VH - s, b.cy - s / 2)), w: Math.min(s, VW), h: Math.min(s, VH) };
    });
    return { VW, VH, rects };
  }
  const wantScan = opts => !(opts && opts.scan === false && S.tracks.length);
  // trackRes[i] = faces found in the crop of S.tracks[i]; tileRes = faces found in the scanned tile
  function apply(VW, VH, trackRes, tileRes) {
    const kept = [];
    S.tracks.forEach((t, i) => {
      const b = t.box;
      let best = null, bd = Infinity;
      for (const lm of trackRes[i] || []) { const nb = boxOf(lm, VW, VH), d = Math.hypot(nb.cx - b.cx, nb.cy - b.cy); if (d < bd) { bd = d; best = lm; } }
      if (best && bd < b.s * 0.8) {
        t.lm = t.lm ? best.map((p, k) => ({ x: t.lm[k].x * 0.35 + p.x * 0.65, y: t.lm[k].y * 0.35 + p.y * 0.65 })) : best;
        t.box = boxOf(t.lm, VW, VH); t.miss = 0;
      } else t.miss++;
      if (t.miss <= 4) kept.push(t);
    });
    S.tracks = kept;
    for (const lm of tileRes || []) {
      const nb = boxOf(lm, VW, VH);
      if (S.tracks.length < 8 && !S.tracks.some(t => Math.hypot(t.box.cx - nb.cx, t.box.cy - nb.cy) < Math.max(t.box.s, nb.s) * 0.6)) S.tracks.push({ lm, box: nb, miss: 0 });
    }
    return (S.last = S.tracks.filter(t => t.miss === 0).map(t => t.lm));
  }
  // Synchronous: with the worker it returns the latest tracked faces; without it, runs the model right here.
  // opts.scan = false skips looking for new faces this call (known faces are still followed).
  function detect(video, opts) {
    if (!S.ready || !video.videoWidth) return [];
    if (S.worker) return S.last;
    const { VW, VH, rects } = prep(video);
    const trackRes = rects.map(r => runCrop(video, r));
    const tileRes = wantScan(opts) ? runCrop(video, S.tiles[S.scan++ % S.tiles.length]) : [];
    return apply(VW, VH, trackRes, tileRes);
  }
  // Asynchronous: sends the crops to the worker; the screen keeps drawing meanwhile. One request at a time.
  async function track(video, opts) {
    if (!S.ready || !video.videoWidth) return S.last;
    if (!S.worker) return detect(video, opts);
    if (S.busy) return S.last;
    S.busy = true;
    try {
      const { VW, VH, rects } = prep(video), tw = S.tw;
      let all = rects.slice();
      if (wantScan(opts)) {
        let tile = S.tiles[S.scan++ % S.tiles.length];
        // nobody found yet: always look at the whole frame too, so a face is found within a moment
        if (!S.tracks.length && tile === S.tiles[0]) tile = S.tiles[S.scan++ % S.tiles.length];
        all = S.tracks.length ? all.concat([tile]) : all.concat([S.tiles[0], tile]);
      }
      const bms = await Promise.all(all.map(r => { const k = 256 / Math.max(r.w, r.h); return createImageBitmap(video, r.x, r.y, r.w, r.h, { resizeWidth: Math.max(1, Math.round(r.w * k)), resizeHeight: Math.max(1, Math.round(r.h * k)), resizeQuality: 'medium' }); }));
      const id = ++S.reqId;
      const out = await new Promise(res => { S.wait[id] = res; S.worker.postMessage({ type: 'detect', id, bitmaps: bms }, bms); setTimeout(() => { if (S.wait[id]) { delete S.wait[id]; res(null); } }, 4000); });
      if (!out || tw !== S.tw) return S.last;
      const res = out.map((faces, i) => faces.map(a => { const r = all[i], pts = new Array(a.length / 2); for (let k = 0; k < pts.length; k++) pts[k] = { x: (r.x + a[k * 2] * r.w) / VW, y: (r.y + a[k * 2 + 1] * r.h) / VH }; return pts; }));
      return apply(VW, VH, res.slice(0, rects.length), [].concat(...res.slice(rects.length)));
    } catch (e) { return S.last; } finally { S.busy = false; }
  }
  // Before a photo: get fresh faces; if nobody is tracked yet, scan the whole frame tile by tile.
  async function fresh(video) {
    if (!S.ready || !video.videoWidth) return [];
    while (S.busy) await new Promise(r => setTimeout(r, 10));
    let f = await track(video);
    for (let i = 1; !f.length && S.tiles && i < S.tiles.length; i++) f = await track(video);
    return f;
  }
  function warm(video) { if (!S.ready || !video.videoWidth) return; detect(video); const n = (S.tiles || []).length; for (let i = 1; i < n; i++) detect(video); }
  /* ---------- geometry ---------- */
  const lerp = (a, b, t) => ({ x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t });
  const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
  const add = (a, b, k) => ({ x: a.x + b.x * k, y: a.y + b.y * k });
  const mean = pts => ({ x: pts.reduce((s, p) => s + p.x, 0) / pts.length, y: pts.reduce((s, p) => s + p.y, 0) / pts.length });
  function along(poly) {
    const L = [0];
    for (let i = 1; i < poly.length; i++) L.push(L[i - 1] + dist(poly[i - 1], poly[i]));
    const tot = L[L.length - 1] || 1;
    return t => {
      const d = Math.max(0, Math.min(1, t)) * tot;
      let i = 1; while (i < L.length - 1 && L[i] < d) i++;
      return lerp(poly[i - 1], poly[i], (d - L[i - 1]) / ((L[i] - L[i - 1]) || 1));
    };
  }
  function buildFace(lm, map) {
    const P = i => map(lm[i]);
    const mid = along(MID.map(P)), eL = along(OVAL_L.map(P)), eR = along(OVAL_R.map(P));
    const top = P(10), chin = P(152), H = dist(top, chin) || 1;
    return {
      P, H, top, chin,
      uv: (u, v) => lerp(mid(v), eL(v), u), // left half (subject's left)
      uvR: (u, v) => lerp(mid(v), eR(v), u), // right half
      W: dist(P(234), P(454)) || H * 0.8,
      down: { x: (chin.x - top.x) / H, y: (chin.y - top.y) / H },
      roll: Math.atan2(P(263).y - P(33).y, P(263).x - P(33).x)
    };
  }
  /* ---------- triangle mapping (texture onto face, smooth warps) ---------- */
  function tri(ctx, s, d, drawSrc) {
    const [p0, p1, p2] = s, [q0, q1, q2] = d;
    const den = p0.x * (p1.y - p2.y) + p1.x * (p2.y - p0.y) + p2.x * (p0.y - p1.y);
    if (Math.abs(den) < 1e-6) return;
    const a = (q0.x * (p1.y - p2.y) + q1.x * (p2.y - p0.y) + q2.x * (p0.y - p1.y)) / den;
    const c = (q0.x * (p2.x - p1.x) + q1.x * (p0.x - p2.x) + q2.x * (p1.x - p0.x)) / den;
    const e = (q0.x * (p1.x * p2.y - p2.x * p1.y) + q1.x * (p2.x * p0.y - p0.x * p2.y) + q2.x * (p0.x * p1.y - p1.x * p0.y)) / den;
    const b = (q0.y * (p1.y - p2.y) + q1.y * (p2.y - p0.y) + q2.y * (p0.y - p1.y)) / den;
    const dd = (q0.y * (p2.x - p1.x) + q1.y * (p0.x - p2.x) + q2.y * (p1.x - p0.x)) / den;
    const f = (q0.y * (p1.x * p2.y - p2.x * p1.y) + q1.y * (p2.x * p0.y - p0.x * p2.y) + q2.y * (p0.x * p1.y - p1.x * p0.y)) / den;
    const cx = (q0.x + q1.x + q2.x) / 3, cy = (q0.y + q1.y + q2.y) / 3, grow = q => ({ x: q.x + Math.sign(q.x - cx) * 0.7, y: q.y + Math.sign(q.y - cy) * 0.7 });
    const g0 = grow(q0), g1 = grow(q1), g2 = grow(q2);
    ctx.save();
    ctx.beginPath(); ctx.moveTo(g0.x, g0.y); ctx.lineTo(g1.x, g1.y); ctx.lineTo(g2.x, g2.y); ctx.closePath(); ctx.clip();
    ctx.transform(a, b, c, dd, e, f);
    const x0 = Math.floor(Math.min(p0.x, p1.x, p2.x)) - 1, y0 = Math.floor(Math.min(p0.y, p1.y, p2.y)) - 1;
    const x1 = Math.ceil(Math.max(p0.x, p1.x, p2.x)) + 1, y1 = Math.ceil(Math.max(p0.y, p1.y, p2.y)) + 1;
    drawSrc(ctx, { x: x0, y: y0, w: x1 - x0, h: y1 - y0 });
    ctx.restore();
  }
  // Magnifying "bulge" warp of the camera frame around c: ellipse radii rx, ry, rotated by rot, strength a (0..0.6).
  function bulge(ctx, drawFrame, c, rx, ry, rot, a) {
    const N = 4, M = 12, cos = Math.cos(rot), sin = Math.sin(rot);
    const pt = (r, th, srcSide) => {
      const rr = srcSide ? r - a * r * (1 - r) * (1 - r) : r;
      const ex = Math.cos(th) * rx * rr, ey = Math.sin(th) * ry * rr;
      return { x: c.x + ex * cos - ey * sin, y: c.y + ex * sin + ey * cos };
    };
    for (let i = 0; i < N; i++) {
      const r0 = i / N, r1 = (i + 1) / N;
      for (let j = 0; j < M; j++) {
        const t0 = j / M * Math.PI * 2, t1 = (j + 1) / M * Math.PI * 2;
        if (i === 0) { tri(ctx, [c, pt(r1, t0, true), pt(r1, t1, true)], [c, pt(r1, t0), pt(r1, t1)], drawFrame); continue; }
        const s00 = pt(r0, t0, true), s01 = pt(r0, t1, true), s10 = pt(r1, t0, true), s11 = pt(r1, t1, true);
        const d00 = pt(r0, t0), d01 = pt(r0, t1), d10 = pt(r1, t0), d11 = pt(r1, t1);
        tri(ctx, [s00, s10, s11], [d00, d10, d11], drawFrame);
        tri(ctx, [s00, s11, s01], [d00, d11, d01], drawFrame);
      }
    }
  }
  function eyeCenters(F) {
    const P = F.P;
    return [{ c: lerp(P(362), P(263), 0.5), w: dist(P(362), P(263)) }, { c: lerp(P(33), P(133), 0.5), w: dist(P(33), P(133)) }];
  }
  function bigEyes(ctx, F, drawFrame, a) {
    for (const e of eyeCenters(F)) bulge(ctx, drawFrame, e.c, e.w * 1.45, e.w * 1.2, F.roll, a);
  }
  /* ---------- neon helpers ---------- */
  function pathOf(pts, close) {
    const p = new Path2D();
    pts.forEach((q, i) => i ? p.lineTo(q.x, q.y) : p.moveTo(q.x, q.y));
    if (close) p.closePath();
    return p;
  }
  function neon(ctx, pts, color, F, t) {
    const p = pathOf(pts), lw = Math.max(1.5, F.W * 0.009);
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    ctx.shadowColor = color; ctx.shadowBlur = F.W * 0.045;
    ctx.strokeStyle = color; ctx.lineWidth = lw; ctx.stroke(p);
    ctx.setLineDash([F.W * 0.05, F.W * 0.22]); ctx.lineDashOffset = -t * F.W * 0.0004;
    ctx.strokeStyle = 'rgba(255,255,255,.9)'; ctx.lineWidth = lw * 0.7; ctx.stroke(p);
    ctx.setLineDash([]); ctx.fillStyle = color;
    for (const q of [pts[0], pts[pts.length - 1]]) { ctx.beginPath(); ctx.arc(q.x, q.y, lw * 1.6, 0, Math.PI * 2); ctx.fill(); }
    ctx.restore();
  }
  function glow(ctx, c, r, rgb, alpha) {
    const g = ctx.createRadialGradient(c.x, c.y, 0, c.x, c.y, r);
    g.addColorStop(0, 'rgba(' + rgb + ',' + alpha + ')'); g.addColorStop(1, 'rgba(' + rgb + ',0)');
    ctx.fillStyle = g; ctx.beginPath(); ctx.arc(c.x, c.y, r, 0, Math.PI * 2); ctx.fill();
  }
  /* ---------- effects ---------- */
  function cyborgFace(ctx, F, t) {
    if (!S.tex) return;
    const tm = along(TEX_MID.map(([x, y]) => ({ x, y }))), te = along(TEX_EDGE.map(([x, y]) => ({ x, y })));
    const T = (u, v) => lerp(tm(v), te(v), u);
    const tex = S.tex, TW = tex.width, TH = tex.height;
    const drawTex = (c, b) => {
      const x = Math.max(0, b.x), y = Math.max(0, b.y), w = Math.min(TW, b.x + b.w) - x, h = Math.min(TH, b.y + b.h) - y;
      if (w > 0 && h > 0) c.drawImage(tex, x, y, w, h, x, y, w, h);
    };
    const NU = 6, NV = 12;
    ctx.save();
    for (let i = 0; i < NU; i++) for (let j = 0; j < NV; j++) {
      const u0 = i / NU, u1 = (i + 1) / NU, v0 = j / NV, v1 = (j + 1) / NV;
      tri(ctx, [T(u0, v0), T(u1, v0), T(u1, v1)], [F.uv(u0, v0), F.uv(u1, v0), F.uv(u1, v1)], drawTex);
      tri(ctx, [T(u0, v0), T(u1, v1), T(u0, v1)], [F.uv(u0, v0), F.uv(u1, v1), F.uv(u0, v1)], drawTex);
    }
    ctx.restore();
    // pulsing red eye over the real eye
    const P = F.P, ic = P(473), pulse = 0.85 + 0.15 * Math.sin(t / 260);
    ctx.save(); ctx.globalCompositeOperation = 'lighter';
    glow(ctx, ic, F.W * 0.16 * pulse, '255,30,20', 0.75);
    glow(ctx, ic, F.W * 0.05, '255,200,180', 0.95);
    ctx.restore();
  }
  const RAINBOW = ['#ff2d2d', '#ff8a1c', '#ffe51c', '#2fe24c', '#1fd0f0', '#3a5bff', '#a43cff'];
  function star(ctx, c, r, color) {
    ctx.save(); ctx.translate(c.x, c.y);
    ctx.beginPath();
    for (let k = 0; k < 8; k++) { const ang = k * Math.PI / 4, rr = k % 2 ? r * 0.28 : r; ctx.lineTo(Math.cos(ang - Math.PI / 2) * rr, Math.sin(ang - Math.PI / 2) * rr); }
    ctx.closePath();
    ctx.shadowColor = color; ctx.shadowBlur = r; ctx.fillStyle = '#fff'; ctx.fill();
    ctx.lineWidth = Math.max(1, r * 0.12); ctx.strokeStyle = color; ctx.stroke();
    ctx.restore();
  }
  function rainbowFace(ctx, F, t, drawFrame, CH) {
    const P = F.P;
    bigEyes(ctx, F, drawFrame, 0.62);
    ctx.save();
    for (const i of [50, 280]) glow(ctx, P(i), F.W * 0.15, '255,80,120', 0.45);
    ctx.restore();
    const mw = dist(P(61), P(291)), open = dist(P(13), P(14)) / (mw || 1);
    const s = Math.max(0, Math.min(1, (open - 0.12) / 0.25));
    if (s <= 0) return;
    const m = lerp(P(13), P(14), 0.35), w = mw * (0.5 + 0.45 * s), across = { x: -F.down.y, y: F.down.x };
    const L = CH * 1.4, step = Math.max(6, w * 0.08), sw = w / RAINBOW.length;
    ctx.save();
    let outL = null, outR = null; // outer edges of the whole rainbow, for the shading below
    for (let k = 0; k < RAINBOW.length; k++) {
      const left = [], right = [];
      for (let d = 0; d <= L; d += step) {
        const wob = Math.sin(d * 0.03 - t * 0.006) * w * 0.05 * Math.min(1, d / (w * 0.6));
        const spread = 1 + Math.min(d / (F.H * 1.5), 1) * 0.25;
        const base = add(add(m, F.down, d), across, wob);
        left.push(add(base, across, (-w / 2 + k * sw) * spread));
        right.push(add(base, across, (-w / 2 + (k + 1) * sw) * spread + 0.8));
      }
      if (k === 0) outL = left.slice();
      if (k === RAINBOW.length - 1) outR = right.slice();
      ctx.fillStyle = RAINBOW[k];
      ctx.fill(pathOf(left.concat(right.reverse()), true));
    }
    // shading only inside the rainbow (it used to darken the face and clothes next to it)
    ctx.clip(pathOf(outL.concat(outR.reverse()), true));
    ctx.globalCompositeOperation = 'soft-light';
    const sh = ctx.createLinearGradient(add(m, across, -w / 2).x, add(m, across, -w / 2).y, add(m, across, w / 2).x, add(m, across, w / 2).y);
    sh.addColorStop(0, 'rgba(0,0,0,.12)'); sh.addColorStop(0.45, 'rgba(255,255,255,.5)'); sh.addColorStop(1, 'rgba(0,0,0,.12)');
    ctx.fillStyle = sh; ctx.fill(pathOf([add(m, across, -w), add(m, across, w), add(add(m, across, w * 1.5), F.down, L), add(add(m, across, -w * 1.5), F.down, L)], true));
    ctx.restore(); ctx.save();
    ctx.globalCompositeOperation = 'source-over';
    for (let i = 0; i < 7; i++) {
      const ph = ((t * 0.00025 + i / 7) % 1), d = ph * Math.min(L, F.H * 2.2);
      const c = add(add(m, F.down, d), across, Math.sin(i * 2.3) * w * 0.55);
      star(ctx, c, F.W * (0.035 + 0.02 * ((i * 37) % 3) / 2), RAINBOW[(i * 3) % 7]);
    }
    ctx.restore();
  }
  function bigMouthFace(ctx, F, drawFrame) {
    const P = F.P, c = mean([P(61), P(291), P(13), P(14)]), mw = dist(P(61), P(291));
    bulge(ctx, drawFrame, c, mw * 1.45, mw * 0.95, F.roll, 0.78);
  }
  function neonFace(ctx, F, t) {
    neon(ctx, [F.uv(0.25, 0.6), F.uv(0.55, 0.58), F.uv(0.65, 0.68)], '#30e6ff', F, t);
    neon(ctx, [F.uvR(0.3, 0.64), F.uvR(0.6, 0.64), F.uvR(0.7, 0.55)], '#ff3cc7', F, t);
    const x = F.uv(0.45, 0.12), r = F.W * 0.04;
    neon(ctx, [add(x, { x: -1, y: -1 }, r), add(x, { x: 1, y: 1 }, r)], '#30e6ff', F, t);
    neon(ctx, [add(x, { x: 1, y: -1 }, r), add(x, { x: -1, y: 1 }, r)], '#30e6ff', F, t);
  }
  /* ---------- whole-frame pixel effects (run on raw pixels, independent of canvas transform) ---------- */
  function lut(stops) {
    const out = new Uint8ClampedArray(256 * 3), hex = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16));
    for (let i = 0; i < 256; i++) {
      const v = i / 255; let k = 1; while (k < stops.length - 1 && stops[k][0] < v) k++;
      const [p0, c0] = stops[k - 1], [p1, c1] = stops[k], f = Math.max(0, Math.min(1, (v - p0) / ((p1 - p0) || 1))), a = hex(c0), b = hex(c1);
      for (let j = 0; j < 3; j++) out[i * 3 + j] = a[j] + (b[j] - a[j]) * f;
    }
    return out;
  }
  const NEON_LUT = lut([[0, '#030112'], [0.3, '#120842'], [0.5, '#2a1f9e'], [0.66, '#6a26d0'], [0.8, '#d23cc8'], [0.92, '#ff6fc4'], [1, '#b8f6ff']]);
  const BUF = {};
  const buf = (k, T, n) => (BUF[k] && BUF[k].length === n ? BUF[k] : (BUF[k] = new T(n)));
  function lumaOf(d, n) { const L = buf('L', Float32Array, n); for (let i = 0, p = 0; i < n; i++, p += 4) L[i] = d[p] * 0.3 + d[p + 1] * 0.59 + d[p + 2] * 0.11; return L; }
  function neonFrame(ctx, W, H, t) {
    const img = ctx.getImageData(0, 0, W, H), d = img.data, n = W * H, L = lumaOf(d, n);
    const e = buf('E', Uint8ClampedArray, n * 4); e.fill(0); const edge = new ImageData(e, W, H);
    for (let y = 1; y < H - 1; y++) for (let x = 1; x < W - 1; x++) {
      const i = y * W + x, p = i * 4;
      const gx = L[i - W + 1] + 2 * L[i + 1] + L[i + W + 1] - L[i - W - 1] - 2 * L[i - 1] - L[i + W - 1];
      const gy = L[i + W - 1] + 2 * L[i + W] + L[i + W + 1] - L[i - W - 1] - 2 * L[i - W] - L[i - W + 1];
      const m = Math.min(255, (Math.abs(gx) + Math.abs(gy)) * 0.65), k = Math.min(255, Math.round(L[i] * 0.95)) * 3;
      d[p] = NEON_LUT[k] * 0.85 + d[p] * 0.15; d[p + 1] = NEON_LUT[k + 1] * 0.85 + d[p + 1] * 0.15; d[p + 2] = NEON_LUT[k + 2] * 0.85 + d[p + 2] * 0.15;
      if (m > 40) { const cyan = Math.abs(gx) > Math.abs(gy); e[p] = cyan ? 40 : 255; e[p + 1] = cyan ? 220 : 60; e[p + 2] = cyan ? 255 : 200; e[p + 3] = Math.min(255, (m - 40) * 2); }
    }
    ctx.putImageData(img, 0, 0);
    const ec = S.tmp; ec.width = W; ec.height = H; ec.getContext('2d').putImageData(edge, 0, 0);
    ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.globalCompositeOperation = 'lighter';
    ctx.filter = 'blur(' + Math.max(2, W / 220) + 'px)'; ctx.drawImage(ec, 0, 0);
    ctx.filter = 'none'; ctx.globalAlpha = 0.7; ctx.drawImage(ec, 0, 0); ctx.globalAlpha = 1;
    for (let i = 0; i < 26; i++) {
      const sx = ((i * 0.6180339) % 1) * W, sy = ((i * 0.7548776 + t * 0.00002 * (1 + i % 3)) % 1) * H;
      glow(ctx, { x: sx, y: sy }, W * (0.006 + (i % 4) * 0.004), i % 2 ? '255,60,200' : '60,200,255', 0.55);
    }
    ctx.restore();
  }
  function cartoonFrame(ctx, W, H) {
    const img = ctx.getImageData(0, 0, W, H), d = img.data, n = W * H, L = lumaOf(d, n);
    const q = v => Math.min(255, Math.round(v / 42) * 42 + 14); // 7 levels per channel, slightly lifted
    const out = buf('O', Uint8ClampedArray, d.length); out.fill(0);
    const th = 120, thick = 0;
    for (let y = 1; y < H - 1; y++) for (let x = 1; x < W - 1; x++) {
      const i = y * W + x, p = i * 4;
      const gx = L[i - W + 1] + 2 * L[i + 1] + L[i + W + 1] - L[i - W - 1] - 2 * L[i - 1] - L[i + W - 1];
      const gy = L[i + W - 1] + 2 * L[i + W] + L[i + W + 1] - L[i - W - 1] - 2 * L[i - W] - L[i - W + 1];
      if (Math.abs(gx) + Math.abs(gy) > th) {
        for (let oy = -thick; oy <= thick; oy++) for (let ox = -thick; ox <= thick; ox++) { const r = p + (oy * W + ox) * 4; out[r] = 28; out[r + 1] = 22; out[r + 2] = 40; out[r + 3] = 255; }
      } else if (!out[p + 3]) { out[p] = q(d[p]); out[p + 1] = q(d[p + 1]); out[p + 2] = q(d[p + 2]); out[p + 3] = 255; }
    }
    for (let p = 0; p < out.length; p += 4) if (!out[p + 3]) { out[p] = q(d[p]); out[p + 1] = q(d[p + 1]); out[p + 2] = q(d[p + 2]); out[p + 3] = 255; }
    ctx.putImageData(new ImageData(out, W, H), 0, 0);
  }
  /* ---------- entry point ---------- */
  const NEEDS_FACES = { cyborg: 1, rainbow: 1, bigmouth: 1, neon: 1, cartoon: 1 };
  // Draws the video crop (sx,sy,sw,sh) into ctx at W x H with effect `fx` on all faces.
  function render(ctx, video, faces, crop, W, H, t, fx) {
    const { sx, sy, sw, sh } = crop, VW = video.videoWidth, VH = video.videoHeight, kx = W / sw, ky = H / sh;
    // one copy of the camera frame at output size; the warps (many small triangles) read from it instead of the video
    const fr = S.frame || (S.frame = document.createElement('canvas'));
    if (fr.width !== W || fr.height !== H) { fr.width = W; fr.height = H; }
    fr.getContext('2d').drawImage(video, sx, sy, sw, sh, 0, 0, W, H);
    const drawFrame = (c, b) => {
      const x = Math.max(0, b.x), y = Math.max(0, b.y), w = Math.min(W, b.x + b.w) - x, h = Math.min(H, b.y + b.h) - y;
      if (w > 0 && h > 0) c.drawImage(fr, x, y, w, h, x, y, w, h);
    };
    const map = p => ({ x: (p.x * VW - sx) * kx, y: (p.y * VH - sy) * ky });
    const Fs = (NEEDS_FACES[fx] ? faces : []).filter(lm => lm && lm.length >= 478).map(lm => buildFace(lm, map));
    ctx.save();
    ctx.filter = fx === 'cartoon' ? 'blur(' + Math.max(1.5, W / 380) + 'px) saturate(1.7) contrast(1.05) brightness(1.15)' : fx === 'cyborg' ? 'contrast(1.08) saturate(.92)' : fx === 'neon' ? 'contrast(1.2)' : 'none';
    ctx.drawImage(fr, 0, 0);
    ctx.restore();
    if (fx === 'cyborg') for (const F of Fs) cyborgFace(ctx, F, t);
    else if (fx === 'rainbow') for (const F of Fs) rainbowFace(ctx, F, t, drawFrame, H);
    else if (fx === 'bigmouth') for (const F of Fs) bigMouthFace(ctx, F, drawFrame);
    else if (fx === 'cartoon') {
      for (const F of Fs) bigEyes(ctx, F, drawFrame, 0.6);
      if (Fs.length) { const tc = S.tmp; tc.width = W; tc.height = H; tc.getContext('2d').drawImage(ctx.canvas, 0, 0); ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.filter = 'blur(' + Math.max(1, W / 600) + 'px)'; ctx.drawImage(tc, 0, 0); ctx.restore(); }
      cartoonFrame(ctx, W, H); }
    else if (fx === 'neon') { neonFrame(ctx, W, H, t); for (const F of Fs) neonFace(ctx, F, t); }
  }
  function restart() { S.scan = 0; }
  window.PBFx = { restart, load, detect, track, fresh, warm, render, get ready() { return S.ready; }, get inWorker() { return !!S.worker; } };
})();
