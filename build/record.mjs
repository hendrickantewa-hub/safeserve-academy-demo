
import { chromium } from '../pw/playwright/index.mjs';
import fs from 'fs';
const B='http://127.0.0.1:9400';
const OUT='/workspace/applications/meno-foods-safe-trade/wp-demo-test-logs/v4/staffrec';
fs.mkdirSync(OUT,{recursive:true});
const only=process.argv[2]||'';
const logo='data:image/png;base64,'+fs.readFileSync('/workspace/applications/meno-foods-safe-trade/_build_final/assets/meno-logo-white.png').toString('base64');
const browser=await chromium.launch({executablePath:'/usr/bin/google-chrome',headless:true});
const W={width:1280,height:720};
async function auth(user,pass){
  const ctx=await browser.newContext({viewport:W}); const page=await ctx.newPage(); page.setDefaultTimeout(90000);
  await page.goto(B+'/wp-login.php'); await ctx.clearCookies(); await ctx.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:B}]);
  await page.goto(B+'/wp-login.php'); await page.fill('#user_login',user); await page.fill('#user_pass',pass);
  await Promise.all([page.waitForURL(u=>!/wp-login/.test(String(u))),page.click('#wp-submit')]);
  const f=OUT+'/state_'+user+'.json'; await ctx.storageState({path:f}); await ctx.close(); return f;
}
const INIT=String.raw`(()=>{const add=()=>{if(document.getElementById('__cur'))return;const c=document.createElement('div');c.id='__cur';
c.style.cssText='position:fixed;z-index:2147483647;width:24px;height:24px;border-radius:50%;background:rgba(244,196,48,.45);border:3px solid #1f5c36;pointer-events:none;transform:translate(-50%,-50%);transition:width .12s,height .12s;';
const p=JSON.parse(sessionStorage.getItem('__cp')||'[640,360]');c.style.left=p[0]+'px';c.style.top=p[1]+'px';document.documentElement.appendChild(c);
document.addEventListener('mousemove',e=>{c.style.left=e.clientX+'px';c.style.top=e.clientY+'px';sessionStorage.setItem('__cp',JSON.stringify([e.clientX,e.clientY]));},true);
document.addEventListener('mousedown',()=>{c.style.width='38px';c.style.height='38px';},true);document.addEventListener('mouseup',()=>{c.style.width='24px';c.style.height='24px';},true);
document.querySelectorAll('.st-ok').forEach(el=>{el.innerHTML=el.innerHTML.replace(/Temporary password:\s*\S+/,'Temporary password: \u25CF\u25CF\u25CF\u25CF\u25CF\u25CF\u25CF\u25CF');});};
if(document.readyState!=='loading')add();else document.addEventListener('DOMContentLoaded',add);})();`;
const card=(n,title,sub)=>'<html><body style="margin:0;width:1280px;height:720px;background:radial-gradient(circle at 75% 20%,#2c6b43,#174a2b 60%,#0e3111);font-family:Poppins,sans-serif;color:#fff;display:flex;flex-direction:column;justify-content:center;padding:0 110px;box-sizing:border-box"><img src="'+logo+'" style="width:210px;margin-bottom:46px"><div style="font-size:24px;letter-spacing:3px;color:#cfe8c9;text-transform:uppercase">'+n+'</div><div style="font-family:\'DM Serif Display\',serif;font-size:68px;line-height:1.1;margin:14px 0 22px">'+title+'</div><div style="font-size:24px;color:#e6f2e2;max-width:900px">'+sub+'</div><div style="position:absolute;bottom:40px;left:110px;font-size:17px;color:#a9cfa3">SAFE TRADE learning platform &middot; Concept demo by Cantex Digital Marketing Solutions</div></body></html>';
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
async function point(page,loc){ await loc.scrollIntoViewIfNeeded().catch(()=>{}); const b=await loc.boundingBox(); if(!b) return; await page.mouse.move(b.x+b.width/2,b.y+b.height/2,{steps:22}); await sleep(350); }
async function click(page,loc){ await point(page,loc); await loc.click(); }
async function scrollTo(page,sel){ await page.evaluate(s=>{const e=document.querySelector(s); if(e) window.scrollTo({top:e.getBoundingClientRect().top+scrollY-90,behavior:'smooth'});},sel); await sleep(900); }
async function record(slug,n,title,sub,state,fn){
  if(only && !only.split(',').some(o=>slug.includes(o))) return;
  const ctx=await browser.newContext({viewport:W,storageState:state,acceptDownloads:true,recordVideo:{dir:OUT+'/raw_'+slug,size:W}});
  await ctx.addInitScript(INIT);
  const page=await ctx.newPage(); page.setDefaultTimeout(90000); const t0=Date.now(); const cues=[];
  const cap=async(text,ms)=>{const t=(Date.now()-t0)/1000; if(cues.length&&cues[cues.length-1].end==null) cues[cues.length-1].end=t; cues.push({start:t,end:null,text}); if(ms) await sleep(ms);};
  const endcap=()=>{const t=(Date.now()-t0)/1000; if(cues.length&&cues[cues.length-1].end==null) cues[cues.length-1].end=t;};
  await page.setContent(card('Staff training video '+n+' of 5',title,sub)); await sleep(3800);
  try { await fn(page,cap,endcap,ctx); } catch(e){ console.log('ERR',slug,e.message.slice(0,300)); await page.screenshot({path:OUT+'/err_'+slug+'.png'}); }
  endcap();
  await page.setContent(card('Staff training','Done','All five staff videos are in Staff area, under Staff training.')); await sleep(3000);
  const v=page.video(); await ctx.close(); const p=await v.path();
  fs.copyFileSync(p,OUT+'/'+slug+'.webm'); fs.writeFileSync(OUT+'/'+slug+'.cues.json',JSON.stringify(cues,null,1));
  console.log('REC',slug,cues.length,((Date.now()-t0)/1000).toFixed(1)+'s');
}
const staff=await auth('staff','SafeTrade2026!');
const admin=await auth('admin','password');

