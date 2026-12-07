const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
const nodes={};const app=new globalThis.RateworkImportApp({}, {getElementById:id=>nodes[id]??={value:'',checked:false,dataset:{transferMessage:'Restored'}}},async()=>{throw Error('Unexpected fetch')});
for(const name of ['renderOptionValues','renderMapping','renderButtons','selectTab'])app[name]=()=>{};
app.messages=[];app.notify=message=>app.messages.push(message);app.readOptionValues=async()=>{};app.accept=data=>app.job=data.job;
const uploaded={id:'workbook',status:'uploaded',revision:1,sheets:[{id:0,name:'First'},{id:1,name:'Second'}],transfer_pending:false};
(async()=>{
  let calls=[];app.job={...uploaded};app.api=async()=>{throw Error('Must wait for worksheet choice')};assert.equal(app.needsSheetChoice(),true);await app.prepareFile();assert.equal(app.job.status,'uploaded');assert.ok(app.messages.length);
  app.$('sheet').value='1';app.api=async(op,data)=>{calls.push(op);assert.equal(data.sheet,'1');return {job:{...uploaded,status:'staged'}}};await app.prepareFile();assert.deepEqual(calls,['prepare']);assert.equal(app.job.status,'staged');
  app.job={...uploaded,sheets:[{id:0,name:'Only'}]};assert.equal(app.needsSheetChoice(),false);
  app.job={...uploaded,transfer_pending:true,transfer_sheet:1};app.$('sheet').value='';calls=[];
  app.api=async(op,data)=>{calls.push(op);if(op==='prepare'){assert.equal(data.sheet,1);return {job:{...uploaded,status:'staged',transfer_pending:true}};}if(op==='restoretransfer')return {job:{...uploaded,status:'configured'}};if(op==='validate')return {job:{...uploaded,status:'validated',settings_editable:true}};throw Error(op)};
  await app.prepareFile();assert.deepEqual(calls,['prepare','restoretransfer','validate']);assert.equal(app.job.status,'validated');
  console.log('PASS: multi-sheet upload waits; explicit second sheet is requested; single sheet auto-runs; transfer uses its saved sheet');
})().catch(error=>{console.error(error);process.exit(1)});
