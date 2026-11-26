(() => {
  'use strict';
  const root = document.documentElement;
  if (!root.classList.contains('cinematic-intro')) return;
  if (!document.body || !document.body.classList.contains('auth-shell')) {
    root.classList.remove('cinematic-intro');
    return;
  }

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const mobileMedia = window.matchMedia('(max-width: 767px)');

  if (reduceMotion.matches || document.querySelector('.alert-danger')) {
    root.classList.remove('cinematic-intro');
    root.classList.add('cinematic-done');
    return;
  }

  // Prevent duplicate intro loops.
  if (window.__busLoginIntroRunning) return;
  window.__busLoginIntroRunning = true;

  const DURATION = 4.75; // seconds (0.0s blackout -> 4.75s settled)

  // Build Canvas & transient Stage overlay cleanly (removed completely on settle).
  const canvas = document.createElement('canvas');
  canvas.id = 'cinematic-intro-canvas';
  canvas.className = 'cinematic-intro-canvas';
  canvas.setAttribute('aria-hidden', 'true');

  const stage = document.createElement('div');
  stage.id = 'cinematic-stage';
  stage.className = 'cinematic-stage';
  stage.setAttribute('aria-hidden', 'true');

  const logoWrap = document.createElement('div');
  logoWrap.className = 'cinematic-logo-wrap';
  const logoImg = document.createElement('img');
  logoImg.className = 'cinematic-logo-img';
  logoImg.src = 'assets/grace-logo-dark.png';
  logoImg.alt = '';
  logoImg.width = 2172;
  logoImg.height = 724;
  logoImg.decoding = 'async';
  if (typeof logoImg.decode === 'function') logoImg.decode().catch(() => {});
  logoWrap.appendChild(logoImg);

  const titleWrap = document.createElement('div');
  titleWrap.className = 'cinematic-title-wrap';
  titleWrap.innerHTML =
    '<span class="brand-icon cinematic-bus-icon"><i class="bi bi-bus-front" aria-hidden="true"></i></span>' +
    '<div class="cinematic-title">Bus attendance management</div>';

  stage.append(logoWrap, titleWrap);
  document.body.append(canvas, stage);

  const ctx = canvas.getContext('2d', { alpha: true });
  if (!ctx) {
    finishIntro();
    return;
  }

  let width = 0;
  let height = 0;
  let dpr = 1;
  let isMobile = mobileMedia.matches;

  function getThemeKey() {
    const t = root.dataset.theme;
    return (t === 'light' || t === 'dark' || t === 'ultra-dark') ? t : 'light';
  }

  function clamp01(v) {
    return v < 0 ? 0 : (v > 1 ? 1 : v);
  }

  function smoothstep(edge0, edge1, x) {
    const t = clamp01((x - edge0) / (edge1 - edge0));
    return t * t * (3 - 2 * t);
  }

  function easeOutCubic(x) {
    const t = clamp01(x);
    return 1 - Math.pow(1 - t, 3);
  }

  function lerp(a, b, t) {
    return a + (b - a) * t;
  }

  function lerpRgb(c1, c2, t, alpha) {
    const r = Math.round(lerp(c1[0], c2[0], t));
    const g = Math.round(lerp(c1[1], c2[1], t));
    const b = Math.round(lerp(c1[2], c2[2], t));
    return `rgba(${r}, ${g}, ${b}, ${alpha.toFixed(3)})`;
  }

  // Deterministic RNG for consistent, sharp choreography.
  let seed = 482719;
  function rand() {
    seed = (seed * 1664525 + 1013904223) >>> 0;
    return seed / 4294967296;
  }

  // Particle pool: sparks + curved trajectory jets + wave-forming dust.
  let sparks = [];
  let flowParticles = [];
  let pxBuf = new Float32Array(96);
  let pyBuf = new Float32Array(96);

  function buildScene() {
    seed = 20261126;
    isMobile = mobileMedia.matches;

    const sparkCount = isMobile ? 42 : 68;
    sparks = [];
    for (let i = 0; i < sparkCount; i++) {
      const angle = rand() * Math.PI * 2;
      const speed = 260 + rand() * (isMobile ? 440 : 780);
      sparks.push({
        angle,
        curve: (rand() - 0.5) * 2.2,
        speed,
        size: 0.8 + rand() * 1.4,
        tail: 0.04 + rand() * 0.06,
        delay: rand() * 0.08,
        bright: rand() > 0.45,
      });
    }

    const flowCount = isMobile ? 120 : 210;
    flowParticles = [];
    for (let i = 0; i < flowCount; i++) {
      const band = i % 3; // 3 sweeping curved burst streams coalescing into waves
      const burstAngle = (rand() - 0.5) * Math.PI * 1.6 + (band === 0 ? -0.25 : band === 1 ? 0.15 : 2.95);
      flowParticles.push({
        burstAngle,
        burstSpeed: 280 + rand() * (isMobile ? 420 : 760),
        curlBias: (rand() - 0.5) * 1.85,
        u: rand(),
        strandFrac: (rand() * 2 - 1),
        band,
        size: 0.9 + rand() * 1.8,
        streakLen: 0.035 + rand() * 0.055,
        speedU: 0.18 + rand() * 0.24,
        bright: rand() > 0.72,
        phase: rand() * Math.PI * 2,
      });
    }
  }

  // Pre-rendered crisp star glow sprite for pinpoint white-violet spark & wave nodes.
  const SPRITE = 64;
  const glowCanvas = document.createElement('canvas');
  glowCanvas.width = SPRITE;
  glowCanvas.height = SPRITE;
  const gCtx = glowCanvas.getContext('2d');
  if (gCtx) {
    const h = SPRITE / 2;
    const gr = gCtx.createRadialGradient(h, h, 0, h, h, h);
    gr.addColorStop(0, 'rgba(255, 252, 255, 1)');
    gr.addColorStop(0.18, 'rgba(232, 196, 255, 0.88)');
    gr.addColorStop(0.45, 'rgba(168, 85, 247, 0.28)');
    gr.addColorStop(1, 'rgba(124, 58, 237, 0)');
    gCtx.fillStyle = gr;
    gCtx.fillRect(0, 0, SPRITE, SPRITE);
  }

  const lightGlowCanvas = document.createElement('canvas');
  lightGlowCanvas.width = SPRITE;
  lightGlowCanvas.height = SPRITE;
  const lgCtx = lightGlowCanvas.getContext('2d');
  if (lgCtx) {
    const h = SPRITE / 2;
    const gr = lgCtx.createRadialGradient(h, h, 0, h, h, h);
    gr.addColorStop(0, 'rgba(101, 25, 111, 0.95)');
    gr.addColorStop(0.28, 'rgba(124, 58, 237, 0.52)');
    gr.addColorStop(0.65, 'rgba(168, 85, 247, 0.14)');
    gr.addColorStop(1, 'rgba(168, 85, 247, 0)');
    lgCtx.fillStyle = gr;
    lgCtx.fillRect(0, 0, SPRITE, SPRITE);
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
    if (nextMobile !== isMobile || sparks.length === 0) {
      buildScene();
    }
  }

  // Wave trajectory helper aligning burst energy smoothly into storyboard Panels 04-07 ribbons.
  function wavePoint(band, strandFrac, u, t) {
    const w = width;
    const h = height;
    const x = lerp(-0.08 * w, 1.08 * w, u);
    const baseY = band === 0
      ? h * (0.64 - 0.12 * Math.sin(u * Math.PI * 1.15) + 0.08 * Math.cos(u * Math.PI * 2.1 - t * 1.4))
      : band === 1
        ? h * (0.76 + 0.10 * Math.sin(u * Math.PI * 1.4 + 0.6) - 0.14 * u)
        : h * (0.58 + 0.16 * Math.cos(u * Math.PI * 1.2 - 0.4));
    const pinch = 0.25 + 0.75 * Math.sin(u * Math.PI * 2.4 - t * 1.8 + band * 1.1);
    const spread = (isMobile ? 42 : 76) * strandFrac * pinch;
    const harmonic = Math.sin(u * Math.PI * 4.2 - t * 2.5 + strandFrac * 0.9) * (isMobile ? 16 : 26);
    return [x, baseY + spread + harmonic];
  }

  // Track FLIP coordinates from center emblem -> real .college-header logo.
  let headerLogoRect = null;
  function measureHeaderLogo() {
    const headerBrand = document.querySelector('.college-header .college-brand');
    if (!headerBrand) return null;
    const imgs = headerBrand.querySelectorAll('img');
    for (const img of imgs) {
      const r = img.getBoundingClientRect();
      if (r.width > 10 && r.height > 10) return r;
    }
    const r = headerBrand.getBoundingClientRect();
    return r.width > 10 ? r : null;
  }

  let uiRevealed = false;
  let sweepStarted = false;
  let titleShown = false;
  let logoShown = false;
  let logoMoved = false;

  function updateDomChoreography(t) {
    const theme = getThemeKey();

    // Phase 4 -> 5 (2.15s - 2.80s): Sharp Logo Reveal centered above waves.
    if (!logoShown && t >= 2.15) {
      logoShown = true;
      logoWrap.classList.add('is-visible');
    }

    // Phase 5 (2.62s - 3.45s): FLIP glide of logo up into real .college-header position + Title build.
    if (!logoMoved && t >= 2.62) {
      logoMoved = true;
      headerLogoRect = measureHeaderLogo();
      const curRect = logoWrap.getBoundingClientRect();
      if (headerLogoRect && curRect.width > 0) {
        const dx = (headerLogoRect.left + headerLogoRect.width / 2) - (curRect.left + curRect.width / 2);
        const dy = (headerLogoRect.top + headerLogoRect.height / 2) - (curRect.top + curRect.height / 2);
        const scale = Math.max(0.45, Math.min(1.15, headerLogoRect.width / curRect.width));
        logoWrap.style.transform = `translate3d(${dx.toFixed(1)}px, ${dy.toFixed(1)}px, 0) scale(${scale.toFixed(3)})`;
      }
      logoWrap.classList.add('is-lifting');
      if (theme === 'light') {
        logoWrap.classList.add('is-fading-to-light');
      }
    }

    if (!titleShown && t >= 2.70) {
      titleShown = true;
      titleWrap.classList.add('is-visible');
    }

    // Dissolve center title gracefully right as sweeping wave reveals real .login-workspace (3.48s).
    if (!sweepStarted && t >= 3.48) {
      sweepStarted = true;
      titleWrap.classList.add('is-settling');
      root.classList.add('cinematic-revealing');
    }

    // Cross-fade intro logo cleanly once real .college-header finishes revealing (3.95s).
    if (!uiRevealed && t >= 3.92) {
      uiRevealed = true;
      logoWrap.classList.add('is-settled');
    }
  }

  function drawFrame(t) {
    const cx = width * 0.5;
    const cy = height * 0.5;
    const theme = getThemeKey();
    const isLight = theme === 'light';

    // Blend color palette dynamically when Light theme lifts out of the dark opening curtain.
    const lightRevealMix = isLight ? smoothstep(2.9, 4.1, t) : 0;

    // 1. Dark opening blackout -> smooth reveal of theme background + underlying particle-wave.
    // Darkest 0.0-2.9s, then sweeps & fades cleanly by 4.55s.
    const sweepReveal = smoothstep(3.38, 4.28, t);
    const curtainAlpha = t < 2.85 ? 1 : clamp01(1 - smoothstep(2.85, 4.45, t));

    ctx.clearRect(0, 0, width, height);

    if (curtainAlpha > 0.004) {
      ctx.save();
      ctx.globalCompositeOperation = 'source-over';
      const darkBase = theme === 'ultra-dark'
        ? [5, 4, 10]
        : (isLight ? [16, 6, 28] : [7, 2, 13]);
      ctx.fillStyle = `rgba(${darkBase[0]}, ${darkBase[1]}, ${darkBase[2]}, ${(curtainAlpha * (1 - sweepReveal * 0.65)).toFixed(3)})`;
      ctx.fillRect(0, 0, width, height);

      // Subtle emerging deep purple ambient bloom inside dark room from t=1.2s -> 3.5s
      const envBloom = smoothstep(1.1, 2.5, t) * (1 - smoothstep(3.6, 4.55, t));
      if (envBloom > 0.01) {
        const bgGrad = ctx.createRadialGradient(cx, cy * 1.15, 10, cx, cy * 1.1, Math.max(width, height) * 0.68);
        const col = isLight ? [124, 58, 237] : [132, 36, 178];
        bgGrad.addColorStop(0, `rgba(${col[0]}, ${col[1]}, ${col[2]}, ${(0.28 * envBloom).toFixed(3)})`);
        bgGrad.addColorStop(0.55, `rgba(62, 14, 86, ${(0.14 * envBloom).toFixed(3)})`);
        bgGrad.addColorStop(1, 'rgba(10, 3, 18, 0)');
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, width, height);
      }
      ctx.restore();
    }

    const introOpacity = clamp01(1 - smoothstep(4.0, 4.72, t));
    if (introOpacity <= 0.004) return;

    ctx.save();
    const sprite = lightRevealMix > 0.55 ? lightGlowCanvas : glowCanvas;
    ctx.globalCompositeOperation = lightRevealMix > 0.55 ? 'source-over' : 'screen';

    // Colors shift cleanly from brilliant white-violet to plum-violet only when Light background is open.
    const cCore = [255, 250, 255];
    const cLightCore = [101, 25, 111];
    const cViolet = [192, 132, 252];
    const cLightViolet = [124, 58, 237];
    const cBlueViolet = [129, 140, 248];
    const cLightMid = [168, 85, 247];

    // 2. Phase 1 -> 2 -> 3: Central Spark Ignition & Razor-Crisp Anamorphic Flare (0.22s - 1.55s).
    const preEmber = smoothstep(0.18, 0.30, t) * (1 - smoothstep(0.32, 0.42, t));
    const ignitionPeak = smoothstep(0.28, 0.36, t) * (1 - smoothstep(0.75, 1.55, t));

    if (preEmber > 0.01) {
      const r = 4 + preEmber * 16;
      ctx.globalAlpha = preEmber * 0.75;
      ctx.drawImage(sprite, cx - r, cy - r, r * 2, r * 2);
    }

    if (ignitionPeak > 0.01) {
      const flashBoost = smoothstep(0.29, 0.37, t) * (1 - smoothstep(0.42, 0.95, t));
      const flareSpan = (width * (isMobile ? 0.52 : 0.44)) * easeOutCubic((t - 0.28) / 0.32) * (1 - smoothstep(0.75, 1.48, t) * 0.45);
      const flareY = cy;

      // Sharp horizontal anamorphic lens flare needle
      if (flareSpan > 4) {
        const needleGrad = ctx.createLinearGradient(cx - flareSpan, flareY, cx + flareSpan, flareY);
        needleGrad.addColorStop(0, 'rgba(192, 132, 252, 0)');
        needleGrad.addColorStop(0.28, `rgba(192, 132, 252, ${(0.45 * ignitionPeak).toFixed(3)})`);
        needleGrad.addColorStop(0.46, `rgba(255, 252, 255, ${(0.95 * ignitionPeak).toFixed(3)})`);
        needleGrad.addColorStop(0.5, `rgba(255, 255, 255, ${(1.0 * ignitionPeak).toFixed(3)})`);
        needleGrad.addColorStop(0.54, `rgba(255, 252, 255, ${(0.95 * ignitionPeak).toFixed(3)})`);
        needleGrad.addColorStop(0.72, `rgba(192, 132, 252, ${(0.45 * ignitionPeak).toFixed(3)})`);
        needleGrad.addColorStop(1, 'rgba(192, 132, 252, 0)');

        ctx.globalAlpha = 1;
        ctx.strokeStyle = needleGrad;
        ctx.lineWidth = 1.6 + flashBoost * 1.4;
        ctx.beginPath();
        ctx.moveTo(cx - flareSpan, flareY);
        ctx.lineTo(cx + flareSpan, flareY);
        ctx.stroke();

        // Crisp vertical cross glint
        const vSpan = flareSpan * 0.32;
        const vGrad = ctx.createLinearGradient(cx, flareY - vSpan, cx, flareY + vSpan);
        vGrad.addColorStop(0, 'rgba(192, 132, 252, 0)');
        vGrad.addColorStop(0.5, `rgba(255, 252, 255, ${(0.85 * ignitionPeak).toFixed(3)})`);
        vGrad.addColorStop(1, 'rgba(192, 132, 252, 0)');
        ctx.strokeStyle = vGrad;
        ctx.lineWidth = 1.2 + flashBoost;
        ctx.beginPath();
        ctx.moveTo(cx, flareY - vSpan);
        ctx.lineTo(cx, flareY + vSpan);
        ctx.stroke();
      }

      // Pinpoint intense spark nucleus + controlled halo (not bloated/foggy)
      const coreR = 16 + flashBoost * 24;
      ctx.globalAlpha = ignitionPeak * 0.95;
      ctx.drawImage(sprite, cx - coreR, cy - coreR, coreR * 2, coreR * 2);

      ctx.globalAlpha = ignitionPeak;
      ctx.fillStyle = '#FFFFFF';
      ctx.beginPath();
      ctx.arc(cx, cy, 2.2 + flashBoost * 2.4, 0, Math.PI * 2);
      ctx.fill();
    }

    // Radial crisp snap sparks (0.31s - 1.45s)
    if (t >= 0.30 && t <= 1.55) {
      for (let i = 0; i < sparks.length; i++) {
        const s = sparks[i];
        const age = t - 0.31 - s.delay;
        if (age <= 0 || age > 1.1) continue;
        const p = age / 1.1;
        const dist = s.speed * (1 - Math.exp(-age * 4.2)) * 0.28;
        const angle = s.angle + s.curve * p * 0.45;
        const sx = cx + Math.cos(angle) * dist;
        const sy = cy + Math.sin(angle) * dist;

        const prevAge = Math.max(0, age - s.tail);
        const prevDist = s.speed * (1 - Math.exp(-prevAge * 4.2)) * 0.28;
        const prevAngle = s.angle + s.curve * (prevAge / 1.1) * 0.45;
        const tx = cx + Math.cos(prevAngle) * prevDist;
        const ty = cy + Math.sin(prevAngle) * prevDist;

        const alpha = (1 - smoothstep(0.35, 1.0, p)) * introOpacity;
        ctx.globalAlpha = alpha;
        ctx.strokeStyle = s.bright ? 'rgba(255, 250, 255, 0.95)' : 'rgba(192, 132, 252, 0.85)';
        ctx.lineWidth = s.size;
        ctx.lineCap = 'round';
        ctx.beginPath();
        ctx.moveTo(tx, ty);
        ctx.lineTo(sx, sy);
        ctx.stroke();
      }
    }

    // 3. Phase 3 -> 4 -> 5: Rapid Curved Energy Particle Streams Aligning Into Sweeping Waves (0.72s - 4.35s)
    const burstIn = smoothstep(0.70, 0.95, t);
    const waveMorph = smoothstep(1.38, 2.22, t);
    if (burstIn > 0.01) {
      // Draw organized luminous wave ribbons once morph begins (1.42s -> 4.3s)
      const ribbonFade = smoothstep(1.42, 2.05, t) * introOpacity;
      if (ribbonFade > 0.01) {
        const steps = isMobile ? 48 : 78;
        const strandsPerBand = isMobile ? 4 : 6;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        for (let b = 0; b < 3; b++) {
          for (let si = 0; si < strandsPerBand; si++) {
            const sFrac = strandsPerBand > 1 ? (si / (strandsPerBand - 1)) * 2 - 1 : 0;
            const isCore = Math.abs(sFrac) < 0.28;
            for (let k = 0; k <= steps; k++) {
              const u = k / steps;
              const pt = wavePoint(b, sFrac, u, t);
              pxBuf[k] = pt[0];
              pyBuf[k] = pt[1];
            }
            const col = isCore
              ? lerpRgb(cCore, cLightCore, lightRevealMix, ribbonFade * (0.65 - b * 0.1))
              : (b === 2
                  ? lerpRgb(cBlueViolet, cLightMid, lightRevealMix, ribbonFade * 0.34)
                  : lerpRgb(cViolet, cLightViolet, lightRevealMix, ribbonFade * (0.44 - Math.abs(sFrac) * 0.16)));

            ctx.globalAlpha = 1;
            ctx.strokeStyle = col;
            ctx.lineWidth = isCore ? 1.55 : 0.78;
            ctx.beginPath();
            ctx.moveTo(pxBuf[0], pyBuf[0]);
            for (let k = 1; k < steps; k++) {
              const mx = (pxBuf[k] + pxBuf[k + 1]) * 0.5;
              const my = (pyBuf[k] + pyBuf[k + 1]) * 0.5;
              ctx.quadraticCurveTo(pxBuf[k], pyBuf[k], mx, my);
            }
            ctx.lineTo(pxBuf[steps], pyBuf[steps]);
            ctx.stroke();
          }
        }
      }

      // Draw rapid curving stream particles -> settling cleanly into glowing wave dust
      for (let i = 0; i < flowParticles.length; i++) {
        const fp = flowParticles[i];
        const age = Math.max(0, t - 0.72);
        const burstR = fp.burstSpeed * (1 - Math.exp(-age * 2.1)) * 0.56;
        const burstAng = fp.burstAngle + fp.curlBias * Math.min(1.4, age) * 0.65;
        const bx = cx + Math.cos(burstAng) * burstR * 1.35;
        const by = cy + Math.sin(burstAng) * burstR * 0.85;

        const uNow = (fp.u + age * fp.speedU) % 1;
        const [wx, wy] = wavePoint(fp.band, fp.strandFrac, uNow, t);

        const px = lerp(bx, wx, waveMorph);
        const py = lerp(by, wy, waveMorph);

        // Previous step for sharp velocity comet streak during rapid burst & fast wave glide
        const prevAge = Math.max(0, age - fp.streakLen * (1 - waveMorph * 0.65));
        const prevR = fp.burstSpeed * (1 - Math.exp(-prevAge * 2.1)) * 0.56;
        const prevAng = fp.burstAngle + fp.curlBias * Math.min(1.4, prevAge) * 0.65;
        const pbx = cx + Math.cos(prevAng) * prevR * 1.35;
        const pby = cy + Math.sin(prevAng) * prevR * 0.85;
        const prevU = ((fp.u + prevAge * fp.speedU) % 1 + 1) % 1;
        const [pwx, pwy] = wavePoint(fp.band, fp.strandFrac, prevU, t - 0.02);
        const prevX = lerp(pbx, pwx, waveMorph);
        const prevY = lerp(pby, pwy, waveMorph);

        const edgeAlpha = waveMorph > 0.5 ? Math.min(1, Math.min(uNow, 1 - uNow) / 0.08) : 1;
        const twinkle = 0.65 + 0.35 * Math.sin(t * 4.5 + fp.phase);
        const alpha = burstIn * edgeAlpha * twinkle * introOpacity;

        if (alpha <= 0.02) continue;

        // Sharp comet streak while bursting / gliding
        if (Math.hypot(px - prevX, py - prevY) > 1.5) {
          ctx.globalAlpha = alpha * (1 - waveMorph * 0.35);
          ctx.strokeStyle = fp.bright
            ? lerpRgb(cCore, cLightCore, lightRevealMix, 0.92)
            : lerpRgb(cViolet, cLightViolet, lightRevealMix, 0.78);
          ctx.lineWidth = fp.size * 0.9;
          ctx.lineCap = 'round';
          ctx.beginPath();
          ctx.moveTo(prevX, prevY);
          ctx.lineTo(px, py);
          ctx.stroke();
        }

        // Crisp luminous node head
        if (fp.bright) {
          const halo = fp.size * (3.2 + (1 - waveMorph) * 1.4);
          ctx.globalAlpha = alpha * 0.78;
          ctx.drawImage(sprite, px - halo, py - halo, halo * 2, halo * 2);
        }
        ctx.globalAlpha = alpha;
        ctx.fillStyle = lerpRgb(fp.bright ? cCore : cViolet, fp.bright ? cLightCore : cLightViolet, lightRevealMix, 1);
        ctx.beginPath();
        ctx.arc(px, py, fp.size * 0.78, 0, Math.PI * 2);
        ctx.fill();
      }
    }

    // 4. Phase 5 (3.42s - 4.30s): Bright Sharp Sweeping Energy Reveal Wave Crossing Screen
    if (t >= 3.40 && t <= 4.35) {
      const sp = smoothstep(3.40, 4.28, t);
      const sweepFrontX = lerp(-0.18 * width, 1.18 * width, easeOutCubic(sp));
      const bandWidth = isMobile ? 110 : 190;
      const sweepFade = Math.sin(sp * Math.PI) * introOpacity;

      if (sweepFade > 0.01) {
        const grad = ctx.createLinearGradient(sweepFrontX - bandWidth, height, sweepFrontX + bandWidth * 0.45, 0);
        grad.addColorStop(0, 'rgba(168, 85, 247, 0)');
        grad.addColorStop(0.52, lerpRgb(cViolet, cLightViolet, lightRevealMix, 0.22 * sweepFade));
        grad.addColorStop(0.84, lerpRgb(cCore, cLightCore, lightRevealMix, 0.48 * sweepFade));
        grad.addColorStop(0.95, lerpRgb(cCore, cLightViolet, lightRevealMix, 0.18 * sweepFade));
        grad.addColorStop(1, 'rgba(255, 255, 255, 0)');

        ctx.globalAlpha = 1;
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, width, height);

        // Razor-sharp diagonal curved luminous arc leading edge
        const arcOffset = width * 0.09;
        ctx.strokeStyle = lerpRgb(cCore, cLightCore, lightRevealMix, 0.85 * sweepFade);
        ctx.lineWidth = 2.0;
        ctx.beginPath();
        ctx.moveTo(sweepFrontX - arcOffset, height + 20);
        ctx.quadraticCurveTo(sweepFrontX + arcOffset * 0.65, height * 0.5, sweepFrontX + arcOffset * 0.25, -20);
        ctx.stroke();
      }
    }

    ctx.restore();
  }

  let rafId = null;
  let startTs = 0;
  let settled = false;
  let safetyTimer = null;

  function finishIntro() {
    if (settled) return;
    settled = true;
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
    clearTimeout(safetyTimer);
    window.__busLoginIntroRunning = false;
    root.classList.remove('cinematic-intro', 'cinematic-revealing');
    root.classList.add('cinematic-done');
    canvas.remove();
    stage.remove();
  }

  function frame(ts) {
    if (settled) return;
    if (!startTs) {
      startTs = ts;
      clearTimeout(safetyTimer);
      safetyTimer = setTimeout(finishIntro, 5600);
    }
    const elapsed = (ts - startTs) / 1000;
    updateDomChoreography(elapsed);
    drawFrame(elapsed);

    if (elapsed >= DURATION) {
      finishIntro();
      return;
    }
    rafId = window.requestAnimationFrame(frame);
  }

  document.addEventListener('visibilitychange', () => {
    if (document.hidden && !settled && startTs > 0) finishIntro();
  });

  // Graceful skip via Escape & clean bfcache handling.
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !settled) {
      finishIntro();
    }
  });

  window.addEventListener('pageshow', event => {
    if (event.persisted) finishIntro();
  });

  let resizeTimer = null;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(resize, 50);
  }, { passive: true });

  reduceMotion.addEventListener('change', () => {
    if (reduceMotion.matches) finishIntro();
  });

  window.addEventListener('pagehide', () => {
    finishIntro();
  });

  // Start immediately on launch.
  resize();
  drawFrame(0);
  safetyTimer = setTimeout(finishIntro, 8000);
  rafId = window.requestAnimationFrame(frame);
})();
