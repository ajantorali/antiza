// ===== SHARED LAYOUT, NAVIGATION & LIGHT ANIMATION ENGINE =====
(function () {
  const $ = s => document.querySelector(s);
  const $$ = s => [...document.querySelectorAll(s)];
  const R = matchMedia("(prefers-reduced-motion: reduce)").matches;
  const page = (location.pathname.split("/").pop() || "index.html").toLowerCase();

  const NAV_LINKS = [
    ["index.html", "Home"], ["features.html", "Features"],
    ["solutions.html", "Solutions"], ["integrations.html", "Integrations"],
    ["pricing.html", "Pricing"], ["resources.html", "Resources"]
  ];

  // Shared SVG defs (Indigo -> Violet -> Cyan gradients for Light mode)
  const svgDefs = document.createElement("div");
  svgDefs.innerHTML = `<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <linearGradient id="ca" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4338CA" stop-opacity=".28"/><stop offset="1" stop-color="#4338CA" stop-opacity="0"/></linearGradient>
    <linearGradient id="cl"><stop offset="0" stop-color="#4338CA"/><stop offset=".5" stop-color="#7C3AED"/><stop offset="1" stop-color="#0284C7"/></linearGradient>
    <linearGradient id="lgd" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#4338CA"/><stop offset="1" stop-color="#7C3AED"/></linearGradient>
  </defs></svg>`;
  document.body.prepend(svgDefs.firstElementChild);

  const logoSVG = `<img class="lo" src="logo.png" alt="" width="108" height="36">`;

  // Inject Header
  const hdr = $("#site-header");
  if (hdr) {
    const isActive = href => page === href || (page === "" && href === "index.html");
    hdr.innerHTML = `
      <header class="nav" id="nav">
        <a class="brand" href="index.html" aria-label="antiza home">${logoSVG}</a>
        <nav class="nl" aria-label="Main navigation">
          ${NAV_LINKS.map(([h, l]) => `<a href="${h}" class="${isActive(h) ? "active" : ""}">${l}</a>`).join("")}
        </nav>
        <div class="na">
          <a class="lk" href="login">Log in</a>
          <a class="lk ${isActive("contact.html") ? "active" : ""}" href="contact.html">Contact</a>
          <a class="btn p" href="register" data-mag>Get started</a>
          <button class="bu" id="bu" aria-label="Menu" aria-expanded="false"><span></span><span></span></button>
        </div>
      </header>
      <div class="mm" id="mm">
        ${NAV_LINKS.map(([h, l]) => `<a href="${h}" class="${isActive(h) ? "active" : ""}">${l}</a>`).join("")}
        <a href="about.html" class="${isActive("about.html") ? "active" : ""}">About</a>
        <a href="login">Log in</a>
        <a href="register">Create business account</a>
        <a href="contact.html" class="${isActive("contact.html") ? "active" : ""}">Contact</a>
      </div>`;
  }

  // Inject Footer
  const ftr = $("#site-footer");
  if (ftr) {
    ftr.innerHTML = `
      <footer><div class="w">
        <div class="fg">
          <div><a class="brand" href="index.html" aria-label="antiza home">${logoSVG}</a><p style="color:var(--mu);margin-top:14px;max-width:300px">Complete business management for growing online businesses.</p><div id="so"></div></div>
          <div><h4>Product</h4><ul><li><a href="features.html">Features</a></li><li><a href="pricing.html">Pricing &amp; Plans</a></li><li><a href="integrations.html">Integrations</a></li><li><a href="solutions.html">Business Solutions</a></li></ul></div>
          <div><h4>Company</h4><ul><li><a href="about.html">About</a></li><li><a href="contact.html">Talk to Sales</a></li><li><a href="contact.html#support">Customer Support</a></li><li><a href="login">Workspace Login</a></li></ul></div>
          <div><h4>Resources</h4><ul><li><a href="resources.html">Help Center &amp; Guides</a></li><li><a href="resources.html#faq">Frequently Asked Questions</a></li><li><a href="index.html#how">How It Works</a></li></ul></div>
          <div><h4>Legal</h4><ul><li><a href="privacy.html">Privacy Policy</a></li><li><a href="terms.html">Terms &amp; Conditions</a></li></ul></div>
        </div>
        <div class="cp"><span>© <span id="yr"></span> <span data-brand></span>. All rights reserved.</span><span>${window.ERP_CFG.tagline}</span></div>
      </div></footer>
      <a class="btn p fb" id="fb" href="register">Get started</a>
      <button class="bt" id="bt" aria-label="Back to top" onclick="scrollTo({top:0})">↑</button>`;
  }
  window.ERP_syncBrand = () => {
    $$("[data-brand]").forEach(e => e.textContent = window.ERP_CFG.brand);
  };
  window.ERP_syncBrand();
  const yr = $("#yr");
  if (yr) yr.textContent = new Date().getFullYear();

  // Word-by-word masked reveal
  $$("[data-words]").forEach(el => {
    let k = 0;
    const html = el.innerHTML.split(/<br\s*\/?>/i).map(line => {
      const tmp = document.createElement("div");
      tmp.innerHTML = line.trim();
      const walk = node => {
        if (node.nodeType === 3) {
          return node.textContent.split(/(\s+)/).map(part => {
            if (!part.trim()) return part;
            return `<span class="wd"><span style="--k:${k++}">${part}</span></span>`;
          }).join("");
        }
        if (node.nodeType === 1) {
          const cls = node.className || "";
          return node.textContent.split(/(\s+)/).map(part => {
            if (!part.trim()) return part;
            return `<span class="wd"><span class="${cls}" style="--k:${k++}">${part}</span></span>`;
          }).join("");
        }
        return "";
      };
      return [...tmp.childNodes].map(walk).join("");
    }).join("<br>");
    el.innerHTML = html;
  });

  // Number counter formats values with English numerals.
  const cnt = e => {
    const n = +e.dataset.n;
    const p = e.dataset.p || "";
    const s = e.dataset.s || "";
    const f = v => p + Math.round(v).toLocaleString("en-US") + s;
    if (R) { e.textContent = f(n); return; }
    const t0 = performance.now();
    (function step(t) {
      const k = Math.min((t - t0) / 1400, 1);
      e.textContent = f(n * (1 - Math.pow(1 - k, 3)));
      if (k < 1) requestAnimationFrame(step);
    })(t0);
  };

  function initObserver() {
    const o = new IntersectionObserver(es => es.forEach(e => {
      if (!e.isIntersecting) return;
      const t = e.target;
      t.classList.add("in");
      o.unobserve(t);
      if (t.id === "mg") setTimeout(() => t.classList.add("m"), R ? 0 : 1100);
      t.querySelectorAll("[data-n]").forEach(cnt);
    }), { threshold: 0.14 });
    $$(".rv,.mg,.sp").forEach(e => o.observe(e));
  }

  let started = 0;
  function go() {
    if (started) return;
    started = 1;
    const ld = $("#ld");
    if (ld) ld.classList.add("h");
    document.body.classList.add("go");
    setTimeout(initObserver, 160);
  }
  addEventListener("load", () => setTimeout(go, 300));
  setTimeout(go, 2000);

  let tk;
  addEventListener("scroll", () => {
    if (tk) return;
    tk = requestAnimationFrame(() => {
      tk = 0;
      const y = scrollY;
      const h = document.documentElement.scrollHeight - innerHeight;
      const nav = $("#nav");
      if (nav) nav.classList.toggle("s", y > 28);
      document.documentElement.style.setProperty("--p", h > 0 ? y / h : 0);
      const bt = $("#bt"), fb = $("#fb");
      if (bt) bt.classList.toggle("show", y > 600);
      if (fb) fb.classList.toggle("show", y > innerHeight * 0.75);
    });
  }, { passive: true });

  const cg = $("#cg");
  const hr = $(".hero, .page-hero");
  addEventListener("pointermove", e => {
    if (e.pointerType === "touch") return;
    if (cg) cg.style.translate = `${e.clientX}px ${e.clientY}px`;
    if (hr) {
      hr.style.setProperty("--mx", (e.clientX / innerWidth - 0.5) * 2);
      hr.style.setProperty("--my", (e.clientY / innerHeight - 0.5) * 2);
    }
  }, { passive: true });

  if (!R) {
    document.addEventListener("pointermove", ev => {
      if (ev.pointerType === "touch") return;
      const spot = ev.target.closest("[data-spot]");
      if (spot) {
        const r = spot.getBoundingClientRect();
        spot.style.setProperty("--sx", `${ev.clientX - r.left}px`);
        spot.style.setProperty("--sy", `${ev.clientY - r.top}px`);
      }
    }, { passive: true });

    $$("[data-mag]").forEach(e => {
      e.addEventListener("pointermove", ev => {
        if (ev.pointerType === "touch") return;
        const r = e.getBoundingClientRect();
        e.style.transform = `translate(${(ev.clientX - r.left - r.width / 2) * 0.22}px, ${(ev.clientY - r.top - r.height / 2) * 0.3}px)`;
      });
      e.addEventListener("pointerleave", () => { e.style.transform = ""; });
    });

    $$("[data-tilt]").forEach(e => {
      e.addEventListener("pointermove", ev => {
        if (ev.pointerType === "touch") return;
        const r = e.getBoundingClientRect();
        e.style.setProperty("--ry", ((ev.clientX - r.left) / r.width - 0.5) * 9 + "deg");
        e.style.setProperty("--rx", -((ev.clientY - r.top) / r.height - 0.5) * 7 + "deg");
      });
      e.addEventListener("pointerleave", () => {
        e.style.setProperty("--rx", "0deg");
        e.style.setProperty("--ry", "0deg");
      });
    });
  }

  const mm = $("#mm"), bu = $("#bu");
  if (mm && bu) {
    const tg = o => {
      mm.classList.toggle("o", o);
      bu.setAttribute("aria-expanded", o);
      document.body.style.overflow = o ? "hidden" : "";
    };
    bu.onclick = () => tg(!mm.classList.contains("o"));
    mm.onclick = e => { if (e.target.closest("a")) tg(false); };
    addEventListener("keydown", e => { if (e.key === "Escape") tg(false); });
  }

  // Light-mode Constellation Canvas
  const cv = $("#hero-canvas");
  if (cv && !R) {
    const ctx = cv.getContext("2d");
    let W = 0, H = 0, pts = [], mx = -999, my = -999;
    const resize = () => {
      W = cv.width = cv.offsetWidth;
      H = cv.height = cv.offsetHeight;
      const count = Math.min(44, Math.floor((W * H) / 25000));
      pts = Array.from({ length: count }, () => ({
        x: Math.random() * W,
        y: Math.random() * H,
        vx: (Math.random() - 0.5) * 0.32,
        vy: (Math.random() - 0.5) * 0.32,
        r: Math.random() * 1.8 + 0.9
      }));
    };
    resize();
    addEventListener("resize", resize);
    addEventListener("pointermove", e => {
      const r = cv.getBoundingClientRect();
      mx = e.clientX - r.left;
      my = e.clientY - r.top;
    }, { passive: true });

    (function draw() {
      ctx.clearRect(0, 0, W, H);
      for (let i = 0; i < pts.length; i++) {
        const p = pts[i];
        p.x += p.vx;
        p.y += p.vy;
        if (p.x < 0 || p.x > W) p.vx *= -1;
        if (p.y < 0 || p.y > H) p.vy *= -1;

        ctx.beginPath();
        ctx.arc(p.x, p.y, p.r, 0, 6.283);
        ctx.fillStyle = "rgba(67, 56, 202, 0.32)";
        ctx.fill();

        for (let j = i + 1; j < pts.length; j++) {
          const q = pts[j];
          const d = Math.hypot(p.x - q.x, p.y - q.y);
          if (d < 130) {
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            ctx.lineTo(q.x, q.y);
            ctx.strokeStyle = `rgba(67, 56, 202, ${(1 - d / 130) * 0.14})`;
            ctx.stroke();
          }
        }
        if (mx > 0) {
          const dm = Math.hypot(p.x - mx, p.y - my);
          if (dm < 160) {
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            ctx.lineTo(mx, my);
            ctx.strokeStyle = `rgba(124, 58, 237, ${(1 - dm / 160) * 0.22})`;
            ctx.stroke();
          }
        }
      }
      requestAnimationFrame(draw);
    })();
  }
})();

