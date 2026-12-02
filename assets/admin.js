document.addEventListener('click', e => {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  e.preventDefault();
  const text = b.dataset.copy, old = b.textContent;
  const done = () => { b.textContent = 'დაკოპირდა ✓'; setTimeout(() => { b.textContent = old; }, 1500); };
  if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => prompt('დააკოპირე:', text));
  else prompt('დააკოპირე:', text);
});
