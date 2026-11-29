#!/usr/bin/env node
/**
 * ohniva-gallery-lightbox.mjs, the gallery lightbox in a real browser.
 *
 * The export carries the gallery page and the built Ohniva bundle, but a
 * template test only sees the markup and a bundle test only sees the bytes.
 * This check serves the export, opens `/galeria`, clicks a thumbnail with a
 * real mouse event, walks to the next image with ArrowRight, and closes with
 * Escape. It asserts the focus return and that the browser logged no error.
 *
 * The export must already be migrated, seeded and built; the CI step that
 * calls this script does those three steps in the exported tree first.
 *
 *   node bin/lab/ohniva-gallery-lightbox.mjs storage/cache/ohniva-lightbox-export
 *   CHROME_PATH=/usr/bin/chromium node bin/lab/ohniva-gallery-lightbox.mjs <dir>
 *
 * The CDP client is the gallery's, not a second copy: the menu glyph check
 * uses it too, and neither should own a WebSocket implementation.
 */
import { existsSync } from 'node:fs';
import { get } from 'node:http';
import { createServer } from 'node:net';
import { join, resolve } from 'node:path';
import { spawn } from 'node:child_process';
import {
  goto,
  launchChrome,
  openPage,
  openSession,
  sleep,
} from '../../themes/gallery/scripts/cdp.mjs';

const exportDir = resolve(process.argv[2] ?? '');

if (!existsSync(join(exportDir, 'public/index.php'))) {
  console.error(`gallery-lightbox: no export at ${exportDir}`);
  process.exit(1);
}

const freePort = () =>
  new Promise((done) => {
    const probe = createServer();
    probe.listen(0, '127.0.0.1', () => {
      const { port } = probe.address();
      probe.close(() => done(port));
    });
  });

const failures = [];
const pass = (name) => console.log(`ok    ${name}`);
const fail = (name, detail) => {
  failures.push(name);
  console.log(`FAIL  ${name}: ${detail}`);
};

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

let server;
let chrome;
let session;

