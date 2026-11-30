/* ShareBite — skrip umum (tanpa dependensi). Semua fitur tetap berfungsi tanpa JavaScript. */
(function () {
  'use strict';

  // Menu mobile
  var toggle = document.querySelector('.nav-toggle');
  var nav = document.getElementById('site-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    nav.addEventListener('click', function (e) {
      if (e.target.closest('a') && window.matchMedia('(max-width: 820px)').matches) {
        nav.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && nav.classList.contains('open')) {
        nav.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
      }
    });
  }

  // Konfirmasi untuk aksi berbahaya:  <form data-confirm="Yakin?">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });

  // Tutup menu pengguna saat klik di luar
  document.addEventListener('click', function (e) {
    document.querySelectorAll('.user-menu[open]').forEach(function (d) { if (!d.contains(e.target)) { d.removeAttribute('open'); } });
  });

  // Pratinjau foto sebelum diunggah (maks. 2 MB)
  var photo = document.querySelector('input[type=file][data-preview]');
  if (photo) {
    photo.addEventListener('change', function () {
      var box = document.getElementById(photo.getAttribute('data-preview'));
      var file = photo.files && photo.files[0];
      if (!box || !file) { return; }
      if (file.size > 2 * 1024 * 1024) { window.alert('Ukuran foto maksimal 2 MB.'); photo.value = ''; box.innerHTML = ''; return; }
      box.innerHTML = '';
      var img = document.createElement('img');
      img.src = URL.createObjectURL(file);
      img.alt = 'Pratinjau foto makanan';
      box.appendChild(img);
    });
  }

  // Form permintaan: isian pengantaran hanya tampil bila metode = diantar relawan
  var deliveryBox = document.getElementById('delivery-fields');
  if (deliveryBox) {
    var sync = function () {
      var chosen = document.querySelector('input[name=method]:checked');
      var on = chosen && chosen.value === 'antar_relawan';
      deliveryBox.hidden = !on;
      deliveryBox.querySelectorAll('select,input,textarea').forEach(function (el) { el.disabled = !on; });
    };
    document.querySelectorAll('input[name=method]').forEach(function (m) { m.addEventListener('change', sync); });
    sync();
  }

  // Data Structure Lab: sorot langkah algoritma satu per satu (BFS/DFS/Dijkstra/traversal)
  var steps = document.querySelectorAll('[data-step]');
  if (steps.length && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    steps.forEach(function (el) {
      el.classList.add('anim-wait');
      var n = parseInt(el.getAttribute('data-step'), 10) || 1;
      setTimeout(function () { el.classList.remove('anim-wait'); }, Math.min(n, 40) * 280);
    });
  }
})();
