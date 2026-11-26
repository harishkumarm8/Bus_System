(() => {
  'use strict';
  if (!document.body || (!document.body.classList.contains('auth-shell') && !document.body.classList.contains('app-shell'))) return;
  if (window.__busLoginWaveMounted) return;
  window.__busLoginWaveMounted = true;

  let canvas = document.getElementById('login-wave-canvas');
  if (!canvas) {
    canvas = document.createElement('canvas');
    canvas.id = 'login-wave-canvas';
    canvas.className = 'login-wave-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.prepend(canvas);
  }

  const ctx = canvas.getContext('2d', { alpha: true });
  if (!ctx) return;

  const root = document.documentElement;
  const isInternalPage = document.body.classList.contains('app-shell');
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const mobileMedia = window.matchMedia('(max-width: 767px)');

  const WAVE_STORAGE_KEY = 'bus-wave-enabled';
  const HOLD_MS = 520;
  const MOVE_TOLERANCE_PX = 10;

  function readWaveEnabled() {
    try {
      return localStorage.getItem(WAVE_STORAGE_KEY) !== '0';
    } catch {
      return true;
    }
  }

  let waveEnabled = readWaveEnabled();
  root.dataset.wave = waveEnabled ? 'on' : 'off';

  const THEMES = {
    light: {
      composite: 'source-over',
      lineCore: [101, 25, 111],
      lineMid: [124, 58, 237],
      lineOuter: [168, 85, 247],
      linkColor: [139, 92, 246],
      nodeCore: [101, 25, 111],
      nodeGlow: [168, 85, 247],
      bokehColor: [147, 51, 234],
      lineAlpha: isInternalPage ? 0.42 : 0.56,
      particleAlpha: isInternalPage ? 0.72 : 0.88,
      bokehAlpha: isInternalPage ? 0.1 : 0.14,
    },
    dark: {
      composite: 'screen',
      lineCore: [248, 232, 255],
      lineMid: [192, 132, 252],
      lineOuter: [147, 51, 234],
      linkColor: [216, 180, 254],
      nodeCore: [255, 248, 255],
      nodeGlow: [192, 132, 252],
      bokehColor: [168, 85, 247],
      lineAlpha: isInternalPage ? 0.58 : 0.78,
      particleAlpha: isInternalPage ? 0.78 : 0.96,
      bokehAlpha: isInternalPage ? 0.14 : 0.2,
    },
    'ultra-dark': {
      composite: 'screen',
      lineCore: [237, 233, 254],
      lineMid: [167, 139, 250],
      lineOuter: [124, 58, 237],
      linkColor: [192, 132, 252],
      nodeCore: [245, 241, 250],
      nodeGlow: [167, 139, 250],
      bokehColor: [139, 92, 246],
      lineAlpha: isInternalPage ? 0.54 : 0.7,
      particleAlpha: isInternalPage ? 0.74 : 0.92,
      bokehAlpha: isInternalPage ? 0.12 : 0.16,
    },
  };

  function getThemeKey() {
    const key = root.dataset.theme;
    return THEMES[key] ? key : 'light';
  }

  function clonePalette(p) {
    return {
      composite: p.composite,
      lineCore: p.lineCore.slice(),
      lineMid: p.lineMid.slice(),
      lineOuter: p.lineOuter.slice(),
      linkColor: p.linkColor.slice(),
      nodeCore: p.nodeCore.slice(),
      nodeGlow: p.nodeGlow.slice(),
      bokehColor: p.bokehColor.slice(),
      lineAlpha: p.lineAlpha,
      particleAlpha: p.particleAlpha,
      bokehAlpha: p.bokehAlpha,
    };
  }

  let targetPalette = THEMES[getThemeKey()];
  let activePalette = clonePalette(targetPalette);
  let themeLerp = 1;

  // Offscreen soft radial glow sprite cache rebuilt cleanly when theme changes.
  const SPRITE_SIZE = 64;
  const glowCanvas = document.createElement('canvas');
  glowCanvas.width = SPRITE_SIZE;
  glowCanvas.height = SPRITE_SIZE;
  const glowCtx = glowCanvas.getContext('2d');
  const bokehCanvas = document.createElement('canvas');
  bokehCanvas.width = SPRITE_SIZE;
  bokehCanvas.height = SPRITE_SIZE;
  const bokehCtx = bokehCanvas.getContext('2d');

  function rebuildSprites() {
    if (glowCtx) {
      glowCtx.clearRect(0, 0, SPRITE_SIZE, SPRITE_SIZE);
      const half = SPRITE_SIZE / 2;
      const g = glowCtx.createRadialGradient(half, half, 0, half, half, half);
      const [r, gr, b] = activePalette.nodeGlow.map(Math.round);
      const [cr, cg, cb] = activePalette.nodeCore.map(Math.round);
      g.addColorStop(0, `rgba(${cr}, ${cg}, ${cb}, 1)`);
      g.addColorStop(0.22, `rgba(${r}, ${gr}, ${b}, 0.72)`);
      g.addColorStop(0.55, `rgba(${r}, ${gr}, ${b}, 0.18)`);
      g.addColorStop(1, `rgba(${r}, ${gr}, ${b}, 0)`);
      glowCtx.fillStyle = g;
      glowCtx.fillRect(0, 0, SPRITE_SIZE, SPRITE_SIZE);
    }
    if (bokehCtx) {
      bokehCtx.clearRect(0, 0, SPRITE_SIZE, SPRITE_SIZE);
      const half = SPRITE_SIZE / 2;
      const g = bokehCtx.createRadialGradient(half, half, 0, half, half, half);
      const [r, gr, b] = activePalette.bokehColor.map(Math.round);
      g.addColorStop(0, `rgba(${r}, ${gr}, ${b}, 0.48)`);
      g.addColorStop(0.6, `rgba(${r}, ${gr}, ${b}, 0.24)`);
      g.addColorStop(0.85, `rgba(${r}, ${gr}, ${b}, 0.08)`);
      g.addColorStop(1, `rgba(${r}, ${gr}, ${b}, 0)`);
      bokehCtx.fillStyle = g;
      bokehCtx.fillRect(0, 0, SPRITE_SIZE, SPRITE_SIZE);
    }
  }

  function lerpChannel(cur, tgt, factor) {
    for (let i = 0; i < 3; i++) cur[i] += (tgt[i] - cur[i]) * factor;
  }

  function stepPalette(dt) {
    if (themeLerp >= 1) return;
    const factor = Math.min(1, dt * 6.5);
    lerpChannel(activePalette.lineCore, targetPalette.lineCore, factor);
    lerpChannel(activePalette.lineMid, targetPalette.lineMid, factor);
    lerpChannel(activePalette.lineOuter, targetPalette.lineOuter, factor);
    lerpChannel(activePalette.linkColor, targetPalette.linkColor, factor);
    lerpChannel(activePalette.nodeCore, targetPalette.nodeCore, factor);
    lerpChannel(activePalette.nodeGlow, targetPalette.nodeGlow, factor);
    lerpChannel(activePalette.bokehColor, targetPalette.bokehColor, factor);
    activePalette.lineAlpha += (targetPalette.lineAlpha - activePalette.lineAlpha) * factor;
    activePalette.particleAlpha += (targetPalette.particleAlpha - activePalette.particleAlpha) * factor;
    activePalette.bokehAlpha += (targetPalette.bokehAlpha - activePalette.bokehAlpha) * factor;
    activePalette.composite = targetPalette.composite;
    themeLerp += dt * 2.4;
    if (themeLerp >= 1) {
      activePalette = clonePalette(targetPalette);
      themeLerp = 1;
    }
    rebuildSprites();
  }

  function rgb(arr, alpha) {
    return `rgba(${arr[0] | 0}, ${arr[1] | 0}, ${arr[2] | 0}, ${alpha.toFixed(3)})`;
  }

  // Deterministic pseudo-random helper so layout is cohesive across loads.
  let seed = 133791;
  function rand() {
    seed = (seed * 1664525 + 1013904223) >>> 0;
    return seed / 4294967296;
  }

  let width = 0;
  let height = 0;
  let dpr = 1;
  let isMobile = mobileMedia.matches;
  let sampleCount = 88;
  const pxBuf = new Float32Array(128);
  const pyBuf = new Float32Array(128);

  const speedScale = isInternalPage ? 0.45 : 1;
  const interactStrength = isInternalPage ? 0.45 : 1;

  // Smoothed cursor force field (drives wave deflection, particle drift, and subtle lighting—renders NO cursor visual).
  const pointer = {
    tx: -9999,
    ty: -9999,
    x: -9999,
    y: -9999,
    vx: 0,
    vy: 0,
    power: 0,
    targetPower: 0,
    active: false,
  };

  let ribbons = [];
  let streamParticles = [];
  let bokehParticles = [];
  const linkCandidates = [];

  function buildScene() {
    seed = 20261126;
    isMobile = mobileMedia.matches;
    sampleCount = isMobile ? 54 : 90;
    const strandScale = isInternalPage ? 0.72 : 1;

    ribbons = [
      {
        id: 'upper',
        strands: Math.max(5, Math.round((isMobile ? 10 : 16) * strandScale)),
        x0: -0.08, y0: isMobile ? 0.24 : 0.34,
        x1: 0.20,  y1: isMobile ? 0.14 : 0.14,
        x2: 0.62,  y2: isMobile ? 0.22 : 0.27,
        x3: 1.08,  y3: isMobile ? 0.12 : 0.12,
        ampStart: isMobile ? 54 : 92,
        ampEnd: isMobile ? 38 : 66,
        twistFreq: 2.35,
        twistPhase: 0.7,
        waveFreq: 3.6,
        speed: 0.42 * speedScale,
        alphaScale: 0.92,
      },
      {
        id: 'lower',
        strands: Math.max(7, Math.round((isMobile ? 13 : 20) * strandScale)),
        x0: -0.08, y0: isMobile ? 0.72 : 0.78,
        x1: 0.34,  y1: isMobile ? 0.92 : 0.98,
        x2: 0.74,  y2: isMobile ? 0.74 : 0.70,
        x3: 1.08,  y3: isMobile ? 0.86 : 0.84,
        ampStart: isMobile ? 62 : 112,
        ampEnd: isMobile ? 74 : 128,
        twistFreq: 2.75,
        twistPhase: 1.85,
        waveFreq: 4.1,
        speed: 0.36 * speedScale,
        alphaScale: 1.0,
      },
      {
        id: 'counter',
        strands: Math.max(4, Math.round((isMobile ? 5 : 8) * strandScale)),
        x0: 0.18,  y0: isMobile ? 0.94 : 1.03,
        x1: 0.56,  y1: isMobile ? 0.78 : 0.76,
        x2: 0.84,  y2: isMobile ? 0.56 : 0.52,
        x3: 1.08,  y3: isMobile ? 0.36 : 0.34,
        ampStart: isMobile ? 34 : 58,
        ampEnd: isMobile ? 48 : 82,
        twistFreq: 2.1,
        twistPhase: 2.8,
        waveFreq: 3.1,
        speed: -0.32 * speedScale,
        alphaScale: 0.72,
      },
    ];

    const baseStreamCount = isMobile ? 74 : 132;
    const streamCount = isInternalPage ? Math.round(baseStreamCount * 0.6) : baseStreamCount;
    streamParticles = [];
    for (let i = 0; i < streamCount; i++) {
      const rIdx = i % 10 < 5 ? 1 : (i % 10 < 9 ? 0 : 2);
      const ribbon = ribbons[rIdx];
      streamParticles.push({
        ribbonIdx: rIdx,
        strand: Math.floor(rand() * ribbon.strands),
        u: rand(),
        speed: (0.014 + rand() * 0.022) * speedScale * (rIdx === 2 ? -1 : 1),
        size: 0.85 + rand() * 1.45,
        beacon: rand() > 0.78,
        phase: rand() * Math.PI * 2,
        pulseSpeed: (1.4 + rand() * 2.2) * (isInternalPage ? 0.6 : 1),
        ox: 0,
        oy: 0,
        ovx: 0,
        ovy: 0,
        px: 0,
        py: 0,
        glowBoost: 0,
      });
    }

    const baseBokehCount = isMobile ? 14 : 24;
    const bokehCount = isInternalPage ? Math.round(baseBokehCount * 0.65) : baseBokehCount;
    bokehParticles = [];
    for (let i = 0; i < bokehCount; i++) {
      const depth = 0.25 + rand() * 0.75;
      bokehParticles.push({
        nx: rand(),
        ny: rand(),
        vx: (rand() - 0.5) * 0.008 * depth * speedScale,
        vy: (rand() - 0.5) * 0.006 * depth * speedScale,
        r: (isMobile ? 6 : 8) + rand() * (isMobile ? 12 : 20) * (1 - depth * 0.35),
        alpha: 0.28 + rand() * 0.55,
        depth,
        phase: rand() * Math.PI * 2,
        ox: 0,
        oy: 0,
      });
    }
  }

  function cubicBezier(p0, p1, p2, p3, u) {
    const inv = 1 - u;
    const inv2 = inv * inv;
    const u2 = u * u;
    return inv2 * inv * p0 + 3 * inv2 * u * p1 + 3 * inv * u2 * p2 + u2 * u * p3;
  }

  function cubicTangent(p0, p1, p2, p3, u) {
    const inv = 1 - u;
    return 3 * inv * inv * (p1 - p0) + 6 * inv * u * (p2 - p1) + 3 * u * u * (p3 - p2);
  }

  function applyWavePointerInfluence(x, y, nx, ny, t, sFrac) {
    if (pointer.power <= 0.005) return [x, y, 0];
    const dx = x - pointer.x;
    const dy = y - pointer.y;
    const radius = isMobile ? 145 : 205;
    const d2 = dx * dx + dy * dy;
    if (d2 >= radius * radius * 4) return [x, y, 0];

    const d = Math.sqrt(d2) || 1;
    const falloff = Math.exp(-d2 / (2 * radius * radius * 0.46)) * pointer.power * interactStrength;
    const ux = dx / d;
    const uy = dy / d;
    const harmonic = Math.sin(d * 0.036 - t * 2.6 + sFrac * 1.1) * 9;
    const push = (19 + harmonic) * falloff;
    const dxOut = (ux * 0.45 + nx * 0.55) * push + pointer.vx * 0.32 * falloff;
    const dyOut = (uy * 0.45 + ny * 0.55) * push + pointer.vy * 0.32 * falloff;
    return [x + dxOut, y + dyOut, falloff];
  }

  function sampleStrand(ribbon, strandIdx, u, t, out) {
    const baseX = cubicBezier(ribbon.x0 * width, ribbon.x1 * width, ribbon.x2 * width, ribbon.x3 * width, u);
    const baseY = cubicBezier(ribbon.y0 * height, ribbon.y1 * height, ribbon.y2 * height, ribbon.y3 * height, u);

    const tx = cubicTangent(ribbon.x0 * width, ribbon.x1 * width, ribbon.x2 * width, ribbon.x3 * width, u);
    const ty = cubicTangent(ribbon.y0 * height, ribbon.y1 * height, ribbon.y2 * height, ribbon.y3 * height, u);
    const tLen = Math.hypot(tx, ty) || 1;
    const nx = -ty / tLen;
    const ny = tx / tLen;

    const sFrac = ribbon.strands > 1 ? (strandIdx / (ribbon.strands - 1)) * 2 - 1 : 0;
    const amp = ribbon.ampStart + (ribbon.ampEnd - ribbon.ampStart) * u;

    // Cohesive multi-harmonic envelope pinch creating glowing folded caustic crests.
    const twistWave = Math.sin(u * Math.PI * ribbon.twistFreq - t * ribbon.speed + ribbon.twistPhase + sFrac * 0.55);
    const undulation = Math.sin(u * ribbon.waveFreq * Math.PI - t * (ribbon.speed * 1.35) + sFrac * 0.9) * 0.42
      + Math.cos(u * (ribbon.waveFreq * 0.65) * Math.PI + t * 0.25 * speedScale - sFrac * 0.45) * 0.24;

    const offset = amp * (sFrac * (0.28 + 0.72 * twistWave) + undulation * 0.36);
    const rawX = baseX + nx * offset;
    const rawY = baseY + ny * offset;

    const res = applyWavePointerInfluence(rawX, rawY, nx, ny, t, sFrac);
    out[0] = res[0];
    out[1] = res[1];
    out[2] = Math.abs(twistWave);
    out[3] = res[2];
  }

  function resize() {
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    width = Math.max(window.innerWidth, 320);
    height = Math.max(window.innerHeight, 320);
    canvas.width = Math.round(width * dpr);
    canvas.height = Math.round(height * dpr);
    canvas.style.width = width + 'px';
    canvas.style.height = height + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const nextMobile = mobileMedia.matches;
    if (nextMobile !== isMobile || ribbons.length === 0) {
      buildScene();
    }
  }

  const tmpSample = new Float32Array(4);

  function renderFrame(t, dt) {
    if (!waveEnabled) return;
    stepPalette(dt);
    ctx.clearRect(0, 0, width, height);

    // Smooth cursor inertia & power attenuation (renders zero cursor objects).
    if (pointer.active) {
      const prevX = pointer.x < -500 ? pointer.tx : pointer.x;
      const prevY = pointer.y < -500 ? pointer.ty : pointer.y;
      const ease = Math.min(1, dt * 11);
      pointer.x = prevX + (pointer.tx - prevX) * ease;
      pointer.y = prevY + (pointer.ty - prevY) * ease;
      const dx = pointer.x - prevX;
      const dy = pointer.y - prevY;
      const maxV = 22;
      const speed = Math.hypot(dx, dy);
      if (speed > maxV && speed > 0) {
        pointer.vx = (dx / speed) * maxV;
        pointer.vy = (dy / speed) * maxV;
      } else {
        pointer.vx = dx * 0.8;
        pointer.vy = dy * 0.8;
      }
    } else {
      const decay = Math.exp(-dt * 7);
      pointer.vx *= decay;
      pointer.vy *= decay;
    }
    pointer.power += (pointer.targetPower - pointer.power) * Math.min(1, dt * 4.8);

    // 1. Background/foreground depth bokeh spheres with gentle pointer parallax.
    ctx.save();
    ctx.globalCompositeOperation = activePalette.composite;
    for (let i = 0; i < bokehParticles.length; i++) {
      const b = bokehParticles[i];
      b.nx += b.vx * dt;
      b.ny += b.vy * dt;
      if (b.nx < -0.06) b.nx = 1.06;
      else if (b.nx > 1.06) b.nx = -0.06;
      if (b.ny < -0.06) b.ny = 1.06;
      else if (b.ny > 1.06) b.ny = -0.06;

      if (pointer.power > 0.01) {
        const pxShift = ((pointer.x / width) - 0.5) * 16 * b.depth * pointer.power * interactStrength;
        const pyShift = ((pointer.y / height) - 0.5) * 12 * b.depth * pointer.power * interactStrength;
        const pEase = Math.min(1, dt * 3.2);
        b.ox += (-pxShift - b.ox) * pEase;
        b.oy += (-pyShift - b.oy) * pEase;
      } else {
        const pReturn = Math.exp(-dt * 2.8);
        b.ox *= pReturn;
        b.oy *= pReturn;
      }

      const bx = b.nx * width + b.ox;
      const by = b.ny * height + b.oy;
      const pulse = 0.72 + 0.28 * Math.sin(t * 0.9 * speedScale + b.phase);
      const drawR = b.r * (0.94 + 0.08 * pulse);
      ctx.globalAlpha = activePalette.bokehAlpha * b.alpha * pulse;
      ctx.drawImage(bokehCanvas, bx - drawR, by - drawR, drawR * 2, drawR * 2);
    }

    // 2. Flowing multi-strand generative silk wave ribbons reacting naturally near cursor.
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    for (let rIdx = 0; rIdx < ribbons.length; rIdx++) {
      const ribbon = ribbons[rIdx];
      for (let s = 0; s < ribbon.strands; s++) {
        const sNorm = ribbon.strands > 1 ? Math.abs((s / (ribbon.strands - 1)) * 2 - 1) : 0;
        const centerWeight = 1 - sNorm;
        const isCore = sNorm < 0.26;

        let maxBoost = 0;
        for (let step = 0; step <= sampleCount; step++) {
          const u = step / sampleCount;
          sampleStrand(ribbon, s, u, t, tmpSample);
          pxBuf[step] = tmpSample[0];
          pyBuf[step] = tmpSample[1];
          if (tmpSample[3] > maxBoost) maxBoost = tmpSample[3];
        }

        const baseAlpha = activePalette.lineAlpha * ribbon.alphaScale * (0.16 + 0.62 * centerWeight + Math.min(0.22, maxBoost * 0.22));
        const col = isCore
          ? activePalette.lineCore
          : (sNorm < 0.62 ? activePalette.lineMid : activePalette.lineOuter);

        ctx.strokeStyle = rgb(col, Math.min(0.95, baseAlpha));
        ctx.lineWidth = isCore ? 1.15 : (0.55 + centerWeight * 0.45);
        ctx.beginPath();
        ctx.moveTo(pxBuf[0], pyBuf[0]);
        for (let step = 1; step < sampleCount; step++) {
          const mx = (pxBuf[step] + pxBuf[step + 1]) * 0.5;
          const my = (pyBuf[step] + pyBuf[step + 1]) * 0.5;
          ctx.quadraticCurveTo(pxBuf[step], pyBuf[step], mx, my);
        }
        ctx.lineTo(pxBuf[sampleCount], pyBuf[sampleCount]);
        ctx.stroke();
      }
    }

    // 3. Wave-bound particles + damped spring pointer displacement & natural illumination.
    linkCandidates.length = 0;
    const springK = 20;
    const damping = Math.pow(0.86, dt * 60);
    const interactR = isMobile ? 125 : 170;

    for (let i = 0; i < streamParticles.length; i++) {
      const p = streamParticles[i];
      p.u += p.speed * dt;
      if (p.u > 1) p.u -= 1;
      else if (p.u < 0) p.u += 1;

      const ribbon = ribbons[p.ribbonIdx];
      sampleStrand(ribbon, p.strand, p.u, t, tmpSample);
      const targetX = tmpSample[0];
      const targetY = tmpSample[1];
      const crestPinch = tmpSample[2];
      const waveBoost = tmpSample[3];

      if (pointer.power > 0.01) {
        const dx = targetX + p.ox - pointer.x;
        const dy = targetY + p.oy - pointer.y;
        const d2 = dx * dx + dy * dy;
        if (d2 < interactR * interactR && d2 > 1) {
          const d = Math.sqrt(d2);
          const f = (1 - d / interactR) * pointer.power * interactStrength;
          p.ovx += ((dx / d) * 14 - (dy / d) * 20 + pointer.vx * 0.72) * f * dt;
          p.ovy += ((dy / d) * 14 + (dx / d) * 20 + pointer.vy * 0.72) * f * dt;
          p.glowBoost += (f - p.glowBoost) * Math.min(1, dt * 7);
        } else {
          p.glowBoost *= Math.exp(-dt * 4);
        }
      } else {
        p.glowBoost *= Math.exp(-dt * 4);
      }

      p.ovx = (p.ovx - p.ox * springK * dt) * damping;
      p.ovy = (p.ovy - p.oy * springK * dt) * damping;
      p.ox += p.ovx * dt * 9.5;
      p.oy += p.ovy * dt * 9.5;

      p.px = targetX + p.ox;
      p.py = targetY + p.oy;

      const edgeFade = Math.min(1, Math.min(p.u, 1 - p.u) / 0.1);
      const shimmer = 0.55 + 0.45 * Math.sin(t * p.pulseSpeed + p.phase);
      const totalBoost = Math.min(1, waveBoost * 0.55 + p.glowBoost * 0.85);
      const alpha = activePalette.particleAlpha * edgeFade * (0.35 + 0.65 * shimmer) * (0.72 + 0.28 * (1 - crestPinch));

      if (p.beacon || totalBoost > 0.26) {
        const haloR = p.size * (3.8 + totalBoost * 2.2);
        ctx.globalAlpha = Math.min(1, alpha * (0.68 + totalBoost * 0.28));
        ctx.drawImage(glowCanvas, p.px - haloR, p.py - haloR, haloR * 2, haloR * 2);
      }

      ctx.globalAlpha = Math.min(1, alpha + totalBoost * 0.14);
      ctx.fillStyle = rgb(activePalette.nodeCore, 1);
      ctx.beginPath();
      ctx.arc(p.px, p.py, p.size * (0.88 + totalBoost * 0.35), 0, Math.PI * 2);
      ctx.fill();

      if (p.beacon || p.glowBoost > 0.18) {
        linkCandidates.push(p);
      }
    }

    // 4. Delicate plexus ridge struts connecting bright crest/disturbed nodes.
    const maxLinkDist = isMobile ? 68 : 96;
    const maxLinkDist2 = maxLinkDist * maxLinkDist;
    ctx.lineWidth = 0.65;
    for (let i = 0; i < linkCandidates.length; i++) {
      const a = linkCandidates[i];
      for (let j = i + 1; j < linkCandidates.length; j++) {
        const b = linkCandidates[j];
        const dx = a.px - b.px;
        const dy = a.py - b.py;
        const d2 = dx * dx + dy * dy;
        if (d2 < maxLinkDist2 && d2 > 4) {
          const proximity = 1 - Math.sqrt(d2) / maxLinkDist;
          const hoverBoost = Math.max(a.glowBoost, b.glowBoost);
          const linkAlpha = proximity * proximity * ((isInternalPage ? 0.1 : 0.15) + hoverBoost * 0.18);
          ctx.globalAlpha = 1;
          ctx.strokeStyle = rgb(activePalette.linkColor, linkAlpha);
          ctx.beginPath();
          ctx.moveTo(a.px, a.py);
          ctx.lineTo(b.px, b.py);
          ctx.stroke();
        }
      }
    }

    ctx.restore();
  }

  let rafId = null;
  let lastTs = 0;
  let simTime = 1.8;
  let disableTimer = null;

  function tick(ts) {
    if (!lastTs) lastTs = ts;
    const rawDt = (ts - lastTs) / 1000;
    lastTs = ts;
    const dt = Math.min(Math.max(rawDt, 0.001), 0.05);
    simTime += dt;
    renderFrame(simTime, dt);
    if (waveEnabled && !reduceMotion.matches && !document.hidden) {
      rafId = window.requestAnimationFrame(tick);
    } else {
      rafId = null;
    }
  }

  function stopLoop() {
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
  }

  function startLoop() {
    if (!waveEnabled) {
      stopLoop();
      return;
    }
    if (reduceMotion.matches) {
      stopLoop();
      activePalette = clonePalette(targetPalette);
      rebuildSprites();
      renderFrame(simTime, 0.016);
      return;
    }
    if (document.hidden || rafId !== null) return;
    lastTs = 0;
    rafId = window.requestAnimationFrame(tick);
  }

  function setWaveEnabled(nextEnabled) {
    waveEnabled = Boolean(nextEnabled);
    root.dataset.wave = waveEnabled ? 'on' : 'off';
    try {
      localStorage.setItem(WAVE_STORAGE_KEY, waveEnabled ? '1' : '0');
    } catch {
      // Ignore storage failures when private mode or restrictions apply.
    }

    clearTimeout(disableTimer);
    if (waveEnabled) {
      canvas.hidden = false;
      lastTs = 0;
      activePalette = clonePalette(targetPalette);
      rebuildSprites();
      renderFrame(simTime, 0);
      if (reduceMotion.matches) {
        canvas.classList.add('is-ready');
      } else {
        requestAnimationFrame(() => canvas.classList.add('is-ready'));
      }
      startLoop();
    } else {
      pointer.active = false;
      pointer.targetPower = 0;
      canvas.classList.remove('is-ready');
      const finalizeOff = () => {
        if (waveEnabled) return;
        stopLoop();
        ctx.clearRect(0, 0, width, height);
        canvas.hidden = true;
      };
      if (reduceMotion.matches) {
        finalizeOff();
      } else {
        disableTimer = setTimeout(finalizeOff, 340);
      }
    }
  }

  // Passive pointer and touch force field for organic wave & particle reactivity (renders zero cursor objects).
  function updatePointer(clientX, clientY) {
    if (!waveEnabled || reduceMotion.matches) return;
    pointer.tx = clientX;
    pointer.ty = clientY;
    pointer.active = true;
    pointer.targetPower = 1;
    if (pointer.x < -500) {
      pointer.x = clientX;
      pointer.y = clientY;
    }
  }

  function releasePointer() {
    pointer.active = false;
    pointer.targetPower = 0;
  }

  window.addEventListener('pointermove', event => {
    updatePointer(event.clientX, event.clientY);
  }, { passive: true });
  document.addEventListener('pointerleave', releasePointer);
  window.addEventListener('blur', releasePointer);

  window.addEventListener('touchstart', event => {
    if (event.touches.length > 0) {
      updatePointer(event.touches[0].clientX, event.touches[0].clientY);
    }
  }, { passive: true });
  window.addEventListener('touchmove', event => {
    if (event.touches.length > 0) {
      updatePointer(event.touches[0].clientX, event.touches[0].clientY);
    }
  }, { passive: true });
  window.addEventListener('touchend', releasePointer, { passive: true });
  window.addEventListener('touchcancel', releasePointer, { passive: true });

  // Long-press toggle attached to the existing theme toggle button (#theme-toggle).
  // Short taps keep cycling the theme; pressing & holding toggles background animation ON/OFF.
  const themeBtn = document.getElementById('theme-toggle');
  if (themeBtn) {
    let holdTimer = null;
    let suppressResetTimer = null;
    let suppressNextClick = false;
    let startX = 0;
    let startY = 0;
    let activePointerId = null;

    const clearHold = () => {
      if (holdTimer !== null) {
        clearTimeout(holdTimer);
        holdTimer = null;
      }
      activePointerId = null;
      themeBtn.classList.remove('is-wave-holding');
    };

    const scheduleSuppressClear = () => {
      clearTimeout(suppressResetTimer);
      suppressResetTimer = setTimeout(() => {
        suppressNextClick = false;
      }, 1000);
    };

    themeBtn.addEventListener('pointerdown', event => {
      if (event.pointerType === 'mouse' && event.button !== 0) return;
      clearHold();
      suppressNextClick = false;
      clearTimeout(suppressResetTimer);
      activePointerId = event.pointerId;
      startX = event.clientX;
      startY = event.clientY;
      themeBtn.classList.add('is-wave-holding');
      holdTimer = setTimeout(() => {
        holdTimer = null;
        activePointerId = null;
        themeBtn.classList.remove('is-wave-holding');
        suppressNextClick = true;
        scheduleSuppressClear();
        setWaveEnabled(!waveEnabled);
      }, HOLD_MS);
    });

    themeBtn.addEventListener('pointermove', event => {
      if (holdTimer === null || event.pointerId !== activePointerId) return;
      if (Math.hypot(event.clientX - startX, event.clientY - startY) > MOVE_TOLERANCE_PX) {
        clearHold();
      }
    });

    themeBtn.addEventListener('pointerup', event => {
      if (event.pointerId === activePointerId) clearHold();
    });
    themeBtn.addEventListener('pointercancel', clearHold);
    themeBtn.addEventListener('pointerleave', clearHold);

    themeBtn.addEventListener('contextmenu', event => {
      if (holdTimer !== null || suppressNextClick) {
        event.preventDefault();
      }
    });

    // Capture phase ensures post-long-press click never reaches theme.js.
    themeBtn.addEventListener('click', event => {
      if (!suppressNextClick) return;
      suppressNextClick = false;
      clearTimeout(suppressResetTimer);
      event.preventDefault();
      event.stopPropagation();
      event.stopImmediatePropagation();
    }, true);
  }

  // Theme updates preserve continuous wave motion while syncing palette seamlessly.
  const themeObserver = new MutationObserver(() => {
    const next = THEMES[getThemeKey()];
    if (next === targetPalette) return;
    targetPalette = next;
    if (!waveEnabled) {
      activePalette = clonePalette(targetPalette);
      rebuildSprites();
      return;
    }
    if (document.startViewTransition && !reduceMotion.matches && !document.hidden) {
      activePalette = clonePalette(targetPalette);
      themeLerp = 1;
      rebuildSprites();
      renderFrame(simTime, 0.016);
    } else if (reduceMotion.matches) {
      activePalette = clonePalette(targetPalette);
      themeLerp = 1;
      rebuildSprites();
      renderFrame(simTime, 0.016);
    } else {
      themeLerp = 0;
    }
  });
  themeObserver.observe(root, { attributes: true, attributeFilter: ['data-theme'] });

  let resizeTimer = null;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      resize();
      if (waveEnabled && reduceMotion.matches) renderFrame(simTime, 0.016);
    }, 60);
  }, { passive: true });

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) stopLoop();
    else startLoop();
  });

  reduceMotion.addEventListener('change', () => {
    startLoop();
  });

  window.addEventListener('pageshow', event => {
    if (event.persisted) {
      const saved = readWaveEnabled();
      if (saved !== waveEnabled) setWaveEnabled(saved);
    }
  });

  window.addEventListener('pagehide', () => {
    stopLoop();
    clearTimeout(disableTimer);
    themeObserver.disconnect();
    window.__busLoginWaveMounted = false;
  });

  // Initialize cleanly.
  rebuildSprites();
  resize();
  if (waveEnabled) {
    canvas.hidden = false;
    startLoop();
    if (reduceMotion.matches) {
      canvas.classList.add('is-ready');
    } else {
      requestAnimationFrame(() => canvas.classList.add('is-ready'));
    }
  } else {
    canvas.hidden = true;
    canvas.classList.remove('is-ready');
  }
})();
