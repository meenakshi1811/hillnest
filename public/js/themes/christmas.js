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
  var MARGIN = 16; // how far off-screen a flake goes before it wraps

  // Six-armed crystals. Each shape lists the side twigs of one arm as
  // [distance from centre, twig length], both as a fraction of the radius.
  var SHAPES = [
    [[0.5, 0.36], [0.76, 0.22]],
    [[0.62, 0.36]],
    [[0.34, 0.24], [0.58, 0.32], [0.8, 0.18]],
  ];
  // Phones get fewer, smaller, fainter flakes, so text stays easy to read.
  var PHONE = window.innerWidth <= 640;
  var SIZES = PHONE ? [3, 4, 5, 6] : [5, 7, 9, 12]; // radius in px
  var sprites = []; // sprites[shape][size], drawn once so each frame only copies images

  function traceCrystal(c, r, twigs) {
    c.beginPath();
    for (var arm = 0; arm < 6; arm++) {
      var a = (arm * Math.PI) / 3;
      c.moveTo(0, 0);
      c.lineTo(Math.cos(a) * r, Math.sin(a) * r);
      for (var t = 0; t < twigs.length; t++) {
        var x = Math.cos(a) * r * twigs[t][0];
        var y = Math.sin(a) * r * twigs[t][0];
        var len = r * twigs[t][1];
        for (var side = -1; side <= 1; side += 2) {
          var b = a + (side * Math.PI) / 3;
          c.moveTo(x, y);
          c.lineTo(x + Math.cos(b) * len, y + Math.sin(b) * len);
        }
      }
    }
  }

  function makeSprite(r, twigs) {
    var half = r + 3;
    var sprite = document.createElement('canvas');
    sprite.width = sprite.height = Math.ceil(half * 2 * ratio);
    var c = sprite.getContext('2d');
    c.scale(ratio, ratio);
    c.translate(half, half);
    c.lineCap = 'round';
    traceCrystal(c, r, twigs);
    // White crystal over a cool edge, so it shows on light and dark sections.
    var line = Math.max(0.9, r * 0.13);
    c.strokeStyle = 'rgba(96, 140, 176, 0.6)';
    c.lineWidth = line + 1.2;
    c.stroke();
    c.strokeStyle = '#FFFFFF';
    c.lineWidth = line;
    c.stroke();
    return { image: sprite, half: half };
  }

  function buildSprites() {
    sprites = SHAPES.map(function (twigs) {
      return SIZES.map(function (r) { return makeSprite(r, twigs); });
    });
  }

  function flakeCount() {
    if (PHONE) return 9;
    return Math.round(Math.min(70, Math.max(18, width / 26)));
  }

  function makeFlake(anywhere) {
    // Skewed, so small flakes are more common than large ones.
    var size = Math.floor(Math.pow(Math.random(), 1.5) * SIZES.length);
    return {
      x: Math.random() * width,
      y: anywhere ? Math.random() * height : -MARGIN,
      shape: Math.floor(Math.random() * SHAPES.length),
      size: size,
      speed: SIZES[size] * 4 + Math.random() * 14, // px per second
      drift: Math.random() * Math.PI * 2,
      sway: Math.random() * 0.8 + 0.4,
      alpha: PHONE ? Math.random() * 0.2 + 0.3 : Math.random() * 0.3 + 0.7,
      angle: Math.random() * Math.PI,
      spin: (Math.random() - 0.5) * 0.8, // radians per second
    };
  }

  function resize() {
    ratio = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    buildSprites();

    var target = flakeCount();
    while (flakes.length < target) flakes.push(makeFlake(true));
    flakes.length = target;
  }

  function draw(time) {
    if (!running) return;
    var dt = lastTime ? Math.min((time - lastTime) / 1000, 0.05) : 0.016;
    lastTime = time;
    wind = Math.sin(time / 6000) * 12;

    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.globalAlpha = 1;
    ctx.clearRect(0, 0, width, height);

    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      f.drift += dt * f.sway;
      f.angle += f.spin * dt;
      f.y += f.speed * dt;
      f.x += (Math.sin(f.drift) * 18 + wind) * dt;

      if (f.y > height + MARGIN) {
        flakes[i] = makeFlake(false);
        continue;
      }
      if (f.x > width + MARGIN) f.x = -MARGIN;
      if (f.x < -MARGIN) f.x = width + MARGIN;

      var sprite = sprites[f.shape][f.size];
      var cos = Math.cos(f.angle) * ratio;
      var sin = Math.sin(f.angle) * ratio;
      ctx.setTransform(cos, sin, -sin, cos, f.x * ratio, f.y * ratio);
      ctx.globalAlpha = f.alpha;
      ctx.drawImage(sprite.image, -sprite.half, -sprite.half, sprite.half * 2, sprite.half * 2);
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
