#!/usr/bin/env node
/**
 * ohniva-menu-glyph.mjs, the mobile menu button's two glyphs in a browser.
 *
 * `OhnivaThemeTest` pins the markup and the stylesheet rule separately, but
 * neither can say what the browser actually draws: a cross that a later rule
 * keeps at `display: none` still passes both. This check renders the theme's
 * own header through `ohniva-menu-fixture.php`, serves it from a temporary
 * directory, and drives headless Chromium over CDP.
 *
 * It asserts the closed state at a phone width, the open state after a real
 * mouse click on the button, the closed state after a real click on the cross,
 * the same collapse at 768 px (the last width it applies to) and the desktop
 * state at 769 px, where the button is gone and the list is shown. The click
 * goes through hit-testing, so a glyph drawn outside its button fails too.
 *
 *   node bin/lab/ohniva-menu-glyph.mjs
 *   CHROME_PATH=/usr/bin/chromium node bin/lab/ohniva-menu-glyph.mjs
 *
 * The CDP client is the gallery's, not a second copy: both checks need the
 * same WebSocket client and neither should own it. Nothing else is installed.
 */
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync, symlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  goto,
  launchChrome,
  openPage,
  openSession,
  sleep,
} from '../../themes/gallery/scripts/cdp.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

/** One free loopback port, taken and released before the caller binds it. */
const freePort = () =>
  new Promise((done) => {
    const probe = createServer();
    probe.listen(0, '127.0.0.1', () => {
      const { port } = probe.address();
      probe.close(() => done(port));
    });
  });

/** The fixture document, rendered by the theme rather than written here. */
const renderFixture = () =>
  new Promise((done, failed) => {
    const php = spawn('php', [join(root, 'bin/lab/ohniva-menu-fixture.php')], {
      cwd: root,
    });
    let html = '';
    php.stdout.on('data', (chunk) => {
      html += chunk;
    });
    php.stderr.on('data', (chunk) => process.stderr.write(chunk));
    php.on('error', failed);
    php.on('close', (code) => {
      if (code === 0 && html.trim() !== '') done(html);
      else failed(new Error(`the fixture exited ${code}`));
    });
  });

/** Poll the fixture URL until the built-in server answers, or give up. */
const waitForServer = async (url) => {
  for (let attempt = 0; attempt < 80; attempt++) {
    try {
      const response = await fetch(url);
      if (response.ok) return true;
    } catch {
      // The PHP server is still binding.
    }
    await sleep(250);
  }
  return false;
};

const failures = [];
const pass = (name) => console.log(`ok    ${name}`);
const fail = (name, detail) => {
  failures.push(name);
  console.log(`FAIL  ${name}: ${detail}`);
};

/** Compare every named property of one page reading with its expectation. */
const expect = (name, state, wanted) => {
  const wrong = Object.entries(wanted)
    .filter(([key, value]) => state[key] !== value)
    .map(
      ([key, value]) =>
        `${key} is ${JSON.stringify(state[key])}, wanted ${JSON.stringify(value)}`,
    );

  if (wrong.length === 0) pass(name);
  else fail(name, wrong.join('; '));
};

const expectNoOverflow = (name, state) => {
  if (state.overflow <= 0) pass(`${name}: no horizontal overflow`);
  else fail(`${name}: no horizontal overflow`, `${state.overflow}px too wide`);
};

let directory;
let server;
let chrome;
let session;

