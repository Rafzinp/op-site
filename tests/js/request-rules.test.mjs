import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
const rules = createRequire(import.meta.url)('../../public/assets/js/request-rules.js');

test('a retry of the same content keeps its key; changed content gets a new one', () => {
  let n = 0;
  const uuid = () => 'key-' + (++n);
  const meta = { key: '', sig: '' };
  assert.equal(rules.keyFor(meta, 'A', uuid), 'key-1');
  assert.equal(rules.keyFor(meta, 'A', uuid), 'key-1');
  assert.equal(rules.keyFor(meta, 'A plus one item', uuid), 'key-2');
});

test('a key made before anything was sent is used for the first send', () => {
  const meta = { key: 'early', sig: '' };
  assert.equal(rules.keyFor(meta, 'A', () => 'new'), 'early');
});

test('quantities go up to the same 10,000 the server accepts', () => {
  assert.deepEqual([1500, 10000, 10001, 0, 2.7].map(rules.clamp), [1500, 10000, 10000, 1, 2]);
});

const reply = (status, body = {}) => ({ status, ok: status < 400, json: async () => body });

test('an expired token is renewed once and the same request is sent again', async () => {
  const seen = [], answers = [reply(419), reply(200, { token: 'fresh' }), reply(201)];
  const fetcher = async (url, options = {}) => { seen.push([url, options.headers?.['X-CSRF-Token'], options.body]); return answers.shift(); };
  let kept;
  const result = await rules.send(fetcher, '/', 'api/quote', { method: 'POST', body: 'same', headers: {} }, 'stale', (t) => { kept = t; });
  assert.equal(result.status, 201);
  assert.deepEqual(seen, [['/api/quote', 'stale', 'same'], ['/api/token', undefined, undefined], ['/api/quote', 'fresh', 'same']]);
  assert.equal(kept, 'fresh');
});

test('a second refusal is returned, not retried again', async () => {
  const answers = [reply(419), reply(200, { token: 'fresh' }), reply(419)];
  const result = await rules.send(async () => answers.shift(), '/', 'api/quote', { headers: {} }, 'stale', () => {});
  assert.equal(result.status, 419);
  assert.equal(answers.length, 0);
});

test('with no token yet, one is fetched before the first send', async () => {
  const seen = [], answers = [reply(200, { token: 'first' }), reply(201)];
  const result = await rules.send(async (url, options = {}) => { seen.push([url, options.headers?.['X-CSRF-Token']]); return answers.shift(); }, '/', 'api/quote', { headers: {} }, '', () => {});
  assert.equal(result.status, 201);
  assert.deepEqual(seen, [['/api/token', undefined], ['/api/quote', 'first']]);
});

test('products saved by the old site are still named when they are removed', () => {
  const old = { 'my-card': { name: 'My card product' } };
  assert.deepEqual(['cup', 'my-card', 'unknown-one'].map((id) => rules.nameFor(id, '', old)), ['Paper cup 8 oz', 'My card product', 'unknown one']);
  assert.equal(rules.nameFor('cup', 'Saved name', old), 'Saved name');
});

test('products that could not be added are named', () => {
  assert.deepEqual(rules.missing(['a-lid', 'cup', 'b'], (id) => id === 'b'), ['a lid', 'Paper cup 8 oz']);
});

// the saved list is synced once per page; hearts clicked after that must still be loaded before the drawer is drawn
const drawerLoader = () => {
  const known = [];
  return { known, sync: async () => {}, load: async (ids) => { known.push(...ids.filter((id) => !known.includes(id))); } };
};

test('products liked after the page loaded are fetched before the drawer opens', async () => {
  const { known, sync, load } = drawerLoader();
  let wished = [];
  await rules.prepare(sync, load, [], () => wished);
  wished = ['liked-later'];
  await rules.prepare(sync, load, ['added'], () => wished);
  assert.deepEqual(known, ['added', 'liked-later']);
});

test('a wishlist that cannot be fetched does not block the request list', async () => {
  const load = async (ids) => { if (ids.includes('liked')) throw new Error('offline'); };
  await rules.prepare(async () => {}, load, [], () => ['liked']);
});

test('products needed for the request still report a failed fetch', async () => {
  const load = async (ids) => { if (ids.includes('added')) throw new Error('offline'); };
  await assert.rejects(rules.prepare(async () => {}, load, ['added'], () => []), /offline/);
});
