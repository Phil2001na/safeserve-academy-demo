// Records the staff training videos from a running local demo (see README). Run, then render_staff_videos.py:
//   node build/record.mjs http://127.0.0.1:9400 /tmp/staffrec [staff-01,staff-04]
// Use a fresh server, because the recordings enrol a learner and mark work. Playwright must be installed.
// The recorder saves one picture dot per page pixel, so the phone is a 720 wide page shown at twice its size (360 wide).
// Staff area videos are recorded as a phone, the course builder ones as a computer.
import { createRequire } from 'module';
import fs from 'fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const B=process.argv[2]||'http://127.0.0.1:9400', OUT=process.argv[3]||'/tmp/staffrec', only=process.argv[4]||'';
fs.mkdirSync(OUT,{recursive:true});
const logo='data:image/png;base64,'+fs.readFileSync(new URL('./assets/meno-logo-white.png',import.meta.url)).toString('base64');
const browser=await chromium.launch();
const PHONE={viewport:{width:720,height:1280}}, DESK={viewport:{width:1280,height:720}};
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
async function auth(user,pass){
  const ctx=await browser.newContext(DESK); const page=await ctx.newPage(); page.setDefaultTimeout(60000);
  await page.goto(B+'/wp-login.php?loggedout=true'); await ctx.clearCookies(); await ctx.addCookies([{name:'playground_auto_login_already_happened',value:'1',url:B}]);
  await page.goto(B+'/wp-login.php?loggedout=true'); await page.fill('#user_login',user); await page.fill('#user_pass',pass);
  await Promise.all([page.waitForURL(u=>!/wp-login/.test(String(u))),page.click('#wp-submit')]);
  const f=OUT+'/state_'+user+'.json'; await ctx.storageState({path:f}); await ctx.close(); return f;
}
// A dot that shows where the finger or mouse is, and dots instead of the new password.
const INIT=String.raw`(()=>{const Z=innerWidth===720?2:1;const add=()=>{if(document.getElementById('__cur'))return;if(Z>1){const s=document.createElement('style');s.textContent='html{zoom:2}.st-view{width:50vw!important;height:50dvh!important}.st-staff .st-tabs{gap:0!important}.st-staff .st-tabs a{padding:0 6px!important;font-size:.8rem!important}.st-staff .st-form-grid{grid-template-columns:1fr!important}';document.head.append(s);}const c=document.createElement('div');c.id='__cur';
c.style.cssText='position:fixed;z-index:2147483647;width:26px;height:26px;border-radius:50%;background:rgba(244,196,48,.5);border:3px solid #1f5c36;pointer-events:none;transform:translate(-50%,-50%);transition:left .45s ease,top .45s ease,width .12s,height .12s;';
const p=JSON.parse(sessionStorage.getItem('__cp')||'[360,640]');const at=q=>{c.style.left=q[0]/Z+'px';c.style.top=q[1]/Z+'px';};at(p);document.documentElement.appendChild(c);
window.__dot=(x,y,d)=>{at([x,y]);c.style.width=c.style.height=d?'40px':'26px';sessionStorage.setItem('__cp',JSON.stringify([x,y]));};
document.querySelectorAll('.st-login code').forEach(e=>{e.textContent='\u25CF\u25CF\u25CF\u25CF \u25CF\u25CF\u25CF\u25CF';});};
if(document.readyState!=='loading')add();else document.addEventListener('DOMContentLoaded',add);})();`;
const card=(phone,n,title,sub)=>'<html style="'+(phone?'zoom:2':'')+'"><body style="margin:0;height:'+(phone?50:100)+'vh;background:radial-gradient(circle at 75% 20%,#2c6b43,#174a2b 60%,#0e3111);font-family:Inter,sans-serif;color:#fff;display:flex;flex-direction:column;justify-content:center;padding:0 '+(phone?28:110)+'px;box-sizing:border-box"><img src="'+logo+'" style="width:'+(phone?130:210)+'px;margin-bottom:36px"><div style="font-size:'+(phone?13:24)+'px;letter-spacing:2px;color:#cfe8c9;text-transform:uppercase">'+n+'</div><div style="font-weight:700;font-size:'+(phone?36:64)+'px;line-height:1.12;margin:12px 0 16px">'+title+'</div><div style="font-size:'+(phone?17:24)+'px;line-height:1.45;color:#e6f2e2;max-width:900px">'+sub+'</div></body></html>';
async function point(page,loc){ await loc.evaluate(e=>{const r=e.getBoundingClientRect(); if(r.top<110||r.bottom>innerHeight-60) scrollBy({top:r.top-innerHeight*.45,behavior:'smooth'});}); await sleep(650); const b=await loc.boundingBox(); if(!b) return; await page.evaluate(p=>window.__dot&&window.__dot(...p),[b.x+b.width/2,b.y+b.height/2,false]); await sleep(550); }
async function click(page,loc){ await point(page,loc); const b=await loc.boundingBox(); if(b) await page.evaluate(p=>window.__dot&&window.__dot(...p),[b.x+b.width/2,b.y+b.height/2,true]); await sleep(130); await loc.click(); await page.evaluate(()=>{const c=document.getElementById('__cur');if(c)c.style.width=c.style.height='26px';}).catch(()=>{}); }
async function type(page,loc,text,delay=55){ await click(page,loc); await loc.pressSequentially(text,{delay}); }
async function send(page,loc){ await point(page,loc); await Promise.all([page.waitForNavigation({waitUntil:'load'}),loc.click()]); await sleep(900); }
const open=s=>'a[href="#'+s+'"]';
async function record(slug,n,title,sub,state,phone,fn){
  if(only && !only.split(',').some(o=>slug.includes(o))) return;
  const size=phone?{width:720,height:1280}:DESK.viewport;
  const ctx=await browser.newContext({...(phone?PHONE:DESK),storageState:state,acceptDownloads:true,recordVideo:{dir:OUT+'/raw_'+slug,size}});
  await ctx.addInitScript(INIT);
  const page=await ctx.newPage(); page.setDefaultTimeout(60000); const t0=Date.now(); const cues=[];
  const end=()=>{const c=cues[cues.length-1]; if(c&&c.end==null) c.end=(Date.now()-t0)/1000;};
  const cap=async(text,ms)=>{end(); cues.push({start:(Date.now()-t0)/1000,end:null,text}); if(ms) await sleep(ms);};
  await page.setContent(card(phone,'Staff training '+n+' of 5',title,sub)); await sleep(3600);
  let ok=true;
  try { await fn(page,cap); } catch(e){ ok=false; console.log('ERR',slug,e.message.slice(0,300)); await page.screenshot({path:OUT+'/err_'+slug+'.png'}); }
  end();
  await page.setContent(card(phone,'Staff training','Done','All five videos are under Staff training.')); await sleep(2200);
  const v=page.video(); await ctx.close();
  fs.copyFileSync(await v.path(),OUT+'/'+slug+'.webm'); fs.writeFileSync(OUT+'/'+slug+'.cues.json',JSON.stringify({phone,title,n,cues},null,1));
  console.log(ok?'REC':'BROKEN',slug,cues.length,((Date.now()-t0)/1000).toFixed(1)+'s');
}
const want=s=>!only||only.split(',').some(o=>s.includes(o));
const staff=await auth('staff','SafeTrade2026!');
const admin=want('staff-02')||want('staff-03')?await auth('admin','password'):null;

