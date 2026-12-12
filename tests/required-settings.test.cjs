const assert=require('node:assert/strict'),fs=require('node:fs');
require(require('node:path').resolve('component/media/js/dashboard.js'));
const nodes=new Map();let focused=null;
class Node{constructor(id){this.id=id;this.value='';this.checked=false;this.hidden=false;this.disabled=false;this.attrs={};this.names=new Set();this.classList={add:(...v)=>v.forEach(x=>this.names.add(x)),remove:(...v)=>v.forEach(x=>this.names.delete(x)),toggle:(k,v)=>v?this.names.add(k):this.names.delete(k),contains:k=>this.names.has(k)};}querySelector(){return this.badge??=new Node('badge');}setAttribute(k,v){this.attrs[k]=v;}focus(){focused=this.id;}addEventListener(){}get offsetWidth(){return 100;}}
const app=new ListingBridgeApp({uiLanguage:'en-GB'},{getElementById:id=>{if(!nodes.has(id))nodes.set(id,new Node(id));return nodes.get(id);}},()=>{throw Error('Unexpected HTTP request');});
function locale(tag){app.config.uiLanguage=tag;const text=fs.readFileSync('component/admin/language/'+tag+'/com_listingbridge.ini','utf8');const value=key=>text.match(new RegExp('^COM_LISTINGBRIDGE_REQ_'+key+'="(.*)"$','m'))[1];app.config.requiredLabels=Object.fromEntries(['required','check'].map((k,i)=>[k,value(['REQUIRED','CHECK'][i])]));}
locale('en-GB');app.catalog.setup={setup_completed:false};app.$('setup-mode').value='internal';app.$('setup-days').value='1';
app.storageSetup={settings:{setup_completed:false}};
assert.equal(app.blockStorageApply(),false);
assert.equal(app.$('setup-save').textContent,'Complete setup');
app.setupCheck={direct:true};
app.$('setup-encrypt').checked=true;
assert.equal(app.blockStorageApply(),true);
assert.equal(focused,'lb-setup-exposed');
app.$('setup-exposed').checked=true;
assert.equal(app.blockStorageApply(),false);
app.storageSetup.settings.setup_completed=true;
app.renderStorageRequirements();
assert.equal(app.$('setup-save').textContent,'Save changes');
for(const tag of ['ru-RU','uk-UA']){locale(tag);assert.ok(app.requiredSettingLabels().required);}
console.log('PASS: one-click setup, exposure acknowledgement and configured storage');
