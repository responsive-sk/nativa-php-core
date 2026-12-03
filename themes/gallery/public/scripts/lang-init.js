/**
 * lang-init.js: the gallery's English/Slovak switch.
 *
 * Loaded in `<head>`, after `<title>` and the meta description, because the
 * switch has to paint the right language on the first frame. Loading it at the
 * end of the body made a Slovak reader see the English page until the parser
 * reached the script, which is the flash this blocking script exists to stop,
 * the same way `theme-init.js` restores the colour scheme before first paint.
 *
 * Both languages are in the markup, and `html[lang]` plus the CSS rule in
 * `entries/gallery.css` decide which one is readable. This script only flips
 * that attribute, so the page is complete and readable with the script gone.
 *
 * The `<title>` and the meta description cannot be rendered twice, so they
 * carry both languages in data attributes and this script copies the active
 * one. Both theme controls carry their own labels in both languages for the
 * same reason: an English `aria-label` on a Slovak page is a screen reader
 * reading the wrong language.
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

    var buttons = document.querySelectorAll('[data-lang-toggle], [data-theme-toggle]');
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

  document.addEventListener('DOMContentLoaded', function () {
    // The buttons are parsed after this script, so their labels are still the
    // markup's when the first apply() ran: a stored Slovak looked like a
    // Slovak page with an "SK" button and an English theme label. Applying
    // once more now that they exist is what makes the controls agree with the
    // page on the first frame as well as after every click.
    apply(html.getAttribute('lang') === 'sk' ? 'sk' : 'en');

    var toggles = document.querySelectorAll('[data-lang-toggle]');
    for (var i = 0; i < toggles.length; i++) {
      toggles[i].addEventListener('click', function () {
        apply(html.getAttribute('lang') === 'sk' ? 'en' : 'sk');
      });
    }
  });
})();