await record('staff-01-enrol-learners',1,'Enrol learners','Add a learner, send them their login and correct a number.',staff,true,async(page,cap)=>{
  await page.goto(B+'/staff-area/',{waitUntil:'load'}); await sleep(500);
  await cap('Log in with your staff account and open Staff area from the menu.',3200);
  await click(page,page.locator('.st-tabs '+open('st-enrol'))); await sleep(700);
  await cap('Tap Enrol. Type the name and the business.');
  const f=page.locator('#st-enrol form').first(), box=n=>f.locator('input[name='+n+']');
  await type(page,box('first'),'Johanna'); await type(page,box('last'),'Amutenya');
  await type(page,box('business'),'Demo business: kitchen',40);
  await cap('A cellphone number is enough. An email address is optional.');
  await type(page,box('phone'),'081 000 0123',90); await sleep(1300);
  await cap('Tap the button to enrol the learner.');
  await send(page,f.locator('button[type=submit]'));
  await cap('The learner is enrolled. The password is shown only once. It is hidden in this video.',4200);
  await point(page,page.locator('.st-said [data-share]'));
  await cap('Tap Send to learner to pass it on with WhatsApp, SMS or any other app on your phone.',4400);
  await cap('If a learner forgets the password, open their name under Learners.');
  await click(page,page.locator('.st-tabs '+open('st-learners'))); await sleep(800);
  await type(page,page.locator('#st-search'),'Johanna',80); await sleep(700);
  await click(page,page.locator('.st-learner-card:visible summary').first()); await sleep(700);
  await point(page,page.locator('.st-learner-card[open] button:has-text("New password")').first());
  await cap('Then tap New password and send it to them in the same way.',4000);
  await cap('Is the number wrong? Tap Edit number, type the right one and save.');
  const num=page.locator('.st-learner-card[open] .st-number').first(); await click(page,num.locator('summary')); await sleep(600);
  await num.locator('input[name=phone]').fill(''); await type(page,num.locator('input[name=phone]'),'081 000 0124',90); await sleep(500);
  await send(page,num.locator('button'));
  await cap('The learner logs in with the new number. The password and all progress stay the same.',4400);
});

