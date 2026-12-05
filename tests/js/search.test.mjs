import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const search = createRequire(import.meta.url)('../../public/assets/js/search.js');

// a clock moved by hand, and replies resolved by the test
function setup() {
  const timers = [], asked = [], shown = [];
  const feed = search.feed({
    wait: (fn) => { const t = { fn, live: true }; timers.push(t); return () => { t.live = false; }; },
    fetch: (q) => new Promise((resolve, reject) => asked.push({ q, resolve, reject })),
    show: (state) => shown.push(state),
  });
  const tick = () => timers.splice(0).filter((t) => t.live).forEach((t) => t.fn());
  const settle = () => new Promise((r) => setImmediate(r));
  return { feed, asked, shown, tick, settle };
}

test('only the text standing after the pause is asked for', () => {
  const s = setup();
  s.feed.type('cu'); s.feed.type('cup'); s.feed.type(' cups ');
  s.tick();
  assert.deepEqual(s.asked.map((a) => a.q), ['cups']);
});

test('fewer than two characters closes the list and asks nothing', () => {
  const s = setup();
  s.feed.type(' c '); s.tick();
  assert.equal(s.asked.length, 0);
  assert.deepEqual(s.shown.map((x) => x.state), ['closed']);
});

test('a late reply for older text is ignored', async () => {
  const s = setup();
  s.feed.type('cup'); s.tick();
  s.feed.type('box'); s.tick();
  s.asked[1].resolve({ total: 1, products: [{ name: 'Box' }] });
  s.asked[0].resolve({ total: 9, products: [] });
  await s.settle();
  assert.deepEqual(s.shown.map((x) => [x.state, x.query]), [['results', 'box']]);
});

test('no match and no connection are told apart', async () => {
  const s = setup();
  s.feed.type('zzz'); s.tick(); s.asked[0].resolve({ total: 0, products: [] });
  await s.settle();
  s.feed.type('cup'); s.tick(); s.asked[1].reject(new Error('offline'));
  await s.settle();
  assert.deepEqual(s.shown.map((x) => x.state), ['empty', 'error']);
});

test('nothing appears after the list has been dismissed', async () => {
  const s = setup();
  s.feed.type('cup'); s.tick();
  s.feed.stop();
  s.asked[0].resolve({ total: 1, products: [{}] });
  s.feed.type('box'); s.feed.stop(); s.tick();
  await s.settle();
  assert.equal(s.asked.length, 1);
  assert.deepEqual(s.shown, []);
});

test('arrow keys move through the rows and back to the typed text', () => {
  const walk = (key, times) => { let at = -1; const seen = []; while (times--) seen.push(at = search.step(at, 3, key)); return seen; };
  assert.deepEqual(walk('ArrowDown', 5), [0, 1, 2, -1, 0]);
  assert.deepEqual(walk('ArrowUp', 5), [2, 1, 0, -1, 2]);
  assert.equal(search.step(-1, 0, 'ArrowDown'), -1);
});
