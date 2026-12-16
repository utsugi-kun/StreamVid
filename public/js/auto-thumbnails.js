// Panel Automatic thumbnails: generate thumbnail video lama yang masih
// gradient, satu per satu dari browser admin/pemilik. Video lokal/URL
// ditangkap frame-nya via canvas (menghindari frame hitam awal sebisa
// mungkin), video Bunny cukup dipicu sync di server. Kegagalan (mis.
// CORS dari host video eksternal) dicatat dan sisanya tetap jalan.
(function () {
  var csrf = document.querySelector('meta[name=csrf-token]')?.content || '';
  var running = false;

  // Tunggu event video dengan batas waktu, supaya satu video macet
  // tidak menggantung seluruh proses massal.
  function waitEvent(video, eventName, ms) {
    return new Promise(function (resolve, reject) {
      var timer = setTimeout(function () { cleanup(); reject(new Error('timeout')); }, ms);
      function cleanup() { clearTimeout(timer); video.removeEventListener(eventName, onOk); video.removeEventListener('error', onErr); }
      function onOk() { cleanup(); resolve(); }
      function onErr() { cleanup(); reject(new Error('load')); }
      video.addEventListener(eventName, onOk);
      video.addEventListener('error', onErr);
    });
  }

  // Rata-rata terang frame (0-255) dari salinan kecil canvas.
  function frameBrightness(canvas) {
    var small = document.createElement('canvas');
    small.width = 32; small.height = 18;
    var ctx = small.getContext('2d');
    ctx.drawImage(canvas, 0, 0, 32, 18);
    var data = ctx.getImageData(0, 0, 32, 18).data;
    var sum = 0;
    for (var i = 0; i < data.length; i += 4) sum += (data[i] + data[i + 1] + data[i + 2]) / 3;
    return sum / (data.length / 4);
  }

  // Tangkap frame video lokal/URL: coba beberapa detik, ambil yang
  // pertama tidak nyaris hitam; bila semua gelap pakai yang terakhir.
  async function captureFrame(url) {
    var video = document.createElement('video');
    video.muted = true; video.playsInline = true; video.preload = 'auto';
    try {
      if (new URL(url, location.href).origin !== location.origin) video.crossOrigin = 'anonymous';
    } catch (e) { video.crossOrigin = 'anonymous'; }
    video.src = url;
    try {
      await waitEvent(video, 'loadedmetadata', 15000);
      var duration = isFinite(video.duration) ? video.duration : 0;
      var tries = [1, 3, 5, duration * 0.25]
        .map(function (t) { return Math.min(t, Math.max(0, duration - 0.1)); })
        .filter(function (t, i, arr) { return arr.indexOf(t) === i; });
      var lastDataUrl = null;
      for (var i = 0; i < tries.length; i++) {
        video.currentTime = tries[i];
        await waitEvent(video, 'seeked', 10000);
        var scale = Math.min(1, 640 / (video.videoWidth || 640));
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(16, Math.round((video.videoWidth || 640) * scale));
        canvas.height = Math.max(16, Math.round((video.videoHeight || 360) * scale));
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        // Canvas tainted (CORS) melempar error di sini -> dilaporkan gagal.
        lastDataUrl = canvas.toDataURL('image/jpeg', 0.82);
        if (frameBrightness(canvas) > 14) return lastDataUrl;
      }
      if (lastDataUrl) return lastDataUrl;
      throw new Error('no frame');
    } catch (e) {
      throw new Error('Could not capture a frame (the video host may block it via CORS).');
    } finally {
      video.removeAttribute('src'); video.load();
    }
  }

  // Kirim satu kandidat ke server; kembalikan {ok, skipped, message, thumbnail_url}.
  async function generateOne(item) {
    var payload = {};
    if (!item.bunny) payload.auto_thumbnail_data = await captureFrame(item.url);
    var res = await fetch('/my-videos/' + item.id + '/auto-thumbnail', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(payload)
    });
    var data = await res.json().catch(function () { return {}; });
    if (!res.ok && !data.message) data.message = 'Server error (HTTP ' + res.status + ').';
    return data;
  }

  // Ganti placeholder di baris daftar dengan thumbnail baru bila terlihat.
  function showThumbnail(id, url) {
    if (!url) return;
    document.querySelectorAll('[data-thumb-for="' + id + '"]').forEach(function (el) {
      var img = document.createElement('img');
      img.src = url; img.alt = ''; img.className = el.className;
      img.setAttribute('data-thumb-for', id);
      el.replaceWith(img);
    });
  }

  // Jalankan daftar kandidat berurutan dengan progress + laporan gagal.
  async function run(items) {
    if (running || !items.length) return;
    running = true;
    var progress = document.getElementById('autoThumbProgress');
    var bar = document.getElementById('autoThumbBar');
    var label = document.getElementById('autoThumbLabel');
    var failures = document.getElementById('autoThumbFailures');
    var summary = document.getElementById('autoThumbSummary');
    var buttons = document.querySelectorAll('[data-auto-thumb-all],[data-auto-thumb-id]');
    buttons.forEach(function (b) { b.disabled = true; });
    if (failures) failures.innerHTML = '';
    if (summary) summary.textContent = '';
    if (progress) progress.hidden = false;
    var done = 0, ok = 0, failed = 0, skipped = 0;
    for (var i = 0; i < items.length; i++) {
      var item = items[i];
      if (label) label.textContent = 'Generating ' + (done + 1) + ' of ' + items.length + ': ' + item.title;
      try {
        var result = await generateOne(item);
        if (result.ok) { ok++; showThumbnail(item.id, result.thumbnail_url); }
        else if (result.skipped) { skipped++; }
        else throw new Error(result.message || 'Failed.');
      } catch (e) {
        failed++;
        if (failures) {
          var li = document.createElement('li');
          li.textContent = item.title + ' — ' + e.message;
          failures.appendChild(li);
        }
      }
      done++;
      if (bar) bar.style.width = Math.round(done * 100 / items.length) + '%';
    }
    if (label) label.textContent = 'Done.';
    if (summary) {
      summary.textContent = 'Generated ' + ok + ' thumbnail' + (ok === 1 ? '' : 's') +
        (skipped ? ', skipped ' + skipped + ' (already has one, or Gradient/manual chosen)' : '') +
        (failed ? ', failed ' + failed + ' (see list above). Failed videos keep the gradient placeholder — upload a thumbnail manually for those, or try again.' : '.');
    }
    // Perbarui hitungan panel; tombol massal mati bila sudah habis.
    var countEl = document.getElementById('autoThumbCount');
    if (countEl) {
      var remaining = Math.max(0, (parseInt(countEl.textContent, 10) || 0) - ok - skipped);
      countEl.textContent = remaining;
      if (remaining === 0) {
        document.querySelectorAll('[data-auto-thumb-all]').forEach(function (b) {
          b.textContent = 'All thumbnails generated'; b.disabled = true; b.dataset.done = '1';
        });
      }
    }
    buttons.forEach(function (b) { if (!b.dataset.done) b.disabled = false; });
    running = false;
  }

  document.querySelectorAll('[data-auto-thumb-all]').forEach(function (btn) {
    btn.addEventListener('click', function () { run(window.autoThumbCandidates || []); });
  });
  document.querySelectorAll('[data-auto-thumb-id]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      run([{ id: btn.dataset.autoThumbId, title: btn.dataset.autoThumbTitle || 'Video',
        bunny: btn.dataset.autoThumbBunny === '1', url: btn.dataset.autoThumbUrl || null }]);
    });
  });
})();
