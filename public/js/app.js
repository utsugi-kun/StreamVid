// JavaScript StreamVid tanpa build step.
const csrf = document.querySelector('meta[name=csrf-token]')?.content;
// Sidebar: desktop bisa di-hide (tersimpan), mobile jadi drawer + backdrop.
const side = document.getElementById('sidebar');
const backdrop = document.getElementById('sideBackdrop');
const isMobile = () => window.matchMedia('(max-width: 1023px)').matches;
if (side && !isMobile() && localStorage.getItem('sv_sidebar') === 'hidden') side.classList.add('hidden');
function closeDrawer() { side?.classList.remove('open'); backdrop?.classList.remove('show'); }
document.getElementById('sidebarToggle')?.addEventListener('click', () => {
  if (isMobile()) {
    const open = side.classList.toggle('open');
    backdrop?.classList.toggle('show', open);
  } else {
    side.classList.toggle('hidden');
    localStorage.setItem('sv_sidebar', side.classList.contains('hidden') ? 'hidden' : 'shown');
  }
});
backdrop?.addEventListener('click', closeDrawer);
document.getElementById('sidebarClose')?.addEventListener('click', closeDrawer);
side?.querySelectorAll('a').forEach(a => a.addEventListener('click', closeDrawer));
window.addEventListener('resize', () => { if (!isMobile()) closeDrawer(); });
// Dropdown akun di avatar header + panel notifikasi di bell (saling menutup).
const avatarBtn = document.getElementById('avatarBtn'), avatarMenu = document.getElementById('avatarMenu');
const notifBtn = document.getElementById('notifBtn'), notifPanel = document.getElementById('notifPanel');
function closeHeaderPanels(except) {
  if (except !== 'avatar') { avatarMenu?.classList.remove('open'); avatarBtn?.setAttribute('aria-expanded', 'false'); }
  if (except !== 'notif') { notifPanel?.classList.remove('open'); notifBtn?.setAttribute('aria-expanded', 'false'); }
}
avatarBtn?.addEventListener('click', e => {
  e.stopPropagation(); closeHeaderPanels('avatar');
  const open = avatarMenu?.classList.toggle('open');
  avatarBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
});
notifBtn?.addEventListener('click', e => {
  e.stopPropagation(); closeHeaderPanels('notif');
  const open = notifPanel?.classList.toggle('open');
  notifBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
});
document.addEventListener('click', e => {
  if (avatarMenu && !e.target.closest('.avatar-wrap')) closeHeaderPanels('notif');
  if (notifPanel && !e.target.closest('.notif-wrap')) closeHeaderPanels('avatar');
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeHeaderPanels(); });
// Ikon SVG kecil untuk konten dinamis (gaya Lucide).
const svgIcon = (paths, size = 14, filled = false) =>
  `<svg class="icon" width="${size}" height="${size}" viewBox="0 0 24 24" fill="${filled ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
const ICONS = {
  play: '<path d="M5 5a2 2 0 0 1 3.008-1.728l11.997 6.998a2 2 0 0 1 .003 3.458l-12 7A2 2 0 0 1 5 19z"/>',
  pause: '<rect x="14" y="3" width="5" height="18" rx="1"/><rect x="5" y="3" width="5" height="18" rx="1"/>',
  star: '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>',
  heart: '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
  tag: '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
  plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
  minus: '<path d="M5 12h14"/>',
  x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
  eye: '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
  eyeOff: '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/>',
  bellRing: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/><path d="M4 2C2.8 3.7 2 5.7 2 8"/><path d="M22 8c0-2.3-.8-4.3-2-6"/>',
  volume2: '<path d="M11 5 6 9H2v6h4l5 4V5Z"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/>',
  volumeX: '<path d="M11 5 6 9H2v6h4l5 4V5Z"/><path d="m22 9-6 6"/><path d="m16 9 6 6"/>',
  maximize: '<path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/>',
  minimize: '<path d="M8 3v3a2 2 0 0 1-2 2H3"/><path d="M21 8h-3a2 2 0 0 1-2-2V3"/><path d="M3 16h3a2 2 0 0 1 2 2v3"/><path d="M16 21v-3a2 2 0 0 1 2-2h3"/>',
  check: '<path d="M20 6 9 17l-5-5"/>',
  rss: '<path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><path d="M5 20h.01"/>',
};
// Sugesti pencarian berkelompok.
const searchInput = document.getElementById('globalSearch');
const suggest = document.getElementById('suggest');
let suggestTimer;
searchInput?.addEventListener('input', () => {
  clearTimeout(suggestTimer);
  const q = searchInput.value.trim();
  if (!q) { suggest.classList.remove('show'); return; }
  suggestTimer = setTimeout(async () => {
    const data = await (await fetch('/api/suggestions?q=' + encodeURIComponent(q))).json();
    let html = '';
    const group = (title, items) => { if (items.length) html += '<h4>' + title + '</h4>' + items.join(''); };
    group('Tags', data.tags.map(t => `<a href="/?tags[]=${encodeURIComponent(t)}">${svgIcon(ICONS.tag, 14)} ${t}</a>`));
    group('Categories', data.categories.map(c => `<a href="/?categories[]=${encodeURIComponent(c.name)}">${c.photo ? `<img class="avatar" src="${c.photo}">` : ''}${c.name}</a>`));
    group('Artists', data.artists.map(a => `<a href="/artist/${a.slug}">${a.photo ? `<img class="avatar" src="${esc(a.photo)}">` : `<span class="avatar artist-auto" style="background:${esc(a.color || '#6d28d9')}">${esc(a.name.charAt(0).toUpperCase())}</span>`}${esc(a.name)}</a>`));
    group('Videos', data.videos.map(v => `<a href="/watch/${v.slug}">${v.thumb ? `<img src="${v.thumb}">` : ''}${v.title}</a>`));
    group('Uploaders', data.uploaders.map(u => `<a href="/u/${u.username}">${u.avatar ? `<img class="avatar" src="${u.avatar}">` : ''}${u.name} @${u.username}</a>`));
    suggest.innerHTML = html || '<a>No suggestions</a>';
    suggest.classList.add('show');
  }, 200);
});
document.addEventListener('click', e => { if (suggest && !e.target.closest('.searchbox')) suggest.classList.remove('show'); });
// Popup TOS dengan tombol close X.
document.querySelectorAll('[data-tos]').forEach(el => el.addEventListener('click', e => { e.preventDefault(); document.getElementById('tosModal')?.classList.add('open'); }));
document.querySelectorAll('[data-close-modal]').forEach(el => el.addEventListener('click', () => el.closest('.modal')?.classList.remove('open')));
document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.modal.open').forEach(m => m.classList.remove('open')); });
document.querySelectorAll('.modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); }));
// Indikator kekuatan + checklist + confirm password.
const pw = document.getElementById('password'), pw2 = document.getElementById('password_confirmation');
function checkPassword() {
  if (!pw) return;
  const v = pw.value;
  const rules = { len: v.length >= 8, upper: /[A-Z]/.test(v), digit: /\d/.test(v), symbol: /[^A-Za-z0-9\s]/.test(v) };
  const score = Object.values(rules).filter(Boolean).length;
  const segs = document.querySelectorAll('#strengthSegs i'), label = document.getElementById('strengthLabel');
  segs.forEach((seg, i) => seg.className = i < score ? 'on' + score : '');
  if (label) label.textContent = v ? 'Password strength: ' + ['Weak','Weak','Fair','Good','Strong'][score] : '';
  Object.entries(rules).forEach(([k, ok]) => document.getElementById('rule-' + k)?.classList.toggle('ok', ok));
  const match = document.getElementById('matchLabel');
  if (match && pw2) {
    const a = pw.value.trim(), b = pw2.value.trim();
    match.textContent = !b ? '' : (a === b ? 'Passwords match' : (a.startsWith(b) ? '' : 'Passwords do not match'));
    match.style.color = a === b ? '#3fb96b' : '#f2555a';
  }
}
pw?.addEventListener('input', checkPassword); pw2?.addEventListener('input', checkPassword); checkPassword();
document.querySelectorAll('[data-eye]').forEach(btn => btn.addEventListener('click', () => {
  const input = document.getElementById(btn.dataset.eye);
  input.type = input.type === 'password' ? 'text' : 'password';
  btn.innerHTML = svgIcon(input.type === 'password' ? ICONS.eye : ICONS.eyeOff, 18);
}));
// Player bawaan custom persis hosted (Bunny HLS + Quality tetap didukung).
document.querySelectorAll('.player').forEach(player => {
  const video = player.querySelector('video'); if (!video) return;
  const center = player.querySelector('.center-play');
  const seek = player.querySelector('.seek');
  const timePos = player.querySelector('[data-time-pos]');
  const timeTotal = player.querySelector('.time-total');
  const spinner = player.querySelector('.player-spinner');
  const flash = player.querySelector('.player-flash');
  const flashIcon = player.querySelector('[data-flash-icon]');
  const fmt = s => (!isFinite(s) || isNaN(s)) ? '0:00' : Math.floor(s / 60) + ':' + String(Math.floor(s % 60)).padStart(2, '0');
  const knownDuration = parseInt(video.dataset.duration || '0', 10);
  const duration = () => (isFinite(video.duration) && video.duration > 0) ? video.duration : knownDuration;
  const paintSeek = () => {
    if (!seek) return;
    const d = duration(), played = d ? Math.min(100, video.currentTime / d * 100) : 0;
    let buffered = played;
    try { if (video.buffered.length && d) buffered = Math.min(100, video.buffered.end(video.buffered.length - 1) / d * 100); } catch (e) {}
    seek.value = played;
    seek.style.setProperty('--played', played + '%');
    seek.style.setProperty('--buffered', Math.max(buffered, played) + '%');
    if (timePos) timePos.textContent = fmt(video.currentTime);
    if (timeTotal) timeTotal.textContent = ' / ' + fmt(d);
  };
  paintSeek();
  // Lanjut dari posisi terakhir: pill Resumed from m:ss + Restart + X, hilang 7 detik.
  const key = 'sv_pos_' + video.dataset.slug;
  video.addEventListener('loadedmetadata', () => {
    paintSeek();
    const saved = parseFloat(localStorage.getItem(key) || 0);
    if (saved > 5 && saved < duration() - 10) {
      video.currentTime = saved;
      const pill = player.querySelector('.resumed-pill');
      if (pill) {
        pill.querySelector('[data-resumed-text]').textContent = 'Resumed from ' + fmt(saved);
        pill.hidden = false;
        const hide = () => { pill.hidden = true; };
        setTimeout(hide, 7000);
        pill.querySelector('[data-resumed-restart]').onclick = () => { video.currentTime = 0; hide(); };
        pill.querySelector('[data-resumed-close]').onclick = hide;
      }
    }
    const badge = player.querySelector('.res-badge');
    if (badge && video.videoHeight) badge.textContent = video.videoHeight + 'p · ' + video.videoWidth + '×' + video.videoHeight;
  });
  const msgBox = player.querySelector('.player-message');
  const msgText = player.querySelector('[data-player-message]');
  const retryBtn = player.querySelector('[data-player-retry]');
  const againBtn = player.querySelector('[data-watch-again]');
  const showMessage = (text, retry) => {
    if (msgText) msgText.textContent = text;
    if (msgBox) msgBox.hidden = false;
    if (retryBtn) retryBtn.hidden = !retry;
    if (againBtn) againBtn.hidden = true;
    if (center) center.hidden = true;
    if (spinner) spinner.hidden = true;
  };
  const hideMessage = () => { if (msgBox) msgBox.hidden = true; };
  let ended = false;
  const doFlash = playing => {
    if (!flash || !flashIcon) return;
    flashIcon.innerHTML = svgIcon(playing ? ICONS.play : ICONS.pause, 34, true);
    flash.classList.remove('show'); void flash.offsetWidth; flash.classList.add('show');
  };
  const toggle = () => {
    if (ended) { video.currentTime = 0; ended = false; hideMessage(); }
    if (video.paused) { video.play().catch(() => {}); doFlash(true); }
    else { video.pause(); doFlash(false); }
  };
  center?.addEventListener('click', toggle);
  let clickTimer = null;
  video.addEventListener('click', () => {
    if (clickTimer) { clearTimeout(clickTimer); clickTimer = null; toggleFullscreen(); return; }
    clickTimer = setTimeout(() => { clickTimer = null; toggle(); }, 250);
  });
  const playIcon = player.querySelector('[data-play-icon]');
  video.addEventListener('play', () => {
    ended = false; hideMessage();
    if (center) center.hidden = true;
    if (playIcon) playIcon.innerHTML = svgIcon(ICONS.pause, 22, true);
    scheduleHide();
  });
  video.addEventListener('pause', () => {
    if (!ended && center && (!msgBox || msgBox.hidden)) center.hidden = false;
    if (playIcon) playIcon.innerHTML = svgIcon(ICONS.play, 22, true);
    player.classList.remove('hide-controls');
  });
  video.addEventListener('waiting', () => { if (spinner && !video.paused) spinner.hidden = false; });
  video.addEventListener('playing', () => { if (spinner) spinner.hidden = true; });
  video.addEventListener('canplay', () => { if (spinner) spinner.hidden = true; paintSeek(); });
  video.addEventListener('ended', () => {
    ended = true; localStorage.removeItem(key);
    if (msgText) msgText.textContent = '';
    if (msgBox) msgBox.hidden = false;
    if (retryBtn) retryBtn.hidden = true;
    if (againBtn) againBtn.hidden = false;
    if (center) center.hidden = true;
    player.classList.remove('hide-controls');
  });
  againBtn?.addEventListener('click', () => { video.currentTime = 0; ended = false; hideMessage(); video.play().catch(() => {}); });
  const seekTip = player.querySelector('.seek-tooltip');
  seek?.addEventListener('pointermove', e => {
    if (!seekTip || !duration()) return;
    const r = seek.getBoundingClientRect(), ratio = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
    seekTip.textContent = fmt(ratio * duration());
    seekTip.style.left = (ratio * 100) + '%'; seekTip.style.display = 'block';
  });
  seek?.addEventListener('pointerleave', () => { if (seekTip) seekTip.style.display = 'none'; });
  video.addEventListener('timeupdate', () => {
    paintSeek();
    if (video.currentTime > 3 && !ended) localStorage.setItem(key, video.currentTime);
  });
  video.addEventListener('progress', paintSeek);
  video.addEventListener('resize', () => paintBadge(video.videoWidth, video.videoHeight));
  seek?.addEventListener('input', () => { if (duration()) { video.currentTime = seek.value / 100 * duration(); paintSeek(); } });
  player.querySelector('[data-act=play]')?.addEventListener('click', toggle);
  player.querySelector('[data-act=back]')?.addEventListener('click', () => { video.currentTime = Math.max(0, video.currentTime - 10); });
  player.querySelector('[data-act=fwd]')?.addEventListener('click', () => { video.currentTime = Math.min(duration() || video.currentTime + 10, video.currentTime + 10); });
  const vol = player.querySelector('.volume');
  const muteIcon = player.querySelector('[data-mute-icon]');
  const paintMute = () => { if (muteIcon) muteIcon.innerHTML = svgIcon((video.muted || video.volume === 0) ? ICONS.volumeX : ICONS.volume2, 21); };
  if (vol) { vol.value = localStorage.getItem('sv_volume') ?? 1; video.volume = parseFloat(vol.value);
    vol.addEventListener('input', () => { video.volume = parseFloat(vol.value); video.muted = video.volume === 0; localStorage.setItem('sv_volume', vol.value); paintMute(); }); }
  player.querySelector('[data-act=mute]')?.addEventListener('click', () => { video.muted = !video.muted; paintMute(); });
  paintMute();
  // Menu kecepatan persis hosted.
  const speedBtn = player.querySelector('[data-act=speed]');
  const speedMenu = player.querySelector('.speed-menu');
  const speedLabel = player.querySelector('[data-speed-label]');
  const paintSpeed = () => {
    const v = String(video.playbackRate);
    if (speedLabel) speedLabel.textContent = (v === '1' ? '1' : v) + '×';
    speedMenu?.querySelectorAll('[data-speed-value]').forEach(b => {
      const on = parseFloat(b.dataset.speedValue) === video.playbackRate;
      b.classList.toggle('on', on);
      const check = b.querySelector('.speed-check'); if (check) check.hidden = !on;
    });
  };
  video.playbackRate = parseFloat(localStorage.getItem('sv_speed') || '1') || 1;
  paintSpeed();
  speedBtn?.addEventListener('click', e => { e.stopPropagation(); if (speedMenu) speedMenu.hidden = !speedMenu.hidden; });
  speedMenu?.querySelectorAll('[data-speed-value]').forEach(b => b.addEventListener('click', () => {
    video.playbackRate = parseFloat(b.dataset.speedValue);
    localStorage.setItem('sv_speed', b.dataset.speedValue);
    paintSpeed(); speedMenu.hidden = true;
  }));
  document.addEventListener('click', e => { if (speedMenu && !e.target.closest('.speed-wrap')) speedMenu.hidden = true; });
  player.querySelector('[data-act=pip]')?.addEventListener('click', () => document.pictureInPictureElement ? document.exitPictureInPicture() : video.requestPictureInPicture?.().catch(() => {}));
  const fullIcon = player.querySelector('[data-full-icon]');
  function toggleFullscreen() {
    if (document.fullscreenElement || document.webkitFullscreenElement) {
      (document.exitFullscreen || document.webkitExitFullscreen)?.call(document);
    } else if (player.requestFullscreen) {
      // Fullscreen container player; CSS :fullscreen memusatkan video.
      player.requestFullscreen().then(() => {
        // Di HP, kunci landscape untuk video lebar agar tidak nyangkut di atas.
        if (video.videoWidth >= video.videoHeight) screen.orientation?.lock?.('landscape').catch(() => {});
      }).catch(() => {});
    } else if (player.webkitRequestFullscreen) {
      player.webkitRequestFullscreen();
    } else if (video.webkitEnterFullscreen) {
      // iOS Safari: fullscreen hanya bisa dari elemen video.
      video.webkitEnterFullscreen();
    }
  }
  player.querySelector('[data-act=full]')?.addEventListener('click', toggleFullscreen);
  document.addEventListener('fullscreenchange', () => {
    if (fullIcon) fullIcon.innerHTML = svgIcon(document.fullscreenElement ? ICONS.minimize : ICONS.maximize, 20);
    if (!document.fullscreenElement) screen.orientation?.unlock?.();
  });
  let hideTimer;
  function scheduleHide() {
    clearTimeout(hideTimer);
    hideTimer = setTimeout(() => { if (!video.paused && !ended) player.classList.add('hide-controls'); }, 2600);
  }
  ['mousemove','touchstart','click'].forEach(ev => player.addEventListener(ev, () => {
    player.classList.remove('hide-controls'); scheduleHide();
  }, { passive: true }));
  player.tabIndex = 0;
  player.addEventListener('keydown', e => {
    if (e.target.closest('input,textarea,select')) return;
    if (e.key === ' ' || e.key === 'k') { e.preventDefault(); toggle(); }
    if (e.key === 'ArrowLeft') video.currentTime = Math.max(0, video.currentTime - 10);
    if (e.key === 'ArrowRight') video.currentTime += 10;
    if (e.key === 'ArrowUp') { e.preventDefault(); video.volume = Math.min(1, video.volume + 0.1); if (vol) vol.value = video.volume; paintMute(); }
    if (e.key === 'ArrowDown') { e.preventDefault(); video.volume = Math.max(0, video.volume - 0.1); if (vol) vol.value = video.volume; paintMute(); }
    if (e.key === 'f') toggleFullscreen();
    if (e.key === 'm') { video.muted = !video.muted; paintMute(); }
  });
  // HLS Bunny + menu Quality: Auto (ABR) + rendition transcode Bunny
  // (240p-1080p sesuai playlist). Pilihan manual mengunci level dan
  // tersimpan di localStorage; badge resolusi mengikuti level aktif.
  const hlsUrl = video.dataset.hls;
  const showPlayerError = text => showMessage(text, true);
  const qualityBtn = player.querySelector('[data-act=quality]');
  const qualityMenu = player.querySelector('[data-quality-menu]');
  const qualityList = player.querySelector('[data-quality-list]');
  const qualityLabel = player.querySelector('[data-quality-label]');
  const resBadge = player.querySelector('.res-badge');
  let qualityLevels = []; // [{index,height,width}] urut tinggi ke rendah
  const savedQuality = () => localStorage.getItem('sv_quality') || 'auto';
  const paintBadge = (w, h) => { if (resBadge && h) resBadge.textContent = h + 'p · ' + w + '×' + h; };
  const paintQuality = () => {
    const saved = savedQuality();
    if (qualityLabel) qualityLabel.textContent = saved === 'auto' ? 'Auto' : saved + 'p';
    qualityList?.querySelectorAll('[data-quality-value]').forEach(b =>
      b.classList.toggle('on', b.dataset.qualityValue === saved));
  };
  const applyQuality = () => {
    paintQuality();
    if (!hls || !qualityLevels.length) return;
    const saved = savedQuality();
    if (saved === 'auto') { hls.currentLevel = -1; return; } // ABR bebas
    // Kunci ke rendition tersimpan; bila tidak ada di video ini, yang terdekat di bawahnya.
    const target = parseInt(saved, 10);
    const pick = qualityLevels.find(l => l.height === target)
      || qualityLevels.find(l => l.height < target)
      || qualityLevels[qualityLevels.length - 1];
    if (pick) { hls.nextLevel = pick.index; hls.currentLevel = pick.index; }
  };
  qualityBtn?.addEventListener('click', e => {
    e.stopPropagation();
    if (qualityMenu) {
      qualityMenu.hidden = !qualityMenu.hidden;
      qualityBtn.setAttribute('aria-expanded', String(!qualityMenu.hidden));
    }
  });
  document.addEventListener('click', e => {
    if (qualityMenu && !e.target.closest('.quality-wrap')) qualityMenu.hidden = true;
  });
  qualityList?.addEventListener('click', e => {
    const btn = e.target.closest('[data-quality-value]'); if (!btn) return;
    localStorage.setItem('sv_quality', btn.dataset.qualityValue);
    applyQuality();
    if (qualityMenu) qualityMenu.hidden = true;
  });
  paintQuality(); // non-HLS: label Auto/native, menu hanya Auto
  let hls = null;
  const loadHls = () => {
    if (!hlsUrl) return;
    if (window.Hls && Hls.isSupported()) {
      if (hls) hls.destroy();
      hls = new Hls();
      hls.loadSource(hlsUrl); hls.attachMedia(video);
      hls.on(Hls.Events.MANIFEST_PARSED, () => {
        hideMessage(); if (center && video.paused) center.hidden = false;
        // Rendition unik per tinggi, urut 1080p -> 240p.
        const byHeight = new Map();
        hls.levels.forEach((l, i) => { if (l.height && !byHeight.has(l.height)) byHeight.set(l.height, {index:i, height:l.height, width:l.width}); });
        qualityLevels = [...byHeight.values()].sort((a, b) => b.height - a.height);
        if (qualityList) {
          qualityList.innerHTML = '<button type="button" data-quality-value="auto">Auto<span class="speed-check">'
            + svgIcon(ICONS.check, 14) + '</span></button>'
            + qualityLevels.map(l => '<button type="button" data-quality-value="' + l.height + '">'
              + l.height + 'p<span class="speed-check">' + svgIcon(ICONS.check, 14) + '</span></button>').join('');
        }
        applyQuality();
      });
      hls.on(Hls.Events.LEVEL_SWITCHED, (event, data) => {
        const level = hls.levels[data.level];
        if (level) paintBadge(level.width, level.height);
      });
      hls.on(Hls.Events.ERROR, (event, data) => {
        if (!data.fatal) return;
        if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
          showPlayerError('This video could not be loaded. If this keeps happening, check the Bunny library Security settings (Token Authentication off, Allowed domains empty, Block Direct URL File Access off).');
        } else if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
          showPlayerError('This video could not be loaded.');
        } else {
          showPlayerError('This video could not be loaded.');
        }
      });
    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
      video.src = hlsUrl;
    } else {
      showPlayerError('This video could not be loaded.');
    }
  };
  loadHls();
  retryBtn?.addEventListener('click', () => {
    hideMessage(); if (center) center.hidden = false;
    if (hlsUrl) loadHls(); else video.load();
    video.play().catch(() => {});
  });
  video.addEventListener('error', () => {
    if (!video.currentSrc && !hlsUrl) return;
    showPlayerError('This video could not be loaded.');
  }, true);
});
// Panel filter persis hosted: draft state per panel, chip, hitungan, Sort custom.
const filterStateEl = document.getElementById('filterState');
if (filterStateEl) {
  const applied = JSON.parse(filterStateEl.textContent);
  const FACETS = ['tags','categories','artists'];
  let draft = null, openPanelEl = null, countSeq = 0;
  const clone = o => JSON.parse(JSON.stringify(o));
  const lower = s => String(s).toLowerCase();
  // Parameter URL dari state (draft/applied), tanpa page.
  function stateParams(state, forPreview) {
    const p = new URLSearchParams();
    if (state.q) p.set('q', state.q);
    FACETS.forEach(type => {
      state[type].include.forEach(n => { if (!(state.lockedArtist && type==='artists' && !forPreview)) p.append(type+'[]', n); });
      state[type].hide.forEach(n => p.append('excluded_'+type+'[]', n));
    });
    if (state.date_added && state.date_added !== 'any') {
      p.set('date_added', state.date_added);
      if (state.date_added === 'custom') {
        if (state.date_from) p.set('date_from', state.date_from);
        if (state.date_to) p.set('date_to', state.date_to);
      }
    }
    if (state.duration && state.duration !== 'any') {
      p.set('duration', state.duration);
      if (state.duration === 'custom') {
        if (state.duration_min !== '' && state.duration_min != null) p.set('duration_min', state.duration_min);
        if (state.duration_max !== '' && state.duration_max != null) p.set('duration_max', state.duration_max);
      }
    }
    if (state.sort && state.sort !== 'newest') p.set('sort', state.sort);
    return p;
  }
  function navigate(state) {
    smoothNavigate();
    const qs = stateParams(state, false).toString();
    location.href = location.pathname + (qs ? '?' + qs : '');
  }
  // Validasi custom date/duration; Show disabled hanya bila invalid.
  function customError(state) {
    if (state.date_added === 'custom' && state.date_from && state.date_to && state.date_from > state.date_to)
      return 'Start date must be before end date.';
    if (state.duration === 'custom') {
      const min = state.duration_min === '' || state.duration_min == null ? null : Number(state.duration_min);
      const max = state.duration_max === '' || state.duration_max == null ? null : Number(state.duration_max);
      if ((min !== null && (isNaN(min) || min < 0)) || (max !== null && (isNaN(max) || max < 0)))
        return 'Duration must be 0 minutes or more.';
      if (min !== null && max !== null && min > max) return 'Min minutes must not exceed max minutes.';
    }
    return '';
  }
  function syncApply(panel) {
    const err = customError(draft);
    panel.querySelectorAll('[data-filter-error]').forEach(el => {
      const section = el.closest('[data-choice-section]');
      const relevant = section && ((section.dataset.choiceSection==='date_added' && draft.date_added==='custom' && err.includes('date'))
        || (section.dataset.choiceSection==='duration' && draft.duration==='custom' && err.includes('minutes') || section.dataset.choiceSection==='duration' && draft.duration==='custom' && err.includes('Duration')));
      el.hidden = !relevant; el.textContent = relevant ? err : '';
    });
    const btn = panel.querySelector('[data-apply]');
    if (btn) btn.disabled = !!err;
    return !err;
  }
  // Hitungan Show N videos: angka lama tetap, spinner saat menghitung.
  async function updateCount(panel) {
    if (!syncApply(panel)) return;
    const seq = ++countSeq;
    const btn = panel.querySelector('[data-apply]'), spin = panel.querySelector('.show-spinner'), label = panel.querySelector('[data-apply-label]');
    if (spin) spin.hidden = false;
    try {
      const data = await (await fetch('/api/preview-count?' + stateParams(draft, true))).json();
      if (seq !== countSeq || !draft) return;
      const n = Number(data.count || 0);
      if (label) label.textContent = 'Show ' + n.toLocaleString('en-US') + (n === 1 ? ' video' : ' videos');
    } catch (e) { /* error hitung tidak memblokir */ }
    finally { if (seq === countSeq && spin) spin.hidden = true; }
  }
  // Sorot substring cocok dengan accent extrabold.
  function highlight(name, q) {
    const i = lower(name).indexOf(lower(q));
    if (i < 0 || !q) return esc(name);
    return esc(name.slice(0,i)) + '<mark>' + esc(name.slice(i,i+q.length)) + '</mark>' + esc(name.slice(i+q.length));
  }
  function modeOf(type, name) {
    if (draft[type].include.some(n => lower(n) === lower(name))) return 'include';
    if (draft[type].hide.some(n => lower(n) === lower(name))) return 'hide';
    return null;
  }
  function setMode(type, name, mode) {
    draft[type].include = draft[type].include.filter(n => lower(n) !== lower(name));
    draft[type].hide = draft[type].hide.filter(n => lower(n) !== lower(name));
    if (mode) draft[type][mode].push(name);
  }
  // Chip draft di dalam panel, urutan include lalu hide.
  function renderChips(panel) {
    panel.querySelectorAll('[data-facet]').forEach(section => {
      const type = section.dataset.facet, wrap = section.querySelector('[data-draft-chips]');
      if (!wrap) return;
      const chips = [
        ...draft[type].include.map(n => ({n, mode:'include', sign:'+'})),
        ...draft[type].hide.map(n => ({n, mode:'hide', sign:'−'})),
      ];
      wrap.innerHTML = chips.map(c =>
        `<span class="draft-chip ${c.mode}">${c.sign} ${esc(c.n)}<button type="button" data-chip-remove="${esc(c.n)}" aria-label="Remove">${svgIcon(ICONS.x,12)}</button></span>`).join('');
      wrap.querySelectorAll('[data-chip-remove]').forEach(b => b.addEventListener('click', () => {
        setMode(type, b.dataset.chipRemove, null);
        renderChips(panel); renderRows(section); updateCount(panel);
      }));
    });
  }
  // Baris hasil facet dari data terakhir section.
  function renderRows(section) {
    const type = section.dataset.facet, list = section.querySelector('.facet-list');
    const data = section._facetData;
    if (!data) return;
    const q = section.querySelector('input[type=search]').value.trim();
    if (!data.items.length) {
      const singular = {tags:'tags',categories:'categories',artists:'artists'}[type];
      list.innerHTML = `<p class="empty center">No ${singular} match “${esc(q)}”.</p>`;
      return;
    }
    list.innerHTML = data.items.map(item => {
      const mode = modeOf(type, item.name);
      const media = type === 'tags' ? ''
        : item.photo ? `<img class="${type==='categories'?'cat-photo':'artist-avatar'}" src="${esc(item.photo)}" alt="">`
        : type === 'artists' ? `<span class="artist-avatar fallback artist-auto" style="background:${esc(item.color || '#6d28d9')}">${esc(item.name.charAt(0).toUpperCase())}</span>`
        : `<span class="cat-photo fallback">${svgIcon(ICONS.tag,16)}</span>`;
      return `<div class="facet-row ${mode||''}"><span class="who">${media}<span class="ftext"><span class="fname">${highlight(item.name,q)}</span><span class="fcount">${Number(item.count).toLocaleString('en-US')} videos</span></span></span>
        <span class="facet-btns"><button type="button" class="round ${mode==='include'?'on-include':''}" data-mode="include" data-name="${esc(item.name)}" title="Include" aria-label="Include ${esc(item.name)}" aria-pressed="${mode==='include'}">${svgIcon(ICONS.plus,18)}</button>
        <button type="button" class="round ${mode==='hide'?'on-hide':''}" data-mode="hide" data-name="${esc(item.name)}" title="Hide" aria-label="Hide ${esc(item.name)}" aria-pressed="${mode==='hide'}">${svgIcon(ICONS.minus,18)}</button></span></div>`;
    }).join('');
    list.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => {
      const cur = modeOf(type, b.dataset.name);
      setMode(type, b.dataset.name, cur === b.dataset.mode ? null : b.dataset.mode);
      renderRows(section); renderChips(openPanelEl); updateCount(openPanelEl);
    }));
  }
  // Render ulang semua kontrol panel dari draft.
  function renderPanel(panel) {
    panel.querySelectorAll('[data-choice]').forEach(b => {
      const on = draft[b.dataset.choice] === b.dataset.value;
      b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    panel.querySelectorAll('[data-custom]').forEach(box => {
      box.hidden = draft[box.dataset.custom] !== 'custom';
      box.querySelectorAll('input').forEach(i => { i.value = draft[i.name] ?? ''; });
    });
    renderChips(panel);
    panel.querySelectorAll('[data-facet]').forEach(s => renderRows(s));
    syncApply(panel);
  }
  function openPanel(panel) {
    draft = clone(applied); openPanelEl = panel;
    panel.querySelectorAll('[data-facet]').forEach(section => {
      section._facetData = null;
      section.querySelector('input[type=search]').value = '';
      section.querySelector('[data-facet-clear]').classList.remove('show');
      section.querySelector('[data-facet-matches]').textContent = '';
      section.querySelector('.facet-list').innerHTML = '<p class="empty">Type a name…</p>';
    });
    renderPanel(panel);
    panel.classList.add('open');
    updateCount(panel);
  }
  function closePanel() {
    openPanelEl?.classList.remove('open');
    draft = null; openPanelEl = null; countSeq++;
  }
  document.querySelectorAll('[data-open-panel]').forEach(btn => btn.addEventListener('click', () => {
    const panel = document.getElementById(btn.dataset.openPanel);
    if (panel) openPanel(panel);
  }));
  document.querySelectorAll('.filter-panel').forEach(panel => {
    panel.addEventListener('click', e => { if (e.target === panel) closePanel(); });
    panel.querySelector('[data-close-panel]')?.addEventListener('click', closePanel);
    // Pilihan pill duration/date (bukan radio native).
    panel.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => {
      draft[b.dataset.choice] = b.dataset.value;
      renderPanel(panel); updateCount(panel);
    }));
    panel.querySelectorAll('[data-custom] input').forEach(i => i.addEventListener('input', () => {
      draft[i.name] = i.value; syncApply(panel); updateCount(panel);
    }));
    // Reset/Clear all: hanya kosongkan draft, panel tetap terbuka.
    panel.querySelector('[data-clear]')?.addEventListener('click', () => {
      const kind = panel.dataset.panel;
      if (kind === 'all') {
        FACETS.forEach(t => { if (!(applied.lockedArtist && t==='artists')) draft[t] = {include:[],hide:[]}; });
        draft.date_added = 'any'; draft.date_from = draft.date_to = null;
        draft.duration = 'any'; draft.duration_min = draft.duration_max = null;
      } else if (kind === 'duration') {
        draft.duration = 'any'; draft.duration_min = draft.duration_max = null;
      } else {
        draft[kind] = {include:[],hide:[]};
      }
      renderPanel(panel); updateCount(panel);
    });
    panel.querySelector('[data-apply]')?.addEventListener('click', () => {
      if (syncApply(panel)) navigate(draft);
    });
    // Pencarian facet: kosong sebelum ketik, debounce ringan, urutan dari server.
    panel.querySelectorAll('[data-facet]').forEach(section => {
      const type = section.dataset.facet, input = section.querySelector('input[type=search]');
      const list = section.querySelector('.facet-list'), matches = section.querySelector('[data-facet-matches]');
      const clearBtn = section.querySelector('[data-facet-clear]');
      let timer, seq = 0;
      clearBtn?.addEventListener('click', () => {
        input.value = ''; clearBtn.classList.remove('show'); section._facetData = null;
        matches.textContent = ''; list.innerHTML = '<p class="empty">Type a name…</p>'; input.focus();
      });
      input?.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        clearBtn?.classList.toggle('show', !!input.value);
        if (!q) { section._facetData = null; matches.textContent = ''; list.innerHTML = '<p class="empty">Type a name…</p>'; return; }
        const mySeq = ++seq;
        timer = setTimeout(async () => {
          try {
            const data = await (await fetch(`/api/facets?type=${type}&q=${encodeURIComponent(q)}`)).json();
            if (mySeq !== seq || input.value.trim() !== q) return;
            section._facetData = data;
            const total = data.total ?? data.items.length;
            matches.textContent = total > 50
              ? `Showing 50 of ${total.toLocaleString('en-US')} matches. Keep typing to narrow the list.`
              : total ? `${total.toLocaleString('en-US')} ${total===1?'match':'matches'}` : '';
            renderRows(section);
          } catch (e) {}
        }, 120);
      });
    });
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && openPanelEl) closePanel(); });
  // Chip aktif homepage: hapus langsung, Reset all pertahankan sort+search.
  document.querySelectorAll('[data-remove-chip]').forEach(b => b.addEventListener('click', () => {
    const state = clone(applied), key = b.dataset.key, value = b.dataset.value;
    if (key === 'date_added') { state.date_added = 'any'; state.date_from = state.date_to = null; }
    else if (key === 'duration') { state.duration = 'any'; state.duration_min = state.duration_max = null; }
    else if (key.startsWith('excluded_')) { const t = key.slice(9); state[t].hide = state[t].hide.filter(n => lower(n) !== lower(value)); }
    else state[key].include = state[key].include.filter(n => lower(n) !== lower(value));
    navigate(state);
  }));
  document.querySelector('[data-reset-all]')?.addEventListener('click', () => {
    const state = clone(applied);
    FACETS.forEach(t => { if (!(applied.lockedArtist && t==='artists')) state[t] = {include:[],hide:[]}; });
    state.date_added = 'any'; state.date_from = state.date_to = null;
    state.duration = 'any'; state.duration_min = state.duration_max = null;
    navigate(state);
  });
  // Sort dropdown custom.
  const sortBtn = document.getElementById('sortBtn'), sortMenu = document.getElementById('sortMenu');
  sortBtn?.addEventListener('click', e => {
    e.stopPropagation();
    const open = sortMenu.classList.toggle('show');
    sortBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  sortMenu?.querySelectorAll('[data-sort]').forEach(b => b.addEventListener('click', () => {
    const state = clone(applied); state.sort = b.dataset.sort; navigate(state);
  }));
  document.addEventListener('click', e => {
    if (sortMenu && !e.target.closest('.sort-wrap')) { sortMenu.classList.remove('show'); sortBtn?.setAttribute('aria-expanded','false'); }
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') sortMenu?.classList.remove('show'); });
}
// Input chip dengan dropdown rekomendasi (artist/category/tags).
document.querySelectorAll('.chips-input').forEach(box => {
  const type = box.dataset.type, free = box.dataset.free === '1', max = parseInt(box.dataset.max || 10);
  const input = box.querySelector('input[type=text]'), dropdown = box.querySelector('.dropdown');
  const hiddenName = box.dataset.name;
  const values = () => [...box.querySelectorAll('input[type=hidden]')].map(i => i.value);
  const counter = box.id ? document.querySelector('[data-count-for="' + box.id + '"]') : null;
  const paintCount = () => { if (counter) counter.textContent = values().length + ' / ' + max; };
  function addChip(name) {
    name = name.trim(); if (!name || values().includes(name) || values().length >= max) return;
    const chip = document.createElement('span'); chip.className = 'chip';
    chip.innerHTML = `${name} <button type="button" aria-label="Remove">${svgIcon(ICONS.x, 12)}</button>`;
    const hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = hiddenName + '[]'; hidden.value = name;
    chip.appendChild(hidden);
    chip.querySelector('button').onclick = () => { chip.remove(); paintCount(); };
    box.insertBefore(chip, input); input.value = ''; dropdown.classList.remove('show'); paintCount();
  }
  box.querySelectorAll('.chip button').forEach(b => b.onclick = () => { b.closest('.chip').remove(); paintCount(); });
  if (box.id) document.querySelector('[data-add-for="' + box.id + '"]')?.addEventListener('click', () => { addChip(input.value); input.focus(); });
  paintCount();
  let timer;
  input.addEventListener('input', () => {
    clearTimeout(timer); const q = input.value.trim();
    if (!q) { dropdown.classList.remove('show'); return; }
    timer = setTimeout(async () => {
      const data = await (await fetch(`/api/field-suggestions?type=${type}&q=${encodeURIComponent(q)}`)).json();
      let html = data.items.map(i => `<a href="#" data-name="${esc(i.name)}">${i.photo ? `<img src="${esc(i.photo)}">` : (type === 'artists' ? `<span class="artist-auto" style="background:${esc(i.color || '#6d28d9')}">${esc(i.name.charAt(0).toUpperCase())}</span>` : '')}<span><b>${esc(i.name)}</b><br><span class="meta">${i.count} videos</span></span></a>`).join('');
      if (free) html += `<a href="#" data-name="${q}">Add tag “${q}”</a>`;
      dropdown.innerHTML = html || '<a>No matches</a>'; dropdown.classList.add('show');
      dropdown.querySelectorAll('a[data-name]').forEach(a => a.onclick = e => { e.preventDefault(); addChip(a.dataset.name); });
    }, 200);
  });
  input.addEventListener('keydown', e => {
    if ((e.key === 'Enter' || e.key === ',') && free) { e.preventDefault(); addChip(input.value); }
    if (e.key === 'Backspace' && !input.value) { box.querySelector('.chip:last-of-type')?.remove(); paintCount(); }
  });
  box.closest('form')?.addEventListener('submit', () => { if (free && input.value.trim()) addChip(input.value); });
});

// ===== Seamless: like/favourite/rating/subscribe/komentar tanpa reload =====
// Form biasa tetap jadi fallback bila JS/fetch gagal.
function toast(message) {
  const wrap = document.getElementById('toastWrap'); if (!wrap) return;
  const el = document.createElement('div'); el.className = 'toast'; el.textContent = message;
  wrap.appendChild(el);
  requestAnimationFrame(() => el.classList.add('show'));
  setTimeout(() => { el.classList.remove('show'); setTimeout(() => el.remove(), 300); }, 2600);
}
function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }
function applySummary(data) {
  document.querySelectorAll('[data-vote-btn]').forEach(b => {
    b.classList.toggle('on-like', data.myVote === 'like' && b.dataset.voteBtn === 'like');
    b.classList.toggle('on-dislike', data.myVote === 'dislike' && b.dataset.voteBtn === 'dislike');
  });
  document.querySelectorAll('[data-fav-btn]').forEach(b => {
    b.classList.toggle('on-fav', !!data.isFav);
    const ic = b.querySelector('.icon'); if (ic) ic.setAttribute('fill', data.isFav ? 'currentColor' : 'none');
  });
  document.querySelectorAll('[data-star]').forEach(b => {
    const on = (data.myRating || 0) >= parseInt(b.dataset.star);
    b.classList.toggle('on', on);
    const ic = b.querySelector('.icon'); if (ic) ic.setAttribute('fill', on ? 'currentColor' : 'none');
  });
  const likeLabel = document.querySelector('[data-like-label]');
  if (likeLabel) likeLabel.textContent = (data.likePercent !== null && data.likePercent !== undefined
    ? data.likePercent + '%' : 'Like');
  document.querySelectorAll('[data-vote-btn] .icon').forEach(ic => {
    const btn = ic.closest('[data-vote-btn]');
    ic.setAttribute('fill', data.myVote === btn.dataset.voteBtn ? 'currentColor' : 'none');
  });
  const avgText = document.querySelector('[data-avg-text]');
  if (avgText && data.avgRating) avgText.textContent = String(data.avgRating).replace(/\.0$/, '');
  const rc = document.querySelector('[data-ratings-count]');
  if (rc && data.ratingsCount !== undefined) rc.textContent = data.ratingsCount;
  const rw = document.querySelector('[data-ratings-word]');
  if (rw && data.ratingsCount !== undefined) rw.textContent = data.ratingsCount === 1 ? 'rating' : 'ratings';
  const myRating = document.querySelector('[data-my-rating]');
  if (myRating) {
    myRating.hidden = !data.myRating;
    const v = myRating.querySelector('[data-my-rating-value]');
    if (v) v.textContent = data.myRating || '';
  }
  document.querySelectorAll('[data-comment-count]').forEach(cc => {
    if (data.commentsCount !== undefined) cc.textContent = data.commentsCount;
  });
  const err = document.querySelector('[data-action-error]');
  if (err) err.hidden = true;
}

// Editor tag watch: hidden, dibuka ikon +, chips+x seperti upload,
// Cancel memulihkan, Save AJAX tanpa reload (fallback submit biasa).
(function tagsEditor() {
  const form = document.querySelector('[data-tags-editor]');
  const openBtn = document.querySelector('[data-tags-open]');
  if (!form || !openBtn) return;
  const box = form.querySelector('.chips-input');
  const input = box.querySelector('input[type=text]');
  const display = document.querySelector('[data-tags-display]');
  const err = form.querySelector('[data-tags-error]');
  const values = () => [...box.querySelectorAll('input[type=hidden]')].map(i => i.value);
  let original = values();
  function rebuild(list) {
    box.querySelectorAll('.chip').forEach(c => c.remove());
    list.forEach(name => {
      const chip = document.createElement('span'); chip.className = 'chip';
      chip.innerHTML = `${esc(name)} <button type="button" aria-label="Remove">${svgIcon(ICONS.x, 12)}</button>`;
      const hidden = document.createElement('input');
      hidden.type = 'hidden'; hidden.name = 'tags[]'; hidden.value = name;
      chip.appendChild(hidden);
      chip.querySelector('button').onclick = () => chip.remove();
      box.insertBefore(chip, input);
    });
    input.value = '';
  }
  function open() { form.hidden = false; openBtn.hidden = true; input.focus(); }
  function close() { form.hidden = true; openBtn.hidden = false; err.hidden = true; }
  openBtn.addEventListener('click', open);
  form.querySelector('[data-tags-cancel]').addEventListener('click', () => { rebuild(original); close(); });
  // Tombol Edit Tags di Manage Videos: ?edit-tags=1 membuka editor.
  if (new URLSearchParams(location.search).get('edit-tags') === '1') {
    open(); document.getElementById('tags-panel')?.scrollIntoView({behavior:'smooth', block:'center'});
  }
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (input.value.trim()) { /* chip terakhir dari teks bebas */ 
      const v = input.value.trim().toLowerCase();
      if (!values().includes(v) && values().length < 12) rebuild([...values(), v]);
    }
    const btn = form.querySelector('[data-tags-save]');
    btn.disabled = true; btn.textContent = 'Saving…';
    try {
      const res = await fetch(form.action, {method:'POST', body:new FormData(form),
        headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(data.message || 'Could not save tags.');
      original = data.tags || values();
      rebuild(original);
      display.innerHTML = original.length
        ? original.map(t => `<a class="chip watch-chip" href="/?tags[]=${encodeURIComponent(t)}">${esc(t)}</a>`).join('')
        : '<span class="watch-empty">—</span>';
      close(); toast('Tags updated.');
    } catch (ex) {
      err.textContent = ex.message; err.hidden = false;
    } finally { btn.disabled = false; btn.textContent = 'Save'; }
  });
})();

// Reply/Delete komentar persis hosted (form balasan + konfirmasi inline).
document.addEventListener('click', e => {
  const replyToggle = e.target.closest('[data-reply-toggle]');
  if (replyToggle) {
    const form = replyToggle.closest('.comment')?.querySelector('.reply-form');
    if (form) { form.hidden = !form.hidden; if (!form.hidden) form.querySelector('textarea')?.focus(); }
  }
  if (e.target.closest('[data-reply-cancel]')) {
    const form = e.target.closest('.reply-form'); if (form) form.hidden = true;
  }
  const delToggle = e.target.closest('[data-delete-toggle]');
  if (delToggle) {
    const confirm = delToggle.closest('.comment-actions')?.querySelector('[data-delete-confirm]');
    if (confirm) confirm.hidden = false;
    delToggle.hidden = true;
  }
  if (e.target.closest('[data-delete-cancel]')) {
    const actions = e.target.closest('.comment-actions');
    const confirm = actions?.querySelector('[data-delete-confirm]'); if (confirm) confirm.hidden = true;
    const toggle = actions?.querySelector('[data-delete-toggle]'); if (toggle) toggle.hidden = false;
  }
  const banToggle = e.target.closest('[data-ban-toggle]');
  if (banToggle) {
    const confirm = banToggle.closest('.comment-actions')?.querySelector('[data-ban-confirm]');
    if (confirm) confirm.hidden = false;
    banToggle.hidden = true;
  }
  if (e.target.closest('[data-ban-cancel]')) {
    const actions = e.target.closest('.comment-actions');
    const confirm = actions?.querySelector('[data-ban-confirm]'); if (confirm) confirm.hidden = true;
    const toggle = actions?.querySelector('[data-ban-toggle]'); if (toggle) toggle.hidden = false;
  }
});
document.querySelectorAll('form[data-ajax]').forEach(form => {
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const kind = form.dataset.ajax;
    const btn = e.submitter || form.querySelector('button[type=submit],button:not([type])');
    if (form.dataset.busy) return;
    form.dataset.busy = '1'; btn?.classList.add('loading'); btn?.classList.remove('pop'); void btn?.offsetWidth; btn?.classList.add('pop');
    const submitLabel = btn?.dataset.commentSubmit !== undefined ? btn.textContent : null;
    if (submitLabel !== null) btn.textContent = 'Sending…';
    try {
      const body = new FormData(form);
      if (e.submitter?.name) body.set(e.submitter.name, e.submitter.value);
      const res = await fetch(form.action, {
        method: 'POST', body,
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf || '' },
        credentials: 'same-origin'
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if (kind === 'vote' || kind === 'favourite' || kind === 'rate') {
        applySummary(data);
        toast(kind === 'vote' ? (data.myVote ? data.myVote[0].toUpperCase() + data.myVote.slice(1) + ' saved' : 'Vote removed')
          : kind === 'favourite' ? (data.isFav ? 'Added to favourites' : 'Removed from favourites')
          : 'Rated ' + data.myRating + ' stars');
      } else if (kind === 'subscribe') {
        const b = form.querySelector('[data-subscribe-btn]');
        if (b) { b.classList.toggle('on', !!data.isSubscribed);
          b.innerHTML = svgIcon(data.isSubscribed ? ICONS.bellRing : ICONS.rss, 16)
            + ' <span data-subscribe-label>' + (data.isSubscribed ? 'Subscribed' : 'Subscribe') + '</span>'; }
        const sc = document.querySelector('[data-subscriber-count]');
        if (sc) sc.textContent = data.subscribers;
        toast(data.isSubscribed ? 'Subscribed' : 'Unsubscribed');
      } else if (kind === 'comment' && data.comment) {
        const c = data.comment;
        const html = '<span class="cavatar-fallback">' + esc((c.userName || '?').charAt(0).toUpperCase()) + '</span>'
          + '<div class="cbody"><div class="comment-head"><b><a href="/u/' + esc(c.username) + '">' + esc(c.userName) + '</a></b>'
          + '<span class="comment-username">@' + esc(c.username) + '</span>'
          + '<span class="comment-time">' + esc(c.time) + '</span></div><p>' + esc(c.body) + '</p></div>';
        const div = document.createElement('div');
        div.className = 'comment new-comment' + (c.parent_id ? ' reply' : '');
        div.dataset.commentId = c.id; div.innerHTML = html;
        if (c.parent_id) {
          const parent = document.querySelector('[data-comment-id="' + c.parent_id + '"]');
          (parent || document.getElementById('comments'))?.appendChild(div);
        } else {
          const list = document.querySelector('[data-comment-list]');
          list?.querySelector('[data-comments-empty]')?.remove();
          const first = list?.querySelector('.comment:not(.reply)');
          first ? list.insertBefore(div, first) : list?.appendChild(div);
        }
        form.querySelector('textarea,input[name=body]')?.value !== undefined
          && (form.querySelector('textarea,input[name=body]').value = '');
        document.querySelectorAll('[data-comment-count]').forEach(cc => cc.textContent = data.commentsCount);
        if (form.classList.contains('reply-form')) form.hidden = true;
        div.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        toast('Comment posted');
      } else if (kind === 'delete-comment') {
        document.querySelector('[data-comment-id="' + data.deletedId + '"]')?.remove();
        document.querySelectorAll('[data-comment-count]').forEach(cc => cc.textContent = data.commentsCount);
        toast('Comment deleted');
      }
    } catch (err) {
      const actionError = document.querySelector('[data-action-error]');
      if (actionError && (kind === 'vote' || kind === 'favourite' || kind === 'rate')) {
        actionError.textContent = 'Something went wrong. Please try again.';
        actionError.hidden = false;
      } else {
        // Fallback: kirim form biasa agar aksi tetap jalan.
        form.removeAttribute('data-ajax'); form.submit();
      }
    } finally {
      delete form.dataset.busy; btn?.classList.remove('loading');
      if (submitLabel !== null && btn) btn.textContent = submitLabel;
    }
  });
});
// Navigasi filter/sort/pagination/search: loading halus + pulihkan scroll.
try {
  const savedScroll = sessionStorage.getItem('sv_scroll');
  if (savedScroll !== null) { sessionStorage.removeItem('sv_scroll');
    requestAnimationFrame(() => window.scrollTo(0, parseInt(savedScroll, 10) || 0)); }
} catch (e) {}
function smoothNavigate() {
  document.body.classList.add('page-loading');
  try { sessionStorage.setItem('sv_scroll', String(window.scrollY)); } catch (e) {}
}
document.querySelectorAll('.pagination a').forEach(el => el.addEventListener('click', smoothNavigate));
document.querySelector('.searchbox')?.addEventListener('submit', smoothNavigate);
window.addEventListener('pageshow', () => document.body.classList.remove('page-loading'));
// Pill thumbnail upload: Automatic frame / Upload image.
document.querySelectorAll('[data-thumb-mode]').forEach(btn => btn.addEventListener('click', () => {
  document.querySelectorAll('[data-thumb-mode]').forEach(b => {
    const on = b === btn;
    b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
  });
  const file = document.getElementById('thumbnailFile');
  if (file) { file.hidden = btn.dataset.thumbMode !== 'upload'; if (file.hidden) file.value = ''; }
}));

// Edit Profile: counter bio hidup + preview banner/avatar sebelum disimpan.
document.querySelectorAll('[data-counter]').forEach(area => {
  const counter = document.getElementById(area.dataset.counter);
  const paint = () => { if (counter) counter.textContent = area.value.length; };
  area.addEventListener('input', paint); paint();
});
document.querySelectorAll('input[type=file][data-preview-bg], input[type=file][data-preview-img]').forEach(fileInput => {
  fileInput.addEventListener('change', () => {
    const file = fileInput.files?.[0]; if (!file) return;
    const url = URL.createObjectURL(file);
    if (fileInput.dataset.previewBg) {
      const box = document.getElementById(fileInput.dataset.previewBg);
      if (box) { box.style.backgroundImage = 'linear-gradient(rgba(0,0,0,.25),rgba(0,0,0,.25)),url(' + url + ')'; box.querySelector('.edit-banner-empty')?.remove(); }
    }
    if (fileInput.dataset.previewImg) {
      const img = document.getElementById(fileInput.dataset.previewImg);
      if (img && img.tagName === 'IMG') img.src = url;
      else if (img) {
        const replacement = document.createElement('img');
        replacement.className = 'edit-avatar'; replacement.id = img.id; replacement.src = url; replacement.alt = '';
        img.replaceWith(replacement);
      }
    }
  });
});
// My Videos: Delete dua langkah inline (Yes/Cancel), bukan confirm().
document.addEventListener('click', e => {
  const delBtn = e.target.closest('[data-my-delete]');
  if (delBtn) {
    const confirmBox = delBtn.closest('.my-actions')?.querySelector('.my-delete-confirm');
    if (confirmBox) { confirmBox.hidden = false; delBtn.hidden = true; }
  }
  const cancelBtn = e.target.closest('[data-my-delete-cancel]');
  if (cancelBtn) {
    const actions = cancelBtn.closest('.my-actions');
    const confirmBox = actions?.querySelector('.my-delete-confirm');
    if (confirmBox) confirmBox.hidden = true;
    const toggle = actions?.querySelector('[data-my-delete]');
    if (toggle) toggle.hidden = false;
  }
});
// Tab seamless profile My Videos | My Favourites: ganti tanpa reload,
// hash diperbarui agar bisa dibagikan / tetap setelah pagination.
(function () {
  const tabs = document.querySelectorAll('[data-profile-tab]');
  if (!tabs.length) return;
  const panels = document.querySelectorAll('[data-profile-panel]');
  function show(name, push) {
    tabs.forEach(t => {
      const on = t.dataset.profileTab === name;
      t.classList.toggle('active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    panels.forEach(p => { p.hidden = p.dataset.profilePanel !== name; });
    if (push) history.replaceState(null, '', '#my-' + name);
  }
  tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.profileTab, true)));
  if (location.hash === '#my-favourites') show('favourites', false);
  else if (location.hash === '#my-videos') show('videos', false);
})();


// ===== Watch: Share, More (embed + copy link), Playlist =====
async function copyText(text, okMsg) {
  try { await navigator.clipboard.writeText(text); toast(okMsg); return true; }
  catch (e) {
    const ta = document.createElement('textarea');
    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    let ok = false; try { ok = document.execCommand('copy'); } catch (err) {}
    ta.remove(); toast(ok ? okMsg : 'Copy failed. Long-press to copy manually.');
    return ok;
  }
}
document.querySelector('[data-share-btn]')?.addEventListener('click', async e => {
  const btn = e.currentTarget;
  const url = btn.dataset.shareUrl || location.href;
  if (navigator.share) {
    try { await navigator.share({title: btn.dataset.shareTitle || document.title, url}); return; }
    catch (err) { if (err && err.name === 'AbortError') return; }
  }
  copyText(url, 'Link copied.');
});
(function morePanel() {
  const openBtn = document.querySelector('[data-more-open]');
  const panel = document.querySelector('[data-more-panel]');
  if (!openBtn || !panel) return;
  openBtn.addEventListener('click', () => {
    panel.hidden = !panel.hidden;
    openBtn.setAttribute('aria-expanded', String(!panel.hidden));
    if (!panel.hidden) panel.scrollIntoView({behavior:'smooth', block:'nearest'});
  });
  panel.querySelectorAll('[data-copy-target]').forEach(btn => btn.addEventListener('click', () => {
    const input = btn.dataset.copyTarget === 'embed'
      ? panel.querySelector('[data-embed-code]') : panel.querySelector('[data-video-link]');
    if (input) { input.select(); copyText(input.value,
      btn.dataset.copyTarget === 'embed' ? 'Embed code copied.' : 'Link copied.'); }
  }));
})();
(function playlistModal() {
  const modal = document.querySelector('[data-playlist-modal]');
  const openBtn = document.querySelector('[data-playlist-open]');
  if (!modal || !openBtn) return;
  const slug = document.querySelector('video[data-slug]')?.dataset.slug || '';
  const list = modal.querySelector('[data-playlist-list]');
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const open = () => { modal.hidden = false; };
  const close = () => { modal.hidden = true; };
  openBtn.addEventListener('click', open);
  modal.querySelector('[data-playlist-close]')?.addEventListener('click', close);
  modal.addEventListener('click', e => { if (e.target === modal) close(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.hidden) close(); });
  function countLabel(n) { return n + (n === 1 ? ' video' : ' videos'); }
  function bindToggle(btn) {
    btn.addEventListener('click', async () => {
      if (btn.dataset.busy) return; btn.dataset.busy = '1';
      try {
        const body = new FormData(); body.set('video_slug', slug);
        const res = await fetch('/playlists/' + btn.dataset.playlistToggle + '/toggle-video',
          {method:'POST', body, headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}, credentials:'same-origin'});
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        btn.classList.toggle('on', !!data.contains);
        const c = btn.querySelector('[data-playlist-count]');
        if (c) c.textContent = countLabel(data.videosCount);
        toast(data.contains ? 'Added to playlist.' : 'Removed from playlist.');
      } catch (err) { toast('Could not update playlist.'); }
      finally { delete btn.dataset.busy; }
    });
  }
  list.querySelectorAll('[data-playlist-toggle]').forEach(bindToggle);
  modal.querySelector('[data-playlist-create]')?.addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.currentTarget;
    const input = form.querySelector('input[name=name]');
    const name = input.value.trim(); if (!name) return;
    const btn = form.querySelector('button[type=submit]'); btn.disabled = true;
    try {
      const body = new FormData(); body.set('name', name); body.set('video_slug', slug);
      const res = await fetch('/playlists',
        {method:'POST', body, headers:{'Accept':'application/json','X-CSRF-TOKEN':csrfToken}, credentials:'same-origin'});
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      list.querySelector('[data-playlist-empty]')?.remove();
      const item = document.createElement('button');
      item.type = 'button'; item.className = 'playlist-item on';
      item.dataset.playlistToggle = data.playlist.id;
      item.innerHTML = '<span class="playlist-check">' + svgIcon(ICONS.check, 16) + '</span>'
        + '<span class="playlist-name">' + esc(data.playlist.name) + '</span>'
        + '<span class="meta" data-playlist-count>' + countLabel(data.playlist.videosCount) + '</span>';
      list.appendChild(item); bindToggle(item);
      input.value = ''; toast('Playlist created. Video added.');
    } catch (err) { toast('Could not create playlist.'); }
    finally { btn.disabled = false; }
  });
})();

// Popup Download: pilih kualitas (tutup X/backdrop/Escape, klik pilihan
// langsung mengunduh lalu popup ditutup). Pilihan HLS (cadangan bila
// MP4/original tidak ada): segmen diambil berurutan lewat proxy
// same-origin situs ini, digabung di browser menjadi file .ts dengan
// progress + cancel, lalu disimpan ke tab download browser.
(function downloadModal() {
  const modal = document.querySelector('[data-download-modal]');
  const openBtn = document.querySelector('[data-download-open]');
  if (!modal || !openBtn) return;
  const progress = modal.querySelector('[data-download-progress]');
  const status = modal.querySelector('[data-download-status]');
  const bar = modal.querySelector('[data-download-bar]');
  const cancelBtn = modal.querySelector('[data-download-cancel]');
  let controller = null;
  const open = () => { modal.hidden = false; };
  const close = () => { modal.hidden = true; };
  openBtn.addEventListener('click', open);
  modal.querySelector('[data-download-close]')?.addEventListener('click', close);
  modal.addEventListener('click', e => { if (e.target === modal) close(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !modal.hidden) close(); });
  modal.querySelectorAll('a.download-item').forEach(a =>
    a.addEventListener('click', () => setTimeout(close, 300)));
  cancelBtn?.addEventListener('click', () => controller?.abort());
  const fmtBytes = n => n >= 1073741824 ? (n / 1073741824).toFixed(1) + ' GB'
    : n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
  modal.querySelectorAll('[data-hls-download]').forEach(btn =>
    btn.addEventListener('click', async () => {
      if (controller) return;
      controller = new AbortController();
      const signal = controller.signal;
      const items = modal.querySelectorAll('.download-item');
      items.forEach(el => { el.disabled = true; el.style.pointerEvents = 'none'; });
      if (progress) progress.hidden = false;
      if (bar) bar.style.width = '0%';
      if (status) status.textContent = 'Preparing…';
      try {
        const res = await fetch(btn.dataset.hlsManifest,
          {headers: {'Accept': 'application/json'}, credentials: 'same-origin', signal});
        const data = await res.json().catch(() => null);
        if (!res.ok || !data?.ok || !data.segments?.length) {
          throw new Error(data?.message || 'This quality could not be prepared for download.');
        }
        // Ambil segmen dengan beberapa koneksi paralel, simpan per
        // indeks agar gabungannya persis urutan playlist.
        const parts = new Array(data.segments.length);
        let done = 0, bytes = 0, next = 0;
        const worker = async () => {
          while (next < data.segments.length) {
            const i = next++;
            const seg = await fetch(data.segments[i], {credentials: 'same-origin', signal});
            if (!seg.ok) throw new Error('Segment ' + (i + 1) + ' failed (HTTP ' + seg.status + ').');
            parts[i] = await seg.blob();
            done++; bytes += parts[i].size;
            const pct = Math.round(done * 100 / data.segments.length);
            if (bar) bar.style.width = pct + '%';
            if (status) status.textContent = 'Downloading ' + data.quality + 'p… '
              + pct + '% (' + done + '/' + data.segments.length + ' parts · ' + fmtBytes(bytes) + ')';
          }
        };
        await Promise.all(Array.from(
          {length: Math.min(4, data.segments.length)}, worker));
        const blob = new Blob(parts, {type: 'video/mp2t'});
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url; a.download = data.filename || 'video.ts';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        if (status) status.textContent = 'Saved to your downloads: ' + a.download;
        toast('Download saved: ' + a.download);
      } catch (err) {
        if (err?.name === 'AbortError') {
          if (status) status.textContent = 'Download cancelled.';
        } else {
          if (status) status.textContent = err?.message || 'Download failed. Please try again.';
          toast('Download failed. Please try again.');
        }
      } finally {
        controller = null;
        items.forEach(el => { el.disabled = false; el.style.pointerEvents = ''; });
      }
    }));
})();
