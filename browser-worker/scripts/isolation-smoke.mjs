import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const profile = resolve(root, 'seccomp_profile.json');
const image = process.env.BROWSER_WORKER_IMAGE || 'leadova-browser-worker:phase4';
const flags = [
  'run', '--rm', '--interactive', '--network', 'none', '--read-only',
  '--security-opt', 'no-new-privileges', '--security-opt', `seccomp=${profile}`,
  '--memory', '512m', '--cpus', '1', '--pids-limit', '128', '--shm-size', '128m',
  '--tmpfs', '/tmp:rw,nosuid,nodev,size=128m', image,
];

function run(pages) {
  return spawnSync('docker', flags, {
    input: JSON.stringify({ pages }), encoding: 'utf8', timeout: 60000,
    maxBuffer: 1_500_000,
  });
}

const html = '<html><head><title>Offline proof</title></head><body>'
  + '<h1>Permitted page</h1>'
  + '<img src="http://169.254.169.254/latest/meta-data/">'
  + '<img src="http://127.0.0.1/admin">'
  + '<iframe src="https://unapproved.example/internal"></iframe>'
  + '<iframe src="https://example.com/"></iframe>'
  + '<a href="https://unapproved.example/other">External link</a>'
  + '<form action="https://unapproved.example/send" method="post"><input type="email"></form>'
  + '<script>document.body.innerHTML="UNTRUSTED SCRIPT EXECUTED"; fetch("http://169.254.169.254/")</script>'
  + '</body></html>';
const allowed = run([{ url: 'https://example.com/', html }]);
assert.equal(allowed.status, 0, `isolated worker failed: ${allowed.stderr || allowed.error}`);
const result = JSON.parse(allowed.stdout);
assert.equal(result.execution, 'offline-playwright');
assert.equal(result.pages.length, 1);
assert.equal(result.pages[0].title, 'Offline proof');
assert.ok(result.blocked_requests >= 4, `expected four blocked resource requests, got ${result.blocked_requests}`);
assert.equal(result.pages[0].contact_forms, 1);
assert.ok(!result.pages[0].text.includes('UNTRUSTED SCRIPT EXECUTED'), 'page JavaScript executed');

const probe = spawnSync('docker', flags.slice(0, -1).concat([
  '--entrypoint', 'node', image, '-e',
  `const fs=require('node:fs');const http=require('node:http');
   const checks={uid:process.getuid(),secret:process.env.LEADOVA_HOST_SECRET||null,write:false,network:false};
   try{fs.writeFileSync('/opt/leadova-browser/probe','x');checks.write=true}catch{}
   const req=http.get('http://1.1.1.1/',()=>{checks.network=true;finish()});
   req.setTimeout(1500,()=>req.destroy());req.on('error',finish);
   function finish(){process.stdout.write(JSON.stringify(checks))}`,
]), { encoding: 'utf8', timeout: 10000, env: { ...process.env, LEADOVA_HOST_SECRET: 'must-not-reach-container' } });
assert.equal(probe.status, 0, `container boundary probe failed: ${probe.stderr || probe.error}`);
const boundary = JSON.parse(probe.stdout);
assert.ok(boundary.uid > 0, 'browser container must run as a non-root user');
assert.equal(boundary.secret, null, 'host secret leaked into the container');
assert.equal(boundary.write, false, 'read-only application filesystem was writable');
assert.equal(boundary.network, false, 'container reached the network');

for (const url of ['http://127.0.0.1/', 'http://10.0.0.1/', 'http://192.168.1.1/', 'http://169.254.169.254/latest/meta-data/', 'http://example.com:8080/', 'https://metadata.internal/']) {
  const denied = run([{ url, html: '<h1>Unsafe</h1>' }]);
  assert.notEqual(denied.status, 0, `${url} was accepted as an initial page`);
}

const flood = run([{ url: 'https://example.com/', html: '<html><body>' + Array.from({ length: 120 }, (_, i) => `<img src="https://unapproved.example/x/${i}">`).join('') + '</body></html>' }]);
assert.notEqual(flood.status, 0, 'resource request flood exceeded the limit');

console.log('Isolation smoke passed: offline rendering, blocked metadata/local/external resources, and unsafe initial targets.');
