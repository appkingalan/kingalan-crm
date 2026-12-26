// Phân tích từng sàn: bấm ô số để bật / tắt đường trên biểu đồ (nhớ lựa chọn trên máy), chuyển thẻ Phân tích GMV.
document.addEventListener('DOMContentLoaded', () => {
  const box = document.querySelector('[data-pts]');
  const canvas = document.getElementById('pts-main');
  if (box && canvas) {
    const cards = [...box.querySelectorAll('[data-pts-card]')];
    const chosen = () => cards.filter((c) => c.getAttribute('aria-pressed') === 'true').map((c) => c.dataset.ptsCard);
    const draw = () => {
      const on = chosen();
      box.querySelectorAll('[data-pts-legend] [data-k]').forEach((l) => { l.hidden = !on.includes(l.dataset.k); });
      const chart = canvas._kc;
      if (!chart) return;
      chart.data.datasets.forEach((d, i) => chart.setDatasetVisibility(i, on.includes(d.kaKey)));
      chart.update();
    };
    const set = (keys) => cards.forEach((c) => c.setAttribute('aria-pressed', String(keys.includes(c.dataset.ptsCard))));
    try {
      const saved = (localStorage.getItem('pts-cards') || '').split(',').filter((k) => cards.some((c) => c.dataset.ptsCard === k));
      if (saved.length) set(saved);
    } catch (e) { /* trình duyệt chặn lưu: dùng mặc định */ }
    cards.forEach((c) => c.addEventListener('click', () => {
      const on = chosen(), k = c.dataset.ptsCard;
      if (on.length === 1 && on[0] === k) return; // luôn còn ít nhất 1 đường
      set(on.includes(k) ? on.filter((x) => x !== k) : [...on, k]);
      try { localStorage.setItem('pts-cards', chosen().join(',')); } catch (e) { /* bỏ qua */ }
      draw();
    }));
    draw();
  }
  document.querySelectorAll('[data-pts-tabs]').forEach((t) => t.querySelectorAll('.bh-tabs button').forEach((b) => b.addEventListener('click', () => {
    t.querySelectorAll('.bh-tabs button').forEach((x) => x.classList.toggle('on', x === b));
    t.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== b.dataset.tab; });
  })));
});
