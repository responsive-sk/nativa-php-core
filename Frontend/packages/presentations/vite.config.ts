/**
 * vite.config.ts — the presentations module bundle.
 *
 * Three entries in one build: the landing band's `hero` stylesheet and script,
 * the standalone `deck` document's stylesheet and script, and the `index`
 * page's stylesheet. The keys are load-bearing — `AssetManager::manifestEntry()`
 * probes `src/<key>.ts`, `src/<key>.css` and `src/<key>/index.css` — and the
 * module reads them by those names through `AssetManager::forBundle()`.
 *
 * The hero block is inlined in the landing page, so its script must stay a
 * classic script: measured 2026-12-09, this build emits `(function(){...})()`
 * with no `import`/`export` and no shared chunk, and
 * `DeferredScriptFormatTest` keeps that guarantee for what a page tags.
 */
import { createBundleConfig } from '../build/vite-theme-factory.ts';

export default createBundleConfig({
  bundle: 'presentations',
  inputs: {
    hero: 'src/hero.ts',
    deck: 'src/deck.ts',
    index: 'src/index.ts',
  },
});
