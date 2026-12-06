// Runs when a Claude session starts, resumes or is compacted.
// If the project is bound to Need Spine (a .need-spine.json file at its root), print the working
// rules and the binding so they are in context, then one line about the delivery guardrails:
// not installed, older than the plugin's, or installed. In any other project, print nothing.
const fs = require('fs');
const path = require('path');

function isOlder(installed, latest) {
  const a = installed.split('.').map(Number);
  const b = latest.split('.').map(Number);
  for (let i = 0; i < Math.max(a.length, b.length); i++) {
    const x = a[i] || 0;
    const y = b[i] || 0;
    if (x !== y) return x < y;
  }
  return false;
}

function guardrailsNote(projectDir) {
  const latestFile = path.join(__dirname, '..', 'templates', 'guardrails', 'VERSION');
  if (!fs.existsSync(latestFile)) return '';
  const latest = fs.readFileSync(latestFile, 'utf8').trim();

  const recordFile = path.join(projectDir, '.spine-guardrails');
  if (!fs.existsSync(recordFile)) {
    return 'Delivery guardrails are not installed in this project. If the user starts building or asks about checks, tests or CI, mention /spine-guardrails once; it works at any stage and asks before changing anything.';
  }

  const match = fs.readFileSync(recordFile, 'utf8').match(/^version=(\S+)/m);
  const installed = match ? match[1] : '0';

  const rules = 'Delivery guardrails (docs/delivery-guardrails.md) apply: every requirement and scenario has a test, changes follow the project conventions, and no decision lives only in a comment; run sh scripts/spine-checks.sh fast before calling work done.';
  return isOlder(installed, latest)
    ? rules + ' The installed guardrails are version ' + installed + ' and the plugin has ' + latest + '; mention /spine-guardrails to update once.'
    : rules;
}

// One note about the spine checkout (docs/spine, written by /spine-checkout): where it is and how old.
// The hook cannot call BAssist, so it cannot say whether the checkout is stale; it tells Claude to check.
function checkoutNote(projectDir, binding, now) {
  const dir = (binding && binding.spine_dir) || 'docs/spine';
  const none = 'No spine checkout in this project. If the user starts building or asks about requirements, mention /spine-checkout once.';
  try {
    const manifest = JSON.parse(fs.readFileSync(path.join(projectDir, dir, 'MANIFEST.json'), 'utf8'));
    const taken = Date.parse(manifest.checked_out_at);
    if (Number.isNaN(taken) || !Array.isArray(manifest.files)) return none;

    const days = Math.max(0, Math.floor(((now === undefined ? Date.now() : now) - taken) / 86400000));
    const age = days === 0 ? 'today' : days === 1 ? '1 day ago' : days + ' days ago';
    return (
      'Spine checkout: ' + dir + ', taken ' + manifest.checked_out_at + ' (' + age + '), ' + manifest.files.length + ' files. ' +
      'Read ' + dir + '/index.md first, then only the files you need; read ' + dir + '/guardrails.md once per session. ' +
      'It is a read-only snapshot: never edit it. Comment counts and thread status, assumption status at the build gate and every change still go through BAssist. ' +
      'Before relying on it for a build decision, run /spine-checkout status' +
      (days > 7 ? '. It is more than 7 days old: run it now.' : '.')
    );
  } catch (error) {
    return none;
  }
}

function main() {
  try {
    const projectDir = process.env.CLAUDE_PROJECT_DIR || process.cwd();
    const bindingPath = path.join(projectDir, '.need-spine.json');
    if (fs.existsSync(bindingPath)) {
      const rules = fs.readFileSync(path.join(__dirname, 'reminder.md'), 'utf8');
      const binding = fs.readFileSync(bindingPath, 'utf8').trim();
      let parsed = {};
      try {
        parsed = JSON.parse(binding);
      } catch (error) {
        // A binding that is not valid JSON still goes into context as written.
      }
      const note = guardrailsNote(projectDir);
      process.stdout.write(
        rules.trim() + '\n\nProject binding (.need-spine.json):\n' + binding + '\n' +
        (note ? '\n' + note + '\n' : '') +
        '\n' + checkoutNote(projectDir, parsed) + '\n'
      );
    }
  } catch (error) {
    // A reminder must never block a session.
  }
  process.exit(0);
}

module.exports = { checkoutNote };

if (require.main === module) main();
