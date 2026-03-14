<?php
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
?>

<script>
(function(){
  const KEY = 'app-shell-theme';
  const root = document.documentElement;
  const normalize = (value)=> (value === 'dark' ? 'dark' : 'light');
  const readStored = ()=>{
    try {
      return localStorage.getItem(KEY);
    } catch {
      return null;
    }
  };
  const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  const applyImmediate = (value)=>{
    const theme = normalize(value);
    if(root){
      root.dataset.theme = theme;
      root.classList.remove('theme-light','theme-dark');
      root.classList.add(`theme-${theme}`);
    }
    if(document.body){
      document.body.dataset.theme = theme;
    }
  };
  applyImmediate(readStored() || (prefersDark ? 'dark' : 'light'));
})();
</script>

<style>
:root {
  --ps-page-bg: #f8fafc;
  --ps-page-panel: #ffffff;
  --ps-page-text: #0f172a;
  --ps-page-muted: #475569;
  --ps-page-border: rgba(15,23,42,0.1);
}

:root[data-theme='dark'] {
  --ps-page-bg: #020617;
  --ps-page-panel: #0f172a;
  --ps-page-text: #f8fafc;
  --ps-page-muted: #cbd5f5;
  --ps-page-border: rgba(248,250,252,0.2);
}

body {
  background-color: var(--ps-page-bg) !important;
  color: var(--ps-page-text) !important;
  transition: background-color 0.3s ease, color 0.3s ease;
}

body[data-theme='dark'] .bg-white,
body[data-theme='dark'] .bg-gray-50,
body[data-theme='dark'] .bg-gray-100,
body[data-theme='dark'] .bg-gray-200,
body[data-theme='dark'] .bg-gray-300,
body[data-theme='dark'] .bg-slate-50,
body[data-theme='dark'] .bg-indigo-50,
body[data-theme='dark'] .bg-slate-100,
body[data-theme='dark'] .bg-gray-900,
body[data-theme='dark'] .bg-slate-900 {
  background-color: var(--ps-page-panel) !important;
}

body[data-theme='dark'] .text-gray-900,
body[data-theme='dark'] .text-gray-800,
body[data-theme='dark'] .text-gray-700,
body[data-theme='dark'] .text-gray-600,
body[data-theme='dark'] .text-gray-500,
body[data-theme='dark'] .text-gray-400,
body[data-theme='dark'] .text-gray-300 {
  color: var(--ps-page-text) !important;
}

body[data-theme='dark'] .border-gray-100,
body[data-theme='dark'] .border-gray-200,
body[data-theme='dark'] .border-gray-300,
body[data-theme='dark'] .border-gray-700,
body[data-theme='dark'] .border-gray-400 {
  border-color: var(--ps-page-border) !important;
}

body[data-theme='dark'] .hover\:bg-gray-50:hover,
body[data-theme='dark'] .hover\:bg-gray-100:hover,
body[data-theme='dark'] .hover\:bg-white:hover,
body[data-theme='dark'] .hover\:bg-gray-200:hover,
body[data-theme='dark'] .hover\:bg-slate-50:hover,
body[data-theme='dark'] .hover\:bg-slate-100:hover,
body[data-theme='dark'] .hover\:bg-indigo-50:hover,
body[data-theme='dark'] .hover\:bg-gray-300:hover,
body[data-theme='dark'] .hover\:bg-gray-400:hover {
  background-color: rgba(255,255,255,0.08) !important;
}

body[data-theme='dark'] .bg-green-50,
body[data-theme='dark'] .bg-green-100,
body[data-theme='dark'] .bg-yellow-50,
body[data-theme='dark'] .bg-yellow-100,
body[data-theme='dark'] .bg-blue-50,
body[data-theme='dark'] .bg-indigo-50,
body[data-theme='dark'] .bg-purple-50,
body[data-theme='dark'] .bg-purple-600 {
  background-color: rgba(15,23,42,0.8) !important;
  border-color: var(--ps-page-border) !important;
}

