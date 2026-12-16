const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
class Node{constructor(id){this.id=id;this.checked=false;this.disabled=false;this.hidden=false;this.value='';this.dataset={};this.style={};this.attrs={};this.names=new Set();this.classList={add:(...v)=>{v.forEach(x=>this.names.add(x));events.push(id+'+'+v.join())},remove:(...v)=>{v.forEach(x=>this.names.delete(x));events.push(id+'-'+v.join())},toggle:(k,v)=>v?this.names.add(k):this.names.delete(k),contains:k=>this.names.has(k)};}setAttribute(k,v){this.attrs[k]=v;}}
const nodes={},events=[];const tab=new Node('tab-storage');
const app=new globalThis.ListingBridgeApp({}, {getElementById:id=>nodes[id]??=new Node(id),querySelector:selector=>selector.includes('storage_setup')?tab:null},async()=>{throw Error('Unexpected fetch')});
let reloaded=false;globalThis.location={pathname:'/admin',reload(){reloaded=true;}};globalThis.sessionStorage={setItem(){}};
Object.assign(app,{notify(){},renderButtons(){},renderJob(){},folderStatus(){},settingsFeedback(){},renderSetupProgress(){},renderOwnSettings(){},renderStorageRequirements(){},blockStorageApply:()=>false,storageOptions:()=>({mode:'internal'}),storageChoiceSignature:()=>'signature',task:async work=>work()});
app.ownSettings={settings:{log_level:'maximum'},storage:{}};
(async()=>{
  // Saving without moving any file refreshes the form in place and never reloads the page.
  let calls=[];app.loadStorageSetup=async show=>{calls.push('load:'+show)};
  app.api=async op=>{calls.push(op);if(op==='storagebegin')return {setup:{phase:'complete',unchanged:true,path:'/vault'}};if(op==='getsettings')return {settings:{log_level:'normal'},log:{bytes:0}};throw Error('Unexpected '+op)};
  await app.saveStorageSetup();
  assert.deepEqual(calls,['storagebegin','getsettings','load:true']);assert.equal(reloaded,false,'unchanged save must not reload the page');
  assert.equal(app.ownSettings.settings.log_level,'normal');assert.equal(app.$('log-level').value,'normal');assert.equal(app.showStorageSuccess,true);

  // A real migration still reloads the page once it has completed.
  calls=[];app.api=async op=>{calls.push(op);if(op==='storagebegin')return {setup:{phase:'copy',token:'t',total:2,done:0,path:'/new'}};if(op==='storagebatch')return {setup:{phase:'complete',path:'/new'}};throw Error('Unexpected '+op)};
  await app.saveStorageSetup();assert.deepEqual(calls,['storagebegin','storagebatch']);assert.equal(reloaded,true);

  // The settings dialog opens on the requested tab and stays hidden until that tab is ready (no General-tab flash).
  events.length=0;app.$('settings-dialog').showModal=()=>events.push('showModal');app.selectSettingsTab=t=>{assert.equal(t,tab);events.push('select')};app.storageLoading=Promise.resolve();
  app.api=async op=>{assert.equal(op,'getsettings');events.push('api');return {settings:{log_level:'normal'},log:{bytes:0},purge:null,actor:7}};
  await app.openOwnSettings('storage_setup');
  assert.deepEqual(events,['lb-settings-dialog+lb-settings--booting','showModal','api','select','lb-settings-dialog-lb-settings--booting']);
  console.log('PASS: unchanged storage save refreshes in place, migrations still reload, and settings open directly on the requested tab');
})().catch(e=>{console.error(e);process.exit(1)});
