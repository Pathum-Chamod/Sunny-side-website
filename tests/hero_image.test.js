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
  return { response, body: await response.json() };
}

function upload(data, mime, filename) {
  const form = new FormData();
  form.append('file', new Blob([data], { type: mime }), filename);
  return form;
}

test('only an owner can publish a validated hero image and restore the default', async () => {
  assert.ok(process.env.TEST_OWNER_COOKIE && process.env.TEST_STAFF_COOKIE, 'Set isolated owner and staff session cookies.');
  const owner = await session(process.env.TEST_OWNER_COOKIE);
  const staff = await session(process.env.TEST_STAFF_COOKIE);
  const guest = await session();
  const original = owner.body.settings.home_hero_image;
  const png = fs.readFileSync(path.join(__dirname, '../assets/favicon-32x32.png'));
  const settings = value => ({ settings: { home_hero_image: value } });

  try {
    assert.equal((await post('admin/settings/save', settings(''), guest)).response.status, 401);
    assert.equal((await post('admin/settings/save', settings(''), staff)).response.status, 403);
    assert.equal((await post('admin/upload', upload(png, 'image/png', 'hero.png'), staff)).response.status, 403);
    assert.equal((await post('admin/upload', upload('<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'image/svg+xml', 'hero.svg'), owner)).response.status, 400);
    assert.equal((await post('admin/settings/save', settings('https://example.test/hero.png'), owner)).response.status, 400);

    const uploaded = await post('admin/upload', upload(png, 'image/png', 'hero.png'), owner);
    assert.equal(uploaded.response.status, 200);
    assert.equal((await post('admin/settings/save', settings(uploaded.body.url), owner)).response.status, 200);
    assert.equal((await session()).body.settings.home_hero_image, uploaded.body.url);
    assert.equal((await post('admin/settings/save', settings(''), owner)).response.status, 200);
    assert.equal((await session()).body.settings.home_hero_image, '');
  } finally {
    const restored = await post('admin/settings/save', settings(original || ''), owner);
    assert.equal(restored.response.status, 200, 'Restore original hero setting');
  }
});
