(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const chatLaunch = $('#chat-launch');
  if (chatLaunch) chatLaunch.addEventListener('click', () => {
    if (window.BagheriChat) { window.BagheriChat.open(); return; }
    if (chatLaunch.dataset.loading) return;
    chatLaunch.dataset.loading = '1';
    chatLaunch.setAttribute('aria-busy', 'true');
    const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = 'assets/css/chat.css'; document.head.append(css);
    const script = document.createElement('script'); script.src = 'assets/js/chat.js';
    script.onload = () => { delete chatLaunch.dataset.loading; chatLaunch.removeAttribute('aria-busy'); if (window.BagheriChat) window.BagheriChat.open(); };
    script.onerror = () => { delete chatLaunch.dataset.loading; chatLaunch.removeAttribute('aria-busy'); chatLaunch.querySelector('span').textContent = 'تلاش دوباره'; };
    document.head.append(script);
  });
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Sticky header
  const hd = $('#hd');
  if (hd) {
    const onScroll = () => hd.classList.toggle('solid', window.scrollY > 30);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  // Mobile menu
  const mb = $('#mb');
  const nav = $('#nav');
  if (mb && nav) {
    mb.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      mb.setAttribute('aria-expanded', String(open));
    });
    $$('nav a').forEach((a) => a.addEventListener('click', () => {
      nav.classList.remove('open');
      mb.setAttribute('aria-expanded', 'false');
    }));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && nav.classList.contains('open')) {
        nav.classList.remove('open'); mb.setAttribute('aria-expanded', 'false'); mb.focus();
      }
    });
  }

  // Scroll reveal
  const reveals = $$('.rv');
  if (reduced || !('IntersectionObserver' in window)) {
    reveals.forEach((el) => el.classList.add('in'));
  } else {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('in');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });
    reveals.forEach((el) => io.observe(el));
  }

  // Counters (kept for future sections; no-op when absent)
  const counters = $$('[data-to]');
  if (counters.length && 'IntersectionObserver' in window) {
    const co = new IntersectionObserver((entries) => entries.forEach((entry) => {
      if (!entry.isIntersecting) return;
      co.unobserve(entry.target);
      const target = Number(entry.target.dataset.to) || 0;
      const start = performance.now();
      const tick = (now) => {
        const p = Math.min((now - start) / 1600, 1);
        entry.target.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('fa-IR');
        if (p < 1) requestAnimationFrame(tick);
      };
      requestAnimationFrame(tick);
    }), { threshold: 0.6 });
    counters.forEach((el) => co.observe(el));
  }

  // Marquee
  const track = $('#tr');
  if (track) track.innerHTML += track.innerHTML;

  // Gallery lightbox
  const lb = $('#lb');
  const lbImg = lb ? $('img', lb) : null;
  if (lb && lbImg) {
    let previousFocus;
    const close = () => { lb.classList.remove('on'); if (previousFocus) previousFocus.focus(); };
    $$('.g-item').forEach((item) => {
      item.setAttribute('role', 'button'); item.tabIndex = 0;
      item.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); item.click(); } });
      item.addEventListener('click', () => {
        const img = $('img', item);
        if (!img) return;
        lbImg.src = img.src;
        lbImg.alt = img.alt || 'نمایش تصویر';
        lb.classList.add('on');
        previousFocus = item; $('.lb-close', lb).focus();
      });
    });
    lb.addEventListener('click', close);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') close();
      if (e.key === 'Tab' && lb.classList.contains('on')) { e.preventDefault(); $('.lb-close', lb).focus(); }
    });
  }

  // Active nav link
  const sections = $$('main section[id]');
  if (sections.length) {
    const navLinks = $$('nav a');
    let ticking = false;
    const updateActive = () => {
      let current = 'home';
      sections.forEach((section) => {
        if (window.scrollY >= section.offsetTop - 160) current = section.id;
      });
      navLinks.forEach((a) => a.classList.toggle('on', a.getAttribute('href') === '#' + current));
      ticking = false;
    };
    window.addEventListener('scroll', () => {
      if (!ticking) {
        ticking = true;
        requestAnimationFrame(updateActive);
      }
    }, { passive: true });
  }

  // Click-to-load map (no heavy iframe on first paint)
  const map = $('#loc-map');
  const mapLoad = $('#map-load');
  if (map && mapLoad) {
    mapLoad.addEventListener('click', () => {
      const lat = Number(map.dataset.lat);
      const lng = Number(map.dataset.lng);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
      const d = 0.004;
      const bbox = [lng - d, lat - d * 0.7, lng + d, lat + d * 0.7].map((n) => n.toFixed(5)).join(',');
      const src = 'https://www.openstreetmap.org/export/embed.html?bbox=' + encodeURIComponent(bbox) + '&layer=mapnik&marker=' + encodeURIComponent(lat + ',' + lng);
      map.innerHTML = '<iframe src="' + src + '" title="نقشه موقعیت کلینیک" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>';
      mapLoad.disabled = true;
      mapLoad.textContent = 'نقشه بارگذاری شد';
    });
  }

  // Smooth close for mobile bar links (native smooth scroll already enabled)
  $$('.mobile-bar a[href^="#"]').forEach((a) => {
    a.addEventListener('click', () => {
      const target = document.querySelector(a.getAttribute('href'));
      if (target) target.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
    });
  });
})();