await record('staff-01-enrol-learners',1,'Enrol learners','Add a learner from a participating business and share their login.',staff,async(page,cap)=>{
  await page.goto(B+'/staff-area/',{waitUntil:'load'}); await sleep(600);
  await cap('Sign in with your staff account and open Staff area from the menu.',3800);
  await cap('The Overview shows learners enrolled, average progress and assignments waiting for review.',4200);
  await click(page,page.locator('a[href="#st-enrol"]').first()); await sleep(900);
  await cap('Choose Enrol learners.',2200);
  await cap('Type the learner\u2019s name, email address and business name.');
  const f=page.locator('#st-enrol form');
  await click(page,f.locator('input[name=first]')); await f.locator('input[name=first]').pressSequentially('Johanna',{delay:70});
  await click(page,f.locator('input[name=last]')); await f.locator('input[name=last]').pressSequentially('Amutenya',{delay:70});
  await click(page,f.locator('input[name=email]')); await f.locator('input[name=email]').pressSequentially('johanna.demo@example.com',{delay:45});
  await click(page,f.locator('input[name=business]')); await f.locator('input[name=business]').pressSequentially('Demo business: Johanna\u2019s Kitchen',{delay:45});
  await sleep(800);
  await cap('Click Enrol learner.');
  await point(page,f.locator('button[type=submit]'));
  await Promise.all([page.waitForLoadState('load'),f.locator('button[type=submit]').click()]); await page.waitForLoadState('load'); await sleep(800);
  await scrollTo(page,'.st-ok');
  await cap('The learner is enrolled straight away. A temporary password is shown once. It is hidden in this video.',5000);
  await cap('Share it privately, by phone or in person, and ask the learner to change it after signing in.',4800);
  await scrollTo(page,'#st-learners');
  await cap('The new learner now appears in the Learners list.',2000);
  await page.mouse.wheel(0,500); await sleep(2600);
});

async function openBuilder(page){ await page.goto(B+'/wp-admin/admin.php?page=create-course&course_id=18',{waitUntil:'load'}); await page.getByRole('button',{name:/Curriculum/}).first().waitFor(); await sleep(1500); }