async function openBuilder(page){ await page.goto(B+'/wp-admin/admin.php?page=create-course&course_id=18',{waitUntil:'load'}); await page.getByRole('button',{name:/Curriculum/}).first().waitFor(); await sleep(1500); }

await record('staff-02-update-a-lesson',2,'Add or update a lesson','Open the course builder, edit a lesson and add a video and worksheet.',admin,false,async(page,cap)=>{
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

await record('staff-03-set-up-a-quiz',3,'Set up a quiz','Add a quiz to a module, write questions and set the pass mark.',admin,false,async(page,cap)=>{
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
  await cap('Under Settings, set the passing grade.',4500);
  const pg=page.getByText(/Passing Grade/i).first(); if(await pg.count()){ await pg.scrollIntoViewIfNeeded().catch(()=>{}); await point(page,pg); }
  await cap('This course uses a 70 percent pass mark, so 4 of 5 answers must be right, and learners can try again as often as they need. Click Save when you are done.',5000);
  const save=page.locator('[role=dialog]').last().getByRole('button',{name:/^(Save|Update)/}).last(); if(await save.count()) await point(page,save);
  await sleep(1500);
});

await record('staff-04-review-assignments',4,'Review assignments','Look at the photos, use the marking points and leave feedback.',staff,true,async(page,cap)=>{
  await page.goto(B+'/staff-area/',{waitUntil:'load'}); await sleep(500);
  await cap('The overview starts with what needs your attention.',2600);
  await point(page,page.locator('.st-attention-item').first());
  await cap('Tap a learner who sent work.',1300);
  await click(page,page.locator('.st-attention-item:has-text("Aina")')); await sleep(1100);
  const card=page.locator('#st-assignments .st-sub:has-text("Aina"):has(form)').first();
  await cap('You see the business, the task, the photos and the learner\u2019s note.',3000);
  await click(page,card.locator('.st-thumbs a, .st-thumbs button').first()); await sleep(1200);
  await cap('Tap a photo to see it full screen. Next shows the other photos.',2400);
  await click(page,page.locator('.st-view button:has-text("Next")')); await sleep(1700);
  await click(page,page.locator('.st-view button:has-text("Close")')); await sleep(700);
  await point(page,card.locator('.st-points'));
  await cap('The marking points for this task are above the mark. Add them up.',4200);
  await cap('Give the mark, and write what was good and what to do better.');
  await type(page,card.locator('input[name=marks]'),'8',120);
  await type(page,card.locator('textarea[name=feedback]'),'Clear and complete. Well done on the soap by the sink.',38); await sleep(500);
  await cap('Below 6 marks feedback is needed, because the learner must send the work again.',4200);
  await cap('Tap Save mark.');
  await send(page,card.locator('button:has-text("Save mark")'));
  await cap('Saved. The learner sees the mark and feedback in My learning.',3200);
  await point(page,page.locator('.st-said a.st-btn'));
  await cap('You can also tell them on WhatsApp. The message is ready, you only tap send.',4200);
});

await record('staff-05-export-progress-report',5,'Follow progress','See who needs help, confirm finished learners and download the report.',staff,true,async(page,cap)=>{
  await page.goto(B+'/staff-area/#st-learners',{waitUntil:'load'}); await sleep(700);
  await cap('Learners shows how far everyone is. Those who need attention come first.',3000);
  await page.evaluate(()=>scrollBy({top:840,behavior:'smooth'})); await sleep(1800);
  await cap('Open a learner to see each module.');
  await click(page,page.locator('#st-learners .st-chip:has-text("Not started")')); await sleep(1000);
  await click(page,page.locator('.st-learner-card:visible summary').first()); await sleep(900);
  await point(page,page.locator('.st-learner-card[open] a:has-text("WhatsApp")').first());
  await cap('You can remind them on WhatsApp, with the message ready to send.',3600);
  await cap('When someone has passed everything, open their name and tap Confirm completion.');
  await click(page,page.locator('#st-learners .st-chip:has-text("Completed")')); await sleep(900);
  await click(page,page.locator('.st-learner-card:visible:has-text("Martha") summary').first()); await sleep(900);
  await sleep(600);
  await send(page,page.locator('.st-learner-card[open] button:has-text("Confirm completion")'));
  await cap('The learner can now open, print and share a completion record.',3800);
  await cap('Under Reports, download the progress report for Excel or Google Sheets. It also shows who has work to improve.');
  await click(page,page.locator('.st-tabs '+open('st-exports'))); await sleep(800);
  await point(page,page.getByRole('button',{name:/Download progress report/}));
  await sleep(3800);
  await cap('Course materials gives you a full copy of the lessons, quizzes, worksheets and videos.');
  await point(page,page.getByRole('button',{name:/course materials/})); await sleep(3400);
});
await browser.close();
