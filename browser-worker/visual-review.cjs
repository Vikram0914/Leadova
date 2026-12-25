const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const mobile = process.env.VR_MOBILE === '1';
const output = path.join(__dirname, '.visual-review', mobile ? 'mobile' : '');
fs.mkdirSync(output, {recursive:true});
const user = {id:'1',workspace_id:'1',name:'Test Admin',email:'test@example.invalid',mobile:null,role:'admin',status:'active'};
const business = {id:'1',name:'Bayleaf Bakehouse',industry:'Restaurant',area:'Besant Nagar',city:'Chennai',state:'Tamil Nadu',country:'India',pin:'600090',website:null,website_condition:'not-listed',owner_id:'1',owner_name:'Test Admin',opportunity_count:1,top_score:70,updated_at:'2026-12-19T10:00:00Z',contacts:[{id:'1',channel:'email',value:'hello@example.invalid',verified:false}],opportunities:[{id:'1',service:'seo',status:'new',score:70}],sources:[]};
const opportunity = {id:'1',business_id:'1',business_name:'Bayleaf Bakehouse',service:'seo',status:'new',score:70,owner_id:'1',owner_name:'Test Admin',area:'Besant Nagar',city:'Chennai',confidence:'medium',analyzed_at:'2026-12-19T10:00:00Z',created_at:'2026-12-19T10:00:00Z'};
const followUp = {id:'1',business_id:'1',business_name:'Bayleaf Bakehouse',owner_id:'1',owner_name:'Test Admin',title:'Discuss SEO proposal',notes:'Review findings',due_at:'2026-12-21T10:00:00Z',status:'open',completed_at:null};
const dashboard = {crmSummary:{open:1,averageOpenScore:70,converted:0,lost:0},followUpProgress:{total:1,completed:0},timezone:'Asia/Kolkata',asOf:'2026-12-20T12:00:00Z',kpis:{businesses:1,opportunities:1,qualified:0,openFollowUps:1,overdueFollowUps:0,discoveryResults:1},discoveryTrend:[{date:'2026-12-14',label:'Mon',runs:1,results:1},{date:'2026-12-15',label:'Tue',runs:0,results:0},{date:'2026-12-16',label:'Wed',runs:0,results:0},{date:'2026-12-17',label:'Thu',runs:0,results:0},{date:'2026-12-18',label:'Fri',runs:0,results:0},{date:'2026-12-19',label:'Sat',runs:0,results:0},{date:'2026-12-20',label:'Sun',runs:0,results:0}],serviceMix:[{name:'seo',value:1}],pipeline:[{name:'new',value:1}],industries:[{name:'Restaurant',value:1}],locations:[{name:'Besant Nagar',value:1}],recentBusinesses:[{id:'1',name:'Bayleaf Bakehouse',industry:'Restaurant',area:'Besant Nagar',opportunityCount:1}],upcomingFollowUps:[{id:'1',businessName:'Bayleaf Bakehouse',title:'Discuss SEO proposal',dueAt:followUp.due_at,timing:'upcoming'}]};
const page = (data) => ({data,meta:{page:1,per_page:10,total:data.length,last_page:1}});
function payload(url) {
 const u = new URL(url); const p = u.pathname.replace('/api/v1','');
 if (p==='/auth/me') return {data:user};
 if (p==='/dashboard') return {data:dashboard};
 if (p==='/businesses/1') return {data:business};
 if (p==='/businesses') return {...page([business]),summary:{total:1,with:1,unscored:0,gaps:1},filters:{industries:['Restaurant'],areas:['Besant Nagar'],owners:[{id:'1',name:'Test Admin'}]}};
 if (p==='/opportunities/1') return {data:{...opportunity,findings:[]}};
 if (p==='/opportunities') return {...page(!u.searchParams.get('status') || u.searchParams.get('status')==='new' ? [opportunity] : []),summary:{total:1,in_progress:1,converted:0,lost:0},filters:{areas:['Besant Nagar'],owners:[{id:'1',name:'Test Admin'}]}};
 if (p==='/follow-ups') return {...page(u.searchParams.get('status') === 'completed' || u.searchParams.get('status') === 'overdue' || u.searchParams.get('status') === 'today' ? [] : [followUp]),summary:{total:1,today:0,upcoming:1,overdue:0,completed:0},owners:[{id:'1',name:'Test Admin'}]};
 if (p==='/discovery/providers') return {data:[{key:'geoapify',name:'Geoapify Places',configured:true,available:true,storage_approved:true,status:'active',monthly_request_cap:1000,monthly_credit_cap:1000,estimated_cost_per_credit:'0'}]};
 if (p==='/discovery/schedules') return { ...page([{id:'1',name:'Chennai restaurants',category:'Restaurant',area:'Besant Nagar',city:'Chennai',frequency:'weekly',result_limit:20,enabled:true,next_run_at:'2026-12-22T10:00:00Z',last_run_at:'2026-12-15T10:00:00Z',provider_key:'geoapify'}]), summary:{total:1,enabled:1,paused:0} };
 if (p==='/reports') return page([]);
 if (p==='/activities') return page([]);
 if (p==='/users') return page([user]);
 if (p==='/notifications') return page([]);
 return {data:[]};
}
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe'});
 const context=await browser.newContext({viewport:mobile?{width:390,height:844}:{width:1440,height:900},reducedMotion:'reduce'});
 await context.route('https://api.leadova.golora.in/**', async route=>route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(payload(route.request().url()))}));
 const pages=['dashboard','discovery','businesses','businesses/1','opportunities','crm','follow-ups','automation/schedules'];
 for(const p of pages){const tab=await context.newPage();tab.on('pageerror',e=>console.log(p,e.stack));tab.on('console',m=>{if(m.type()==='error')console.log(p,m.text())});await tab.goto('http://localhost:3010/'+p,{waitUntil:'networkidle'});await tab.screenshot({path:path.join(output,p.replaceAll('/','-')+'.png'),fullPage:true});await tab.close();}
 const loginContext=await browser.newContext({viewport:mobile?{width:390,height:844}:{width:1440,height:900},reducedMotion:'reduce'});await loginContext.route('https://api.leadova.golora.in/**',async route=>route.fulfill({status:401,contentType:'application/json',body:JSON.stringify({error:{code:'UNAUTHENTICATED',message:'Unauthenticated'}})}));const login=await loginContext.newPage();await login.goto('http://localhost:3010/login',{waitUntil:'networkidle'});await login.screenshot({path:path.join(output,'login.png'),fullPage:true});await loginContext.close();await browser.close();
})();

















