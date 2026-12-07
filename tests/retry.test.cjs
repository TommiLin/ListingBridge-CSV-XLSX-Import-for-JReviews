const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
const app=new globalThis.RateworkImportApp({}, {getElementById:()=>null},async()=>{throw Error('Unexpected fetch')});
app.renderButtons=()=>{};app.scrollToDashboard=()=>{};app.messages=[];app.notify=(text,error)=>app.messages.push({text,error});
const tabs=[],calls=[];app.selectTab=name=>tabs.push(name);app.accept=data=>app.job=data.job;
const base={id:'paused',revision:1,status:'importing',settings_editable:false,options_editable:false,counts:{updated:1,incomplete:1,valid_update:1},runnable:{create:0,update:2,all:2}};
app.job={...base};app.stop=true;
app.api=async(op,data)=>{
  calls.push(op);
  if(op==='retry')return {job:{...base,status:'validating',revision:2}};
  if(op==='validate')return {job:{...base,status:'validated',revision:3}};
  if(op==='beginimport'){assert.equal(data.scope,'update');return {job:{...base,status:'importing',revision:4}};}
  if(op==='import')return {job:{...base,status:'finished',revision:5,counts:{updated:3},runnable:{create:0,update:0,all:0}}};
  throw Error('Unexpected operation '+op);
};
globalThis.confirm=()=>true;
(async()=>{
  await app.retry();assert.equal(app.stop,false);assert.equal(app.operationFailed,false);assert.equal(app.job.status,'validated');assert.equal(tabs.at(-1),'run');
  await app.startImport('update');assert.equal(app.operationFailed,false);assert.equal(app.job.status,'finished');assert.deepEqual(calls,['retry','validate','beginimport','import']);
  console.log('PASS: recheck clears pause, selects results with runnable rows, and allows continuation to finish');
})().catch(error=>{console.error(error);process.exit(1)});
