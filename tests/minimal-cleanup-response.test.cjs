const assert=require('node:assert/strict');
require('../component/media/js/dashboard.js');
(async()=>{
 const app=new global.ListingBridgeApp({token:'csrf',url:'/api'}, {}, async()=>({ok:true,json:async()=>({success:true,data:{done:++calls===2,report:{}}})}));
 let calls=0;const messages=[];
 app.job={id:'test'};app.zeroCleanupPending=true;
 app.renderButtons=()=>{};app.renderJob=()=>{};app.notify=(m,e)=>{if(e)messages.push(m);};
 await app.resumeMinimalCleanup();
 assert.equal(calls,2);assert.equal(app.job,null);assert.equal(app.zeroCleanupPending,false);assert.deepEqual(messages,[]);
 console.log('PASS: minimal-retention cleanup consumes flat API responses across batches.');
})().catch(e=>{console.error(e);process.exit(1)});
