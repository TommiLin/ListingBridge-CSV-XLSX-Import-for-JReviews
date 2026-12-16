const fs=require('node:fs'),http=require('node:http'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process');
const {chromium}=require(process.env.LB_PLAYWRIGHT_PATH||'playwright');const folder=process.env.LB_BROWSER_FIXTURES;
const rendered=spawnSync(process.env.PHP_BINARY||'php',['tests/browser/render.php'],{env:{...process.env,LB_BROWSER_LANGUAGE:'uk-UA'},stdio:'inherit'});assert.equal(rendered.status,0);
const html='<!doctype html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:14px system-ui;margin:20px}button,input,select{font:inherit}</style><style>'+fs.readFileSync('component/media/css/dashboard.css','utf8')+'</style></head><body>'+fs.readFileSync(folder+'/uk-view.html','utf8')+'<script>const cfg='+fs.readFileSync(folder+'/uk-options.json','utf8')+';window.Joomla={getOptions:()=>cfg};</script><script>'+fs.readFileSync('component/media/js/dashboard.js','utf8')+'</script><script>window.app=new ListingBridgeApp(cfg);</script></body></html>';
let language='uk-UA';const server=http.createServer((req,res)=>{if(req.method==='GET'){res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);return;}const chunks=[];req.on('data',c=>chunks.push(c));req.on('end',()=>{const fields={};for(const m of Buffer.concat(chunks).toString().matchAll(/name="([^"\r\n]+)"\r\n\r\n([^\r]*)/g))fields[m[1]]=m[2];assert.equal(fields.csrf,'1');let data;switch(fields.op){case 'getsettings':data={settings:{update_checks:false,log_level:'normal'},log:{bytes:1200},purge:null,actor:7};break;case 'storageinfo':data={storage:{groups:{sources:{bytes:100,count:1},database:{bytes:200,count:2}},database:{rows:{bytes:200,count:2}},total_bytes:300}};break;case 'setlanguage':language=fields.language;data={language};break;default:throw Error(fields.op);}res.setHeader('Content-Type','application/json');res.end(JSON.stringify({success:true,data}));});});
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({headless:true,executablePath:process.env.LB_CHROME_EXECUTABLE||undefined});try{
for(const [tag,prefix,choose,empty,noFolder,normal] of [
 ['ru-RU','ru','Выбрать файл','Файл не выбран','Папка не выбрана','Обычный'],
 ['uk-UA','uk','Вибрати файл','Файл не вибрано','Папку не вибрано','Звичайний'],
 ['en-GB','progress','Choose file','No file chosen','No folder chosen','Normal']
]){
 const result=spawnSync(process.env.PHP_BINARY||'php',['tests/browser/render.php'],{env:{...process.env,LB_BROWSER_LANGUAGE:tag}});
 assert.equal(result.status,0);
 const test=await browser.newPage({locale:'en-US',viewport:{width:390,height:844}});
 await test.setContent(fs.readFileSync(folder+'/'+prefix+'-view.html','utf8'));
 await test.addStyleTag({path:'component/media/css/dashboard.css'});
 await test.addScriptTag({path:'component/media/js/dashboard.js'});
 assert.equal(await test.locator('#lb-file-picker .lb-picker-action').textContent(),choose);
   const pickerWidth=await test.locator('#lb-file-picker .lb-picker-action').evaluate(el=>getComputedStyle(el).width);
   const uploadWidth=await test.locator('#lb-upload').evaluate(el=>getComputedStyle(el).width);
   assert.equal(pickerWidth,uploadWidth,'File picker and Upload buttons have the same fixed width in every locale');
   assert.ok(await test.locator('#lb-file-picker .lb-picker-action').evaluate(el=>el.scrollWidth<=el.clientWidth+1),'Localized picker label fits its button');
 const label=test.locator('#lb-file-picker .lb-picker-name');
 assert.equal(await label.textContent(),empty);
 assert.equal(await test.locator('#lb-media-upload-area .lb-picker-name').textContent(),noFolder);
 assert.equal(await test.locator('#lb-log-level option[value=normal]').textContent(),normal);
 assert.equal(await test.locator('#lb-file').evaluate(el=>getComputedStyle(el).opacity),'0');
 await test.locator('#lb-file').setInputFiles({name:'Київ.csv',mimeType:'text/csv',buffer:Buffer.from('title')});
 const refresh=()=>test.evaluate(()=>ListingBridgeApp.prototype.renderPicker(document.querySelector('#lb-file')));
 await refresh();assert.equal(await label.textContent(),'Київ.csv');
 await test.locator('#lb-file').setInputFiles([]);await refresh();assert.equal(await label.textContent(),empty);
 await test.close();
}
const page=await browser.newPage({viewport:{width:1280,height:900}}),errors=[];page.on('pageerror',e=>errors.push(e.message));await page.goto('http://127.0.0.1:'+server.address().port);await page.evaluate(async()=>{app.loadCatalog=async()=>{};app.restoreLanguageSession=async()=>{};app.checkUpdates=()=>{};await app.init();});assert.match(await page.locator('#lb-open-settings').textContent(),/Налаштування/);assert.equal(await page.locator('#lb-open-settings svg').count(),1);const icon=await page.locator('#lb-open-settings svg').boundingBox();assert.equal(icon.width,18);assert.equal(icon.height,18);assert.match(await page.locator('#lb-import-create').textContent(),/Створити/);await page.locator('#lb-open-settings').click();await page.waitForFunction(()=>!app.busy&&app.ownSettings);assert.equal(await page.locator('#lb-ui-language').inputValue(),'uk-UA');assert.equal(await page.locator('#lb-settings-tab-general').textContent(),'Загальні');assert.equal(await page.locator('#lb-settings-pane-general').isVisible(),true);assert.match(await page.locator('#lb-log-policy').textContent(),/Основні операції/);await page.locator('#lb-settings-tab-storage').click();assert.match(await page.locator('#lb-storage-summary').textContent(),/Вихідні файли/);assert.match(await page.locator('#lb-storage-summary').textContent(),/Дані завдань імпорту/);await page.screenshot({path:folder+'/ukrainian-settings-desktop.png',fullPage:true});await page.setViewportSize({width:390,height:844});await page.evaluate(()=>document.documentElement.setAttribute('data-bs-theme','dark'));assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:folder+'/ukrainian-settings-mobile.png',fullPage:true});await page.locator('#lb-settings-tab-general').click();await Promise.all([page.waitForNavigation(),page.locator('#lb-ui-language').selectOption('en-GB')]);assert.equal(language,'en-GB');assert.deepEqual(errors,[]);console.log('PASS: Ukrainian real template and dynamic messages, language choice/save, SVG icon, storage/logging, desktop and dark mobile');}finally{await browser.close();server.closeAllConnections();server.close();}})().catch(e=>{console.error(e);server.closeAllConnections();server.close();process.exit(1)});
