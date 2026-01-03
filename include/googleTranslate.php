<?php
// Google Translate Dropdown Item (Safe for dropdowns)
?>

<!-- Translate Toggle -->
<div
  id="translateToggle"
  class="px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 cursor-pointer flex items-center gap-2"
>
  🌐 <span>Translate</span>
</div>

<!-- Translate Panel -->
<div
  id="translatePanel"
  class="hidden px-4 py-2 bg-gray-50 border-t"
  onclick="event.stopPropagation()"
>
  <div id="google_translate_element"></div>
</div>

<!-- Google Translate -->
<script>
function googleTranslateElementInit() {
  new google.translate.TranslateElement(
    {
      pageLanguage: 'en',
      layout: google.translate.TranslateElement.InlineLayout.SIMPLE
    },
    'google_translate_element'
  );
}
</script>
<script src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>

<!-- Toggle Logic -->
<script>
document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.getElementById('translateToggle');
  const panel  = document.getElementById('translatePanel');

  if (!toggle || !panel) return;

  toggle.addEventListener('click', (e) => {
    e.stopPropagation(); // 🔑 prevents dropdown close
    panel.classList.toggle('hidden');
  });
});
</script>
