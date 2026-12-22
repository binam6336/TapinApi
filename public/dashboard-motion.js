const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

for (const slot of document.querySelectorAll('.home-card-slot')) {
  const card = slot.firstElementChild;
  let tiltX = 0;
  let tiltY = 0;
  let targetX = 0;
  let targetY = 0;
  let frame = 0;
  let previousTime = null;

  function animate(time) {
    const elapsed = previousTime === null ? 16.7 : time - previousTime;
    const blend = 1 - Math.exp(-elapsed / 85);
    tiltX += (targetX - tiltX) * blend;
    tiltY += (targetY - tiltY) * blend;
    const settled = Math.abs(targetX - tiltX) < 0.02 && Math.abs(targetY - tiltY) < 0.02;
    if (settled) {
      tiltX = targetX;
      tiltY = targetY;
    }
    card.style.setProperty('--tilt-x', `${tiltX}deg`);
    card.style.setProperty('--tilt-y', `${tiltY}deg`);
    previousTime = settled ? null : time;
    frame = settled ? 0 : requestAnimationFrame(animate);
  }

  function moveTo(x, y) {
    targetX = x;
    targetY = y;
    if (!frame) frame = requestAnimationFrame(animate);
  }

  slot.addEventListener('pointermove', event => {
    if (reducedMotion.matches || event.pointerType === 'touch') return;

    const { left, top, width, height } = slot.getBoundingClientRect();
    const x = Math.max(0, Math.min(1, (event.clientX - left) / width));
    const y = Math.max(0, Math.min(1, (event.clientY - top) / height));
    moveTo((0.5 - y) * 5, (x - 0.5) * 6);
  });
  const settle = () => {
    if (!reducedMotion.matches) moveTo(0, 0);
  };
  slot.addEventListener('pointerleave', settle);
  slot.addEventListener('pointercancel', settle);
  reducedMotion.addEventListener('change', () => {
    cancelAnimationFrame(frame);
    frame = 0;
    previousTime = null;
    tiltX = tiltY = targetX = targetY = 0;
    card.style.removeProperty('--tilt-x');
    card.style.removeProperty('--tilt-y');
  });
}
