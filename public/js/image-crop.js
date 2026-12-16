// Crop + compress gambar di browser sebelum upload.
// Dipakai foto profil (1:1 lingkaran), banner (3:1), thumbnail
// (16:9), foto artis (1:1), dan foto kategori (1:1). File hasil
// menggantikan file pilihan di input yang sama, jadi jalur simpan
// server (Bunny Storage / lokal) tidak berubah sama sekali.
(function () {
  'use strict';

  var PRESETS = {
    avatar:    { title: 'Crop profile photo', ratio: 1,      outW: 512,  outH: 512,  target: 150 * 1024, shape: 'circle', label: '512×512' },
    banner:    { title: 'Crop banner',        ratio: 3,      outW: 1600, outH: 533,  target: 400 * 1024, shape: 'wide',   label: '1600×533' },
    thumbnail: { title: 'Crop thumbnail',     ratio: 16 / 9, outW: 1280, outH: 720,  target: 300 * 1024, shape: 'wide',   label: '1280×720' },
    artist:    { title: 'Crop artist photo',  ratio: 1,      outW: 512,  outH: 512,  target: 150 * 1024, shape: 'circle', label: '512×512' },
    category:  { title: 'Crop category photo', ratio: 1,     outW: 800,  outH: 800,  target: 250 * 1024, shape: 'square', label: '800×800' }
  };

  var appliedFiles = new WeakMap(); // input -> File hasil crop terakhir
  var applying = false;             // dispatch change hasil Apply lolos intercept

  function fmtBytes(n) {
    if (n >= 1048576) return (n / 1048576).toFixed(2).replace(/\.?0+$/, '') + ' MB';
    return Math.max(1, Math.round(n / 1024)) + ' KB';
  }
  function toast(msg) {
    if (typeof window.toast === 'function') { window.toast(msg); return; }
    var wrap = document.getElementById('toastWrap');
    if (!wrap) { alert(msg); return; }
    var el = document.createElement('div');
    el.className = 'toast show'; el.textContent = msg; wrap.appendChild(el);
    setTimeout(function () { el.remove(); }, 3500);
  }

  // ---- Modal (dibuat sekali, dipakai semua input crop) ----
  var modal, stage, img, frame, zoom, sizeLine, previewCanvas, applyBtn, titleEl, hintEl;
  var state = null; // sesi crop aktif

  function buildModal() {
    modal = document.createElement('div');
    modal.className = 'crop-modal';
    modal.hidden = true;
    modal.innerHTML =
      '<div class="crop-box" role="dialog" aria-modal="true" aria-labelledby="cropTitle">' +
        '<div class="crop-head"><h2 id="cropTitle">Crop image</h2>' +
          '<button type="button" class="crop-x" data-crop-cancel aria-label="Close">×</button></div>' +
        '<p class="crop-hint" data-crop-hint>Drag to move, pinch or use the slider to zoom.</p>' +
        '<div class="crop-stage" data-crop-stage>' +
          '<img alt="" draggable="false">' +
          '<div class="crop-frame" data-crop-frame></div>' +
        '</div>' +
        '<div class="crop-controls">' +
          '<span aria-hidden="true">−</span>' +
          '<input type="range" min="1" max="4" step="0.01" value="1" data-crop-zoom aria-label="Zoom">' +
          '<span aria-hidden="true">+</span>' +
          '<button type="button" class="crop-reset" data-crop-reset>Reset</button>' +
        '</div>' +
        '<div class="crop-result">' +
          '<canvas data-crop-preview width="160" height="160"></canvas>' +
          '<div><b>Result preview</b><p data-crop-size>Preparing…</p></div>' +
        '</div>' +
        '<div class="crop-actions">' +
          '<button type="button" class="crop-btn" data-crop-cancel>Cancel</button>' +
          '<button type="button" class="crop-btn primary" data-crop-apply>Apply</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(modal);
    stage = modal.querySelector('[data-crop-stage]');
    img = stage.querySelector('img');
    frame = modal.querySelector('[data-crop-frame]');
    zoom = modal.querySelector('[data-crop-zoom]');
    sizeLine = modal.querySelector('[data-crop-size]');
    previewCanvas = modal.querySelector('[data-crop-preview]');
    applyBtn = modal.querySelector('[data-crop-apply]');
    titleEl = modal.querySelector('#cropTitle');
    hintEl = modal.querySelector('[data-crop-hint]');

    modal.addEventListener('click', function (e) {
      if (e.target === modal || e.target.closest('[data-crop-cancel]')) cancel();
    });
    applyBtn.addEventListener('click', apply);
    modal.querySelector('[data-crop-reset]').addEventListener('click', function () {
      if (!state) return;
      state.zoom = 1; state.cx = state.natW / 2; state.cy = state.natH / 2;
      zoom.value = '1'; paint(); scheduleEstimate();
    });
    zoom.addEventListener('input', function () {
      if (!state) return;
      state.zoom = parseFloat(zoom.value) || 1;
      clampCenter(); paint(); scheduleEstimate();
    });
    stage.addEventListener('wheel', function (e) {
      if (!state) return;
      e.preventDefault();
      state.zoom = Math.min(4, Math.max(1, state.zoom * (e.deltaY < 0 ? 1.08 : 0.93)));
      zoom.value = String(state.zoom);
      clampCenter(); paint(); scheduleEstimate();
    }, { passive: false });

    // Geser (1 pointer) + pinch zoom (2 pointer).
    var pointers = new Map(), lastPinch = 0;
    stage.addEventListener('pointerdown', function (e) {
      if (!state) return;
      stage.setPointerCapture(e.pointerId);
      pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      lastPinch = 0;
    });
    stage.addEventListener('pointermove', function (e) {
      if (!state || !pointers.has(e.pointerId)) return;
      var prev = pointers.get(e.pointerId);
      pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      var pts = Array.from(pointers.values());
      if (pts.length === 1) {
        var scale = displayScale();
        state.cx -= (e.clientX - prev.x) / scale;
        state.cy -= (e.clientY - prev.y) / scale;
      } else if (pts.length === 2) {
        var dist = Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y);
        if (lastPinch > 0 && dist > 0) {
          state.zoom = Math.min(4, Math.max(1, state.zoom * dist / lastPinch));
          zoom.value = String(state.zoom);
        }
        lastPinch = dist;
      }
      clampCenter(); paint(); scheduleEstimate();
    });
    function endPointer(e) { pointers.delete(e.pointerId); lastPinch = 0; }
    stage.addEventListener('pointerup', endPointer);
    stage.addEventListener('pointercancel', endPointer);

    document.addEventListener('keydown', function (e) {
      if (modal.hidden) return;
      if (e.key === 'Escape') cancel();
    });
    window.addEventListener('resize', function () { if (state && !modal.hidden) layout(); });
  }

  // Skala tampil: gambar menutupi frame (cover) × zoom.
  function coverScale() {
    return Math.max(state.frameW / state.natW, state.frameH / state.natH);
  }
  function displayScale() { return coverScale() * state.zoom; }
  // Pusat crop tidak boleh keluar sampai frame kosong.
  function clampCenter() {
    var halfW = state.frameW / displayScale() / 2;
    var halfH = state.frameH / displayScale() / 2;
    state.cx = Math.min(state.natW - halfW, Math.max(halfW, state.cx));
    state.cy = Math.min(state.natH - halfH, Math.max(halfH, state.cy));
  }
  function layout() {
    var cfg = state.cfg;
    var maxW = Math.min(560, window.innerWidth - 48);
    var maxH = Math.min(window.innerHeight * 0.46, 460);
    var w = maxW, h = w / cfg.ratio;
    if (h > maxH) { h = maxH; w = h * cfg.ratio; }
    if (cfg.shape === 'circle') { w = Math.min(w, 340); h = w; }
    state.frameW = Math.round(w); state.frameH = Math.round(h);
    stage.style.width = state.frameW + 'px';
    stage.style.height = state.frameH + 'px';
    frame.className = 'crop-frame shape-' + cfg.shape;
    clampCenter(); paint();
  }
  function paint() {
    var scale = displayScale();
    img.style.width = (state.natW * scale) + 'px';
    img.style.height = (state.natH * scale) + 'px';
    img.style.left = (state.frameW / 2 - state.cx * scale) + 'px';
    img.style.top = (state.frameH / 2 - state.cy * scale) + 'px';
    drawPreview();
  }
  // Kotak sumber (piksel gambar asli) yang masuk frame.
  function sourceRect() {
    var scale = displayScale();
    var w = state.frameW / scale, h = state.frameH / scale;
    return { x: state.cx - w / 2, y: state.cy - h / 2, w: w, h: h };
  }
  function drawPreview() {
    var cfg = state.cfg, r = sourceRect();
    var pw = 160, ph = Math.max(24, Math.round(pw / cfg.ratio));
    if (previewCanvas.width !== pw || previewCanvas.height !== ph) {
      previewCanvas.width = pw; previewCanvas.height = ph;
    }
    previewCanvas.className = 'crop-preview shape-' + cfg.shape;
    var ctx = previewCanvas.getContext('2d');
    ctx.clearRect(0, 0, pw, ph);
    ctx.drawImage(state.bitmap, r.x, r.y, r.w, r.h, 0, 0, pw, ph);
  }

  // Encode hasil crop: WebP kualitas ~0.82, turun bertahap (lalu
  // skala) sampai di bawah target ukuran. JPEG bila WebP tak didukung.
  function encodeCrop() {
    var cfg = state.cfg, r = sourceRect();
    var scale = Math.min(1, cfg.outW / r.w, cfg.outH / r.h);
    var qualities = [0.82, 0.72, 0.62, 0.52];
    function attempt(s, qi) {
      var w = Math.max(16, Math.round(r.w * s));
      var h = Math.max(16, Math.round(w / cfg.ratio));
      var canvas = document.createElement('canvas');
      canvas.width = w; canvas.height = h;
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#14171c'; ctx.fillRect(0, 0, w, h);
      ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(state.bitmap, r.x, r.y, r.w, r.h, 0, 0, w, h);
      return new Promise(function (resolve) {
        canvas.toBlob(function (blob) {
          if (blob && blob.type === 'image/webp') return resolve({ blob: blob, w: w, h: h });
          canvas.toBlob(function (jpg) { resolve({ blob: jpg, w: w, h: h }); },
            'image/jpeg', qualities[qi]);
        }, 'image/webp', qualities[qi]);
      }).then(function (out) {
        if (!out.blob) throw new Error('encode failed');
        if (out.blob.size <= cfg.target) return out;
        if (qi + 1 < qualities.length) return attempt(s, qi + 1);
        if (s > 0.45) return attempt(s * 0.85, 1);
        return out;
      });
    }
    return attempt(scale, 0);
  }

  var estimateTimer = null, estimateSeq = 0;
  function scheduleEstimate() {
    clearTimeout(estimateTimer);
    var seq = ++estimateSeq;
    sizeLine.textContent = 'Original ' + fmtBytes(state.file.size) + ' → compressing…';
    estimateTimer = setTimeout(function () {
      encodeCrop().then(function (out) {
        if (!state || seq !== estimateSeq) return;
        state.encoded = out;
        var saved = Math.max(0, Math.round((1 - out.blob.size / state.file.size) * 100));
        sizeLine.textContent = 'Original ' + fmtBytes(state.file.size)
          + ' → ' + fmtBytes(out.blob.size) + ' (' + out.w + '×' + out.h + ' '
          + (out.blob.type === 'image/webp' ? 'WebP' : 'JPEG')
          + (saved > 0 ? ', ' + saved + '% smaller' : '') + ')';
      }).catch(function () {
        if (state && seq === estimateSeq) sizeLine.textContent = 'Could not compress this image.';
      });
    }, 220);
  }

  function noteFor(input, text) {
    var note = input.id && document.querySelector('[data-crop-note-for="' + input.id + '"]');
    if (!note) {
      note = document.createElement('p');
      note.className = 'crop-size-note';
      if (input.id) note.dataset.cropNoteFor = input.id;
      var anchor = input.closest('.edit-file-actions, .adm-file') || input;
      anchor.insertAdjacentElement('afterend', note);
    }
    note.textContent = text;
  }

  function setInputFile(input, file) {
    var dt = new DataTransfer();
    if (file) dt.items.add(file);
    input.files = dt.files;
  }
  function dispatchChange(input) {
    applying = true;
    try { input.dispatchEvent(new Event('change', { bubbles: true })); }
    finally { applying = false; }
  }

  function close() {
    modal.hidden = true;
    document.body.classList.remove('crop-open');
    if (state && state.objectUrl) URL.revokeObjectURL(state.objectUrl);
    if (state && state.bitmap && state.bitmap.close) state.bitmap.close();
    state = null;
  }
  function cancel() {
    if (!state) { modal.hidden = true; return; }
    var input = state.input;
    var previous = appliedFiles.get(input) || null;
    close();
    // Batal: kembalikan file hasil crop sebelumnya (atau kosong),
    // preview lama dipulihkan lewat event change biasa.
    setInputFile(input, previous);
    dispatchChange(input);
  }
  function apply() {
    if (!state || applyBtn.disabled) return;
    applyBtn.disabled = true;
    applyBtn.textContent = 'Compressing…';
    var session = state;
    encodeCrop().then(function (out) {
      var ext = out.blob.type === 'image/webp' ? 'webp' : 'jpg';
      var base = (session.file.name || 'image').replace(/\.[^.]+$/, '')
        .replace(/[^a-z0-9-_]+/gi, '-').replace(/^-+|-+$/g, '') || 'image';
      var file = new File([out.blob], base + '.' + ext,
        { type: out.blob.type, lastModified: Date.now() });
      appliedFiles.set(session.input, file);
      var input = session.input, originalSize = session.file.size;
      close();
      setInputFile(input, file);
      dispatchChange(input);
      noteFor(input, 'Cropped & compressed: ' + fmtBytes(originalSize)
        + ' → ' + fmtBytes(file.size) + ' (' + out.w + '×' + out.h + ').');
      toast('Image cropped: ' + fmtBytes(originalSize) + ' → ' + fmtBytes(file.size) + '.');
    }).catch(function () {
      toast('Could not crop this image. Please try another file.');
    }).finally(function () {
      applyBtn.disabled = false;
      applyBtn.textContent = 'Apply';
    });
  }

  function loadBitmap(file) {
    // createImageBitmap menghormati orientasi EXIF foto HP.
    if (window.createImageBitmap) {
      return createImageBitmap(file, { imageOrientation: 'from-image' })
        .catch(function () { return createImageBitmap(file); });
    }
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var image = new Image();
      image.onload = function () { URL.revokeObjectURL(url); resolve(image); };
      image.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
      image.src = url;
    });
  }

  function open(input, file) {
    var cfg = PRESETS[input.dataset.imageCrop] || PRESETS.avatar;
    loadBitmap(file).then(function (bitmap) {
      if (!modal) buildModal();
      var natW = bitmap.width, natH = bitmap.height;
      if (!natW || !natH) throw new Error('decode');
      state = {
        input: input, file: file, cfg: cfg, bitmap: bitmap,
        natW: natW, natH: natH, cx: natW / 2, cy: natH / 2,
        zoom: 1, frameW: 320, frameH: 320, encoded: null,
        objectUrl: URL.createObjectURL(file)
      };
      titleEl.textContent = cfg.title;
      hintEl.textContent = 'Drag to move, pinch or use the slider to zoom. '
        + 'Saved as ' + cfg.label + ' max, compressed before upload.'
        + (file.type === 'image/gif' ? ' Animated GIF becomes a still image.' : '');
      img.src = state.objectUrl;
      zoom.value = '1';
      modal.hidden = false;
      document.body.classList.add('crop-open');
      layout();
      scheduleEstimate();
      applyBtn.focus();
    }).catch(function () {
      setInputFile(input, appliedFiles.get(input) || null);
      toast('This image could not be opened for cropping. Try a JPG, PNG or WebP file.');
    });
  }

  // Intercept pilihan file sebelum handler preview lain jalan;
  // hasil Apply (applying=true) diteruskan ke handler preview biasa.
  document.addEventListener('change', function (e) {
    var input = e.target;
    if (applying || !input || input.type !== 'file' || !input.dataset.imageCrop) return;
    var file = input.files && input.files[0];
    if (!file) return;
    e.stopPropagation();
    open(input, file);
  }, true);
})();
