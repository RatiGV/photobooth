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
  if (!img) { img = document.createElement('img'); img.className = 'preview'; img.alt = ''; inp.before(img); }
  const r = new FileReader();
  r.onload = () => { img.src = r.result; img.classList.remove('preview-new'); void img.offsetWidth; img.classList.add('preview-new'); };
  r.readAsDataURL(f);
});
