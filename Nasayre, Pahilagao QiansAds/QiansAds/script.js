(function(){
  "use strict";

  var CYCLE_MS = 20000; // must match --cycle in CSS
  var root = document.documentElement;
  var adframe = document.getElementById('adframe');
  var scrubberFill = document.getElementById('scrubberFill');
  var timeLabel = document.getElementById('timeLabel');
  var captionEl = document.getElementById('caption');
  var playPauseBtn = document.getElementById('playPause');
  var fullscreenBtn = document.getElementById('fullscreenBtn');

  // Captions mirror the eight scenes/timings used in the CSS keyframes.
  var captions = [
    { start: 0.0,  end: 2.4,  text: "Qian's Native Coffee — La Salle corner" },
    { start: 2.2,  end: 5.6,  text: "Coffee made for long study nights and longer talks." },
    { start: 5.4,  end: 8.8,  text: "Fan favorites: iced choco, strawberry native coffee, boxed pastries." },
    { start: 8.6,  end: 11.0, text: "Weekday mornings: second brewed coffee half off, 6–9am." },
    { start: 10.8, end: 13.2, text: "Studying late? Free drip refill after 8pm." },
    { start: 13.0, end: 15.4, text: "New: brown sugar oat latte is on the board." },
    { start: 15.2, end: 17.6, text: "Espresso ₱95 · Cappuccino ₱130 · Cold brew ₱140" },
    { start: 17.4, end: 20.0, text: "142 Taft Corner, Malate — order ahead: 0917 123 4567" }
  ];

  function updateCaption(elapsedSec){
    for (var i = 0; i < captions.length; i++){
      var c = captions[i];
      if (elapsedSec >= c.start && elapsedSec < c.end){
        if (captionEl.textContent !== c.text){ captionEl.textContent = c.text; }
        return;
      }
    }
  }

  // --- Ambient particle variety: randomize a few positions/timings on load ---
  function scatterParticles(){
    var steams = adframe.querySelectorAll('.steam');
    steams.forEach(function(el, i){
      var jitter = (Math.random() * 6 - 3).toFixed(1);
      el.style.left = (28 + i * 7 + parseFloat(jitter)) + '%';
    });
    var beans = adframe.querySelectorAll('.bean');
    beans.forEach(function(el){
      var dur = (7 + Math.random() * 4).toFixed(2);
      var delay = (Math.random() * 6).toFixed(2);
      el.style.animationDuration = dur + 's';
      el.style.animationDelay = delay + 's';
      el.style.left = (6 + Math.random() * 88) + '%';
    });
  }
  scatterParticles();

  // --- Playback clock: drives the scrubber, time label, and captions ---
  var paused = false;
  var pausedAtMs = 0;
  var cycleStart = performance.now();

  function tick(now){
    var elapsedMs = paused ? pausedAtMs : (now - cycleStart) % CYCLE_MS;
    var elapsedSec = elapsedMs / 1000;

    scrubberFill.style.width = ((elapsedMs / CYCLE_MS) * 100).toFixed(2) + '%';
    timeLabel.textContent = elapsedSec.toFixed(1) + 's / ' + (CYCLE_MS/1000).toFixed(1) + 's';
    updateCaption(elapsedSec);

    requestAnimationFrame(tick);
  }
  requestAnimationFrame(tick);

  playPauseBtn.addEventListener('click', function(){
    paused = !paused;
    if (paused){
      pausedAtMs = (performance.now() - cycleStart) % CYCLE_MS;
      root.classList.add('is-paused');
      playPauseBtn.textContent = '▶';
      playPauseBtn.setAttribute('aria-label', 'Play animation');
    } else {
      cycleStart = performance.now() - pausedAtMs;
      root.classList.remove('is-paused');
      playPauseBtn.textContent = '❚❚';
      playPauseBtn.setAttribute('aria-label', 'Pause animation');
    }
  });

  adframe.addEventListener('click', function(){ playPauseBtn.click(); });

  // --- Full screen toggle (real Fullscreen API, for "expand to full screen") ---
  function isFullscreen(){
    return !!(document.fullscreenElement || document.webkitFullscreenElement);
  }
  fullscreenBtn.addEventListener('click', function(e){
    e.stopPropagation();
    var el = document.documentElement;
    if (!isFullscreen()){
      (el.requestFullscreen || el.webkitRequestFullscreen).call(el);
    } else {
      (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    }
  });
  document.addEventListener('fullscreenchange', function(){
    fullscreenBtn.textContent = isFullscreen() ? '⤫' : '⛶';
    fullscreenBtn.setAttribute('aria-label', isFullscreen() ? 'Exit full screen' : 'Enter full screen');
  });

})();