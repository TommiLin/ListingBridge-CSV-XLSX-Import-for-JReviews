const assert=require('node:assert/strict');
require(require('node:path').resolve('component/media/js/dashboard.js'));
class Node{constructor(){this.children=[];this.value='';this.checked=false;this.disabled=false;this.hidden=false;}append(...nodes){this.children.push(...nodes);}replaceChildren(...nodes){this.children=nodes;}}
const nodes={};const app=new globalThis.RateworkImportApp({}, {getElementById:id=>nodes[id]??=new Node(),createElement:()=>new Node()},async()=>{});
app.renderCleanup=()=>{};app.catalog={categories:[{id:9,title:'Agency'},{id:10,title:'Company'},{id:11,title:'Broken schema'}],category_errors:{11:'Missing listing type'},category_warnings:{9:'Agency ACL warning',10:'Company ACL warning'},warnings:[],jobs:[],profiles:[],user_id:7};
app.renderCatalog();const options=app.$('category').children;
assert.equal(options.find(o=>o.value==='9').disabled,false);assert.equal(options.find(o=>o.value==='10').disabled,false);assert.equal(options.find(o=>o.value==='11').disabled,true);
app.$('category').value='10';app.$('category-from-file').checked=true;app.categoryMap=[{source:'Agency',category_id:9}];app.categoryWarning();assert.equal(app.$('category-warning').hidden,false);assert.match(app.$('category-warning').textContent,/Agency ACL warning/);assert.match(app.$('category-warning').textContent,/Company ACL warning/);
console.log('PASS: ACL-warning categories stay selectable; selected fallback and mapped-category warnings are shown separately');
