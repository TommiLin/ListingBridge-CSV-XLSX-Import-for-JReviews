const assert=require('node:assert/strict');const path=require('node:path');
require(path.resolve(process.argv[2]||'component/media/js/dashboard.js'));
class Node{constructor(text=''){this.textContent=text;this.dataset={};this.hidden=true;this.attributes={};}setAttribute(k,v){this.attributes[k]=v;}}
const labels={checking:'Checking for updates…',current:'Version is up to date',available:'Update available: {0}',error:'Update check failed',errorMessage:'Unable to check for updates automatically. Check them on',open:'Open ListingBridge updates in Joomla'};
(async()=>{
const nodes={'rw-version':new Node('1.0.3 · Stable'),'rw-update-notice':new Node(),'rw-update-message':new Node()};
const app=new globalThis.RateworkImportApp({installedVersion:'1.0.3',updateLabels:labels},{getElementById:id=>nodes[id]},async()=>{});
for(const state of ['current','update','error']){
 app.api=async()=>({state,installed:'1.0.3',latest:state==='update'?'1.0.4':'1.0.3'});await app.checkUpdates();
 assert.equal(nodes['rw-version'].className,'rw-version rw-version-'+state);assert.equal(nodes['rw-update-notice'].hidden,state!=='error');
 if(state==='error')assert.equal(nodes['rw-update-message'].textContent,labels.errorMessage);
 if(state==='update'){assert.ok(nodes['rw-version'].textContent.includes('1.0.4'));assert.equal(nodes['rw-update-message'].textContent,'');}
 assert.ok(nodes['rw-version'].title.includes('Open ListingBridge updates in Joomla'));
}
app.api=async()=>{throw new Error('HTTP error')};await app.checkUpdates();assert.ok(nodes['rw-version'].className.endsWith('error'));
app.api=async()=>({state:'current',installed:'wrong'});await app.checkUpdates();assert.ok(nodes['rw-version'].className.endsWith('error'));
app.api=async()=>({state:'current',installed:'1.0.3',latest:'1.0.3'});await app.checkUpdates();assert.equal(nodes['rw-version'].textContent,'1.0.3 · Stable');assert.equal(nodes['rw-update-notice'].hidden,true);
let resolve;app.api=()=>new Promise(r=>{resolve=r});const pending=app.checkUpdates();assert.equal(nodes['rw-version'].className,'rw-version rw-version-checking');resolve({state:'current',installed:'1.0.3',latest:'1.0.3'});await pending;
const schedule=globalThis.setTimeout;try{globalThis.setTimeout=(fn,ms)=>{assert.equal(ms,15000);return schedule(fn,0);};app.api=(_op,_values,_file,signal)=>new Promise((_resolve,reject)=>signal.addEventListener('abort',()=>reject(new Error('Timeout'))));await app.checkUpdates();assert.ok(nodes['rw-version'].className.endsWith('error'));}finally{globalThis.setTimeout=schedule;}
console.log('PASS: current/update/error badge; GitHub fallback only on error; native updater hint; API failure; recovery; neutral pending; timeout');
})().catch(e=>{console.error(e);process.exit(1)});
