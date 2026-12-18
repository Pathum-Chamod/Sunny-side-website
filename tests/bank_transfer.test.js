const { test, before } = require('node:test');
const assert = require('node:assert/strict');

const base = process.env.TEST_API_BASE;
if (!base || !/^http:\/\/127\.0\.0\.1:\d+\/api\/index\.php\?route=$/.test(base)) {
  throw new Error('Set TEST_API_BASE to an isolated local test server, never a live site.');
}

async function session(cookie) {
  const response = await fetch(base + 'bootstrap', { headers: cookie ? { Cookie: cookie } : {} });
  const body = await response.json();
  assert.equal(response.status, 200);
  return { cookie: cookie || response.headers.get('set-cookie').split(';')[0], csrf: body.csrfToken, body };
}

async function post(route, data, state) {
  const response = await fetch(base + route, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Cookie: state.cookie, 'X-CSRF-Token': state.csrf },
    body: JSON.stringify(data),
  });
  return { response, body: await response.json() };
}

async function dashboard(state) {
  const response = await fetch(base + 'admin/dashboard', { headers: { Cookie: state.cookie } });
  assert.equal(response.status, 200);
  return response.json();
}

let owner;
let staff;
let guest;
before(async () => {
  assert.ok(process.env.TEST_OWNER_COOKIE && process.env.TEST_STAFF_COOKIE, 'Set isolated owner and staff session cookies.');
  owner = await session(process.env.TEST_OWNER_COOKIE);
  staff = await session(process.env.TEST_STAFF_COOKIE);
  guest = await session();
});

test('bank details stay hidden by default and only an owner may edit', async () => {
  assert.deepEqual(guest.body.bankTransfer, []);
  const view = await dashboard(owner);
  assert.equal(view.bankTransferSettings.enabled, false);
  const payload = { enabled: false, accounts: [] };
  assert.equal((await post('admin/bank-transfer/save', payload, guest)).response.status, 401);
  assert.equal((await post('admin/bank-transfer/save', payload, staff)).response.status, 403);
  assert.equal((await dashboard(staff)).bankTransferSettings, null);
});

test('owner can edit, show either or both accounts, and hide them without losing data', async () => {
  const accounts = [
    { enabled: true, bankName: 'Test Primary Bank', accountName: 'Test Holder', accountNumber: 'TEST-001', routing: 'BSB 123456', currency: 'aud', instructions: 'Use booking reference' },
    { enabled: true, bankName: 'Test Secondary Bank', accountName: 'Test Holder', accountNumber: 'TEST-002', routing: 'SWIFT TEST', currency: 'gbp', instructions: '' },
  ];
  let result = await post('admin/bank-transfer/save', { enabled: false, accounts }, owner);
  assert.equal(result.response.status, 200);
  assert.deepEqual((await session()).body.bankTransfer, []);
  let view = await dashboard(staff);
  assert.equal(view.bankTransferSettings, null);
  assert.ok(!JSON.stringify(view).includes('TEST-002'), 'Unpublished data must not be sent to staff');

  accounts[1].enabled = false;
  result = await post('admin/bank-transfer/save', { enabled: true, accounts }, owner);
  assert.equal(result.response.status, 200);
  let publicData = (await session()).body;
  assert.equal(publicData.bankTransfer.length, 1);
  assert.equal(publicData.bankTransfer[0].accountNumber, 'TEST-001');
  assert.equal(publicData.bankTransfer[0].currency, 'AUD');
  assert.ok(!JSON.stringify(publicData).includes('TEST-002'), 'Hidden secondary account must not be public');

  accounts[0].enabled = false;
  accounts[1].enabled = true;
  accounts[1].accountNumber = 'TEST-002-EDITED';
  result = await post('admin/bank-transfer/save', { enabled: true, accounts }, owner);
  assert.equal(result.response.status, 200);
  publicData = (await session()).body;
  assert.deepEqual(publicData.bankTransfer.map(a => a.accountNumber), ['TEST-002-EDITED']);
  assert.ok(!JSON.stringify(publicData).includes('TEST-001'), 'Hidden primary account must not be public');

  accounts[0].enabled = true;
  result = await post('admin/bank-transfer/save', { enabled: true, accounts }, owner);
  assert.equal(result.response.status, 200);
  assert.deepEqual((await session()).body.bankTransfer.map(a => a.accountNumber), ['TEST-001', 'TEST-002-EDITED']);

  result = await post('admin/bank-transfer/save', { enabled: false, accounts }, owner);
  assert.equal(result.response.status, 200);
  assert.deepEqual((await session()).body.bankTransfer, []);
  view = await dashboard(owner);
  assert.equal(view.bankTransferSettings.accounts[1].accountNumber, 'TEST-002-EDITED');
  assert.ok(!JSON.stringify(view.auditLogs).includes('TEST-002-EDITED'), 'Audit logs must not copy account details');

  const incomplete = structuredClone(accounts);
  incomplete[0].accountNumber = '';
  result = await post('admin/bank-transfer/save', { enabled: true, accounts: incomplete }, owner);
  assert.equal(result.response.status, 400);
  assert.deepEqual((await session()).body.bankTransfer, []);
  incomplete[0].enabled = false;
  incomplete[1].enabled = false;
  result = await post('admin/bank-transfer/save', { enabled: true, accounts: incomplete }, owner);
  assert.equal(result.response.status, 400);
  assert.equal((await dashboard(owner)).bankTransferSettings.enabled, false);
});
