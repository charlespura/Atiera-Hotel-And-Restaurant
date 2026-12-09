(() => {
  'use strict';
  const dialog = document.getElementById('system-demo');
  if (!dialog || dialog.dataset.initialized) return;
  dialog.dataset.initialized = 'true';
  const video = dialog.querySelector('video');
  const status = dialog.querySelector('[data-demo-status]');
  const library = JSON.parse(dialog.querySelector('[data-demo-library]').dataset.demoLibrary);
  const versions = Array.from(dialog.querySelectorAll('[data-demo-version]'));
  const panels = Array.from(dialog.querySelectorAll('[data-demo-panel]'));
  let selected = 'story';
  let chapters = Array.from(panels[0].querySelectorAll('[data-demo-seek]'));
  const scope = new AbortController();
  let opener;
  let scrollState;
  let playAttempt = 0;

  function releaseScroll() {
    if (scrollState !== undefined) {
      document.body.style.overflow = scrollState;
      scrollState = undefined;
    }
  }

  function play() {
    const attempt = ++playAttempt;
    status.textContent = '';
    const promise = video.play();
    if (promise) promise.catch(() => {
      if (dialog.open && attempt === playAttempt) {
        status.textContent = 'Press Play in the video controls to start the narration.';
      }
    });
  }

  document.addEventListener('click', event => {
    const launch = event.target.closest('[data-demo-open]');
    if (!launch) return;
    opener = launch;
    if (!dialog.open) {
      scrollState = document.body.style.overflow;
      document.body.style.overflow = 'hidden';
      dialog.showModal();
    }
    if (video.ended) video.currentTime = 0;
    play();
  }, { signal: scope.signal });

  dialog.querySelector('[data-demo-close]').addEventListener('click', () => dialog.close(), { signal: scope.signal });
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const bounds = dialog.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
  }, { signal: scope.signal });
  dialog.addEventListener('close', () => {
    ++playAttempt;
    video.pause();
    releaseScroll();
    if (opener?.isConnected) opener.focus();
  }, { signal: scope.signal });

  versions.forEach(button => button.addEventListener('click', () => {
    const key = button.dataset.demoVersion;
    if (key === selected || !library[key]) return;
    ++playAttempt;
    video.pause();
    selected = key;
    const variant = library[key];
    video.querySelectorAll('track').forEach(track => track.remove());
    video.querySelector('source').src = variant.source;
    video.poster = variant.poster;
    dialog.querySelector('[data-demo-download]').href = variant.source;
    if (variant.track) {
      const track = document.createElement('track');
      track.kind = 'captions';
      track.src = variant.track;
      track.srclang = 'en';
      track.label = 'English';
      track.default = true;
      video.append(track);
      track.track.mode = 'showing';
    }
    panels.forEach(panel => { panel.hidden = panel.dataset.demoPanel !== key; });
    versions.forEach(choice => choice.setAttribute('aria-pressed', String(choice === button)));
    chapters = Array.from(panels.find(panel => panel.dataset.demoPanel === key).querySelectorAll('[data-demo-seek]'));
    chapters.forEach((chapter, index) => {
      if (index === 0) chapter.setAttribute('aria-current', 'true');
      else chapter.removeAttribute('aria-current');
    });
    video.load();
    play();
  }, { signal: scope.signal }));
  dialog.addEventListener('click', event => {
    const chapter = event.target.closest('[data-demo-seek]');
    if (!chapter || !chapters.includes(chapter)) return;
    video.currentTime = Number(chapter.dataset.demoSeek);
    play();
  }, { signal: scope.signal });
  video.addEventListener('timeupdate', () => {
    let active = chapters[0];
    chapters.forEach(button => {
      if (Number(button.dataset.demoSeek) <= video.currentTime + .05) active = button;
    });
    chapters.forEach(button => {
      if (button === active) button.setAttribute('aria-current', 'true');
      else button.removeAttribute('aria-current');
    });
  }, { signal: scope.signal });
  video.addEventListener('playing', () => { status.textContent = ''; }, { signal: scope.signal });
  function mediaError() {
    status.textContent = 'The video could not load. You can read the transcript below or download the video.';
  }
  video.addEventListener('error', mediaError, { signal: scope.signal });
  video.querySelector('source').addEventListener('error', mediaError, { signal: scope.signal });

  // System Help participates in workspace navigation. Dispose page-owned media
  // and the document listener when its content leaves the persistent shell.
  window.addEventListener('hr:page-dispose', () => {
    ++playAttempt;
    video.pause();
    if (dialog.open) dialog.close();
    releaseScroll();
    scope.abort();
  }, { signal: scope.signal, once: true });
})();
