// Hashes the files of a spine checkout the way BAssist does, so /spine-checkout can tell which
// local files differ from the manifest: the first 16 hex characters of the sha256 of the content.
// Line endings are normalised to LF first, so a checkout that git converted to CRLF on Windows
// still matches.
//
// Usage: node spine-hash.cjs <spine folder>     prints {"path": "hash", ...} as JSON.
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

function hashContent(text) {
  const normalised = String(text).replace(/\r\n/g, '\n');
  return crypto.createHash('sha256').update(Buffer.from(normalised, 'utf8')).digest('hex').slice(0, 16);
}

// Every file under dir (except MANIFEST.json) as { 'features/FE-1.md': hash }, sorted by path.
function hashDir(dir) {
  const hashes = {};
  if (!fs.existsSync(dir)) return hashes;

  const walk = (current, prefix) => {
    for (const entry of fs.readdirSync(current, { withFileTypes: true })) {
      const relative = prefix ? prefix + '/' + entry.name : entry.name;
      if (entry.isDirectory()) {
        walk(path.join(current, entry.name), relative);
      } else if (relative !== 'MANIFEST.json') {
        hashes[relative] = hashContent(fs.readFileSync(path.join(current, entry.name), 'utf8'));
      }
    }
  };
  walk(dir, '');

  return Object.fromEntries(Object.entries(hashes).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)));
}

module.exports = { hashContent, hashDir };

if (require.main === module) {
  const dir = process.argv[2];
  if (!dir) {
    console.error('Usage: node spine-hash.cjs <spine folder>');
    process.exit(2);
  }
  process.stdout.write(JSON.stringify(hashDir(dir), null, 2) + '\n');
}
