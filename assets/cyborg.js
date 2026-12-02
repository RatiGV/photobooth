/* "Cyborg" AR filter: half chrome face with panel seams, neon circuits and a glowing cyber eye on every detected face.
   Face tracking: MediaPipe Face Landmarker (Apache-2.0), served from this site, runs on the device (works offline). */
(function () {
  'use strict';
  // Face outline from forehead (10) to chin (152) on the subject's left side, and the face midline.
  const OVAL = [10, 338, 297, 332, 284, 251, 389, 356, 454, 323, 361, 288, 397, 365, 379, 378, 400, 377, 152];
  const MID = [10, 151, 9, 8, 168, 6, 197, 195, 5, 4, 1, 19, 94, 2, 164, 0, 11, 12, 13, 14, 15, 16, 17, 18, 200, 199, 175, 152];
  // Panel seams and neon circuits in half-face coordinates: u = 0 midline .. 1 face edge, v = 0 forehead .. 1 chin
  const SEAMS = [
    [[0.03, 0.27], [0.4, 0.24], [0.75, 0.28], [1, 0.36]],
    [[0.32, 0.03], [0.36, 0.24]],
    [[0.74, 0.07], [0.76, 0.28]],
    [[0.12, 0.56], [0.45, 0.54], [0.72, 0.52], [1, 0.5]],
    [[0.5, 0.54], [0.43, 0.66], [0.43, 0.8]],
    [[0.06, 0.81], [0.43, 0.8], [0.8, 0.74], [0.97, 0.68]]
  ];
  const CIRCUITS = [
    { c: '#30e6ff', p: [[0.1, 0.63], [0.3, 0.63], [0.37, 0.71], [0.37, 0.93]] },
    { c: '#ff3cc7', p: [[0.6, 0.58], [0.6, 0.66], [0.8, 0.7], [0.93, 0.63]] },
    { c: '#30e6ff', p: [[0.84, 0.1], [0.87, 0.3], [0.98, 0.42]] },
    { c: '#ff3cc7', p: [[0.12, 0.14], [0.12, 0.21], [0.48, 0.19]] },
    { c: '#ff3cc7', p: [[0.2, 0.42], [0.2, 0.5], [0.33, 0.5]] }
  ];
  const S = { lm: null, ready: false, loading: null, tracks: [], scan: 0, tiles: null, tw: 0, cv: null };
  function load(base, model) {
    if (S.loading) return S.loading;
    S.loading = (async () => {
      const mp = await import(base + 'vision_bundle.js');
      const files = await mp.FilesetResolver.forVisionTasks(base + 'wasm');
      const opts = d => ({ baseOptions: { modelAssetPath: model, delegate: d }, runningMode: 'IMAGE', numFaces: 3, minFaceDetectionConfidence: 0.45, minFacePresenceConfidence: 0.45 });
      try { S.lm = await mp.FaceLandmarker.createFromOptions(files, opts('GPU')); } catch (e) { S.lm = await mp.FaceLandmarker.createFromOptions(files, opts('CPU')); }
      S.cv = document.createElement('canvas'); S.cv.width = S.cv.height = 256;
      S.ready = true;
    })();
    return S.loading;
  }
  /* The face model finds faces only when they fill a good part of its input, so group shots are handled by
     scanning one zoomed tile of the frame per call (new faces) and re-detecting each known face in its own crop. */
  function tilesFor(W, H) {
    const s = Math.round(Math.min(W, H) * 0.62), st = Math.round(s / 2), t = [{ x: 0, y: 0, w: W, h: H }];
    for (let y = 0; ; y += st) { const yy = Math.min(y, H - s); for (let x = 0; ; x += st) { const xx = Math.min(x, W - s); t.push({ x: xx, y: yy, w: s, h: s }); if (xx >= W - s) break; } if (yy >= H - s) break; }
    return t;
  }
  function runCrop(video, r) {
    const c = S.cv, k = 256 / Math.max(r.w, r.h), w = Math.round(r.w * k), h = Math.round(r.h * k);
    if (c.width !== w || c.height !== h) { c.width = w; c.height = h; }
    const x = c.getContext('2d', { willReadFrequently: false });
    x.drawImage(video, r.x, r.y, r.w, r.h, 0, 0, w, h);
    let res; try { res = S.lm.detect(c).faceLandmarks || []; } catch (e) { return []; }
    const VW = video.videoWidth, VH = video.videoHeight;
    return res.map(lm => lm.map(p => ({ x: (r.x + p.x * r.w) / VW, y: (r.y + p.y * r.h) / VH })));
  }
  function boxOf(lm, VW, VH) {
    let x0 = 1, y0 = 1, x1 = 0, y1 = 0;
    for (const p of lm) { if (p.x < x0) x0 = p.x; if (p.y < y0) y0 = p.y; if (p.x > x1) x1 = p.x; if (p.y > y1) y1 = p.y; }
    return { cx: (x0 + x1) / 2 * VW, cy: (y0 + y1) / 2 * VH, s: Math.max((x1 - x0) * VW, (y1 - y0) * VH) };
  }
  function detect(video) {
    if (!S.ready || !video.videoWidth) return [];
    const VW = video.videoWidth, VH = video.videoHeight;
    if (S.tw !== VW * 10000 + VH) { S.tiles = tilesFor(VW, VH); S.tw = VW * 10000 + VH; S.tracks = []; }
    const kept = [];
    for (const t of S.tracks) {
      const b = t.box, s = Math.min(Math.max(VW, VH), b.s * 2.1);
      const r = { x: Math.max(0, Math.min(VW - s, b.cx - s / 2)), y: Math.max(0, Math.min(VH - s, b.cy - s / 2)), w: Math.min(s, VW), h: Math.min(s, VH) };
      let best = null, bd = Infinity;
      for (const lm of runCrop(video, r)) { const nb = boxOf(lm, VW, VH), d = Math.hypot(nb.cx - b.cx, nb.cy - b.cy); if (d < bd) { bd = d; best = lm; } }
      if (best && bd < b.s * 0.8) {
        t.lm = t.lm ? best.map((p, i) => ({ x: t.lm[i].x * 0.35 + p.x * 0.65, y: t.lm[i].y * 0.35 + p.y * 0.65 })) : best;
        t.box = boxOf(t.lm, VW, VH); t.miss = 0;
      } else t.miss++;
      if (t.miss <= 4) kept.push(t);
    }
    S.tracks = kept;
    const tile = S.tiles[S.scan++ % S.tiles.length];
    for (const lm of runCrop(video, tile)) {
      const nb = boxOf(lm, VW, VH);
      if (S.tracks.length < 8 && !S.tracks.some(t => Math.hypot(t.box.cx - nb.cx, t.box.cy - nb.cy) < Math.max(t.box.s, nb.s) * 0.6)) S.tracks.push({ lm, box: nb, miss: 0 });
    }
    return S.tracks.filter(t => t.miss === 0).map(t => t.lm);
  }
  // Runs the scan over every tile at once (used before a capture when nothing is tracked yet).
  function warm(video) { if (!S.ready || !video.videoWidth) return; detect(video); const n = (S.tiles || []).length; for (let i = 1; i < n; i++) detect(video); }
  /* ---------- geometry ---------- */
  const lerp = (a, b, t) => ({ x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t });
  const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
  const add = (a, b, k) => ({ x: a.x + b.x * k, y: a.y + b.y * k });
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
    const edge = OVAL.map(P), mid = MID.map(P);
    const E = along(edge), Mf = along(mid);
    const uv = (u, v) => lerp(Mf(v), E(v), u);
    const top = P(10), chin = P(152), H = dist(top, chin) || 1;
    return { P, edge, mid, uv, top, chin, H, W: dist(P(234), P(454)) || H * 0.8, down: { x: (chin.x - top.x) / H, y: (chin.y - top.y) / H }, roll: Math.atan2(P(263).y - P(33).y, P(263).x - P(33).x) };
  }
  function pathOf(pts, close) {
    const p = new Path2D();
    pts.forEach((q, i) => i ? p.lineTo(q.x, q.y) : p.moveTo(q.x, q.y));
    if (close) p.closePath();
    return p;
  }
  function smoothPath(pts) {
    const p = new Path2D();
    p.moveTo(pts[0].x, pts[0].y);
    for (let i = 1; i < pts.length - 1; i++) { const m = lerp(pts[i], pts[i + 1], 0.5); p.quadraticCurveTo(pts[i].x, pts[i].y, m.x, m.y); }
    const l = pts[pts.length - 1]; p.lineTo(l.x, l.y);
    return p;
  }
  function bbox(pts, pad, W, H) {
    let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
    for (const q of pts) { x0 = Math.min(x0, q.x); y0 = Math.min(y0, q.y); x1 = Math.max(x1, q.x); y1 = Math.max(y1, q.y); }
    x0 = Math.max(0, Math.floor(x0 - pad)); y0 = Math.max(0, Math.floor(y0 - pad));
    x1 = Math.min(W, Math.ceil(x1 + pad)); y1 = Math.min(H, Math.ceil(y1 + pad));
    return { x: x0, y: y0, w: x1 - x0, h: y1 - y0 };
  }
  /* ---------- drawing ---------- */
  function chrome(ctx, path, box, F, drawRegion) {
    if (box.w <= 0 || box.h <= 0) return;
    ctx.save();
    ctx.clip(path);
    ctx.filter = 'grayscale(1) brightness(.82) contrast(1.55)';
    drawRegion(ctx, box);
    ctx.filter = 'none';
    ctx.globalCompositeOperation = 'multiply';
    ctx.fillStyle = 'rgb(150,163,198)'; ctx.fillRect(box.x, box.y, box.w, box.h);
    const g = ctx.createLinearGradient(F.top.x - F.W * 0.5, F.top.y, F.chin.x + F.W * 0.5, F.chin.y);
    [[0, 'rgba(255,255,255,.95)'], [0.12, 'rgba(20,22,36,.9)'], [0.27, 'rgba(250,252,255,.95)'], [0.4, 'rgba(70,78,104,.8)'], [0.52, 'rgba(14,14,26,.9)'], [0.66, 'rgba(235,242,255,.95)'], [0.8, 'rgba(36,38,60,.85)'], [1, 'rgba(240,244,255,.9)']].forEach(st => g.addColorStop(st[0], st[1]));
    ctx.globalCompositeOperation = 'overlay';
    ctx.fillStyle = g; ctx.fillRect(box.x, box.y, box.w, box.h);
    ctx.globalCompositeOperation = 'screen';
    for (const [u, v, col, r, al] of [[0.55, 0.3, '255,255,255', 0.16, 0.55], [0.3, 0.76, '255,255,255', 0.12, 0.35], [0.45, 0.66, '255,50,190', 0.4, 0.5], [0.8, 0.2, '40,220,255', 0.32, 0.45], [0.2, 0.95, '40,220,255', 0.3, 0.4]]) {
      const c = F.uv(u, v), rg = ctx.createRadialGradient(c.x, c.y, 0, c.x, c.y, F.W * r);
      rg.addColorStop(0, 'rgba(' + col + ',' + al + ')'); rg.addColorStop(1, 'rgba(' + col + ',0)');
      ctx.fillStyle = rg; ctx.fillRect(box.x, box.y, box.w, box.h);
    }
    ctx.restore();
  }
  function seams(ctx, F, lw) {
    ctx.save();
    ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    for (const s of SEAMS) {
      const p = smoothPath(s.map(([u, v]) => F.uv(u, v)));
      ctx.strokeStyle = 'rgba(12,12,22,.8)'; ctx.lineWidth = lw * 1.4; ctx.stroke(p);
      ctx.strokeStyle = 'rgba(255,255,255,.55)'; ctx.lineWidth = lw * 0.45; ctx.stroke(p);
    }
    const m = pathOf(F.mid);
    ctx.strokeStyle = 'rgba(10,10,20,.85)'; ctx.lineWidth = lw * 1.6; ctx.stroke(m);
    ctx.strokeStyle = 'rgba(255,255,255,.8)'; ctx.lineWidth = lw * 0.5; ctx.stroke(m);
    ctx.restore();
  }
  function neon(ctx, pts, color, F, t) {
    const p = pathOf(pts), lw = Math.max(1.5, F.W * 0.008);
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    ctx.shadowColor = color; ctx.shadowBlur = F.W * 0.04;
    ctx.strokeStyle = color; ctx.lineWidth = lw; ctx.stroke(p);
    ctx.setLineDash([F.W * 0.05, F.W * 0.22]); ctx.lineDashOffset = -t * F.W * 0.0004;
    ctx.strokeStyle = 'rgba(255,255,255,.9)'; ctx.lineWidth = lw * 0.7; ctx.stroke(p);
    ctx.setLineDash([]);
    ctx.fillStyle = color;
    for (const q of [pts[0], pts[pts.length - 1]]) { ctx.beginPath(); ctx.arc(q.x, q.y, lw * 1.6, 0, Math.PI * 2); ctx.fill(); }
    ctx.restore();
  }
  function cyberEye(ctx, F, t) {
    const P = F.P, ic = P(473);
    const ir = Math.max(dist(P(474), P(476)), dist(P(475), P(477)), F.W * 0.035) / 2;
    const c = lerp(P(362), P(263), 0.5), rx = dist(P(362), P(263)) * 0.8;
    ctx.save();
    ctx.beginPath(); ctx.ellipse(c.x, c.y, rx, rx * 0.62, F.roll, 0, Math.PI * 2);
    ctx.strokeStyle = 'rgba(10,10,20,.85)'; ctx.lineWidth = F.W * 0.014; ctx.stroke();
    ctx.globalCompositeOperation = 'lighter';
    ctx.shadowColor = '#30e6ff'; ctx.shadowBlur = F.W * 0.05;
    ctx.strokeStyle = 'rgba(80,230,255,.9)'; ctx.lineWidth = Math.max(1, F.W * 0.005); ctx.stroke();
    const pulse = 1 + 0.08 * Math.sin(t / 300);
    const g = ctx.createRadialGradient(ic.x, ic.y, 0, ic.x, ic.y, ir * 2.4 * pulse);
    g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(0.2, 'rgba(170,250,255,1)'); g.addColorStop(0.45, 'rgba(40,215,255,.85)'); g.addColorStop(1, 'rgba(40,110,255,0)');
    ctx.fillStyle = g; ctx.beginPath(); ctx.arc(ic.x, ic.y, ir * 2.4 * pulse, 0, Math.PI * 2); ctx.fill();
    ctx.strokeStyle = '#7ff3ff'; ctx.lineWidth = ir * 0.22; ctx.beginPath(); ctx.arc(ic.x, ic.y, ir * 1.05, 0, Math.PI * 2); ctx.stroke();
    ctx.globalCompositeOperation = 'source-over'; ctx.shadowBlur = 0;
    ctx.fillStyle = 'rgba(8,18,40,.92)'; ctx.beginPath(); ctx.arc(ic.x, ic.y, ir * 0.34, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(ic.x - ir * 0.12, ic.y - ir * 0.12, ir * 0.1, 0, Math.PI * 2); ctx.fill();
    ctx.restore();
  }
  function drawFace(ctx, lm, map, drawRegion, t, W, H) {
    if (!lm || lm.length < 478) return;
    const F = buildFace(lm, map);
    const half = F.edge.concat(F.mid.slice().reverse());
    // neck plate: from the chin down, about a third of the face wide, on the chrome side
    const nl = F.H * 0.48, c0 = F.uv(0, 1), sideV = { x: F.uv(1, 0.5).x - F.uv(0, 0.5).x, y: F.uv(1, 0.5).y - F.uv(0, 0.5).y };
    const sl = Math.hypot(sideV.x, sideV.y) || 1, side = { x: sideV.x / sl, y: sideV.y / sl };
    const top0 = add(c0, F.down, -F.H * 0.12), top1 = add(top0, side, F.W * 0.34);
    const neck = [top0, top1, add(add(top1, F.down, nl), side, -F.W * 0.04), add(c0, F.down, nl)];
    const halfPath = pathOf(half, true), neckPath = pathOf(neck, true);
    chrome(ctx, neckPath, bbox(neck, 4, W, H), F, drawRegion);
    chrome(ctx, halfPath, bbox(half, 4, W, H), F, drawRegion);
    ctx.save(); ctx.clip(halfPath); seams(ctx, F, Math.max(1.2, F.W * 0.007));
    for (const k of CIRCUITS) neon(ctx, k.p.map(([u, v]) => F.uv(u, v)), k.c, F, t);
    ctx.restore();
    ctx.save(); ctx.clip(neckPath);
    const a = add(c0, side, F.W * 0.1), b = add(c0, side, F.W * 0.22);
    neon(ctx, [a, add(a, F.down, nl)], '#30e6ff', F, t);
    neon(ctx, [b, add(b, F.down, nl * 0.35), add(add(b, F.down, nl * 0.5), side, F.W * 0.06), add(add(b, F.down, nl), side, F.W * 0.06)], '#ff3cc7', F, t);
    ctx.restore();
    cyberEye(ctx, F, t);
  }
  function grade(ctx, W, H) {
    ctx.save();
    ctx.globalCompositeOperation = 'soft-light';
    const g = ctx.createLinearGradient(0, 0, W, 0);
    g.addColorStop(0, 'rgba(255,40,170,.8)'); g.addColorStop(0.5, 'rgba(120,60,255,.35)'); g.addColorStop(1, 'rgba(30,220,255,.8)');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.globalCompositeOperation = 'multiply';
    const r = ctx.createRadialGradient(W / 2, H / 2, Math.min(W, H) * 0.35, W / 2, H / 2, Math.max(W, H) * 0.75);
    r.addColorStop(0, 'rgba(255,255,255,1)'); r.addColorStop(1, 'rgba(70,40,120,1)');
    ctx.fillStyle = r; ctx.fillRect(0, 0, W, H);
    ctx.restore();
  }
  // Draws video crop (sx,sy,sw,sh) into ctx at W x H with the cyborg effect on all faces.
  function render(ctx, video, faces, crop, W, H, t) {
    const { sx, sy, sw, sh } = crop, VW = video.videoWidth, VH = video.videoHeight, kx = W / sw, ky = H / sh;
    const drawRegion = (c, b) => c.drawImage(video, sx + b.x / kx, sy + b.y / ky, b.w / kx, b.h / ky, b.x, b.y, b.w, b.h);
    ctx.save();
    ctx.filter = 'contrast(1.12) saturate(1.2) brightness(.95)';
    ctx.drawImage(video, sx, sy, sw, sh, 0, 0, W, H);
    ctx.restore();
    grade(ctx, W, H);
    const map = p => ({ x: (p.x * VW - sx) * kx, y: (p.y * VH - sy) * ky });
    for (const lm of faces) drawFace(ctx, lm, map, drawRegion, t, W, H);
  }
  window.PBCyborg = { load, detect, warm, render, get ready() { return S.ready; } };
})();
