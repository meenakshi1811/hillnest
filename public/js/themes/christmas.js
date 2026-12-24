/**
 * Christmas theme: gentle snowfall over the page.
 * Loaded only while config/themes.php → active = 'christmas', and not on checkout.
 * Skipped for visitors who ask for reduced motion; pauses while the tab is hidden.
 */
(function () {
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  var canvas = document.createElement('canvas');
  canvas.className = 'xmas-snow';
  canvas.setAttribute('aria-hidden', 'true');
  var ctx = canvas.getContext('2d');
  if (!ctx) return;
  document.body.appendChild(canvas);

  var flakes = [];
  var width = 0;
  var height = 0;
  var ratio = 1;
  var running = true;
  var lastTime = 0;
  var wind = 0;

  function flakeCount() {
    // Light touch: fewer flakes on small screens.
    return Math.round(Math.min(70, Math.max(18, width / 26)));
  }

  function makeFlake(anywhere) {
    var size = Math.random() * 2.4 + 1.2;
    return {
      x: Math.random() * width,
      y: anywhere ? Math.random() * height : -10,
      r: size,
      speed: size * 14 + Math.random() * 12, // px per second
      drift: Math.random() * Math.PI * 2,
      sway: Math.random() * 0.8 + 0.4,
      alpha: Math.random() * 0.35 + 0.55,
    };
  }

  function resize() {
    ratio = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

    var target = flakeCount();
    while (flakes.length < target) flakes.push(makeFlake(true));
    flakes.length = target;
  }

  function draw(time) {
    if (!running) return;
    var dt = lastTime ? Math.min((time - lastTime) / 1000, 0.05) : 0.016;
    lastTime = time;
    wind = Math.sin(time / 6000) * 12;

    ctx.clearRect(0, 0, width, height);

    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      f.drift += dt * f.sway;
      f.y += f.speed * dt;
      f.x += (Math.sin(f.drift) * 18 + wind) * dt;

      if (f.y > height + 10) {
        flakes[i] = makeFlake(false);
        continue;
      }
      if (f.x > width + 10) f.x = -10;
      if (f.x < -10) f.x = width + 10;

      // White flake with a faint cool edge, so it shows on light and dark sections.
      ctx.beginPath();
      ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(255, 255, 255, ' + f.alpha + ')';
      ctx.shadowColor = 'rgba(120, 150, 170, 0.55)';
      ctx.shadowBlur = 3;
      ctx.fill();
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
  window.requestAnimationFrame(draw);
})();
