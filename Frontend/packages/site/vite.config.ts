/**
 * vite.config.ts — the Site module bundle.
 *
 * Two entries in one build: the landing page's `homepage` stylesheet, and the
 * `diagram` loader that waits for the stack figure to scroll into view before
 * it imports the theme's Mermaid chunk. The keys are load-bearing because the
 * module reads them by those names through `AssetManager::forBundle('site')`,
 * and Vite keys the manifest by the resolved source path.
 *
 * The loader keeps a dynamic `import()`, which is why the page tags it as a
 * module script; the build leaves that call alone because its target is the
 * `data-diagram-chunk` attribute, a runtime string and not a bundled entry.
 */
import { createBundleConfig } from '../build/vite-theme-factory.ts';

export default createBundleConfig({
  bundle: 'site',
  inputs: {
    homepage: 'src/homepage.ts',
    diagram: 'src/diagram.ts',
  },
});