body[data-theme='dark'] .text-green-600,
body[data-theme='dark'] .text-yellow-600,
body[data-theme='dark'] .text-blue-600,
body[data-theme='dark'] .text-indigo-600,
body[data-theme='dark'] .text-purple-600,
body[data-theme='dark'] .text-red-600 {
  color: var(--ps-page-text) !important;
}

body[data-theme='dark'] .group-hover\:bg-gray-50:hover,
body[data-theme='dark'] .group-hover\:bg-gray-100:hover,
body[data-theme='dark'] .group-hover\:bg-white:hover,
body[data-theme='dark'] .group-hover\:bg-gray-200:hover,
body[data-theme='dark'] .group-hover\:bg-slate-50:hover,
body[data-theme='dark'] .group-hover\:bg-slate-100:hover,
body[data-theme='dark'] .group-hover\:bg-indigo-50:hover,
body[data-theme='dark'] .group-hover\:bg-gray-300:hover {
  background-color: rgba(255,255,255,0.08) !important;
}

body[data-theme='dark'] .hover\:text-gray-800:hover,
body[data-theme='dark'] .hover\:text-gray-900:hover,
body[data-theme='dark'] .group-hover\:text-gray-800:hover,
body[data-theme='dark'] .group-hover\:text-gray-900:hover {
  color: var(--ps-page-text) !important;
}

body[data-theme='dark'] .hover\:text-red-700:hover,
body[data-theme='dark'] .hover\:text-green-700:hover,
body[data-theme='dark'] .hover\:text-yellow-700:hover {
  color: var(--ps-page-text) !important;
}

body[data-theme='dark'] #notifDropdown,
body[data-theme='dark'] #userDropdown,
body[data-theme='dark'] #pageLoadingOverlay,
body[data-theme='dark'] #fullscreenEntryOverlay,
body[data-theme='dark'] #fullscreenFrameContainer,
body[data-theme='dark'] #fullscreenFrameContainer2,
body[data-theme='dark'] #fullscreenEntryOverlay,
body[data-theme='dark'] .shortcuts-modal-content {
  background-color: var(--ps-page-panel) !important;
  border-color: var(--ps-page-border) !important;
  color: var(--ps-page-text) !important;
}

.custom-scrollbar {
  scrollbar-color: rgba(203,213,225,0.5) transparent;
}

body[data-theme='dark'] .custom-scrollbar::-webkit-scrollbar-thumb {
  background-color: rgba(248,250,252,0.2);
}
</style>

<style>
.shortcuts-modal {
  background-color: rgba(2, 6, 23, 0.65) !important;
}

.shortcuts-modal-content {
  background-color: var(--ps-page-panel) !important;
  color: var(--ps-page-text) !important;
}

.shortcuts-modal-content table,
.shortcuts-modal-content th,
.shortcuts-modal-content td {
  color: var(--ps-page-text) !important;
}

.shortcuts-modal-content .shortcut-category {
  border-color: rgba(255, 255, 255, 0.08);
}

.shortcuts-modal-content .close-btn {
  color: var(--ps-page-text) !important;
}
</style>

<script>
(function(){
  const KEY = 'app-shell-theme';
  const normalize = (value)=> (value === 'dark' ? 'dark' : 'light');
  const root = document.documentElement;

  const readStored = ()=>{
    try {
      return localStorage.getItem(KEY);
    } catch {
      return null;
    }
  };

  const apply = (value)=>{
    const theme = normalize(value);
    if(root){
      root.dataset.theme = theme;
      root.classList.remove('theme-light','theme-dark');
      root.classList.add(`theme-${theme}`);
    }
    if(document.body){
      document.body.dataset.theme = theme;
    }
  };

  const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  apply(readStored() || (prefersDark ? 'dark' : 'light'));

  window.addEventListener('message',(event)=>{
    if(event.data?.type === 'theme' && typeof event.data.value === 'string'){
      apply(event.data.value);
    }
  });

  window.addEventListener('storage',(event)=>{
    if(event.key === KEY && event.newValue){
      apply(event.newValue);
    }
  });

  if(window.parent && window.parent !== window){
    window.parent.postMessage({ type:'request-theme' }, window.location.origin);
  }
})();
</script>
