/**
 * New Year theme: fireworks in the offer banner's night sky, and a little gold
 * confetti drifting over the page.
 * Loaded only while config/themes.php → active = 'newyear', and not on checkout.
 * Skipped for visitors who ask for reduced motion; pauses while the tab is hidden.
 */
(function () {
  var scriptUrl = document.currentScript && document.currentScript.src;

  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  startFireworks();
  startConfetti();

  /* ── Fireworks: the shared engine (js/festive-fireworks.js), in gold, only inside the banner ── */
  function startFireworks() {
    var banner = document.querySelector('.theme-promo');
    var art = banner && banner.querySelector('.ny-art');
    if (!art || !scriptUrl) return;

    function run() {
      if (!window.HillnestFireworks) return;

      var canvas = document.createElement('canvas');
      canvas.className = 'ny-sky';
      canvas.setAttribute('aria-hidden', 'true');
      banner.insertBefore(canvas, art);

      var show = window.HillnestFireworks.create(canvas, {
        additive: true,
        burstZone: [0.14, 0.42],
        palette: [
          ['#E8B64C', '#FFF0C2'],
          ['#F0CF86', '#FFFFFF'],
          ['#E8894C', '#FFD9B0'],
          ['#7FA2F0', '#E3ECFF'],
          ['#E07A9A', '#FFDCE6'],
        ],
      });

      // No point drawing them once the banner is scrolled away.
      if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
          if (entries[entries.length - 1].isIntersecting) show.start();
          else show.stop();
        }).observe(banner);
      } else {
        show.start();
      }

      // A small celebration when the code is copied.
      var copy = banner.querySelector('[data-copy-coupon]');
      if (copy) {
        copy.addEventListener('click', function () {
          var box = banner.getBoundingClientRect();
          var ticket = copy.closest('.theme-promo__ticket').getBoundingClientRect();
          var y = (ticket.top - box.top) / box.height;
          show.burstAt((ticket.left - box.left) / box.width, y);
          show.burstAt((ticket.right - box.left) / box.width, y);
        });
      }
    }

    if (window.HillnestFireworks) {
      run();
      return;
    }

    // Tells the engine not to start its own full-page show.
    document.body.dataset.fireworks = 'page';
    var engine = document.createElement('script');
    var url = new URL('../festive-fireworks.js', scriptUrl);
    url.search = new URL(scriptUrl).search;
    engine.src = url.href;
    engine.onload = run;
    document.head.appendChild(engine);
  }

  /* ── Gold confetti ── */
  function startConfetti() {
    var canvas = document.createElement('canvas');
    var ctx = canvas.getContext('2d');
    if (!ctx) return;
    canvas.className = 'ny-confetti';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);

    var COLORS = ['#D9AE55', '#F0CF86', '#C08A2B', '#E6BD66', '#2E4275'];
    var MARGIN = 14; // how far off-screen a piece goes before it wraps
    var pieces = [];
    var width = 0;
    var height = 0;
    var ratio = 1;
    var phone = false;
    var running = true;
    var lastTime = 0;

    function makePiece(y, extra) {
      return {
        x: Math.random() * width,
        y: y,
        w: (phone ? 3 : 4) + Math.random() * 3,
        h: (phone ? 5 : 7) + Math.random() * 5,
        star: Math.random() < 0.3,
        color: COLORS[Math.floor(Math.random() * COLORS.length)],
        speed: 24 + Math.random() * 34 + (extra ? 50 : 0), // px per second
        drift: Math.random() * Math.PI * 2,
        angle: Math.random() * Math.PI * 2,
        spin: (Math.random() - 0.5) * 1.6, // radians per second
        flip: Math.random() * Math.PI * 2,
        flipSpeed: 1.5 + Math.random() * 2.5,
        alpha: phone ? 0.45 : 0.65,
        extra: extra, // part of the opening shower: falls once, then is gone
      };
    }

    // Phones get only a few pieces, so text stays easy to read.
    function steadyCount() {
      return phone ? 6 : Math.round(Math.min(20, Math.max(10, width / 80)));
    }

    function resize() {
      ratio = Math.min(window.devicePixelRatio || 1, 2);
      width = window.innerWidth;
      height = window.innerHeight;
      phone = width <= 640;
      canvas.width = Math.round(width * ratio);
      canvas.height = Math.round(height * ratio);

      var extras = pieces.filter(function (p) { return p.extra; });
      var steady = pieces.filter(function (p) { return !p.extra; }).slice(0, steadyCount());
      while (steady.length < steadyCount()) steady.push(makePiece(Math.random() * height, false));
      pieces = steady.concat(extras);
    }

    function drawPiece(p) {
      var cos = Math.cos(p.angle) * ratio;
      var sin = Math.sin(p.angle) * ratio;
      ctx.setTransform(cos, sin, -sin, cos, p.x * ratio, p.y * ratio);
      ctx.fillStyle = p.color;
      ctx.globalAlpha = p.alpha;

      if (p.star) {
        var r = p.h * 0.7;
        var q = r * 0.24;
        ctx.beginPath();
        ctx.moveTo(0, -r);
        ctx.lineTo(q, -q);
        ctx.lineTo(r, 0);
        ctx.lineTo(q, q);
        ctx.lineTo(0, r);
        ctx.lineTo(-q, q);
        ctx.lineTo(-r, 0);
        ctx.lineTo(-q, -q);
        ctx.fill();
        return;
      }

      // Foil turning over in the air: it narrows as it turns edge-on.
      ctx.scale(1, Math.max(0.12, Math.abs(Math.cos(p.flip))));
      ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
    }

    function draw(time) {
      if (!running) return;
      var dt = lastTime ? Math.min((time - lastTime) / 1000, 0.05) : 0.016;
      lastTime = time;

      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(0, 0, canvas.width, canvas.height);

      for (var i = pieces.length - 1; i >= 0; i--) {
        var p = pieces[i];
        p.drift += dt;
        p.angle += p.spin * dt;
        p.flip += p.flipSpeed * dt;
        p.y += p.speed * dt;
        p.x += Math.sin(p.drift) * 20 * dt;

        if (p.y > height + MARGIN) {
          if (p.extra) {
            pieces.splice(i, 1);
            continue;
          }
          pieces[i] = p = makePiece(-MARGIN, false);
        }

        if (p.y > -MARGIN) drawPiece(p);
      }

      window.requestAnimationFrame(draw);
    }

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        running = false;
      } else if (!running) {
        running = true;
        lastTime = 0;
        window.requestAnimationFrame(draw);
      }
    });

    var resizeTimer;
    window.addEventListener('resize', function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(resize, 150);
    });

    resize();

    // Opening shower on the homepage, from above the top edge.
    if (document.querySelector('.theme-promo')) {
      for (var i = 0; i < (phone ? 12 : 44); i++) {
        pieces.push(makePiece(-MARGIN - Math.random() * height * 0.7, true));
      }
    }

    window.requestAnimationFrame(draw);
  }
})();
