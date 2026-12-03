/**
 * lang-toggle.js: the gallery's English/Slovak switch.
 *
 * Both languages are in the markup, and `html[lang]` plus the CSS rule in
 * `entries/gallery.css` decide which one is readable. This script only flips
 * that attribute, so the page is complete and readable with the script gone:
 * a reader without JavaScript still gets the language the HTML was built with.
 *
 * The `<title>` and the meta description cannot be rendered twice, so they
 * carry both languages in data attributes here and the script copies the
 * active one. No other element is touched.
 */
(function () {
  var KEY = 'gal-lang';
  var html = document.documentElement;

  function apply(lang) {
    html.setAttribute('lang', lang);

    var title = document.querySelector('title');
    if (title) {
      var titleText = title.getAttribute('data-' + lang);
      if (titleText) {
        title.textContent = titleText;
      }
    }

    var meta = document.querySelector('meta[name="description"]');
    if (meta) {
      var description = meta.getAttribute('data-' + lang);
      if (description) {
        meta.setAttribute('content', description);
      }
    }

    var buttons = document.querySelectorAll('[data-lang-toggle]');
    for (var i = 0; i < buttons.length; i++) {
      var label = buttons[i].getAttribute('data-label-' + lang);
      var aria = buttons[i].getAttribute('data-aria-' + lang);
      if (label) {
        buttons[i].textContent = label;
      }
      if (aria) {
        buttons[i].setAttribute('aria-label', aria);
      }
    }

    try {
      localStorage.setItem(KEY, lang);
    } catch (e) {
      // Persisting is best effort; the switch still works for this page.
    }
  }

  var stored = null;
  try {
    stored = localStorage.getItem(KEY);
  } catch (e) {
    stored = null;
  }

  apply(stored === 'sk' || stored === 'en' ? stored : html.getAttribute('lang') || 'en');

  var toggles = document.querySelectorAll('[data-lang-toggle]');
  for (var i = 0; i < toggles.length; i++) {
    toggles[i].addEventListener('click', function () {
      apply(html.getAttribute('lang') === 'sk' ? 'en' : 'sk');
    });
  }
})();
