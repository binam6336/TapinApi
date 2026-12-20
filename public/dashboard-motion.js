const allowTilt = window.matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');

for (const slot of document.querySelectorAll('.home-card-slot')) {
  const card = slot.firstElementChild;
  const reset = () => {
    card.style.removeProperty('--tilt-x');
    card.style.removeProperty('--tilt-y');
  };

  slot.addEventListener('pointermove', event => {
    if (!allowTilt.matches || event.pointerType === 'touch') return;

    const { left, top, width, height } = slot.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (event.clientX - left) / width));
    const y = Math.max(0, Math.min(1, (event.clientY - top) / height));
    card.style.setProperty('--tilt-x', `${(0.5 - y) * 5}deg`);
    card.style.setProperty('--tilt-y', `${(x - 0.5) * 6}deg`);
  });
  slot.addEventListener('pointerleave', reset);
  slot.addEventListener('pointercancel', reset);
  allowTilt.addEventListener('change', reset);
}
