const assert=require('node:assert/strict');const path=require('node:path');
require(path.resolve(process.argv[2]||'component/media/js/dashboard.js'));
class Node{constructor(){this.dataset={};this.attrs={};this.style={};this.hidden=false;this.textContent='';}setAttribute(k,v){this.attrs[k]=v;}removeAttribute(k){delete this.attrs[k];}}
const nodes=Object.fromEntries(['next-step','next-step-label','next-step-percent','operation-progress','operation-fill','progress'].map(id=>['rw-'+id,new Node()]));
const app=new globalThis.RateworkImportApp({url:'/import',token:'csrf'},{getElementById:id=>nodes[id]},async()=>{throw new Error('Unexpected fetch');});
function progress(job,operation='validate',busy=true){app.job=job;app.operation=operation;app.busy=busy;app.operationFailed=false;app.renderOperationProgress('Working…',busy);return app.operationProgress();}
assert.equal(progress({status:'validating',validated_count:25,total:100}).percent,25);
assert.equal(nodes['rw-operation-progress'].attrs['aria-valuenow'],'25');assert.equal(nodes['rw-operation-fill'].style.width,'25%');
assert.equal(progress({status:'importing',run_progress:{done:30,total:50}},'import').percent,60);
assert.equal(progress({status:'rolling_back',job_action:{done:10,errors:5,total:20}},'jobaction').percent,75);
assert.equal(progress({status:'preparing'},'prepare').percent,null);assert.ok(!('aria-valuenow' in nodes['rw-operation-progress'].attrs));
assert.equal(progress({status:'validated',validated_count:100,total:100}).percent,null,'Do not reuse counters before revalidation');
assert.equal(progress({status:'finished',validated_count:100,total:100},'upload').percent,null,'Do not reuse old job counters during upload');
assert.equal(progress({status:'validating',validated_count:45,total:100},'',false).percent,45);assert.equal(nodes['rw-next-step'].dataset.busy,'false');
assert.equal(progress({status:'finished'},'',false).percent,100);
assert.equal(progress({status:'validating',validated_count:0,total:0}).percent,null);
assert.equal(progress({status:'validating',validated_count:500,total:100}).percent,100);
app.operationFailed=true;assert.equal(app.operationProgress().percent,null);
app.operationFailed=false;app.busy=false;app.job={status:'validated'};app.dirty=true;assert.equal(app.operationProgress().percent,null);app.dirty=false;app.pendingFile=true;assert.equal(app.operationProgress().percent,null);app.pendingFile=false;
let last;
class XHR{constructor(){this.upload={};this.headers={};last=this;}open(method,url,async){assert.equal(method,'POST');assert.equal(url,'/import');assert.equal(async,true);}setRequestHeader(k,v){this.headers[k]=v;}send(body){this.body=body;}abort(){this.onabort();}}
globalThis.XMLHttpRequest=XHR;
app.renderFlow=()=>app.renderOperationProgress('Uploading…',true);app.job=null;app.busy=true;app.operation='upload';app.operationFailed=false;
(async()=>{
const file=new Blob(['content'],{type:'text/csv'});const pending=app.api('upload',{delimiter:','},file);
assert.equal(last.body.get('csrf'),'1');assert.equal(last.body.get('op'),'upload');assert.equal(last.body.get('delimiter'),',');assert.equal(last.withCredentials,true);assert.equal(last.headers.Accept,'application/json');assert.ok(last.body.get('file'));
assert.equal(app.operationProgress().percent,null);
last.upload.onprogress({loaded:25,total:100,lengthComputable:true});assert.equal(app.operationProgress().percent,25);assert.equal(nodes['rw-next-step-percent'].textContent,'25%');
last.upload.onprogress({loaded:100,total:100,lengthComputable:true});assert.equal(app.operationProgress().percent,100);
last.upload.onload();assert.equal(app.operationProgress().phase,'waiting');assert.equal(app.operationProgress().percent,null);assert.ok(!('aria-valuenow' in nodes['rw-operation-progress'].attrs));
last.status=200;last.responseText=JSON.stringify({success:true,data:{ok:1}});last.onload();assert.deepEqual(await pending,{ok:1});assert.equal(app.uploadProgress,null);
last.upload.onprogress({loaded:50,total:100,lengthComputable:true});assert.equal(app.uploadProgress,null,'Ignore late progress events');
const failure=app.api('upload',{},file);const rejected=assert.rejects(failure,e=>e instanceof Error);last.onerror();await rejected;assert.equal(app.uploadProgress,null);
const server=app.api('upload',{},file);const serverRejected=assert.rejects(server,/Rejected upload/);last.status=422;last.responseText=JSON.stringify({success:false,message:'Rejected upload'});last.onload();await serverRejected;
const malformed=app.api('upload',{},file);const malformedRejected=assert.rejects(malformed);last.status=200;last.responseText='<html>Invalid</html>';last.onload();await malformedRejected;
const controller=new AbortController();const aborted=app.api('upload',{},file,controller.signal);const abortRejected=assert.rejects(aborted,e=>e.name==='AbortError');controller.abort();await abortRejected;assert.equal(app.uploadProgress,null);
console.log('PASS: counters, phases, stale-job protection, pause/completion, ARIA, real upload events, waiting, errors, CSRF and abort');
})().catch(e=>{console.error(e);process.exit(1)});
