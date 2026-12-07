/**
 * Muuttohaukat theme — main client JavaScript.
 * Handles: mobile menu, form validation, WPLF callbacks.
 */
(function () {
  'use strict';

  var translations = (window.wptheme && window.wptheme.translations) || {};

  // -------------------------------------------------------------------
  // Mobile menu toggle
  // -------------------------------------------------------------------
  var menuToggle = document.getElementById('mobile-menu-toggle');
  var navigation = document.getElementById('site-navigation');
  var mobileMenuScrollY = 0;

  function lockBodyScroll() {
    mobileMenuScrollY = window.scrollY || window.pageYOffset || 0;
    document.documentElement.classList.add('mobile-menu-open');
    document.body.classList.add('mobile-menu-open');
    document.body.style.top = '-' + mobileMenuScrollY + 'px';
  }

  function unlockBodyScroll() {
    document.documentElement.classList.remove('mobile-menu-open');
    document.body.classList.remove('mobile-menu-open');
    document.body.style.top = '';
    // Back to where the page was, at once: the page scrolls smoothly (02-base.css), and this is not a scroll to watch.
    window.scrollTo({ top: mobileMenuScrollY, left: 0, behavior: 'instant' });
  }

  function openMobileMenu() {
    if (!navigation || !menuToggle) { return; }
    navigation.classList.add('is-open');
    menuToggle.setAttribute('aria-expanded', 'true');
    lockBodyScroll();
  }

  function closeMobileMenu() {
    if (navigation) {
      navigation.classList.remove('is-open');
    }
    if (menuToggle) {
      menuToggle.setAttribute('aria-expanded', 'false');
    }
    unlockBodyScroll();
  }

  if (menuToggle && navigation) {
    menuToggle.addEventListener('click', function () {
      var isOpen = menuToggle.getAttribute('aria-expanded') === 'true';
      if (isOpen) {
        closeMobileMenu();
      } else {
        openMobileMenu();
      }
    });
  }

  var menuClose = document.querySelector('.mobile-menu-close');
  if (menuClose) {
    menuClose.addEventListener('click', function () {
      closeMobileMenu();
      if (menuToggle) { menuToggle.focus(); }
    });
  }

  // -------------------------------------------------------------------
  // Dropdown submenus
  //   Desktop: opened purely via CSS `.nav-menu li:hover > .sub-menu` in
  //            header.css. No JS hover handler — having one was redundant
  //            and also caused a double-fire bug on touch devices where
  //            the synthetic mouseenter from the first tap opened the menu
  //            and the click immediately toggled it closed (= second tap
  //            required to see it open).
  //   Mobile:  link navigates as normal; a dedicated injected button
  //            (.submenu-toggle) opens/closes the panel via the
  //            `menu-item--open` class. The button is hidden on desktop
  //            via CSS, so the click handler only fires for touch users.
  // -------------------------------------------------------------------
  var menuParents = document.querySelectorAll('.nav-menu .menu-item-has-children');

  function setOpen(parent, open) {
    parent.classList.toggle('menu-item--open', open);
    var btn = parent.querySelector(':scope > .submenu-toggle');
    if (btn) { btn.setAttribute('aria-expanded', String(open)); }
  }

  menuParents.forEach(function (parent) {
    var link = parent.querySelector(':scope > a');
    if (!link) { return; }

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'submenu-toggle';
    toggle.setAttribute('aria-label', translations['toggleSubmenu'] || 'Avaa alavalikko');
    toggle.setAttribute('aria-expanded', 'false');
    link.insertAdjacentElement('afterend', toggle);

    toggle.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      setOpen(parent, !parent.classList.contains('menu-item--open'));
    });
  });

  // -------------------------------------------------------------------
  // Keyboard navigation: Escape closes submenu
  // -------------------------------------------------------------------
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      menuParents.forEach(function (p) { setOpen(p, false); });
      if (navigation && navigation.classList.contains('is-open')) {
        closeMobileMenu();
        if (menuToggle) { menuToggle.focus(); }
      }
    }
  });

  // -------------------------------------------------------------------
  // Date picker: open on click (Chrome fix)
  // -------------------------------------------------------------------
  Array.from(document.querySelectorAll("input[type='date']")).forEach(function (picker) {
    picker.addEventListener('click', function () {
      if ('showPicker' in picker) {
        picker.showPicker();
      }
    });
  });

  // -------------------------------------------------------------------
  // Form date validation
  // -------------------------------------------------------------------
  var deliveryInput = document.querySelector('[name="TarvikkeidenToimituspvm"]');
  var returnInput = document.querySelector('[name="TarvikkeidenPalautuspvm"]');
  var movingInput = document.querySelector('[name="Muuttopvm"]');

  if (returnInput && deliveryInput) {
    var today = new Date();

    var datepickerValidator = function (e) {
      var target = e.target;
      var value = target.value;
      var date = new Date(value);
      var parent = target.parentNode;
      var error = null;

      if (date.toLocaleDateString() === today.toLocaleDateString()) {
        error = translations['dateIsToday'] || 'Päivä ei voi olla tänään.';
      } else if (date < today) {
        error = translations['dateInPast'] || 'Päivä ei voi olla menneisyydessä.';
      } else if (target === returnInput) {
        var rD = new Date(returnInput.value);
        var dD = new Date(deliveryInput.value);
        var mD = movingInput ? new Date(movingInput.value) : null;

        if (rD < dD) {
          error = translations['dateBeforeDelivery'] || 'Päivä ei voi olla ennen toimitusta.';
        } else if (mD && rD < mD) {
          error = translations['dateBeforeMove'] || 'Päivä ei voi olla ennen muuttoa.';
        }
      }

      var notice = parent.querySelector('p.inputnotice');
      if (error) {
        if (!notice) {
          notice = document.createElement('p');
        }
        notice.textContent = error;
        target.value = '';

        if (!notice.classList.contains('inputnotice')) {
          notice.classList.add('inputnotice');
          parent.appendChild(notice);
        }
      } else {
        if (notice) {
          parent.removeChild(notice);
        }
      }
    };

    deliveryInput.addEventListener('change', datepickerValidator);
    returnInput.addEventListener('change', datepickerValidator);
    if (movingInput) {
      movingInput.addEventListener('change', datepickerValidator);
    }
  }

  // -------------------------------------------------------------------
  // Moving date from ?date=Y-m-d ([muuttopaivat] calendar links)
  // -------------------------------------------------------------------
  var dateParam = new URLSearchParams(window.location.search).get('date');

  if (dateParam && /^\d{4}-\d{2}-\d{2}$/.test(dateParam)) {
    var movingDateInputs = Array.from(document.querySelectorAll('input[type="date"][name="Muuttopvm"]'));

    if (movingDateInputs.length) {
      movingDateInputs.forEach(function (input) {
        // Y-m-d strings compare chronologically; keep the form's own min date.
        if (!input.min || dateParam >= input.min) {
          input.value = dateParam;
        }
      });
    } else if (window.location.pathname !== '/') {
      // Chooser page (e.g. /tarjouspyynto/): carry the date to the form pages below it.
      var currentPath = window.location.pathname;

      Array.from(document.querySelectorAll('a[href]')).forEach(function (link) {
        if (link.origin !== window.location.origin) {
          return;
        }
        if (link.pathname === currentPath || link.pathname.indexOf(currentPath) !== 0) {
          return;
        }

        var url = new URL(link.href);
        url.searchParams.set('date', dateParam);
        link.href = url.toString();
      });
    }
  }

  // -------------------------------------------------------------------
  // Quote form prefilled from the price calculator ([hintalaskuri], "Pyydä tarjous")
  //   ?pa=50&pkt=taysi&lisa=siivous,piano&laatikot=50&paivat=14&matka=alle-12-km&arvio=970-1290
  // Only whitelisted values and numbers are used; what the address holds is never written as HTML.
  // -------------------------------------------------------------------
  (function () {
    var q = new URLSearchParams(window.location.search);
    if (!q.has('pa') && !q.has('pkt')) {
      return;
    }
    var form = document.querySelector('form.wplf-form');
    if (!form || !form.querySelector('[name="LähtöPA"]')) {
      return;
    }

    var PACKAGES = {
      'perus': 'Muuttopalvelu',
      'laatikot': 'Muutto ja laatikot',
      'taysi': 'Täyden palvelun muutto',
      'taysi-laatikot': 'Täyden palvelun muutto ja laatikot'
    };
    var EXTRAS = {
      'siivous': ['MuuttosiivousLähtöpaikassa', 'muuttosiivous'],
      'piano': ['PianonTaiKassakaapinMuutto', 'piano tai kassakaappi'],
      'kaluste': ['Kalusteasennus', 'kalusteasennus'],
      'varastointi': ['Varastointi', 'varastointi']
    };
    var TRIPS = { 'alle-12-km': 'alle 12 km', '12-30-km': '12–30 km', 'yli-30-km': 'yli 30 km', 'nouto': 'nouto itse toimipisteestä' };
    var NBSP = String.fromCharCode(160);

    function field(name) { return form.querySelector('[name="' + name + '"]'); }
    function whole(value, min, max) {
      if (!/^\d{1,4}$/.test(value || '')) { return null; }
      var n = parseInt(value, 10);
      return n >= min && n <= max ? n : null;
    }
    function changed(el) {
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    var size = whole(q.get('pa'), 20, 150);
    var pkt = Object.prototype.hasOwnProperty.call(PACKAGES, q.get('pkt')) ? q.get('pkt') : null;
    var extras = (q.get('lisa') || '').split(',').filter(function (k) { return Object.prototype.hasOwnProperty.call(EXTRAS, k); });
    var boxes = whole(q.get('laatikot'), 1, 500);
    var days = whole(q.get('paivat'), 1, 90);
    var trip = Object.prototype.hasOwnProperty.call(TRIPS, q.get('matka')) ? q.get('matka') : null;
    var estimate = /^\d{1,5}-\d{1,5}$/.test(q.get('arvio') || '') ? q.get('arvio').split('-') : null;
    var rental = q.has('paivat');
    // "Muutan toiseen kaupunkiin": two municipality names (letters, spaces and hyphens only) and the distance in km
    var cityName = /^[A-Za-zÅÄÖåäö][A-Za-zÅÄÖåäö -]{1,39}$/;
    var fromCity = cityName.test(q.get('lahto') || '') ? q.get('lahto') : null;
    var toCity = cityName.test(q.get('kohde') || '') ? q.get('kohde') : null;
    var distance = whole(q.get('km'), 1, 2000);

    var areaInput = field('LähtöPA');
    if (size !== null && areaInput && !areaInput.value) {
      areaInput.value = size;
      changed(areaInput);
    }
    if ((pkt === 'taysi' || pkt === 'taysi-laatikot') && field('Pakkauspalvelu')) {
      field('Pakkauspalvelu').checked = true;
      changed(field('Pakkauspalvelu'));
    }
    extras.forEach(function (key) {
      var box = field(EXTRAS[key][0]);
      if (box) { box.checked = true; changed(box); }
    });
    var fromInput = field('Lähtökunta');
    if (fromCity && fromInput && !fromInput.value) {
      fromInput.value = fromCity;
      changed(fromInput);
    }
    var toInput = field('KohdeKunta');
    if (toCity && toInput && !toInput.value) {
      toInput.value = toCity;
      changed(toInput);
    }
    var boxInput = field('Muuttolaatikkoja');
    if (boxes !== null && boxInput && (pkt === 'laatikot' || pkt === 'taysi-laatikot' || rental) && Number(boxInput.value) === 0) {
      boxInput.value = boxes;
      changed(boxInput);
    }

    // A short summary for the staff, only when the visitor has written nothing yet
    var notes = field('Lisätiedot');
    if (notes && !notes.value) {
      var lines = ['Hinta-arvio laskurista:'];
      if (pkt) { lines.push('- Paketti: ' + PACKAGES[pkt] + (size !== null ? ', ' + size + NBSP + 'm²' : '')); }
      else if (size !== null) { lines.push('- Asunnon koko: ' + size + NBSP + 'm²'); }
      if (extras.length) { lines.push('- Lisäpalvelut: ' + extras.map(function (k) { return EXTRAS[k][1]; }).join(', ')); }
      if (fromCity && toCity) {
        lines.push('- Muutto toiseen kaupunkiin: ' + fromCity + ' → ' + toCity + (distance !== null ? ', noin ' + distance + NBSP + 'km' : ''));
      }
      if (rental && boxes !== null) {
        lines.push('- Laatikoiden vuokra: ' + boxes + ' kpl' + (days !== null ? ', ' + days + ' päivää' : '') + (trip ? ', toimitus ' + TRIPS[trip] : ''));
      }
      if (estimate) {
        var grouped = function (n) { return String(parseInt(n, 10)).replace(/\B(?=(\d{3})+(?!\d))/g, NBSP); };
        lines.push('- Laskurin arvio: ' + grouped(estimate[0]) + '–' + grouped(estimate[1]) + NBSP + '€');
      }
      if (lines.length > 1) { notes.value = lines.join('\n'); changed(notes); }
    }

    var note = document.createElement('p');
    note.className = 'mh-prefill-note';
    note.setAttribute('role', 'status');
    note.textContent = 'Täytimme lomakkeeseen valitsemasi tiedot hinta-arviosta. Tarkista ne ja täydennä loput.';
    form.parentNode.insertBefore(note, form);
  })();

  // -------------------------------------------------------------------
  // WPLF (LibreForm) success / error callbacks
  // -------------------------------------------------------------------
  var WPLF = window.WPLF;

  if (WPLF && WPLF.manager && WPLF.manager.forms) {
    var forms = WPLF.manager.forms;

    var defaultSuccessCallback = function (wplfForm, params) {
      var data = params.data && params.data.data;
      var message = (data && data.message) || '';
      var div = document.createElement('div');

      div.classList.add('wplf-successMessage');
      div.textContent = String(message);

      wplfForm.form.appendChild(div);
      wplfForm.form.classList.add('submitted');
    };

    var defaultErrorCallback = function (wplfForm, params) {
      var error = params.error;
      var response = params.response;
      var div = document.createElement('div');

      div.classList.add('wplf-errorMessage');
      div.textContent = error && error.message ? String(error.message) : '';

      if (response && response.data) {
        var d = response.data;
        Object.keys(d).forEach(function (key) {
          if (key === 'requiredFields') {
            var ul = document.createElement('ul');
            d[key].forEach(function (v) {
              var li = document.createElement('li');
              li.innerText = v;
              ul.appendChild(li);
            });
            div.appendChild(ul);
          }
        });
      }

      wplfForm.form.appendChild(div);
      wplfForm.form.classList.add('submitted');
      wplfForm.form.scrollIntoView(true);
    };

    Object.keys(forms).forEach(function (k) {
      var form = forms[k];
      form.addCallback('default', 'success', defaultSuccessCallback);
      form.addCallback('default', 'error', defaultErrorCallback);
    });
  }

  // -------------------------------------------------------------------
  // Viewport height fix for mobile
  // -------------------------------------------------------------------
  function fixVh() {
    var vh = window.innerHeight * 0.01;
    document.documentElement.style.setProperty('--vh', vh + 'px');
  }
  window.addEventListener('resize', fixVh);
  fixVh();

  // -------------------------------------------------------------------
  // Quote form feedback (7.12.2026)
  // - while the form is being sent the button says so (the server needs 4–7 s to answer)
  // - a sent form: the thank-you message is scrolled into view. The form collapses, and on phones the page used to
  //   end up in the footer with the message far above the screen
  // - a refused form: the message is written in the page language next to the button, the missing fields by
  //   their own labels. LibreForm put an English message above the form, out of sight
  // -------------------------------------------------------------------
  (function () {
    var forms = document.querySelectorAll('form.wplf-form');
    if (!forms.length || !window.MutationObserver) {
      return;
    }
    var TEXTS = {
      fi: {
        sending: 'Lähetetään…',
        missing: 'Lähetys ei onnistunut. Täytä vielä nämä pakolliset tiedot:',
        failed: 'Lähetys ei onnistunut. Yritä hetken kuluttua uudelleen tai soita numeroon 010 400 4500.'
      },
      en: {
        sending: 'Sending…',
        missing: 'The form was not sent. Please fill in these required fields:',
        failed: 'The form was not sent. Please try again in a moment or call 010 400 4500.'
      },
      sv: {
        sending: 'Skickar…',
        missing: 'Formuläret skickades inte. Fyll i dessa obligatoriska uppgifter:',
        failed: 'Formuläret skickades inte. Försök igen om en stund eller ring 010 400 4500.'
      }
    };
    var t = TEXTS[(document.documentElement.lang || 'fi').slice(0, 2)] || TEXTS.fi;

    // The label of a field as the visitor sees it, without the star and without the options of a select
    function labelOf(form, name) {
      var el = form.querySelector('[name="' + String(name).replace(/["\\]/g, '') + '"]');
      var label = el && el.closest ? el.closest('label') : null;
      if (!label) {
        return name;
      }
      var copy = label.cloneNode(true);
      Array.prototype.forEach.call(copy.querySelectorAll('select, input, textarea, a'), function (node) {
        node.parentNode.removeChild(node);
      });
      var text = copy.textContent.replace(/\s+/g, ' ').replace(/[\s*.]+$/, '').trim();
      return text && text.length <= 90 ? text : name;
    }

    function scrollToMessage(node) {
      window.requestAnimationFrame(function () {
        window.requestAnimationFrame(function () {
          var top = node.getBoundingClientRect().top + window.pageYOffset - 130;
          window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        });
      });
    }

    function showError(form, original) {
      var names = Array.prototype.map.call(original.querySelectorAll('li'), function (li) {
        return li.textContent.trim();
      }).filter(Boolean);
      var box = document.createElement('div');
      var lead = document.createElement('p');
      box.className = 'wplf-errorMessage mh-form-error';
      box.setAttribute('role', 'alert');
      box.setAttribute('data-mh-feedback', '1');
      lead.textContent = names.length ? t.missing : t.failed;
      box.appendChild(lead);
      if (names.length) {
        var list = document.createElement('ul');
        names.forEach(function (name) {
          var li = document.createElement('li');
          li.textContent = labelOf(form, name);
          list.appendChild(li);
        });
        box.appendChild(list);
      }
      if (original.parentNode) {
        original.parentNode.removeChild(original);
      }
      var submit = form.querySelector('[type="submit"]');
      if (submit && submit.parentNode) {
        submit.parentNode.insertBefore(box, submit);
      } else {
        form.appendChild(box);
      }
      scrollToMessage(box);
    }

    Array.prototype.forEach.call(forms, function (form) {
      var submit = form.querySelector('[type="submit"]');
      var prop = submit && submit.tagName === 'INPUT' ? 'value' : 'textContent';
      var normal = submit ? submit[prop] : '';

      // "Lähetetään…" on the button while LibreForm marks the form as submitting
      if (submit) {
        new MutationObserver(function () {
          if (form.classList.contains('submitting')) {
            if (submit[prop] !== t.sending) {
              normal = submit[prop];
              submit[prop] = t.sending;
            }
          } else if (submit[prop] === t.sending) {
            submit[prop] = normal;
          }
        }).observe(form, { attributes: true, attributeFilter: ['class'] });
      }

      // LibreForm inserts its messages next to the form; pick them up when they appear
      if (form.parentNode) {
        new MutationObserver(function (records) {
          records.forEach(function (record) {
            Array.prototype.forEach.call(record.addedNodes, function (node) {
              if (!node.classList || node.getAttribute('data-mh-feedback')) {
                return;
              }
              if (node.classList.contains('wplf-successMessage')) {
                scrollToMessage(node);
              } else if (node.classList.contains('wplf-errorMessage')) {
                showError(form, node);
              }
            });
          });
        }).observe(form.parentNode, { childList: true });
      }
    });
  })();
})();
