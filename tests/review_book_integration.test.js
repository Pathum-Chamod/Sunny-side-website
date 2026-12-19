const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const base = process.env.TEST_API_BASE;
if (!base || !/^http:\/\/127\.0\.0\.1:\d+\/api\/index\.php\?route=$/.test(base)) {
  throw new Error('Set TEST_API_BASE to an isolated local test server, never a live site.');
}

async function session(cookie) {
  const response = await fetch(base + 'bootstrap', { headers: cookie ? { Cookie: cookie } : {} });
  assert.equal(response.status, 200);
  const body = await response.json();
  return { cookie: cookie || response.headers.get('set-cookie').split(';')[0], csrf: body.csrfToken, body };
}

async function post(route, data, state) {
  const headers = { Cookie: state.cookie, 'X-CSRF-Token': state.csrf };
  if (!(data instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
    data = JSON.stringify(data);
  }
  const response = await fetch(base + route, { method: 'POST', headers, body: data });
  return { status: response.status, body: await response.json() };
}

test('only an owner can publish approved valid pages in order', async () => {
  assert.ok(process.env.TEST_OWNER_COOKIE && process.env.TEST_STAFF_COOKIE, 'Set isolated owner and staff session cookies.');
  const owner = await session(process.env.TEST_OWNER_COOKIE);
  const staff = await session(process.env.TEST_STAFF_COOKIE);
  const guest = await session();
  const original = owner.body.reviewBook;
  const save = data => post('admin/review-book/save', data, owner);
  try {
    assert.equal((await post('admin/review-book/save', { pages: [] }, guest)).status, 401);
    assert.equal((await post('admin/review-book/save', { pages: [] }, staff)).status, 403);
    assert.equal((await save({ pages: [{ image: 'https://example.test/page.png', date: '' }], approved: true })).status, 400);
    const form = new FormData();
    form.append('file', new Blob([fs.readFileSync(path.join(__dirname, '../assets/favicon-32x32.png'))], { type: 'image/png' }), 'page.png');
    const uploaded = await post('admin/upload', form, owner);
    assert.equal(uploaded.status, 200);
    const pages = [{ image: uploaded.body.url, date: '8/1/19' }, { image: uploaded.body.url, date: '' }];
    assert.equal((await save({ pages })).status, 400);
    assert.equal((await save({ pages, approved: true })).status, 200);
    assert.deepEqual((await session()).body.reviewBook, pages);
    assert.equal((await save({ pages: [] })).status, 200);
    assert.deepEqual((await session()).body.reviewBook, []);
  } finally {
    assert.equal((await save({ pages: original, approved: true })).status, 200, 'Restore original book');
  }
});
