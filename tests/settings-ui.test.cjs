const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
class Node{
    constructor(id){this.id=id;this.checked=false;this.disabled=false;this.hidden=false;this.value='';this.textContent='';this.dataset={};this.style={};this.attrs={};this.options=[];this.focused=false;
        this.classList={add(){},remove(){},toggle(){},contains(){return false;}};}
    setAttribute(k,v){this.attrs[k]=v;}
    getAttribute(k){return this.attrs[k]??null;}
    removeAttribute(k){delete this.attrs[k];}
    focus(){this.focused=true;}
}
const nodes={};const doc={getElementById:id=>nodes[id]??=new Node(id),querySelectorAll:()=>[]};
const app=new globalThis.ListingBridgeApp({translations:{}},doc,async()=>{throw Error('Unexpected fetch')});
app.$('update-checks').checked=true;app.$('ui-language').value='auto';
app.$('log-level').value='normal';app.$('log-level').options=['off','normal','maximum','progressive'].map(value=>({value,disabled:false,title:''}));
app.$('setup-days').value='1';app.$('setup-extended').hidden=true;
app.ownSettings={settings:{ui_language:'auto',update_checks:true,log_level:'normal',retention_mode:'minimal',retention_days:1,default_keep_job:false,default_keep_rollback:false,default_remove_media:false},log:{bytes:0},actor:7};
app.renderStorageCurrent=()=>{};app.renderStoragePreview=()=>{};app.updateSettingsDirtyUI=()=>{};app.showSavedStatus=message=>{app.savedStatus=message||'Settings saved';};
let apiCalls=[];
app.task=async work=>{app.busy=true;app.operationFailed=false;try{await work();}catch(error){app.operationFailed=true;app.lastError=error.message;}finally{app.busy=false;}};
app.api=async(op,data)=>{apiCalls.push({op,data});if(op==='savesettings'){const next={...app.ownSettings.settings,...data.settings};if(next.retention_mode==='immediate'&&['maximum','progressive'].includes(next.log_level))next.log_level='normal';return {settings:next};}throw Error(op);};
(async()=>{
    app.captureSettingsBaseline();
    assert.equal(app.settingsDirty('general'),false);
    app.$('update-checks').checked=false;assert.equal(app.settingsDirty('general'),true);
    globalThis.confirm=()=>false;assert.equal(app.confirmDiscardSettings('general'),false);
    app.resetSettingsTab('general');assert.equal(app.$('update-checks').checked,true);assert.equal(app.settingsDirty('general'),false);
    globalThis.confirm=()=>true;assert.equal(app.confirmDiscardSettings('general'),true);

    app.$('setup-retention-extended').checked=true;app.$('setup-retention-minimal').checked=false;app.$('setup-days').value='7';app.$('setup-keep-job').checked=true;app.$('setup-keep-rollback').checked=true;app.$('setup-extended').hidden=false;
    app.captureSettingsBaseline('retention');
    app.$('setup-retention-minimal').checked=true;app.$('setup-retention-extended').checked=false;assert.equal(app.settingsDirty('retention'),true);
    app.resetSettingsTab('retention');assert.equal(app.$('setup-retention-extended').checked,true);assert.equal(app.$('setup-days').value,'7');assert.equal(app.$('setup-keep-job').checked,true);assert.equal(app.$('setup-extended').hidden,false);assert.equal(app.settingsDirty('retention'),false);

    app.ownSettings.settings.retention_mode='immediate';app.$('log-level').value='normal';app.renderLogLevelOptions();
    assert.equal(app.$('log-immediate-note').hidden,false);assert.equal(app.$('log-level').options.find(option=>option.value==='maximum').disabled,true);assert.equal(app.$('log-level').options.find(option=>option.value==='progressive').disabled,true);assert.equal(app.$('log-level').options.find(option=>option.value==='off').disabled,false);
    app.$('log-level').value='maximum';app.renderLogLevelOptions();assert.equal(app.$('log-level').value,'normal');assert.equal(app.$('log-warning').hidden,true);
    app.ownSettings.settings.retention_mode='minimal';app.$('log-level').value='progressive';app.renderLogLevelOptions();assert.equal(app.$('log-level').options.find(option=>option.value==='maximum').disabled,false);assert.equal(app.$('log-immediate-note').hidden,true);assert.equal(app.$('log-warning').hidden,false);assert.match(app.$('log-policy').textContent,/accumulating records/);

    app.ownSettings.settings.retention_mode='extended';app.$('setup-retention-extended').checked=true;app.$('setup-retention-minimal').checked=false;app.$('setup-days').value='31';apiCalls=[];app.lastError='';
    assert.equal(await app.saveRetentionSettings(),false);assert.equal(apiCalls.length,0);assert.match(app.$('settings-feedback').textContent,/1 to 30/);
    app.$('setup-days').value='7';app.$('setup-keep-job').checked=true;app.$('setup-keep-rollback').checked=false;app.$('setup-remove-media').checked=true;
    assert.equal(await app.saveRetentionSettings(),true);assert.equal(apiCalls.length,1);assert.equal(apiCalls[0].op,'savesettings');assert.deepEqual(apiCalls[0].data.settings,{retention_mode:'extended',retention_days:7,default_keep_job:true,default_keep_rollback:false,default_remove_media:true});assert.equal(app.ownSettings.settings.retention_days,7);assert.equal(app.savedStatus,'Settings saved');assert.equal(app.settingsDirty('retention'),false);

    app.ownSettings.settings.retention_mode='immediate';app.ownSettings.settings.log_level='maximum';app.renderLogLevelOptions();app.$('log-level').value='maximum';app.captureSettingsBaseline('diagnostics');apiCalls=[];
    assert.equal(await app.saveDiagnosticsSettings(),false);assert.equal(apiCalls.length,0);assert.match(app.$('settings-feedback').textContent,/only Off or Normal logging/);
    app.$('log-level').value='normal';assert.equal(await app.saveDiagnosticsSettings(),true);assert.equal(apiCalls.length,1);assert.deepEqual(apiCalls[0].data.settings,{log_level:'normal'});
    console.log('PASS: settings dirty baselines, discard confirmation, retention validation, hidden Extended preferences and Immediate logging restrictions (Node UI state)');
})().catch(error=>{console.error(error);process.exit(1)});
