/* Поведение только страницы «О конкурсе». */
(function () {
  'use strict';

  // Измеряем в px: масштаб rem в общей теме меняется на мобильных экранах.
  var header = document.getElementById('siteHeader');
  function syncPageHeader() {
    document.documentElement.style.setProperty('--about-header-h', header.offsetHeight + 'px');
  }
  syncPageHeader();
  window.addEventListener('resize', syncPageHeader);
  if ('ResizeObserver' in window) new ResizeObserver(syncPageHeader).observe(header);

  // Общие header/footer не дублируются; подсветка относится к текущей странице.
  document.querySelectorAll('.nav a, .footer__nav a').forEach(function (link) {
    if (link.getAttribute('href') === 'about.html') {
      link.setAttribute('aria-current', 'page');
    }
  });

  // Состояние аккордеона из общей темы синхронизируем для скринридеров.
  document.querySelector('.cats__acc').addEventListener('click', function (event) {
    var head = event.target.closest('.acc__head');
    if (!head) return;
    var body = document.getElementById(head.getAttribute('aria-controls'));
    var open = head.getAttribute('aria-expanded') === 'true';
    body.setAttribute('aria-hidden', String(!open));
    body.inert = !open;
  });

})();
