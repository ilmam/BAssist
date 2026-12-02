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

try {
  const projectDir = process.env.CLAUDE_PROJECT_DIR || process.cwd();
  const bindingPath = path.join(projectDir, '.need-spine.json');
  if (fs.existsSync(bindingPath)) {
    const rules = fs.readFileSync(path.join(__dirname, 'reminder.md'), 'utf8');
    const binding = fs.readFileSync(bindingPath, 'utf8').trim();
    const note = guardrailsNote(projectDir);
    process.stdout.write(
      rules.trim() + '\n\nProject binding (.need-spine.json):\n' + binding + '\n' + (note ? '\n' + note + '\n' : '')
    );
  }
} catch (error) {
  // A reminder must never block a session.
}
process.exit(0);
