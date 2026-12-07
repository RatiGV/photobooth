document.addEventListener('click', e => {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  e.preventDefault();
  const text = b.dataset.copy, old = b.textContent;
  const done = () => { b.textContent = 'დაკოპირდა ✓'; setTimeout(() => { b.textContent = old; }, 1500); };
  if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => prompt('დააკოპირე:', text));
  else prompt('დააკოპირე:', text);
});
// Image uploads: show the chosen file right away in the small preview above the field (before saving).
// data: URL, not blob: - the site's Content-Security-Policy allows img-src data: only.
document.addEventListener('change', e => {
  const inp = e.target;
  if (!(inp instanceof HTMLInputElement) || inp.type !== 'file' || !/image/.test(inp.accept || '')) return;
  const f = inp.files && inp.files[0];
  if (!f) return;
  let img = null;
  for (let el = inp.previousElementSibling; el && !img; el = el.previousElementSibling) {
    if (el.tagName === 'LABEL' && el.htmlFor) break;
    if (el.matches('img.preview')) img = el;
  }
  if (!img) { img = document.createElement('img'); img.className = inp.dataset.big ? 'preview big' : 'preview'; img.alt = ''; inp.before(img); }
  const r = new FileReader();
  r.onload = () => { img.src = r.result; img.classList.remove('preview-new'); void img.offsetWidth; img.classList.add('preview-new'); };
  r.readAsDataURL(f);
});
// Live previews (canvases): flash an orange border that fades in 2 seconds whenever a field that changes them is edited.
(() => {
  const also = { start_bg_file: ['livePreview'], single_background_file: ['gifPreview'], single_overlay_file: ['gifPreview'] };
  const flash = el => { el.classList.remove('preview-new'); void el.offsetWidth; el.classList.add('preview-new'); };
  const onEdit = e => {
    const t = e.target;
    if (!(t instanceof HTMLInputElement || t instanceof HTMLSelectElement)) return;
    const card = t.closest('.card');
    const list = card ? [...card.querySelectorAll('canvas.single-preview')] : [];
    (also[t.id] || []).forEach(id => { const c = document.getElementById(id); if (c && !list.includes(c)) list.push(c); });
    // file fields redraw their canvas only after the file is read, so wait a moment for those
    setTimeout(() => list.forEach(flash), t.type === 'file' ? 150 : 0);
  };
  document.addEventListener('input', onEdit);
  document.addEventListener('change', e => { if (e.target.type === 'file' || e.target.type === 'checkbox' || e.target.tagName === 'SELECT') onEdit(e); });
})();
