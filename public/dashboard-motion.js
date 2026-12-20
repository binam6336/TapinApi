const allowTilt = window.matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');

for (const card of document.querySelectorAll('.home-card')) {
  const reset = () => {
    card.style.removeProperty('--tilt-x');
    card.style.removeProperty('--tilt-y');
  };

  card.addEventListener('pointermove', event => {
    if (!allowTilt.matches || event.pointerType === 'touch') return;

    const { left, top, width, height } = card.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (event.clientX - left) / width));
    const y = Math.max(0, Math.min(1, (event.clientY - top) / height));
    card.style.setProperty('--tilt-x', `${(0.5 - y) * 5}deg`);
    card.style.setProperty('--tilt-y', `${(x - 0.5) * 6}deg`);
  });
  card.addEventListener('pointerleave', reset);
  card.addEventListener('pointercancel', reset);
  allowTilt.addEventListener('change', reset);
}
