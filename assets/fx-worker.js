/* Face tracking model (MediaPipe Face Landmarker) in a background thread, so the booth screen never waits for it.
   Classic worker: the model's loader uses importScripts, which module workers don't have. */
let lm = null;
self.onmessage = async e => {
  const m = e.data;
  if (m.type === 'init') {
    try {
      const mp = await import(m.base + 'vision_bundle.js');
      const files = await mp.FilesetResolver.forVisionTasks(m.base + 'wasm');
      const opts = d => ({ baseOptions: { modelAssetPath: m.model, delegate: d }, runningMode: 'IMAGE', numFaces: 3, minFaceDetectionConfidence: 0.45, minFacePresenceConfidence: 0.45 });
      try { lm = await mp.FaceLandmarker.createFromOptions(files, Object.assign(opts('GPU'), { canvas: new OffscreenCanvas(1, 1) })); } catch (err) { lm = await mp.FaceLandmarker.createFromOptions(files, opts('CPU')); }
      self.postMessage({ type: 'ready' });
    } catch (err) { self.postMessage({ type: 'error', error: String((err && err.message) || err) }); }
  } else if (m.type === 'detect') {
    // one result list per image; each face = Float32Array [x0, y0, x1, y1, ...] in 0..1 of that image
    const out = [], transfer = [];
    for (const b of m.bitmaps) {
      let faces = [];
      try {
        faces = (lm.detect(b).faceLandmarks || []).map(l => { const a = new Float32Array(l.length * 2); l.forEach((p, i) => { a[i * 2] = p.x; a[i * 2 + 1] = p.y; }); transfer.push(a.buffer); return a; });
      } catch (err) { /* skip this image */ }
      b.close();
      out.push(faces);
    }
    self.postMessage({ type: 'result', id: m.id, out }, transfer);
  }
};
