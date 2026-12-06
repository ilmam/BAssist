// Run with: node --test plugin/need-spine/scripts/
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { hashContent, hashDir } = require('./spine-hash.cjs');

function tempDir() {
  return fs.mkdtempSync(path.join(os.tmpdir(), 'spine-hash-'));
}

test('hashContent is the first 16 hex characters of the sha256 (the same as BAssist)', () => {
  // sha256("abc") = ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad
  assert.strictEqual(hashContent('abc'), 'ba7816bf8f01cfea');
});

test('hashContent ignores CRLF, so a checkout git converted still matches', () => {
  assert.strictEqual(hashContent('a\r\nb\r\n'), hashContent('a\nb\n'));
});

test('hashDir hashes every file with forward-slash paths and skips MANIFEST.json', () => {
  const dir = tempDir();
  fs.mkdirSync(path.join(dir, 'features'));
  fs.writeFileSync(path.join(dir, 'index.md'), 'abc');
  fs.writeFileSync(path.join(dir, 'features', 'FE-1.md'), 'abc');
  fs.writeFileSync(path.join(dir, 'MANIFEST.json'), '{}');

  assert.deepStrictEqual(hashDir(dir), {
    'features/FE-1.md': 'ba7816bf8f01cfea',
    'index.md': 'ba7816bf8f01cfea',
  });
});

test('hashDir of a missing folder is empty', () => {
  assert.deepStrictEqual(hashDir(path.join(os.tmpdir(), 'no-such-spine-folder-xyz')), {});
});

test('hashDir reads a BOM-free UTF-8 file with non-ASCII text the way BAssist hashes it', () => {
  const dir = tempDir();
  fs.writeFileSync(path.join(dir, 'a.md'), 'Dealer ٤ café', 'utf8');
  // sha256 of the UTF-8 bytes, computed independently
  const expected = require('crypto').createHash('sha256').update(Buffer.from('Dealer ٤ café', 'utf8')).digest('hex').slice(0, 16);
  assert.strictEqual(hashDir(dir)['a.md'], expected);
});
