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

  // Login: accessible password visibility toggle.
  document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      var input = document.getElementById(button.getAttribute('data-password-toggle'));
      if (!input) { return; }
      var visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      button.setAttribute('aria-pressed', visible ? 'true' : 'false');
      button.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  });

  // Login: validate before submitting and show a brief loading state.
  var loginForm = document.getElementById('login-form');
  if (loginForm) {
    loginForm.addEventListener('submit', function (event) {
      var clientError = document.getElementById('login-client-error');
      var submit = loginForm.querySelector('.login-submit');
      var email = loginForm.querySelector('[name="email"]');
      var password = loginForm.querySelector('[name="password"]');
      if (!loginForm.checkValidity()) {
        event.preventDefault();
        if (clientError) {
          clientError.textContent = 'Periksa kembali alamat email dan kata sandi kamu.';
          clientError.hidden = false;
        }
        loginForm.reportValidity();
        return;
      }
      if (clientError) { clientError.hidden = true; }
      if (submit) {
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
        var label = submit.querySelector('.login-submit-label');
        var arrow = submit.querySelector('.login-submit-arrow');
        var spinner = submit.querySelector('.login-spinner');
        if (label) { label.textContent = 'Memeriksa...'; }
        if (arrow) { arrow.hidden = true; }
        if (spinner) { spinner.hidden = false; }
      }
    });
  }

  // Registration: one form keeps all values while the visible step changes.
  var registerForm = document.querySelector('[data-register-wizard]');
  var registerPage = document.querySelector('.register-page[data-register-initial-step]');
  if (registerForm && registerPage) {
    var registerSteps = Array.prototype.slice.call(registerForm.querySelectorAll('[data-register-step]'));
    var stepBack = registerForm.querySelector('[data-register-back]');
    var stepNext = registerForm.querySelector('[data-register-next]');
    var stepSubmit = registerForm.querySelector('[data-register-submit]');
    var stepNumber = document.getElementById('register-step-number');
    var stepCopy = document.getElementById('register-step-copy');
    var progressItems = document.querySelectorAll('[data-register-progress]');
    var progressBar = document.querySelector('.register-progress-track');
    var stepLive = document.querySelector('.register-step-live');
    var roleError = document.getElementById('register-role-error');
    var currentStep = parseInt(registerPage.getAttribute('data-register-initial-step'), 10) || 1;
    var stepCopyText = {
      1: 'Isi data dasar untuk membuat akun.',
      2: 'Pilih satu sampai tiga peran yang ingin digunakan di ShareBite.',
      3: 'Pilih kecamatan dan lengkapi kontak opsional.'
    };
    var motionOff = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function showRegisterStep(number, moveFocus) {
      currentStep = Math.max(1, Math.min(3, number));
      registerSteps.forEach(function (section) {
        var active = parseInt(section.getAttribute('data-register-step'), 10) === currentStep;
        section.hidden = !active;
        section.classList.remove('is-entering');
        if (active && !motionOff) {
          section.classList.add('is-entering');
          window.setTimeout(function () { section.classList.remove('is-entering'); }, 480);
        }
      });
      progressItems.forEach(function (item) {
        var step = parseInt(item.getAttribute('data-register-progress'), 10);
        if (step === currentStep) { item.setAttribute('aria-current', 'step'); }
        else { item.removeAttribute('aria-current'); }
      });
      if (stepNumber) { stepNumber.textContent = '0' + currentStep; }
      if (stepCopy) { stepCopy.textContent = stepCopyText[currentStep]; }
      if (progressBar) {
        var amount = Math.round((currentStep / 3) * 100);
        progressBar.setAttribute('aria-valuenow', String(currentStep));
        var fill = progressBar.querySelector('span');
        if (fill) { fill.style.width = amount + '%'; }
      }
      if (stepBack) { stepBack.hidden = currentStep === 1; }
      if (stepNext) { stepNext.hidden = currentStep === 3; }
      if (stepSubmit) { stepSubmit.hidden = currentStep !== 3; }
      if (stepLive) { stepLive.textContent = 'Langkah ' + currentStep + ' dari 3: ' + registerSteps[currentStep - 1].querySelector('h3').textContent; }
      if (roleError) { roleError.hidden = true; }
      if (moveFocus) {
        var heading = registerSteps[currentStep - 1].querySelector('h3');
        if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus(); }
      }
    }

    function validateRegisterStep() {
      var section = registerSteps[currentStep - 1];
      var password = document.getElementById('password');
      var confirmation = document.getElementById('password_confirm');
      if (currentStep === 1 && password && confirmation) {
        confirmation.setCustomValidity(password.value === confirmation.value ? '' : 'Konfirmasi kata sandi belum sama.');
      }
      if (currentStep === 2) {
        var chosen = registerForm.querySelectorAll('input[name="roles[]"]:checked');
        if (!chosen.length) {
          if (roleError) { roleError.hidden = false; }
          var firstRole = registerForm.querySelector('input[name="roles[]"]');
          if (firstRole) { firstRole.focus(); }
          return false;
        }
      }
      var fields = section.querySelectorAll('input[required],select[required],textarea[required]');
      for (var i = 0; i < fields.length; i += 1) {
        if (!fields[i].checkValidity()) {
          fields[i].reportValidity();
          fields[i].focus();
          return false;
        }
      }
      if (currentStep === 1) {
        if (confirmation && !confirmation.checkValidity()) {
          confirmation.reportValidity();
          confirmation.focus();
          return false;
        }
      }
      return true;
    }

    if (stepBack) {
      stepBack.addEventListener('click', function () { showRegisterStep(currentStep - 1, true); });
    }
    if (stepNext) {
      stepNext.addEventListener('click', function () {
        if (validateRegisterStep()) { showRegisterStep(currentStep + 1, true); }
      });
    }
    registerForm.addEventListener('submit', function (event) {
      if (!registerForm.querySelector('input[name="roles[]"]:checked')) {
        event.preventDefault();
        showRegisterStep(2, true);
        if (roleError) { roleError.hidden = false; }
        var firstRole = registerForm.querySelector('input[name="roles[]"]');
        if (firstRole) { firstRole.focus(); }
        return;
      }
      var confirmation = document.getElementById('password_confirm');
      var password = document.getElementById('password');
      if (password && confirmation) {
        confirmation.setCustomValidity(password.value === confirmation.value ? '' : 'Konfirmasi kata sandi belum sama.');
      }
      if (!validateRegisterStep()) { event.preventDefault(); return; }
      var invalid = Array.prototype.find.call(registerForm.elements, function (field) {
        return field.willValidate && !field.checkValidity();
      });
      if (invalid) {
        event.preventDefault();
        var parentStep = invalid.closest('[data-register-step]');
        if (parentStep) { showRegisterStep(parseInt(parentStep.getAttribute('data-register-step'), 10), true); }
        invalid.reportValidity();
        invalid.focus();
        return;
      }
      if (stepSubmit) {
        stepSubmit.disabled = true;
        stepSubmit.setAttribute('aria-busy', 'true');
        stepSubmit.textContent = 'Membuat akun...';
      }
    });
    showRegisterStep(currentStep, false);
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
