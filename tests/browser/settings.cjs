const fs=require('node:fs'),http=require('node:http'),assert=require('node:assert/strict');
const {chromium}=require(process.env.LB_PLAYWRIGHT_PATH||'playwright');
const opts=fs.readFileSync(process.env.LB_BROWSER_FIXTURES+'/progress-options.json','utf8');let received=0;let multipart='';
const html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:14px system-ui;margin:24px;background:#f5f7fa}button,input,select,textarea{font:inherit}</style><style>'+fs.readFileSync('component/media/css/dashboard.css','utf8')+'</style></head><body>'+fs.readFileSync(process.env.LB_BROWSER_FIXTURES+'/progress-view.html','utf8')+'<script>window.cfg='+opts+';window.Joomla={getOptions:()=>window.cfg};</script><script>'+fs.readFileSync('component/media/js/dashboard.js','utf8')+'</script><script>window.app=new ListingBridgeApp(cfg);</script></body></html>';

const calls=[];let bytes=2048,purge=null,batches=0,housekeeping=0;const savedSettings=[];
const settings={setup_completed:true,storage_mode:'internal',storage_path:'/site/vault',encrypt_storage:false,language:'en-GB',ui_language:'en-GB',update_checks:true,log_level:'normal',retention_mode:'minimal',retention_days:1,zero_retention:false,default_keep_job:false,default_keep_rollback:false,default_remove_media:false};
const settingsOut=()=>({...settings});
const storage=()=>({groups:{sources:{bytes:100,count:1},temporary:{bytes:50,count:2},logs:{bytes,count:1},state:{bytes:20,count:1},images:{bytes:200,count:2},database:{bytes:300,count:3}},total_bytes:670+bytes,database_allocated_bytes:4096,incomplete:false});
const preview={token:'a'.repeat(32),actor:7,phase:'preview',counts:{listings:12,reviews:20,media:4,jobs:2},done:0,jobs_done:0};
const server=http.createServer((req,res)=>{if(req.method==='GET'){res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);return;}const chunks=[];req.on('data',c=>chunks.push(c));req.on('end',()=>{const body=Buffer.concat(chunks).toString();multipart=body;const fields=req.headers['content-type']?.startsWith('application/x-www-form-urlencoded')?Object.fromEntries(new URLSearchParams(body)):{};for(const match of body.matchAll(/name="([^"\r\n]+)"\r\n\r\n([^\r]*)/g))fields[match[1]]=match[2];calls.push(fields);assert.equal(fields.csrf,'1');received++;let data;
 switch(fields.op){
 case 'storageinfo':data={storage:storage()};break;
 case 'storageprobe':data={setup:{settings:settingsOut(),external:{available:false,path:'/outside',reason:''},encryption:true,pending:null}};break;
 case 'getsettings':data={settings:settingsOut(),log:{bytes},purge,actor:7};break;
 case 'savesettings':{
  const input=JSON.parse(fields.settings);savedSettings.push(input);
  for(const key of ['ui_language','update_checks','log_level','retention_mode','retention_days','default_keep_job','default_keep_rollback','default_remove_media'])if(Object.prototype.hasOwnProperty.call(input,key))settings[key]=input[key];
  if(input.ui_language)settings.language=input.ui_language;
  settings.zero_retention=settings.retention_mode==='immediate';
  if(settings.retention_mode==='immediate'&&!['off','normal'].includes(settings.log_level))settings.log_level='normal';
  data={settings:settingsOut(),log:{bytes}};break;}
 case 'storagebegin':{const options=JSON.parse(fields.options);assert.equal(options.mode,'external');assert.equal(options.path,'/site/vault');settings.storage_mode='external';settings.storage_path='/site/vault';settings.encrypt_storage=Boolean(options.encrypt);data={setup:{phase:'complete',path:'/site/vault',unchanged:true,settings:settingsOut()}};break;}
 case 'maintenance':data={maintenance:{files:2,rows:3,jobs:1,bytes:150,more:false},storage:storage()};housekeeping++;break;
 case 'setloglevel':settings.log_level=fields.level;bytes=fields.level==='off'?0:100;data={settings:settingsOut(),log:{bytes}};break;
 case 'resetdebug':bytes=0;data={log:{bytes}};break;
 case 'downloaddebug':res.setHeader('Content-Type','application/x-ndjson');res.setHeader('Content-Disposition','attachment; filename="listingbridge-debug.jsonl"');res.end('{"event":"fixture"}\n');return;
 case 'purgepreview':batches=0;purge={...preview};data={purge};break;
 case 'purgebegin':assert.equal(fields.confirmation,'DELETE ALL JREVIEWS');assert.equal(fields.acknowledge,'true');purge={...preview,phase:'running'};data={purge};break;
 case 'purgebatch':purge=++batches===1?{...preview,phase:'running',done:5}:{...preview,phase:'complete',done:12,jobs_done:2};data={purge};break;
 case 'setlanguage':settings.language=fields.language;data={language:fields.language};break;
 default:throw Error('Unexpected op '+fields.op);
 }res.setHeader('Content-Type','application/json');res.end(JSON.stringify({success:true,data}));});});
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({headless:true,executablePath:process.env.LB_CHROME_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1280,height:950},acceptDownloads:true}),errors=[];page.on('pageerror',e=>errors.push(e.message));await page.goto('http://127.0.0.1:'+server.address().port);
 await page.evaluate(async()=>{app.loadCatalog=async()=>{};app.restoreLanguageSession=async()=>{};app.checkUpdates=()=>{};await app.init();});
 await page.locator('#lb-open-settings').click();await page.waitForFunction(()=>!app.busy&&Boolean(app.ownSettings));assert.equal(await page.locator('#lb-settings-dialog').isVisible(),true);
 for(const tab of ['general','storage','retention','diagnostics','danger'])assert.equal(await page.locator('#lb-settings-tab-'+tab).count(),1);
 assert.equal(await page.locator('#lb-ui-language').count(),1);assert.equal(await page.locator('#lb-settings-dialog #lb-ui-language').count(),1);
 assert.equal(await page.locator('#lb-settings-pane-general').isVisible(),true);assert.equal(await page.locator('#lb-settings-tab-general').getAttribute('aria-selected'),'true');
 assert.equal(await page.locator('#lb-danger-zone').getAttribute('open'),null);assert.equal(calls.some(c=>c.op.startsWith('purge')),false);
 assert.equal(await page.locator('#lb-setup-save').isEnabled(),false);assert.equal(await page.locator('#lb-setup-save').textContent(),'Save changes');assert.equal(await page.locator('#lb-settings-dirty').isVisible(),false);
 await page.locator('#lb-update-checks').uncheck();assert.equal(await page.locator('#lb-setup-save').isEnabled(),true);assert.equal(await page.locator('#lb-settings-dirty').isVisible(),true);
 page.once('dialog',d=>d.accept());await page.locator('#lb-settings-tab-storage').click();assert.equal(await page.locator('#lb-settings-pane-storage').isVisible(),true);await page.waitForFunction(()=>!app.busy&&Boolean(app.storageSetup));
 assert.equal(await page.locator('#lb-update-checks').isChecked(),true);assert.equal(await page.locator('#lb-setup-save').isEnabled(),false);
 assert.equal(await page.locator('#lb-storage-summary .lb-storage-item').count(),6);assert.match(await page.locator('#lb-storage-current-state').textContent(),/Configured/);assert.equal(await page.locator('#lb-storage-preview').isVisible(),false);

 await page.locator('#lb-settings-tab-retention').click();assert.equal(await page.locator('#lb-settings-pane-retention').isVisible(),true);
 assert.equal(await page.locator('#lb-setup-retention-minimal').isChecked(),true);assert.equal(await page.locator('#lb-setup-extended').isVisible(),false);
 const radioBox=await page.locator('#lb-setup-retention-extended').boundingBox();assert.ok(radioBox.width>=12&&radioBox.width<=24&&radioBox.height>=12&&radioBox.height<=24,'Retention radios must not inherit full-width text input styling');
 await page.locator('#lb-setup-retention-extended').check();assert.equal(await page.locator('#lb-setup-extended').isVisible(),true);assert.equal(await page.locator('#lb-setup-days').isEnabled(),true);
 await page.locator('#lb-setup-days').fill('7');await page.locator('#lb-setup-keep-job').check();await page.locator('#lb-setup-keep-rollback').check();assert.equal(await page.locator('#lb-setup-save').isEnabled(),true);
 await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('retention'));assert.equal(await page.locator('#lb-settings-saved').isVisible(),true);assert.equal(savedSettings.at(-1).retention_mode,'extended');assert.equal(savedSettings.at(-1).retention_days,7);assert.equal(savedSettings.at(-1).default_keep_job,true);assert.equal(savedSettings.at(-1).default_keep_rollback,true);assert.equal(settings.retention_days,7);
 assert.equal(await page.locator('#lb-setup-save').isEnabled(),false);
 await page.locator('#lb-setup-retention-minimal').check();assert.equal(await page.locator('#lb-setup-extended').isVisible(),false);await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('retention'));assert.equal(settings.retention_mode,'minimal');assert.equal(settings.retention_days,7);assert.equal(settings.default_keep_job,true);
 await page.locator('#lb-setup-retention-extended').check();assert.equal(await page.locator('#lb-setup-days').inputValue(),'7');assert.equal(await page.locator('#lb-setup-keep-job').isChecked(),true);assert.equal(await page.locator('#lb-setup-keep-rollback').isChecked(),true);
 await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('retention'));assert.equal(settings.retention_mode,'extended');
 await page.locator('#lb-setup-retention-immediate').check();assert.equal(await page.locator('#lb-setup-extended').isVisible(),false);await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('retention'));assert.equal(settings.retention_mode,'immediate');assert.equal(settings.zero_retention,true);assert.equal(settings.log_level,'normal');

 await page.locator('#lb-settings-tab-diagnostics').click();assert.equal(await page.locator('#lb-settings-pane-diagnostics').isVisible(),true);assert.equal(await page.locator('#lb-log-immediate-note').isVisible(),true);
 assert.equal(await page.locator('#lb-log-level option[value=maximum]').evaluate(el=>el.disabled),true);assert.equal(await page.locator('#lb-log-level option[value=progressive]').evaluate(el=>el.disabled),true);assert.equal(await page.locator('#lb-log-level option[value=normal]').evaluate(el=>el.disabled),false);assert.equal(await page.locator('#lb-log-level').inputValue(),'normal');assert.match(await page.locator('#lb-log-policy').textContent(),/Essential operations/);
 const downloadPromise=page.waitForEvent('download');await page.locator('#lb-debug-download').click();const downloaded=await downloadPromise;assert.equal(downloaded.suggestedFilename(),'listingbridge-debug.jsonl');
 await page.locator('#lb-debug-reset').click();await page.waitForFunction(()=>!app.busy&&app.ownSettings.log.bytes===0);assert.match(await page.locator('#lb-debug-size').textContent(),/Log size: 0 KB/);

 await page.locator('#lb-settings-tab-retention').click();await page.locator('#lb-setup-retention-minimal').check();await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('retention'));assert.equal(settings.retention_mode,'minimal');
 await page.locator('#lb-settings-tab-diagnostics').click();assert.equal(await page.locator('#lb-log-immediate-note').isVisible(),false);await page.locator('#lb-log-level').selectOption('progressive');assert.equal(await page.locator('#lb-log-warning').isVisible(),true);assert.match(await page.locator('#lb-log-policy').textContent(),/accumulating records/);assert.equal(await page.locator('#lb-setup-save').isEnabled(),true);
 await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('diagnostics'));assert.equal(settings.log_level,'progressive');assert.equal(await page.locator('#lb-settings-saved').isVisible(),true);
 await page.locator('#lb-log-level').selectOption('off');await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('diagnostics'));assert.equal(settings.log_level,'off');assert.match(await page.locator('#lb-log-policy').textContent(),/disabled/);

 await page.locator('#lb-settings-tab-retention').click();assert.equal(await page.locator('#lb-settings-pane-retention').isVisible(),true);assert.equal(await page.locator('#lb-storage-clean').isVisible(),true);await page.locator('#lb-storage-clean').click();await page.waitForFunction(()=>!app.busy&&app.maintenanceDone);assert.equal(housekeeping,1);assert.match(await page.locator('#lb-storage-result').textContent(),/Files removed/);
 await page.locator('#lb-settings-tab-storage').click();assert.equal(await page.locator('#lb-settings-pane-storage').isVisible(),true);assert.equal(await page.locator('#lb-storage-preview').isVisible(),false);
 await page.locator('#lb-setup-mode').selectOption('external');await page.locator('#lb-setup-path').fill('/site/vault');assert.equal(await page.locator('#lb-storage-preview').isVisible(),true);assert.match(await page.locator('#lb-storage-preview').textContent(),/Storage will switch from/);assert.equal(await page.locator('#lb-setup-save').textContent(),'Switch storage');assert.equal(await page.locator('#lb-setup-save').isEnabled(),true);
 await page.locator('#lb-setup-save').click();await page.waitForFunction(()=>!app.busy&&!app.settingsDirty('storage')&&document.getElementById('lb-settings-saved').textContent==='Storage settings saved');assert.equal(settings.storage_mode,'external');assert.equal(settings.storage_path,'/site/vault');assert.match(await page.locator('#lb-storage-current-state').textContent(),/Configured/);assert.equal(await page.locator('#lb-setup-save').isEnabled(),false);

 await page.locator('#lb-settings-tab-danger').click();assert.equal(await page.locator('#lb-settings-pane-danger').isVisible(),true);assert.equal(await page.locator('#lb-setup-save').isVisible(),false);assert.equal(await page.locator('#lb-danger-zone').getAttribute('open'),null);
 await page.locator('#lb-danger-zone>summary').click();await page.locator('#lb-purge-preview').click();await page.waitForFunction(()=>!app.busy&&app.purgeState?.phase==='preview');assert.equal(await page.locator('#lb-purge-start').isEnabled(),false);await page.locator('#lb-purge-phrase').fill('wrong');await page.locator('#lb-purge-ack').check();assert.equal(await page.locator('#lb-purge-start').isEnabled(),false);await page.locator('#lb-purge-phrase').fill('DELETE ALL JREVIEWS');assert.equal(await page.locator('#lb-purge-start').isEnabled(),true);
 await page.screenshot({path:process.env.LB_BROWSER_FIXTURES+'/settings-desktop.png',fullPage:true});
 await page.locator('#lb-purge-start').click();await page.waitForFunction(()=>!app.busy&&app.purgeState?.phase==='complete');assert.equal(batches,2);assert.match(await page.locator('#lb-purge-result').textContent(),/12 \/ 12/);assert.equal(await page.locator('#lb-purge-progress').getAttribute('aria-valuenow'),'100');

 await page.evaluate(()=>document.documentElement.setAttribute('data-bs-theme','dark'));await page.setViewportSize({width:390,height:844});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));const box=await page.locator('#lb-settings-dialog').boundingBox();assert.ok(box.width<=390&&box.height<=844);await page.screenshot({path:process.env.LB_BROWSER_FIXTURES+'/settings-mobile.png',fullPage:true});
 await page.locator('#lb-settings-tab-storage').click();await page.evaluate(()=>{document.querySelector('.lb-settings-body').scrollTop=10000;});const close=await page.locator('#lb-settings-close').boundingBox(),currentBox=await page.locator('#lb-settings-dialog').boundingBox();assert.ok(close.y>=currentBox.y&&close.y+close.height<=currentBox.y+currentBox.height);
 await page.setViewportSize({width:1280,height:950});await page.evaluate(()=>document.documentElement.removeAttribute('data-bs-theme'));
 await page.locator('#lb-settings-tab-storage').focus();await page.keyboard.press('Home');assert.equal(await page.locator('#lb-settings-tab-general').getAttribute('aria-selected'),'true');
 await page.locator('#lb-settings-title').click();assert.equal(await page.locator('#lb-settings-dialog').isVisible(),true);await page.mouse.click(3,3);assert.equal(await page.locator('#lb-settings-dialog').isVisible(),false);await page.locator('#lb-open-settings').click();await page.waitForFunction(()=>!app.busy&&Boolean(app.ownSettings));assert.equal(await page.locator('#lb-settings-pane-general').isVisible(),true);
 await page.locator('#lb-ui-language').selectOption('ru-RU');assert.equal(await page.locator('#lb-setup-save').isEnabled(),true);await Promise.all([page.waitForNavigation(),page.locator('#lb-setup-save').click()]);assert.equal(settings.ui_language,'ru-RU');assert.equal(settings.language,'ru-RU');
 assert.deepEqual(errors,[]);
 console.log('PASS: 5-tab settings dialog, unified explicit save with dirty/transient states, confirm discard, radio cards and hidden Extended preferences, Immediate logging restrictions, diagnostics download/reset, storage inventory/cleanup/in-place save, reviewed danger zone, exact phrase + acknowledgment, batched completion, dark mobile, fixed footer and language save (local fixtures only)');
 }finally{await browser.close();server.closeAllConnections();server.close();}})().catch(e=>{console.error(e);server.closeAllConnections();server.close();process.exit(1)});
