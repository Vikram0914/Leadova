import { chromium } from 'playwright';
import { isIP } from 'node:net';

const MAX_INPUT = 2_500_000;
const MAX_PAGES = 4;
const MAX_HTML = 500_000;
const MAX_BLOCKED_REQUESTS = 100;

export function validateTask(task) {
  if (!task || !Array.isArray(task.pages) || task.pages.length < 1 || task.pages.length > MAX_PAGES) throw new Error('INVALID_PAGES');
  let host = null;
  const seen = new Set();
  for (const page of task.pages) {
    if (!page || typeof page.url !== 'string' || typeof page.html !== 'string' || page.html.length > MAX_HTML) throw new Error('INVALID_PAGE');
    const url = new URL(page.url);
    if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password || url.port) throw new Error('UNSAFE_URL');
    if (isIP(url.hostname) || !/^[a-z0-9.-]+\.[a-z]{2,}$/i.test(url.hostname)
      || ['.local', '.internal', '.localhost', '.test', '.invalid', '.example'].some(suffix => url.hostname.endsWith(suffix))) throw new Error('UNSAFE_HOST');
    if (host === null) host = url.hostname.toLowerCase();
    if (url.hostname.toLowerCase() !== host || seen.has(url.href)) throw new Error('CROSS_SITE_OR_DUPLICATE');
    seen.add(url.href);
  }
  return task;
}

export async function inspect(task) {
  validateTask(task);
  const approved = new Map(task.pages.map(page => [new URL(page.url).href, page.html]));
  const browser = await chromium.launch({ headless: true, chromiumSandbox: true });
  try {
    const context = await browser.newContext({ serviceWorkers: 'block', acceptDownloads: false, javaScriptEnabled: false });
    let blockedRequests = 0;
    await context.route('**/*', async route => {
      const request = route.request();
      const html = approved.get(request.url());
      if (request.isNavigationRequest() && request.frame() === page.mainFrame()
        && request.method() === 'GET' && request.url() === currentUrl && html !== undefined) {
        await route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: html });
      } else {
        blockedRequests++;
        await route.abort();
      }
    });
    const page = await context.newPage();
    let currentUrl = '';
    page.setDefaultTimeout(5000);
    const observations = [];
    for (const supplied of task.pages) {
      currentUrl = new URL(supplied.url).href;
      await page.goto(supplied.url, { waitUntil: 'domcontentloaded', timeout: 8000 });
      await page.waitForLoadState('load', { timeout: 5000 });
      if (blockedRequests > MAX_BLOCKED_REQUESTS) throw new Error('REQUEST_LIMIT_EXCEEDED');
      await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
      const observation = await page.evaluate(() => {
        const visible = element => {
          const style = getComputedStyle(element);
          return style.display !== 'none' && style.visibility !== 'hidden';
        };
        const links = [...document.querySelectorAll('a[href]')].filter(visible).slice(0, 100).map(a => ({ text: (a.innerText || '').trim().slice(0, 120), href: a.href }));
        return {
          title: document.title.slice(0, 300),
          description: document.querySelector('meta[name="description"]')?.content?.slice(0, 500) || null,
          headings: [...document.querySelectorAll('h1,h2')].filter(visible).slice(0, 30).map(h => (h.innerText || '').trim().slice(0, 200)),
          text: (document.body?.innerText || '').slice(0, 12000),
          links,
          contact_forms: document.querySelectorAll('form input[type="email"],form input[name="email"],form textarea').length,
          viewport: document.querySelector('meta[name="viewport"]')?.content?.slice(0, 300) || null,
        };
      });
      observations.push({ url: supplied.url, ...observation });
    }
    await context.close();
    return { pages: observations, blocked_requests: blockedRequests, execution: 'offline-playwright' };
  } finally { await browser.close(); }
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1].replaceAll('\\', '/')}`).href) {
  const watchdog = setTimeout(() => process.exit(124), 35000);
  try {
    let input = '';
    for await (const chunk of process.stdin) {
      input += chunk;
      if (input.length > MAX_INPUT) throw new Error('INPUT_TOO_LARGE');
    }
    const result = await inspect(JSON.parse(input));
    process.stdout.write(JSON.stringify(result));
  } catch (error) {
    process.stderr.write(String(error?.message || 'BROWSER_ERROR').slice(0, 300));
    process.exitCode = 1;
  } finally { clearTimeout(watchdog); }
}
