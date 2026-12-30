import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url);
const {chromium}=require('../../browser-worker/node_modules/playwright');
const here=path.dirname(fileURLToPath(import.meta.url));
const out=path.join(here,'public','textures');
fs.mkdirSync(out,{recursive:true});
const {email,password}=JSON.parse(fs.readFileSync(path.join(here,'..','input','demo-login.json'),'utf8'));
const browser=await chromium.launch({headless:true,executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe'});
const context=await browser.newContext({viewport:{width:1920,height:1080},deviceScaleFactor:2});
const page=await context.newPage();
await page.goto('http://localhost:3000/login');
await page.getByRole('button',{name:/sign in/i}).waitFor();
await page.getByLabel(/email/i).first().fill(email);
await page.getByLabel(/password/i).first().fill(password);
await page.getByRole('button',{name:/sign in/i}).click();
await page.waitForURL(/dashboard/);
const routes=[['dashboard','/dashboard'],['discovery','/discovery'],['history','/discovery/history'],['businesses','/businesses'],['opportunities','/opportunities'],['reports','/reports'],['pipeline','/crm'],['followups','/follow-ups'],['team','/team']];
const layout={};
for(const [name,route] of routes){
  await page.goto('http://localhost:3000'+route,{waitUntil:'domcontentloaded'});
  await page.evaluate(()=>document.fonts.ready);
  await page.waitForTimeout(900);
  await page.addStyleTag({content:'nextjs-portal {display:none!important}'});
  const p={path:route,pageH:await page.evaluate(()=>document.documentElement.scrollHeight),boxes:{}};
  const selectors={heading:'main h1',cards:'main article, main [class*="card"]',rows:'main table tbody tr',search:'main input[type="search"], main input[placeholder*="Search"]'};
  for(const [key,selector] of Object.entries(selectors)){
    const loc=page.locator(selector);
    const count=Math.min(await loc.count(),key==='cards'?6:4);
    p.boxes[key]=[];
    for(let i=0;i<count;i++){
      const box=await loc.nth(i).boundingBox();
      if(box){p.boxes[key].push(box);if(key==='cards'&&i<3){try{await loc.nth(i).screenshot({path:path.join(out,`${name}-card-${i}.png`),animations:'disabled'});}catch{}}}
    }
  }
  await page.screenshot({path:path.join(out,`${name}.png`),fullPage:false,animations:'disabled'});
  layout[name]=p;
  console.log(name,p.boxes.heading[0]||'');
}
fs.writeFileSync(path.join(here,'src','layout.json'),JSON.stringify(layout,null,2));
await browser.close();
