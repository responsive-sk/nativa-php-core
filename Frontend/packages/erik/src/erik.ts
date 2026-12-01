/**
 * erik.ts — erik theme frontend entry.
 *
 * The theme carries no custom JS of its own: the theme-init inline script
 * (Shell::themeInitScript) owns the data-theme restore, the shared toggle
 * handler ships in the layout, and the code highlighter + copy buttons run
 * from the shared module. Keep the bundle independent from the starter
 * stylesheet; the PHP layout selects it through AssetManager('erik').
 */

import './erik/index.css';
import { containerQueryManager } from './container-query';
import { initTocScrollspy } from './toc-scrollspy';
import { initCodeHighlight } from './code-highlight';
import '../../../shared/date-picker.css';
import { initDatePickers } from '../../../shared/date-picker';
import '../../../shared/gallery-lightbox.css';
import { initGalleryLightbox } from '../../../shared/gallery-lightbox';
import '../../../shared/cookie-consent.css';
import { initCookieConsent } from '../../../shared/cookie-consent';

// The author's Markdown editor is NOT here: it lives in `erik-article.ts`,
// beside the stylesheet of the only surface that renders its textarea. It
// used to be imported here, which put a Markdown renderer and a preview panel
// in the script every page tags.

// The erik bundle carries the same three runtime helpers as the starter
// bundle, byte-identical copies, plus the shared date picker. Two of them have
// markup to act on: initCodeHighlight on fenced blocks, and initTocScrollspy
// on the article rail's links (ErikTheme emits data-toc-link/data-heading with
// the "On this page" aside). No erik surface emits data-cq yet, so the
// container-query manager is wired and idle — it returns early without its
// selector, and a future surface that needs it does not have to touch the
// build.
const onDomReady = (): void => {
  containerQueryManager.init()
  initTocScrollspy()
  initCodeHighlight()
  initDatePickers()
  initGalleryLightbox()
  initCookieConsent()
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', onDomReady)
} else {
  onDomReady()
}
