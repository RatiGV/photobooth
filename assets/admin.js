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
  if (!(inp instanceof HTMLInputElement) || inp.type !== 'file' || !/image/.test(inp.accept || '') || inp.closest('.tpl-add')) return;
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
    (also[t.dataset.for || t.id] || []).forEach(id => { const c = document.getElementById(id); if (c && !list.includes(c)) list.push(c); });
    // file fields redraw their canvas only after the file is read, so wait a moment for those
    setTimeout(() => list.forEach(flash), t.type === 'file' ? 150 : 0);
  };
  document.addEventListener('input', onEdit);
  document.addEventListener('change', e => { if (e.target.type === 'file' || e.target.type === 'checkbox' || e.target.tagName === 'SELECT') onEdit(e); });
})();

// Image templates: the dropdown chooses the active image (preview updates at once, saved with "შენახვა");
// "add image" only adds files to the list.
const pbPreviewImg = inp => {
  for (let el = inp.previousElementSibling; el; el = el.previousElementSibling) {
    if (el.tagName === 'LABEL' && el.htmlFor) break;
    if (el.matches('img.preview')) return el;
  }
  return null;
};
document.addEventListener('change', e => {
  const t = e.target;
  if (t.matches && t.matches('select.tpl-select')) {
    const inp = document.getElementById(t.dataset.for), url = t.selectedOptions[0] ? t.selectedOptions[0].dataset.url || '' : '';
    if (!inp) return;
    let img = pbPreviewImg(inp);
    if (url) {
      if (!img) { img = document.createElement('img'); img.className = inp.dataset.big ? 'preview big' : 'preview'; img.alt = ''; inp.before(img); }
      img.hidden = false; img.src = url;
      img.classList.remove('preview-new'); void img.offsetWidth; img.classList.add('preview-new');
    } else if (img) img.hidden = true;
    inp.dispatchEvent(new CustomEvent('pb:asset', { detail: url }));
  } else if (t.matches && t.matches('.tpl-add input[type=file]')) {
    const note = t.closest('.tpl-row').nextElementSibling, n = t.files.length;
    if (note && note.classList.contains('tpl-note')) {
      note.dataset.orig = note.dataset.orig || note.textContent;
      note.textContent = n ? '＋ ' + n + ' სურათი დაემატება შენახვისას: ' + [...t.files].map(f => f.name).join(', ') : note.dataset.orig;
    }
  } else if (t.matches && t.matches('input[type=file]') && !t.closest('.tpl-add')) {
    // a new main upload replaces the active image: show that in the dropdown
    const sel = document.getElementById('tpl_' + t.id);
    if (sel && t.files.length) {
      let o = sel.querySelector('option[value="new"]');
      if (!o) { o = document.createElement('option'); o.value = 'new'; sel.appendChild(o); }
      o.textContent = 'ახალი: ' + t.files[0].name + ' (შეინახება)'; o.dataset.url = '';
      sel.value = 'new';
    }
  }
});

// Photos page: confirm per action, count ticked items, tick all
(() => {
  const f = document.getElementById('photosForm');
  if (!f) return;
  const boxes = () => [...f.querySelectorAll('input[name="ids[]"]')];
  const count = () => { document.getElementById('selCount').textContent = 'მონიშნულია: ' + boxes().filter(b => b.checked).length; };
  f.addEventListener('change', count);
  document.getElementById('selAll').addEventListener('click', () => { const all = boxes().every(b => b.checked); boxes().forEach(b => { b.checked = !all; }); count(); });
  f.addEventListener('submit', e => {
    const b = e.submitter;
    if (!boxes().some(x => x.checked)) { e.preventDefault(); alert('ჯერ მონიშნე ფოტოები'); return; }
    if (b && b.dataset.confirm && !confirm(b.dataset.confirm)) e.preventDefault();
  });
})();
