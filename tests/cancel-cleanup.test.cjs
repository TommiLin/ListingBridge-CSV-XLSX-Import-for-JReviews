const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
function fixture(){
  const nodes={};const doc={getElementById:id=>nodes[id]??=( {files:[],value:'',checked:false,hidden:false,disabled:false})};
  const app=new globalThis.RateworkImportApp({},doc,()=>{throw Error('Unexpected request')});
  for(const method of ['renderButtons','renderJob','scrollToDashboard','selectTab'])app[method]=()=>{};
  app.messages=[];app.notify=(text,error)=>app.messages.push({text,error});app.loadCatalog=async()=>{};app.prepareFile=async()=>{};app.accept=data=>app.job=data.job;
  app.$('file').files=[{name:'sample.csv'}];return app;
}
function deferred(){let resolve;const promise=new Promise(r=>resolve=r);return {promise,resolve};}
(async()=>{
  let app=fixture(),gate=deferred(),calls=[];
  app.api=async(op,data)=>{calls.push(op);if(op==='startupload')return gate.promise;if(op==='cancelupload')return {cancelled:true,cleanup:{errors:[]}};throw Error(op)};
  let running=app.upload();app.cancelUpload();gate.resolve({upload_token:'ticket'});await running;
  assert.deepEqual(calls,['startupload','cancelupload']);assert.equal(app.operationFailed,false);assert.equal(app.uploadController,null);
  app=fixture();gate=deferred();calls=[];
  app.api=async(op,data,file,signal)=>{calls.push(op);if(op==='startupload')return {upload_token:'ticket'};if(op==='upload'){gate.resolve();return new Promise((resolve,reject)=>signal.addEventListener('abort',()=>reject(new DOMException('Aborted','AbortError'))));}if(op==='cancelupload')return {cleanup:{errors:[]}};throw Error(op)};
  running=app.upload();await gate.promise;app.cancelUpload();await running;
  assert.deepEqual(calls,['startupload','upload','cancelupload']);assert.equal(app.operationFailed,false);
  app=fixture();gate=deferred();calls=[];
  app.api=async(op)=>{calls.push(op);if(op==='startupload')return {upload_token:'ticket'};if(op==='upload')return {job:{id:'ticket',settings:{}}};if(op==='cancelupload')return {cleanup:{errors:[]}};throw Error(op)};
  const preparing=deferred();app.prepareFile=async()=>{preparing.resolve();await gate.promise};running=app.upload();await preparing.promise;app.cancelUpload();gate.resolve();await running;
  assert.equal(app.job,null);assert.equal(calls.at(-1),'cancelupload');
  app=fixture();gate=deferred();let fail=true;
  app.api=async(op)=>{if(op==='startupload')return gate.promise;if(op==='cancelupload'){if(fail)throw Error('Storage unavailable');return {cleanup:{errors:[]}};}throw Error(op)};
  running=app.upload();app.cancelUpload();gate.resolve({upload_token:'ticket'});await running;assert.equal(app.pendingCancellationToken,'ticket');assert.equal(app.operationFailed,true);
  fail=false;app.cancelUpload();await new Promise(resolve=>setImmediate(resolve));assert.equal(app.pendingCancellationToken,null);
  app=fixture();app.job={id:'finished',status:'finished'};app.renderFinalCleanup();
  for(const value of [undefined,null,false,0,'false','0',''])assert.equal(app.saveJobSelected({save_job:value}),false);
  for(const value of [true,1,'true','1'])assert.equal(app.saveJobSelected({save_job:value}),true);
  assert.equal(app.$('final-keep-job').checked,false);assert.equal(app.$('final-keep-rollback').checked,false);assert.equal(app.$('final-remove-media').checked,false);assert.equal(app.$('final-cleanup').hidden,false);
  globalThis.confirm=()=>true;let batches=0;
  app.api=async(op,data)=>{assert.equal(op,'finishcleanup');assert.equal(data.keep_job,false);assert.equal(data.keep_rollback,false);assert.equal(data.remove_media,false);return {done:++batches===2,retained:false,report:{files:5,media:1,rows:2,protected_media:0}}};
  await app.finishCleanup();assert.equal(batches,2);assert.equal(app.job,null);assert.equal(app.$('final-cleanup').hidden,true);
  app=fixture();app.job={id:'checked',status:'validated',has_run:false};app.renderFinalCleanup();assert.equal(app.$('final-cleanup').hidden,true);
  app.job.has_run=true;app.busy=true;app.operation='import';app.renderFinalCleanup();assert.equal(app.$('final-cleanup').hidden,true);
  app=fixture();app.job={id:'partial',status:'validated',has_run:true,counts:{created:0,updated:2,action_required:17,unchanged:1}};app.renderFinalCleanup();
  assert.equal(app.$('final-cleanup').hidden,false);assert.equal(app.$('final-incomplete').hidden,false);
  let requested=false;globalThis.confirm=message=>{assert.match(message,/Remaining rows|Оставшиеся строки/);return false};app.api=()=>{requested=true;throw Error('Should require confirmation')};await app.finishCleanup();assert.equal(requested,false);
  globalThis.confirm=()=>true;app.api=async(op,data)=>{requested=true;assert.equal(data.stop_unfinished,true);return {done:true,retained:false,report:{files:0,media:0,rows:20,protected_media:0}}};await app.finishCleanup();assert.equal(requested,true);assert.equal(app.job,null);
  console.log('PASS: cancellation before reservation, during upload, during preparation, cleanup retry, retention defaults and batched finish');
})().catch(error=>{console.error(error);process.exit(1)});