await record('staff-02-update-a-lesson',2,'Add or update a lesson','Open the course builder, edit a lesson and add a video and worksheet.',admin,async(page,cap)=>{
  await page.goto(B+'/wp-admin/admin.php?page=tutor',{waitUntil:'load'}); await sleep(800);
  await cap('In the dashboard, open Tutor LMS and then Courses.',3500);
  const edit=page.locator('a[href*="create-course&course_id=18"]').filter({hasText:'SAFE TRADE: Practical'}).first();
  await point(page,edit);
  await cap('Click the SAFE TRADE course to open the course builder.',1500);
  await edit.click(); await page.getByRole('button',{name:/Curriculum/}).first().waitFor(); await sleep(1800);
  await click(page,page.getByRole('button',{name:/Curriculum/}).first()); await sleep(1500);
  await cap('Open Curriculum. Each module holds its lesson, quiz and assignment.',4200);
  const les=page.getByText('Keep it clean: hands, surfaces and separating food').first();
  await point(page,les); await cap('Click a lesson to open it.',1500); await les.click(); await sleep(2500);
  await cap('Edit the lesson name and the written content here.',4200);
  const up=page.getByRole('button',{name:/Upload Video/}).last(); await point(page,up);
  await cap('Upload the lesson video here. Keep videos short and small so they play on mobile data.',4500);
  const ex=page.getByText('Exercise Files').last(); await ex.scrollIntoViewIfNeeded().catch(()=>{}); await point(page,ex);
  await cap('Attach the worksheet PDF under Exercise Files so learners can download it.',4500);
  const dlg=page.locator('[role=dialog]').last(); const save=dlg.getByRole('button',{name:/^(Save|Update)/}).last();
  if(await save.count()) await point(page,save);
  await cap('Click Save. Learners see the change straight away and keep their progress.',4200);
  await page.keyboard.press('Escape'); await sleep(1200);
  for(const nm of [/^Yes/,/Discard/,/Leave/,/^OK/]){ const b=page.getByRole('button',{name:nm}); if(await b.count() && await b.first().isVisible()){ await b.first().click(); await sleep(800); break; } }
  const add=page.locator('[data-cy=add-lesson]').first(); if(await add.count()) await point(page,add);
  await cap('To add a new lesson, use the Lesson button under the module.',4200);
});

await record('staff-03-set-up-a-quiz',3,'Set up a quiz','Add a quiz to a module, write questions and set the pass mark.',admin,async(page,cap)=>{
  await openBuilder(page);
  await click(page,page.getByRole('button',{name:/Curriculum/}).first()); await sleep(1500);
  await cap('Open the course builder and choose Curriculum.',3000);
  const addq=page.locator('[data-cy=add-quiz]').first(); if(await addq.count()) await point(page,addq);
  await cap('The Quiz button adds a new quiz to a module.',3200);
  const q=page.getByText('Module 1 quiz').first(); await point(page,q);
  await cap('Click an existing quiz to edit it.',1500); await q.click(); await sleep(2800);
  await cap('Each question shows its answer options. The correct answer is marked in green.',4500);
  const q2=page.getByText('Raw meat should be stored').first(); await click(page,q2); await sleep(1500);
  await cap('True or false and single choice questions work best on phones.',4000);
  const plus=page.getByRole('button',{name:/Add question/}).first(); if(await plus.count()) await point(page,plus);
  await cap('Use the plus button to add a question, then mark the correct answer.',4000);
  const st=page.getByRole('button',{name:'Settings',exact:true}).or(page.getByRole('tab',{name:'Settings',exact:true})).last(); await click(page,st); await sleep(1800);
  await cap('Under Settings, set the passing grade and how many attempts learners get.',4500);
  const pg=page.getByText(/Passing Grade/i).first(); if(await pg.count()){ await pg.scrollIntoViewIfNeeded().catch(()=>{}); await point(page,pg); }
  await cap('This course uses a 70 percent pass mark and three attempts. Click Save when you are done.',5000);
  const save=page.locator('[role=dialog]').last().getByRole('button',{name:/^(Save|Update)/}).last(); if(await save.count()) await point(page,save);
  await sleep(1500);
});

