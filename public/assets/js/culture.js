// Văn hóa công ty: bấm mẫu lời chúc để điền vào ô.
document.querySelectorAll('[data-cul-fill]').forEach((b) => b.addEventListener('click', () => {
  const t = b.closest('form').querySelector('textarea');
  t.value = b.dataset.culFill;
  t.focus();
}));
