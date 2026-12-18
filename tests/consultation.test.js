const { test, before } = require('node:test');
const assert = require('node:assert/strict');

const base = process.env.TEST_API_BASE;
if (!base || !/^http:\/\/127\.0\.0\.1:\d+\/api\/index\.php\?route=$/.test(base)) {
  throw new Error('Set TEST_API_BASE to an isolated local test server, never a live site.');
}

let anonymous;
let admin;

async function startSession(cookie) {
  const response = await fetch(base + 'bootstrap', { headers: cookie ? { Cookie: cookie } : {} });
  const body = await response.json();
  assert.equal(response.status, 200);
  return { cookie: cookie || response.headers.get('set-cookie').split(';')[0], csrf: body.csrfToken };
}

before(async () => {
  anonymous = await startSession();
  assert.ok(process.env.TEST_ADMIN_COOKIE, 'Set TEST_ADMIN_COOKIE to an authenticated session on the isolated server.');
  admin = await startSession(process.env.TEST_ADMIN_COOKIE);
});

async function post(route, data, session = anonymous) {
  const response = await fetch(base + route, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Cookie: session.cookie, 'X-CSRF-Token': session.csrf },
    body: JSON.stringify(data),
  });
  return { response, body: await response.json() };
}

test('consultations require consent and a valid timezone', async () => {
  const data = {
    name: 'Test Guest', email: 'guest@example.test', country: 'Australia', market: 'AU',
    timezone: 'Australia/Sydney', localDateTime: '2090-01-19T13:15', spamCheck: '7',
    privacyAccepted: true,
  };
  assert.equal((await post('consultations', { ...data, privacyAccepted: false })).response.status, 400);
  assert.equal((await post('consultations', { ...data, timezone: 'Invalid/Zone' })).response.status, 400);
  assert.equal((await post('consultations', { ...data, localDateTime: '2020-01-01T10:00' })).response.status, 400);
  assert.equal((await post('consultations', { ...data, localDateTime: '2027-10-03T02:30' })).response.status, 400);
  const ambiguousTime = Date.parse('2027-04-03T15:30:00Z');
  if (ambiguousTime > Date.now() && ambiguousTime < Date.now() + 364 * 86400000) {
    const ambiguous = await post('consultations', { ...data, localDateTime: '2027-04-04T02:30' });
    assert.equal(ambiguous.response.status, 400);
    assert.match(ambiguous.body.error, /occurs twice/);
  }
  assert.equal((await post('admin/consultations/meeting', {
    id: 'CALL-TEST', meetingLink: 'https://example.test/meeting',
  })).response.status, 401);
});

test('enquiries report notification delivery separately from saving', async () => {
  const enquiry = await post('enquiries', {
    type: 'General Contact', name: 'Test Guest', email: 'guest@example.test',
    country: 'Australia', market: 'AU', message: 'Test message', spamCheck: '7',
  });
  assert.equal(enquiry.response.status, 201);
  assert.equal(enquiry.body.emailSent, true);
  assert.equal(enquiry.body.notificationSent, true);
  assert.ok(enquiry.body.reference);
});

test('request and meeting confirmation preserve timezone and require a secure link', async () => {
  const when = new Date(Date.now() + 14 * 86400000);
  const localDateTime = when.toISOString().slice(0, 16);
  const data = {
    name: 'Test Guest', email: 'guest@example.test', country: 'Australia', market: 'AU',
    timezone: 'UTC', localDateTime, spamCheck: '7', privacyAccepted: true,
  };
  const request = await post('consultations', data);
  assert.equal(request.response.status, 201);
  assert.equal(request.body.emailSent, true);
  assert.equal(request.body.notificationSent, true);
  const id = request.body.reference;
  assert.equal((await post('admin/consultations/meeting', { id, meetingLink: 'javascript:alert(1)' }, admin)).response.status, 400);
  const confirmation = await post('admin/consultations/meeting', { id, meetingLink: 'https://example.test/meeting' }, admin);
  assert.equal(confirmation.response.status, 200);
  const dashboard = await fetch(base + 'admin/dashboard', { headers: { Cookie: admin.cookie } });
  const enquiry = (await dashboard.json()).enquiries.find(e => e.id === id);
  assert.equal(enquiry.status, 'Confirmed');
  assert.equal(enquiry.consultationRequest.requestedAtUtc, localDateTime + ':00Z');
  assert.equal(enquiry.consultationRequest.meetingLink, 'https://example.test/meeting');
  assert.ok(enquiry.consultationRequest.linkSentAt);
});