try {
  const html = await renderFixture();

  directory = mkdtempSync(join(tmpdir(), 'ohniva-menu-'));
  symlinkSync(join(root, 'modules'), join(directory, 'modules'), 'dir');
  writeFileSync(join(directory, 'index.html'), html);

  const port = await freePort();
  server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', directory], {
    cwd: directory,
    stdio: 'ignore',
  });
  const base = `http://127.0.0.1:${port}`;

  if (!(await waitForServer(`${base}/index.html`))) {
    throw new Error('the fixture server never answered');
  }

  const launched = await launchChrome({
    port: await freePort(),
    width: 390,
    height: 700,
  });
  chrome = launched.chrome;
  session = await openSession(launched.url);
  await openPage(session, { width: 390, height: 700 });

  /** The computed state of the whole control, as the browser lays it out. */
  const read = () =>
    session.evaluate(`(function () {
      function shown(selector) {
        var el = document.querySelector(selector);
        return !!el && getComputedStyle(el).display !== 'none';
      }
      var button = document.querySelector('.oh-nav__menu');
      return {
        js: (' ' + document.documentElement.className + ' ').indexOf(' oh-js ') !== -1,
        expanded: button ? button.getAttribute('aria-expanded') : null,
        button: shown('.oh-nav__menu'),
        glyph: shown('.oh-nav__menu-glyph'),
        close: shown('.oh-nav__menu-close'),
        nav: shown('.oh-nav'),
        overflow: document.documentElement.scrollWidth - window.innerWidth,
      };
    })()`);

  /** Resize, navigate again, and let the window settle. */
  const at = async (width) => {
    await session.send('Emulation.setDeviceMetricsOverride', {
      width,
      height: 700,
      deviceScaleFactor: 1,
      mobile: false,
    });
    await goto(session, `${base}/index.html`, 500);
  };

  /**
   * Click the middle of an element with a real mouse event, so the click has
   * to land on the drawn glyph. A hidden or zero-sized control is refused
   * rather than clicked through the DOM, which would bypass the layout.
   */
  const click = async (selector) => {
    const rect = await session.evaluate(`(function () {
      var el = document.querySelector(${JSON.stringify(selector)});
      if (!el) return null;
      var r = el.getBoundingClientRect();
      return {
        x: r.left + r.width / 2,
        y: r.top + r.height / 2,
        width: r.width,
        height: r.height,
      };
    })()`);

    if (!rect || 0 === rect.width || 0 === rect.height) return false;

    for (const type of ['mousePressed', 'mouseReleased']) {
      await session.send('Input.dispatchMouseEvent', {
        type,
        x: rect.x,
        y: rect.y,
        button: 'left',
        clickCount: 1,
      });
    }
    await sleep(100);
    return true;
  };

  await at(390);

  let state = await read();
  expect('390 closed: hamburger drawn, list hidden', state, {
    js: true,
    expanded: 'false',
    button: true,
    glyph: true,
    close: false,
    nav: false,
  });
  expectNoOverflow('390 closed', state);

  if (!(await click('.oh-nav__menu'))) {
    fail('390: the menu button is clickable', 'the button has no box');
  } else {
    state = await read();
    expect('390 open: list shown, cross replaces the hamburger', state, {
      expanded: 'true',
      button: true,
      glyph: false,
      close: true,
      nav: true,
    });
    expectNoOverflow('390 open', state);

    if (!(await click('.oh-nav__menu-close'))) {
      fail('390: the cross is clickable', 'the cross has no box');
    } else {
      state = await read();
      expect('390: the cross closes the list again', state, {
        expanded: 'false',
        button: true,
        glyph: true,
        close: false,
        nav: false,
      });
    }
  }

  await at(768);

  state = await read();
  expect('768 closed: the list is still collapsed', state, {
    expanded: 'false',
    button: true,
    glyph: true,
    close: false,
    nav: false,
  });

  if (!(await click('.oh-nav__menu'))) {
    fail('768: the menu button is clickable', 'the button has no box');
  } else {
    state = await read();
    expect('768 open: the cross is drawn at the last collapsed width', state, {
      expanded: 'true',
      button: true,
      glyph: false,
      close: true,
      nav: true,
    });
    await click('.oh-nav__menu-close');
  }

  await at(769);

  state = await read();
  expect('769: the button is gone and the list is shown', state, {
    expanded: 'false',
    button: false,
    nav: true,
  });
} catch (error) {
  fail('run', error.message);
} finally {
  if (session) session.close();
  if (chrome) chrome.kill();
  if (server) server.kill();
  if (directory) rmSync(directory, { recursive: true, force: true });
}

console.log(
  `\nsummary: ${failures.length === 0 ? 'all checks passed' : `${failures.length} failed`}`,
);
process.exitCode = failures.length === 0 ? 0 : 1;
