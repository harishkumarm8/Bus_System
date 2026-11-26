(() => {
  const root = document.documentElement;
  const key = 'bus-theme';
  const themes = ['light', 'dark', 'ultra-dark'];
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const WAVE_MS = 620;
  const WAVE_POINTS = 80;
  const WAVE_STEPS = 8;
  let flooding = false;

  function restoreTheme() {
    try {
      const saved = localStorage.getItem(key);
      root.dataset.theme = themes.includes(saved) ? saved : 'light';
    } catch {
      if (!themes.includes(root.dataset.theme)) root.dataset.theme = 'light';
    }
  }

  function nextTheme(current) {
    const index = themes.indexOf(current);
    return themes[(index + 1) % themes.length];
  }

  function updateButton(button) {
    const current = themes.includes(root.dataset.theme) ? root.dataset.theme : 'light';
    const labels = {
      light: 'Switch to purple dark mode',
      dark: 'Switch to ultra dark mode',
      'ultra-dark': 'Switch to light mode',
    };
    button.title = labels[current];
    button.setAttribute('aria-label', button.title);
    button.setAttribute('aria-pressed', String(current !== 'light'));
  }

  function applyTheme(theme, button) {
    root.dataset.theme = theme;
    try {
      localStorage.setItem(key, theme);
    } catch {
      // The current page still supports switching when storage is unavailable.
    }
    updateButton(button);
  }

  // Organic polygon clip that grows from the button: the incoming theme is
  // revealed behind this boundary while the outgoing theme stays visible
  // ahead of it, so the real page content never disappears.
  function waveKeyframes(button, theme) {
    const rect = button.getBoundingClientRect();
    const cx = rect.left + rect.width / 2;
    const cy = rect.top + rect.height / 2;
    const reach = Math.hypot(
      Math.max(cx, window.innerWidth - cx),
      Math.max(cy, window.innerHeight - cy)
    ) * 1.10 + 28;
    const tint = theme === 'light' ? '255 255 255' : '108 63 166';
    const frames = [];

    for (let step = 0; step <= WAVE_STEPS; step++) {
      const progress = step / WAVE_STEPS;
      const spread = 1 - Math.pow(1 - progress, 3);
      const radius = reach * spread;
      const phase = progress * Math.PI * 2.2;
      const wobble = 0.085 * (1 - spread * 0.82);
      const points = [];

      for (let i = 0; i < WAVE_POINTS; i++) {
        const angle = (i / WAVE_POINTS) * Math.PI * 2;
        const r = radius * (1 + wobble * (
          0.55 * Math.sin(3 * angle + phase) +
          0.30 * Math.sin(5 * angle - phase * 1.3) +
          0.15 * Math.sin(8 * angle + phase * 0.7)
        ));
        points.push(`${(cx + r * Math.cos(angle)).toFixed(1)}px ${(cy + r * Math.sin(angle)).toFixed(1)}px`);
      }

      const rim = (0.38 * (1 - spread * 0.65)).toFixed(2);
      const glow = (0.45 * (1 - spread * 0.5)).toFixed(2);
      frames.push({
        clipPath: `polygon(${points.join(',')})`,
        filter: `drop-shadow(0 0 1.5px rgb(255 255 255 / ${rim})) drop-shadow(0 0 14px rgb(${tint} / ${glow}))`
      });
    }

    return { frames, cx, cy };
  }

  function startWave(button, theme) {
    if (flooding) return;
    if (!document.startViewTransition || reduceMotion.matches || document.hidden) {
      applyTheme(theme, button);
      return;
    }

    flooding = true;
    const { frames, cx, cy } = waveKeyframes(button, theme);
    root.style.setProperty('--wave-x', `${cx}px`);
    root.style.setProperty('--wave-y', `${cy}px`);

    // Both snapshots must be captured at the same scroll offset, otherwise
    // the incoming theme slides relative to the outgoing one and the wave
    // shows a ghosted seam. Pin the offset before the first capture and again
    // between the two captures (the update callback runs in between).
    const scrollX = window.scrollX;
    const scrollY = window.scrollY;
    const pinScroll = () => {
      window.scrollTo({ left: scrollX, top: scrollY, behavior: 'instant' });
    };
    pinScroll();

    let transition;
    let waveAnimation = null;
    try {
      transition = document.startViewTransition(() => {
        pinScroll();
        applyTheme(theme, button);
      });
    } catch {
      cleanup();
      applyTheme(theme, button);
      return;
    }

    transition.ready.then(() => {
      waveAnimation = root.animate(frames, {
        duration: WAVE_MS,
        easing: 'linear',
        fill: 'both',
        pseudoElement: '::view-transition-new(root)'
      });
    }).catch(() => {});

    transition.finished.then(cleanup, cleanup);

    function cleanup() {
      flooding = false;
      // The pseudo-element is gone once the transition finishes; drop the
      // finished animation too so repeated switches cannot accumulate them.
      if (waveAnimation) {
        waveAnimation.cancel();
        waveAnimation = null;
      }
      root.style.removeProperty('--wave-x');
      root.style.removeProperty('--wave-y');
    }
  }

  restoreTheme();
  if (root.classList.contains('cinematic-intro') && reduceMotion.matches) {
    root.classList.remove('cinematic-intro');
    root.classList.add('cinematic-done');
  }
  document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('theme-toggle');
    if (!button) return;
    updateButton(button);
    button.addEventListener('click', () => {
      if (flooding) return;
      startWave(button, nextTheme(root.dataset.theme));
    });
    window.addEventListener('pageshow', event => {
      if (event.persisted) {
        restoreTheme();
        updateButton(button);
      }
    });
  });
})();
