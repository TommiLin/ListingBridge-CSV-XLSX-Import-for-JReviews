const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
class Node{constructor(){this.checked=false;this.disabled=false;this.hidden=false;this.value='';this.dataset={};this.style={};this.attrs={};this.classList={add(){},remove(){}};}setAttribute(k,v){this.attrs[k]=v;}}
const nodes={};const app=new globalThis.ListingBridgeApp({}, {getElementById:id=>nodes[id]??=new Node()},async()=>{throw Error('Unexpected fetch')});
app.$('settings-dialog').showModal=()=>{app.$('settings-dialog').open=true};app.notify=()=>{};app.renderButtons=()=>app.renderOwnSettings();app.renderJob=()=>{};app.loadCatalog=async()=>{};
const preview={token:'preview-token',actor:7,phase:'preview',counts:{listings:2,reviews:3,media:4,jobs:1},done:0,jobs_done:0};
(async()=>{
  app.api=async op=>{assert.equal(op,'getsettings');return {settings:{debug:false,log_level:'normal'},log:{bytes:0},purge:null,actor:7}};await app.openOwnSettings();assert.equal(app.$('settings-dialog').open,true);assert.equal(app.$('log-level').value,'normal');assert.equal(app.$('purge-start').hidden,true);
  app.purgeState={...preview};app.renderOwnSettings();assert.equal(app.$('purge-start').disabled,true);app.$('purge-phrase').value='DELETE ALL JREVIEWS';app.renderOwnSettings();assert.equal(app.$('purge-start').disabled,true);app.$('purge-ack').checked=true;app.renderOwnSettings();assert.equal(app.$('purge-start').disabled,false);
  const calls=[];let fail=true;app.api=async(op,data)=>{calls.push(op);if(op==='purgebegin'){assert.equal(data.confirmation,'DELETE ALL JREVIEWS');assert.equal(data.acknowledge,true);return {purge:{...preview,phase:'running'}};}if(op==='purgebatch')return {purge:fail?{...preview,phase:'running',done:1,error:'Fixture failure'}:{...preview,phase:'complete',done:2,jobs_done:1}};throw Error(op)};
  await app.runPurge();assert.equal(app.operationFailed,true);assert.equal(app.purgeState.done,1);assert.equal(app.$('settings-feedback').textContent,'Fixture failure');assert.equal(app.$('purge-stop').hidden,false);
  fail=false;await app.runPurge();assert.equal(app.operationFailed,false);assert.equal(app.purgeState.phase,'complete');assert.deepEqual(calls,['purgebegin','purgebatch','purgebatch']);assert.equal(app.$('purge-fill').style.width,'100%');
  app.api=async(op,data)=>{assert.equal(op,'setloglevel');assert.equal(data.level,'progressive');return {settings:{log_level:'progressive'},log:{bytes:42}}};app.$('log-level').value='progressive';await app.setLogLevel();assert.equal(app.ownSettings.settings.log_level,'progressive');assert.equal(app.$('log-warning').hidden,false);
  app.purgeState={phase:'recovery',token:'recovery',error:'Damaged fixture'};app.renderOwnSettings();assert.equal(app.$('purge-stop').hidden,false);assert.equal(app.$('purge-start').hidden,true);
  app.api=async op=>{assert.equal(op,'resetdebug');return {log:{bytes:0}}};await app.resetDebugLog();assert.equal(app.ownSettings.log.bytes,0);
  app.purgeState={...preview,phase:'running',actor:8};app.renderOwnSettings();assert.equal(app.$('purge-start').disabled,true);assert.equal(app.$('purge-stop').disabled,false);
  console.log('PASS: own settings, debug toggle/reset, preview confirmation gates, resumable failures, completed progress and cross-user resume guard');
})().catch(error=>{console.error(error);process.exit(1)});
