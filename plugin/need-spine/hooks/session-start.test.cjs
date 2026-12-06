// Run with: node --test plugin/need-spine/hooks/session-start.test.cjs
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { checkoutNote } = require('./session-start.cjs');

const DAY = 86400000;
const TAKEN = '2026-12-01T10:00:00Z';

function project(manifest, dir = 'docs/spine') {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'spine-hook-'));
  if (manifest !== undefined) {
    fs.mkdirSync(path.join(root, dir), { recursive: true });
    fs.writeFileSync(path.join(root, dir, 'MANIFEST.json'), typeof manifest === 'string' ? manifest : JSON.stringify(manifest));
  }
  return root;
}

const manifest = { checked_out_at: TAKEN, files: [{ path: 'index.md' }, { path: 'guardrails.md' }, { path: 'features/FE-1.md' }] };

test('checkoutNote reports the folder, the age in days and the file count', () => {
  const note = checkoutNote(project(manifest), {}, Date.parse(TAKEN) + 3 * DAY + 1000);

  assert.match(note, /Spine checkout: docs\/spine, taken 2026-12-01T10:00:00Z \(3 days ago\), 3 files/);
  assert.match(note, /Read docs\/spine\/index\.md first/);
  assert.match(note, /read-only/);
  assert.match(note, /\/spine-checkout status/);
  assert.doesNotMatch(note, /more than 7 days/);
});

test('checkoutNote warns when the checkout is older than a week', () => {
  const note = checkoutNote(project(manifest), {}, Date.parse(TAKEN) + 8 * DAY);

  assert.match(note, /8 days ago/);
  assert.match(note, /more than 7 days old/);
});

test('checkoutNote says "1 day" and "today" correctly', () => {
  assert.match(checkoutNote(project(manifest), {}, Date.parse(TAKEN) + DAY), /\(1 day ago\)/);
  assert.match(checkoutNote(project(manifest), {}, Date.parse(TAKEN) + 1000), /\(today\)/);
});

test('checkoutNote uses spine_dir from the binding', () => {
  const root = project(manifest, 'generated/spine');

  assert.match(checkoutNote(root, { spine_dir: 'generated/spine' }, Date.parse(TAKEN)), /Spine checkout: generated\/spine,/);
  assert.match(checkoutNote(root, {}, Date.parse(TAKEN)), /No spine checkout/);
});

test('checkoutNote says there is no checkout when the manifest is missing', () => {
  const note = checkoutNote(project(undefined), {});

  assert.match(note, /No spine checkout in this project/);
  assert.match(note, /mention \/spine-checkout once/);
});

test('checkoutNote survives a malformed manifest', () => {
  assert.match(checkoutNote(project('{ not json'), {}), /No spine checkout/);
  assert.match(checkoutNote(project({ files: [] }), {}), /No spine checkout/);
  assert.match(checkoutNote(project({ checked_out_at: 'yesterday', files: [] }), {}), /No spine checkout/);
});
