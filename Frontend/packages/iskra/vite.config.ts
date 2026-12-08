/**
 * vite.config.ts — the iskra theme bundle (public, selectable).
 *
 * Iskra is this tree's Svelte theme. The Svelte plugin compiles the island
 * component into the same single, self-contained entry every other theme
 * ships, so the Chrome 70 baseline, the manifest and the `@layer` strip stay
 * the factory's decisions: a framework changes what is compiled, never how it
 * is delivered.
 *
 * The package declares no CSS import on purpose. The theme's one stylesheet
 * lives in the module (`assets/critical/iskra.css`) and the layout inlines it
 * with or without a build; a built copy beside it would be the same rules
 * twice, and two copies of one fact is the defect this repository names.
 */
import { svelte } from '@sveltejs/vite-plugin-svelte';
import { createThemeConfig } from '../build/vite-theme-factory.ts';

export default createThemeConfig({
  theme: 'iskra',
  plugins: [svelte()],
  inputs: { iskra: 'src/iskra.ts' },
});
