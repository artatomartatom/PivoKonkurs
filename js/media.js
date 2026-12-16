/* Hosted video files: native controls, no autoplay or eager downloads. */
(function () {
  'use strict';
  document.querySelectorAll('.media-player').forEach(function (player) {
    var video = player.querySelector('video');
    var notice = player.querySelector('.media-player__error');
    function showError() { notice.hidden = false; }
    video.addEventListener('error', showError);
    video.addEventListener('loadeddata', function () { notice.hidden = true; });
    video.addEventListener('play', function () {
      document.querySelectorAll('.media-player video').forEach(function (other) {
        if (other !== video) other.pause();
      });
    });
    if (video.error) showError();
  });
})();
