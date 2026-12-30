import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { chromium } = require('../browser-worker/node_modules/playwright');

const root = path.dirname(fileURLToPath(import.meta.url));
const login = JSON.parse(fs.readFileSync(path.join(root, 'input/demo-login.json'), 'utf8'));
const output = path.join(root, 'recordings');
fs.mkdirSync(output, { recursive: true });
const browser = await chromium.launch({ headless: true, executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', args: ['--no-sandbox'] });
const context = await browser.newContext({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1, recordVideo: { dir: output, size: { width: 1920, height: 1080 } } });
const page = await context.newPage();
const base = 'http://localhost:3000';
async function shot(name, route) {
  await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(2400);
  await page.addStyleTag({content:'nextjs-portal { display: none !important; }'});
  await page.screenshot({ path: path.join(output, `${name}.png`) });
  console.log(name, page.url(), (await page.locator('body').innerText()).slice(0, 130).replace(/\n/g, ' '));
}
await shot('01-login', '/login');
await page.getByLabel(/email/i).first().fill(login.email);
await page.getByLabel(/password/i).first().fill(login.password);
await page.getByRole('button', { name: /sign in/i }).click();
await page.waitForURL(/dashboard/, { timeout: 20000 });
for (const [name, route] of [
  ['02-dashboard','/dashboard'],['03-discovery','/discovery'],['04-history','/discovery/history'],
  ['05-businesses','/businesses'],['06-opportunities','/opportunities'],['07-reports','/reports'],
  ['08-pipeline','/crm'],['09-follow-ups','/follow-ups'],['10-outreach','/outreach'],['11-team','/team'],['12-settings','/settings']
]) await shot(name,route);
await context.close();
await browser.close();
