/* Minimal animated GIF encoder: median-cut palette (shared by all frames) + LZW. No dependencies. */
(function (root) {
  'use strict';
  function buildPalette(frames, maxColors) {
    const hist = new Uint32Array(32768);
    for (const f of frames) {
      const d = f.data;
      for (let i = 0; i < d.length; i += 8) { // every 2nd pixel is enough for the palette
        hist[((d[i] >> 3) << 10) | ((d[i + 1] >> 3) << 5) | (d[i + 2] >> 3)]++;
      }
    }
    const keys = [];
    for (let k = 0; k < 32768; k++) if (hist[k]) keys.push(k);
    const comp = (k, a) => a === 0 ? (k >> 10) & 31 : a === 1 ? (k >> 5) & 31 : k & 31;
    function stats(box) {
      let mn = [31, 31, 31], mx = [0, 0, 0], cnt = 0;
      for (let i = box.s; i < box.e; i++) {
        const k = keys[i];
        cnt += hist[k];
        for (let a = 0; a < 3; a++) { const v = comp(k, a); if (v < mn[a]) mn[a] = v; if (v > mx[a]) mx[a] = v; }
      }
      const r = [mx[0] - mn[0], mx[1] - mn[1], mx[2] - mn[2]];
      box.axis = r[0] >= r[1] && r[0] >= r[2] ? 0 : r[1] >= r[2] ? 1 : 2;
      box.range = r[box.axis];
      box.count = cnt;
      box.score = box.range * Math.sqrt(cnt);
      return box;
    }
    const boxes = [stats({ s: 0, e: keys.length })];
    while (boxes.length < maxColors) {
      let bi = -1, best = 0;
      for (let i = 0; i < boxes.length; i++) {
        const b = boxes[i];
        if (b.e - b.s > 1 && b.range > 0 && b.score > best) { best = b.score; bi = i; }
      }
      if (bi < 0) break;
      const b = boxes[bi], ax = b.axis;
      const seg = keys.slice(b.s, b.e).sort((x, y) => comp(x, ax) - comp(y, ax));
      for (let i = 0; i < seg.length; i++) keys[b.s + i] = seg[i];
      let half = b.count / 2, acc = 0, m = b.s;
      for (; m < b.e - 1; m++) { acc += hist[keys[m]]; if (acc >= half) break; }
      m = Math.max(b.s + 1, Math.min(b.e - 1, m + 1));
      boxes.splice(bi, 1, stats({ s: b.s, e: m }), stats({ s: m, e: b.e }));
    }
    const pal = [];
    for (const b of boxes) {
      let r = 0, g = 0, bl = 0, c = 0;
      for (let i = b.s; i < b.e; i++) {
        const k = keys[i], n = hist[k];
        r += (((k >> 10) & 31) * 8 + 4) * n; g += (((k >> 5) & 31) * 8 + 4) * n; bl += ((k & 31) * 8 + 4) * n; c += n;
      }
      pal.push([Math.round(r / c), Math.round(g / c), Math.round(bl / c)]);
    }
    if (!pal.length) pal.push([0, 0, 0]);
    return pal;
  }
  function indexFrame(f, pal, cache) {
    const d = f.data, n = d.length >> 2, out = new Uint8Array(n);
    for (let p = 0, i = 0; p < n; p++, i += 4) {
      const key = ((d[i] >> 3) << 10) | ((d[i + 1] >> 3) << 5) | (d[i + 2] >> 3);
      let idx = cache[key];
      if (idx < 0) {
        const r = (d[i] >> 3) * 8 + 4, g = (d[i + 1] >> 3) * 8 + 4, b = (d[i + 2] >> 3) * 8 + 4;
        let best = 1e9;
        for (let j = 0; j < pal.length; j++) {
          const dr = r - pal[j][0], dg = g - pal[j][1], db = b - pal[j][2];
          const dist = dr * dr * 3 + dg * dg * 4 + db * db * 2;
          if (dist < best) { best = dist; idx = j; }
        }
        cache[key] = idx;
      }
      out[p] = idx;
    }
    return out;
  }
  function lzw(indices, minCodeSize) {
    const out = [];
    const clear = 1 << minCodeSize, eoi = clear + 1;
    let codeSize = minCodeSize + 1, next = eoi + 1, dict = new Map();
    let cur = 0, curBits = 0;
    const emit = (code) => {
      cur |= code << curBits; curBits += codeSize;
      while (curBits >= 8) { out.push(cur & 255); cur >>>= 8; curBits -= 8; }
    };
    emit(clear);
    let prefix = indices[0];
    for (let i = 1; i < indices.length; i++) {
      const k = indices[i], key = prefix * 256 + k, hit = dict.get(key);
      if (hit !== undefined) { prefix = hit; continue; }
      emit(prefix);
      if (next < 4096) {
        if (next >= (1 << codeSize) && codeSize < 12) codeSize++;
        dict.set(key, next++);
      } else {
        emit(clear);
        dict = new Map(); codeSize = minCodeSize + 1; next = eoi + 1;
      }
      prefix = k;
    }
    emit(prefix);
    if (next >= (1 << codeSize) && codeSize < 12) codeSize++;
    emit(eoi);
    if (curBits > 0) out.push(cur & 255);
    return out;
  }
  // frames: ImageData[] of equal size; opts.order: indexes into frames (to reuse frames, e.g. boomerang);
  // opts.delay: ms per frame. Returns Promise<Uint8Array>.
  async function encode(frames, opts) {
    opts = opts || {};
    const w = frames[0].width, h = frames[0].height;
    const order = opts.order || frames.map((_, i) => i);
    const delay = Math.round((opts.delay || 80) / 10);
    const tick = () => new Promise(r => setTimeout(r, 0));
    const pal = buildPalette(frames, 256);
    const cache = new Int16Array(32768).fill(-1);
    const packed = [];
    for (let i = 0; i < frames.length; i++) {
      packed.push(lzw(indexFrame(frames[i], pal, cache), 8));
      if (opts.onProgress) opts.onProgress((i + 1) / frames.length);
      await tick();
    }
    const bytes = [];
    const u16 = v => bytes.push(v & 255, (v >> 8) & 255);
    for (const c of 'GIF89a') bytes.push(c.charCodeAt(0));
    u16(w); u16(h);
    bytes.push(0xF7, 0, 0); // global color table, 256 entries
    for (let i = 0; i < 256; i++) { const c = pal[i] || [0, 0, 0]; bytes.push(c[0], c[1], c[2]); }
    bytes.push(0x21, 0xFF, 11); for (const c of 'NETSCAPE2.0') bytes.push(c.charCodeAt(0));
    bytes.push(3, 1, 0, 0, 0); // loop forever
    for (const fi of order) {
      bytes.push(0x21, 0xF9, 4, 0x04, delay & 255, (delay >> 8) & 255, 0, 0);
      bytes.push(0x2C); u16(0); u16(0); u16(w); u16(h); bytes.push(0);
      bytes.push(8);
      const data = packed[fi];
      for (let i = 0; i < data.length; i += 255) {
        const n = Math.min(255, data.length - i);
        bytes.push(n);
        for (let j = 0; j < n; j++) bytes.push(data[i + j]);
      }
      bytes.push(0);
    }
    bytes.push(0x3B);
    return new Uint8Array(bytes);
  }
  root.GIFEnc = { encode };
})(typeof window !== 'undefined' ? window : globalThis);
