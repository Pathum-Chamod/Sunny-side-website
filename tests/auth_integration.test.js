const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { spawnSync } = require('node:child_process');

const base = process.env.TEST_API_BASE;
const mailFile = process.env.TEST_MAIL_FILE;
const php = process.env.TEST_PHP;
const socket = process.env.TEST_DB_SOCKET;
const worker = process.env.TEST_WORKER;
if (!base || !/^http:\/\/127\.0\.0\.1:\d+\/api\/index\.php\?route=$/.test(base)
    || !mailFile || !php || !socket || !worker) {
  throw new Error('Configure an isolated local server, mock mail file, PHP, database socket and recovery worker.');
}

function mailCount() {
  return fs.existsSync(mailFile) ? fs.readFileSync(mailFile, 'utf8').trim().split('\n').filter(Boolean).length : 0;
}

function newMail(after) {
  const lines = fs.readFileSync(mailFile, 'utf8').trim().split('\n');
  assert.ok(lines.length > after, 'Expected a new mock email');
  const raw = JSON.parse(lines.at(-1));
  const match = raw.match(/Content-Type: text\/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+/=\r\n]+)/);
  assert.ok(match, 'Expected a plain-text email part');
  return Buffer.from(match[1].replace(/\s/g, ''), 'base64').toString('utf8');
}

async function session() {
  const response = await fetch(base + 'bootstrap');
  const body = await response.json();
  assert.equal(response.status, 200);
  return { csrf: body.csrfToken, cookie: response.headers.get('set-cookie').split(';')[0] };
}

async function post(route, data, state) {
  const response = await fetch(base + route, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Cookie: state.cookie, 'X-CSRF-Token': state.csrf },
    body: JSON.stringify(data),
  });
  const cookie = response.headers.get('set-cookie');
  if (cookie) state.cookie = cookie.split(';')[0];
  return { response, body: await response.json() };
}

function db(sql) {
  const script = '$p=new PDO("mysql:host=localhost;dbname=seylori_test","root","");$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$p->exec($argv[1]);';
  const run = spawnSync(php, ['-d', `pdo_mysql.default_socket=${socket}`, '-r', script, sql], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr);
}

test('email verification, reset, session revocation and rate limiting', async () => {
  const state = await session();
  let response = await fetch(base + 'auth/login', {
    method: 'POST', headers: { 'Content-Type': 'application/json', Cookie: state.cookie },
    body: JSON.stringify({ email: 'staff@example.test', password: 'test-password-123' }),
  });
  assert.equal(response.status, 403, 'POST requires CSRF protection');

  let result = await post('auth/login', { email: 'staff@example.test', password: 'wrong-password' }, state);
  assert.equal(result.response.status, 401);
  let count = mailCount();
  result = await post('auth/login', { email: 'staff@example.test', password: 'test-password-123' }, state);
  assert.equal(result.body.verificationRequired, true);
  response = await fetch(base + 'admin/dashboard', { headers: { Cookie: state.cookie } });
  assert.equal(response.status, 401, 'Password alone must not grant access');
  const code = newMail(count).match(/\b\d{8}\b/)[0];
  result = await post('auth/verify', { code: 'not-valid' }, state);
  assert.equal(result.response.status, 401);
  result = await post('auth/verify', { code }, state);
  assert.equal(result.response.status, 200);
  const authenticatedCookie = state.cookie;
  response = await fetch(base + 'admin/dashboard', { headers: { Cookie: authenticatedCookie } });
  assert.equal(response.status, 200);
  result = await post('auth/verify', { code }, state);
  assert.equal(result.response.status, 401, 'Verification code is single-use');

  const unknown = await post('auth/forgot', { email: 'unknown@example.test' }, state);
  const known = await post('auth/forgot', { email: 'staff@example.test' }, state);
  assert.deepEqual(known.body, unknown.body, 'Recovery must not disclose whether an account exists');
  count = mailCount();
  const run = spawnSync(php, ['-d', `pdo_mysql.default_socket=${socket}`, worker], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr);
  const token = newMail(count).match(/#token=([0-9a-f]{64})/)[1];
  result = await post('auth/reset', { token, password: 'lowercase-only-456' }, state);
  assert.equal(result.response.status, 400, 'Password must contain a capital letter');
  result = await post('auth/reset', { token, password: 'NoNumbersHere' }, state);
  assert.equal(result.response.status, 400, 'Password must contain a number');
  result = await post('auth/reset', { token, password: 'New-test-password-456' }, state);
  assert.equal(result.response.status, 200);
  response = await fetch(base + 'admin/dashboard', { headers: { Cookie: authenticatedCookie } });
  assert.equal(response.status, 401, 'Password reset revokes existing sessions');
  result = await post('auth/reset', { token, password: 'New-test-password-456' }, state);
  assert.equal(result.response.status, 400, 'Reset link is single-use');
  result = await post('auth/login', { email: 'staff@example.test', password: 'test-password-123' }, state);
  assert.equal(result.response.status, 401, 'Old password must no longer work');
  count = mailCount();
  result = await post('auth/login', { email: 'staff@example.test', password: 'New-test-password-456' }, state);
  assert.equal(result.response.status, 200);
  const newCode = newMail(count).match(/\b\d{8}\b/)[0];
  result = await post('auth/verify', { code: newCode }, state);
  assert.equal(result.response.status, 200);

  result = await post('auth/forgot', { email: 'staff@example.test' }, state);
  assert.equal(result.response.status, 200);
  count = mailCount();
  const secondRun = spawnSync(php, ['-d', `pdo_mysql.default_socket=${socket}`, worker], { encoding: 'utf8' });
  assert.equal(secondRun.status, 0, secondRun.stderr);
  const expiredToken = newMail(count).match(/#token=([0-9a-f]{64})/)[1];
  db('UPDATE auth_resets SET expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE)');
  result = await post('auth/reset', { token: expiredToken, password: 'Another-test-password-789' }, state);
  assert.equal(result.response.status, 400, 'Expired reset link must fail');

  const activeCookie = state.cookie;
  db("UPDATE users SET is_active=0 WHERE email='staff@example.test'");
  db("UPDATE users SET is_active=1 WHERE email='staff@example.test'");
  response = await fetch(base + 'admin/dashboard', { headers: { Cookie: activeCookie } });
  assert.equal(response.status, 401, 'Disabling and re-enabling an account must not revive its session');

  count = mailCount();
  result = await post('auth/login', { email: 'staff@example.test', password: 'New-test-password-456' }, state);
  assert.equal(result.response.status, 200);
  const expiredCode = newMail(count).match(/\b\d{8}\b/)[0];
  db('UPDATE auth_challenges SET expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE)');
  result = await post('auth/verify', { code: expiredCode }, state);
  assert.equal(result.response.status, 401, 'Expired verification code must fail');
  count = mailCount();
  result = await post('auth/login', { email: 'staff@example.test', password: 'New-test-password-456' }, state);
  assert.equal(result.response.status, 200);
  const limitedCode = newMail(count).match(/\b\d{8}\b/)[0];
  for (let i = 0; i < 5; i++) {
    result = await post('auth/verify', { code: limitedCode === '00000000' ? '00000001' : '00000000' }, state);
    assert.equal(result.response.status, 401);
  }
  result = await post('auth/verify', { code: limitedCode }, state);
  assert.equal(result.response.status, 401, 'Verification must lock after five wrong codes');

  for (let i = 0; i < 9; i++) {
    result = await post('auth/login', { email: 'ratelimit@example.test', password: 'wrong-password' }, state);
  }
  assert.equal(result.response.status, 429);
});
