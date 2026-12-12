document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('.agpt');
  if (!root) return;
  const all = root.querySelector('#agpt-all');
  const items = [...root.querySelectorAll('input[name="ids[]"]')];
  const refresh = () => {
    const n = items.filter(item => item.checked).length;
    all.indeterminate = n > 0 && n < items.length;
    all.checked = n > 0 && n === items.length;
    root.querySelectorAll('button[name="state"]').forEach(b => b.disabled = !n);
  };
  items.forEach(item => item.addEventListener('change', refresh));
  all.addEventListener('change', () => {
    items.forEach(item => item.checked = all.checked);
    refresh();
  });
  refresh();
  root.addEventListener('click', async event => {
    const t = event.target;
    if (t.dataset.open) document.getElementById(t.dataset.open).showModal();
    if (t.hasAttribute('data-close')) t.closest('dialog').close();
    if (t.id === 'agpt-copy') {
      const input = t.previousElementSibling;
      input.select();
      try {
        await navigator.clipboard.writeText(input.value);
        t.textContent = t.dataset.success;
      } catch { input.focus(); input.select(); }
    }
  });
});