try {
  const port = await freePort();
  const base = `http://127.0.0.1:${port}`;

  server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', 'public'], {
    cwd: exportDir,
    stdio: 'ignore',
  });

  const answers = (url) =>
    new Promise((done) => {
      const request = get(url, (response) => {
        response.resume();
        done(200 === response.statusCode);
      });
      request.on('error', () => done(false));
      request.setTimeout(1000, () => {
        request.destroy();
        done(false);
      });
    });

  let ready = false;
  for (let attempt = 0; attempt < 80; attempt++) {
    if (await answers(`${base}/galeria`)) {
      ready = true;
      break;
    }
    await sleep(250);
  }

  if (!ready) throw new Error('the exported server never answered /galeria');

  const launched = await launchChrome({
    port: await freePort(),
    width: 1280,
    height: 900,
  });
  chrome = launched.chrome;
  session = await openSession(launched.url);
  await openPage(session, { width: 1280, height: 900 });
  await session.send('Page.addScriptToEvaluateOnNewDocument', {
    source:
      'window.__galleryErrors = []; window.addEventListener("error", function (event) { window.__galleryErrors.push(String(event.message)); });',
  });
  await goto(session, `${base}/galeria`, 800);

  const read = () =>
    session.evaluate(`(function () {
      function rect(selector) {
        var el = document.querySelector(selector);
        if (!el) return null;
        var r = el.getBoundingClientRect();
        return {
          x: Math.round(r.x),
          y: Math.round(r.y),
          width: Math.round(r.width),
          height: Math.round(r.height),
          right: Math.round(r.right),
          bottom: Math.round(r.bottom),
        };
      }
      var box = document.querySelector('.ngl-lightbox');
      var image = box ? box.querySelector('.ngl-lightbox__image') : null;
      return {
        galleries: document.querySelectorAll('[data-gallery]').length,
        links: document.querySelectorAll('[data-gallery-link]').length,
        overlay: !!box,
        hidden: box ? box.hidden : null,
        src: image ? image.src : null,
        caption: box ? box.querySelector('.ngl-lightbox__caption').textContent : null,
        active: document.activeElement ? document.activeElement.getAttribute('aria-label') : null,
        body: document.body.className,
        restored: document.activeElement === document.querySelector('[data-gallery-link]'),
        viewport: [window.innerWidth, window.innerHeight],
        figure: rect('.ngl-lightbox__figure'),
        image: rect('.ngl-lightbox__image'),
        captionRect: rect('.ngl-lightbox__caption'),
        close: rect('.ngl-lightbox__close'),
        previous: rect('.ngl-lightbox__nav--prev'),
        next: rect('.ngl-lightbox__nav--next'),
        overflow: document.documentElement.scrollWidth - window.innerWidth,
        errors: window.__galleryErrors,
      };
    })()`);

  const touch = (rect) => !!rect && rect.width >= 44 && rect.height >= 44;
  const fits = (rect, viewport) =>
    !!rect &&
    rect.x >= 0 &&
    rect.y >= 0 &&
    rect.right <= viewport[0] &&
    rect.bottom <= viewport[1];
  const overlaps = (a, b) =>
    !!a && !!b && a.x < b.right && a.right > b.x && a.y < b.bottom && a.bottom > b.y;

  let state = await read();

  expect('the exported page carries the four seeded galleries', state, {
    galleries: 4,
    links: 23,
    overlay: false,
  });

  const key = async (name, code, virtualKeyCode) => {
    for (const type of ['keyDown', 'keyUp']) {
      await session.send('Input.dispatchKeyEvent', {
        type,
        key: name,
        code,
        windowsVirtualKeyCode: virtualKeyCode,
        nativeVirtualKeyCode: virtualKeyCode,
      });
    }
    await sleep(120);
  };

  const click = async (selector) => {
    const rect = await session.evaluate(`(function () {
      var el = document.querySelector(${JSON.stringify(selector)});
      if (!el) return null;
      el.scrollIntoView({ block: 'center' });
      var r = el.getBoundingClientRect();
      return { x: r.left + r.width / 2, y: r.top + r.height / 2, width: r.width, height: r.height };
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
    await sleep(150);
    return true;
  };

  if (!(await click('[data-gallery-link]'))) {
    fail('the first thumbnail is clickable', 'the link has no box');
  } else {
    state = await read();
    expect('the click opens the lightbox on the first photo', state, {
      overlay: true,
      hidden: false,
      src: `${base}/storage/blog-images/pages/galeria/01-najvyssi-remeselnici-2.jpg`,
      caption: 'Najvyšší remeselníci na podujatí',
      active: 'Zavrieť galériu',
    });

    if (!state.body.includes('ngl-lightbox-open')) {
      fail('the open lightbox locks page scrolling', state.body);
    } else {
      pass('the open lightbox locks page scrolling');
    }

    await key('ArrowRight', 'ArrowRight', 39);
    state = await read();
    expect('ArrowRight moves to the next photo', state, {
      src: `${base}/storage/blog-images/pages/galeria/02-najvyssi-remeselnici-3.jpg`,
      caption: 'Remeselníci na chodúliach',
    });

    await key('Escape', 'Escape', 27);
    state = await read();
    expect('Escape closes the lightbox and returns focus', state, {
      hidden: true,
      restored: true,
    });

    if (state.body.includes('ngl-lightbox-open')) {
      fail('Escape unlocks page scrolling', state.body);
    } else {
      pass('Escape unlocks page scrolling');
    }
  }

  for (const [width, height] of [[320, 568], [390, 844], [430, 932], [568, 320]]) {
    await session.send('Emulation.setDeviceMetricsOverride', {
      width,
      height,
      deviceScaleFactor: 2,
      mobile: true,
    });
    await goto(session, `${base}/galeria`, 500);

    const name = `mobile ${width}px`;
    state = await read();
    expect(`${name}: the gallery page is intact`, state, {
      galleries: 4,
      links: 23,
      overlay: false,
    });

    if (!(await click('[data-gallery-link]'))) {
      fail(`${name}: the first thumbnail is clickable`, 'the link has no box');
    } else {
      state = await read();
      expect(`${name}: the lightbox opens on the first photo`, state, {
        overlay: true,
        hidden: false,
      });

      const fit = {
        image: fits(state.image, state.viewport),
        caption: fits(state.captionRect, state.viewport),
        close: touch(state.close),
        previous: touch(state.previous),
        next: touch(state.next),
        closeClear: !overlaps(state.close, state.image),
        noOverflow: 0 === state.overflow,
      };
      expect(`${name}: the photo, caption and controls fit`, fit, {
        image: true,
        caption: true,
        close: true,
        previous: true,
        next: true,
        closeClear: true,
        noOverflow: true,
      });

      await key('Escape', 'Escape', 27);
      state = await read();
      expect(`${name}: Escape closes the lightbox`, state, {
        hidden: true,
        restored: true,
      });
    }
  }

  state = await read();

  if (state.errors.length > 0) {
    fail('the page logged no JavaScript errors', state.errors.join('; '));
  } else {
    pass('the page logged no JavaScript errors');
  }
} catch (error) {
  fail('run', error.message);
} finally {
  if (session) session.close();
  if (chrome) chrome.kill();
  if (server) server.kill();
}

console.log(
  `\nsummary: ${failures.length === 0 ? 'all checks passed' : `${failures.length} failed`}`,
);
process.exitCode = failures.length === 0 ? 0 : 1;