await record('staff-04-review-assignments',4,'Review assignments','Open a learner\u2019s upload, give a mark and leave feedback.',staff,async(page,cap)=>{
  await page.goto(B+'/staff-area/',{waitUntil:'load'}); await sleep(600);
  await click(page,page.locator('a[href="#st-assignments"]').first()); await sleep(900);
  await cap('Open Staff area and go to Assignments.',3200);
  const form=page.locator('form:has(button:has-text("Save mark"))').first();
  const card=page.locator('#st-assignments article, #st-assignments .st-sub, #st-assignments li').filter({has:page.locator('button:has-text("Save mark")')}).first();
  const target=(await card.count())?card:form; await target.scrollIntoViewIfNeeded(); await page.mouse.wheel(0,-120); await sleep(800);
  await cap('Each upload shows the learner, business, module, date and the learner\u2019s note.',4500);
  const link=target.locator('a').first(); if(await link.count()) await point(page,link);
  await cap('Open the file to check the learner\u2019s work.',3500);
  await click(page,form.locator('input[name=marks]')); await form.locator('input[name=marks]').fill(''); await form.locator('input[name=marks]').pressSequentially('8',{delay:120});
  await cap('Enter a mark out of 10 and short feedback for the learner.');
  await click(page,form.locator('textarea[name=feedback]')); await form.locator('textarea[name=feedback]').pressSequentially('Clear and complete. Well done on the handwashing points.',{delay:40});
  await sleep(700);
  await point(page,form.locator('button:has-text("Save mark")'));
  await cap('Click Save mark.',1200);
  await Promise.all([page.waitForLoadState('load'),form.locator('button:has-text("Save mark")').click()]); await page.waitForLoadState('load'); await sleep(800);
  await scrollTo(page,'.st-ok');
  await cap('The mark is saved. The learner sees the mark and feedback on the assignment page.',5000);
});

await record('staff-05-export-progress-report',5,'Export the progress report','Read the dashboard and download the spreadsheet.',staff,async(page,cap,endcap)=>{
  await page.goto(B+'/staff-area/',{waitUntil:'load'}); await sleep(600);
  await cap('Staff area opens on the Overview: learners enrolled, average progress, completion rate and assignments awaiting review.',5500);
  await click(page,page.locator('a[href="#st-learners"]').first()); await sleep(900);
  await cap('Learners shows progress, time spent per module and the best quiz score for each learner.',2500);
  await page.mouse.wheel(0,350); await sleep(2500);
  await click(page,page.locator('a[href="#st-exports"]').first()); await sleep(900);
  const btn=page.getByRole('button',{name:/Download progress report/}); await point(page,btn);
  await cap('Under Exports, click Download progress report (CSV).',1800);
  const [dl]=await Promise.all([page.waitForEvent('download'),btn.click()]); await dl.saveAs(OUT+'/report.csv'); await sleep(1200);
  const z=page.getByRole('button',{name:/course materials/}); if(await z.count()) await point(page,z);
  await cap('Download course materials (ZIP) gives a full copy of the lessons, quizzes, worksheets and videos.',4800);
  const rows=fs.readFileSync(OUT+'/report.csv','utf8').trim().split(/\r?\n/).map(l=>{const o=[];let c='',q=false;for(const ch of l){if(ch=='"'){q=!q;continue;} if(ch==','&&!q){o.push(c);c='';continue;} c+=ch;} o.push(c); return o;});
  const h=rows[0]; const want=['Learner name','Percent complete','Module 1 time (minutes)','Module 2 time (minutes)','Total time (minutes)','Module 1 quiz best score (%)','Assignments submitted']; const idx=want.map(w=>h.indexOf(w)).filter(i=>i>=0);
  const esc=s=>String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/[\u2010-\u2015-]/g,' ');
  const tbl='<table>'+rows.slice(0,10).map((r,i)=>'<tr>'+(i==0?'<th></th>':'<th>'+(i+1)+'</th>')+idx.map(j=>(i==0?'<th>':'<td>')+esc(r[j]??'')+(i==0?'</th>':'</td>')).join('')+'</tr>').join('')+'</table>';
  await page.setContent('<html><body style="margin:0;font-family:Poppins,Arial,sans-serif;background:#f3f5f3"><div style="background:#1f5c36;color:#fff;padding:14px 26px;font-size:18px">Preview of the downloaded progress report, opened in a spreadsheet</div><div style="padding:22px 26px"><style>table{border-collapse:collapse;background:#fff;font-size:15px}td,th{border:1px solid #cfd8cf;padding:8px 12px;text-align:left}tr:first-child th{background:#e8f1e6;font-weight:600}th:first-child{background:#eef1ee;color:#667;width:28px}</style>'+tbl+'</div></body></html>');
  await cap('The file opens in Excel, Google Sheets or LibreOffice, with one row per learner.',5500);
});
await browser.close();
