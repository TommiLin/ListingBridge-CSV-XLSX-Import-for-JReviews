const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),{spawnSync}=require('node:child_process');
const folder=process.env.LB_BROWSER_OUTPUT||fs.mkdtempSync(path.join(os.tmpdir(),'listingbridge-browser-'));fs.mkdirSync(folder,{recursive:true});
const env={...process.env,LB_BROWSER_FIXTURES:path.resolve(folder)};
for(const command of [[process.env.PHP_BINARY||'php','tests/browser/render.php'],...['upload','toolbar','settings','local-images','native-upload','update-notice','ukrainian','live-results','storage-setup'].filter(name=>process.argv.length===2||process.argv.slice(2).includes(name)).map(name=>[process.execPath,'tests/browser/'+name+'.cjs'])]){const result=spawnSync(command[0],command.slice(1),{env,stdio:'inherit'});if(result.error)throw result.error;if(result.status!==0)process.exit(result.status||1);}
console.log('PASS: reproducible actual-template browser suite. Screenshots: '+folder);
