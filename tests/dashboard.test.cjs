const assert = require('node:assert/strict');
const path = require('node:path');
require(path.resolve(process.argv[2] || 'component/media/js/dashboard.js'));
class Element {
  constructor(tag){this.tagName=tag;this.children=[];this.dataset={};this.attributes={};this.classList={add(){}};}
  focus(){}
  append(...nodes){this.children.push(...nodes);}
  replaceChildren(...nodes){this.children=nodes;}
  setAttribute(k,v){this.attributes[k]=v;}
}
const nodes={'lb-counts':new Element('div'),'lb-secondary-counts':new Element('div')};
const doc={getElementById:id=>nodes[id],createElement:tag=>new Element(tag)};
const app=new globalThis.ListingBridgeApp({},doc,async()=>{});
app.renderResultMetrics({total:12,counts:{staged:2,valid:1,valid_update:1,unchanged:1,duplicate:1,action_required:1,error:1,created:2,updated:2,skipped:1,missing:1}});
assert.equal(nodes['lb-counts'].children.length,10);
assert.deepEqual(nodes['lb-counts'].children.map(n=>n.dataset.resultFilter),['all','staged','create','update','unchanged','duplicates','action','errors','created','updated']);
for(const tile of nodes['lb-counts'].children){assert.equal(tile.tagName,'button');assert.equal(tile.type,'button');assert.ok(tile.attributes['aria-label']);}
assert.deepEqual(nodes['lb-secondary-counts'].children.map(n=>n.dataset.resultFilter),['skipped_only','missing']);
assert.equal(nodes['lb-counts'].children[0].attributes['aria-pressed'],'true');
app.resultFilter='updated';app.renderResultMetrics({total:0,counts:{}});
assert.equal(nodes['lb-counts'].children[9].attributes['aria-pressed'],'true');
assert.equal(nodes['lb-counts'].children[0].attributes['aria-pressed'],'false');
assert.equal(nodes['lb-secondary-counts'].children.length,0);
// Exercise click flow through the real showResults() method.
(async()=>{
  nodes['lb-result-filter']=new Element('select');nodes['lb-results-area']=new Element('details');
  nodes['lb-results-area'].scrollIntoView=()=>{};
  app.selectTab=()=>{};app.job={id:'test'};let calls=0;
  app.filterResults=async()=>{calls++;return true;};
  for(const filter of ['all','staged','created','updated','skipped_only','missing']){await app.showResults(filter);assert.equal(nodes['lb-result-filter'].value,filter);assert.equal(nodes['lb-results-area'].open,true);}
  app.busy=true;app.operation='import';await app.showResults('errors');assert.equal(calls,7);assert.equal(app.busy,true);
  const originalAccept=app.accept;let accepted=0;app.accept=()=>{accepted++;};app.job={id:'test',revision:9};app.resultFilter='errors';app.api=async()=>({job:{id:'test',revision:2},rows:[],pagination:{filter:'errors'}});await app.readResults(0);assert.equal(accepted,1);assert.equal(app.job.revision,9);assert.equal(app.busy,true);app.accept=originalAccept;
  console.log('PASS: all 10 metric buttons, 2 secondary filters, zero counts, active state and 6 filter navigation cases');
})().catch(e=>{console.error(e);process.exitCode=1;});

