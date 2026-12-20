const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

for (const slot of document.querySelectorAll('.home-card-slot')) {
  const card = slot.firstElementChild;
  const reset = () => {
    slot.removeAttribute('data-pointer-tilt');
    card.style.removeProperty('--tilt-x');
    card.style.removeProperty('--tilt-y');
  };

  slot.addEventListener('pointermove', event => {
    if (reducedMotion.matches || event.pointerType !== 'mouse') return;

    const { left, top, width, height } = slot.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (event.clientX - left) / width));
    const y = Math.max(0, Math.min(1, (event.clientY - top) / height));
    card.style.setProperty('--tilt-x', `${(0.5 - y) * 9}deg`);
    card.style.setProperty('--tilt-y', `${(x - 0.5) * 10}deg`);
    slot.setAttribute('data-pointer-tilt', '');
  });
  slot.addEventListener('pointerleave', reset);
  slot.addEventListener('pointercancel', reset);
  reducedMotion.addEventListener('change', reset);
}
