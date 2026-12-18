(function (global) {
    'use strict';
    const translationOptions=global.Joomla?.getOptions('com_listingbridge')||{};
    function translateUI(key,...values){const text=translationOptions.translations?.[key]??key;return text.replace(/\{(\d+)\}/g,(_,index)=>String(values[Number(index)]??''));}
    function truthySetting(value){return ![undefined,null,false,0,'0','','false'].includes(value);}

    const labels={id:translateUI("Existing Joomla article ID"),title:translateUI("Article title"),introtext:translateUI("Summary"),fulltext:translateUI("Full description"),alias:translateUI("Alias / URL slug"),catid:translateUI("Category ID"),created_by:translateUI("Author ID"),created:translateUI("Created date (UTC)"),publish_up:translateUI("Publish start (UTC)"),publish_down:translateUI("Publish end (UTC)"),metakey:translateUI("Meta keywords"),metadesc:translateUI("Meta description"),state:translateUI("Published: 0 / 1"),access:translateUI("Access level ID"),language:translateUI("Content language code"),source_key:translateUI("External source key (not a database field)")};
    Object.assign(labels,{media_jr_logo:translateUI("JReviews: logo — URL"),media_jr_cover:translateUI("JReviews: cover — URL"),media_jr_gallery:translateUI("JReviews: gallery — URLs"),media_joomla_intro:translateUI("Joomla: intro image — URL"),media_joomla_full:translateUI("Joomla: full article image — URL")});
    const states={cleaning:translateUI("Cleaning import files and data…"),publishing:translateUI("Publishing articles"),rolling_back:translateUI("Rolling back changes"),uploaded:translateUI("File uploaded"),preparing:translateUI("Preparing"),staged:translateUI("Data prepared"),configured:translateUI("Settings saved"),validating:translateUI("Validating"),validated:translateUI("Validation complete"),importing:translateUI("Importing articles"),finished:translateUI("Done"),finished_errors:translateUI("Completed with errors")};
    const HARD=['url','email','phone','date','number'];
    const HOW={id:translateUI("by Joomla ID"),source_key:translateUI("by external key in the import journal"),title:translateUI("by title within the category"),field:translateUI("by JReviews field")};
    const lexicon=translationOptions.importLexicon||(typeof module==='object'&&module.exports?require('../../admin/resources/ui-lexicon.json'):{});
    const expression=value=>new RegExp(value.pattern,value.flags);
    const STOP=new Set(lexicon.stop||['id','of','the','and']);
    const norm=text=>String(text??'').toLowerCase().replace(/\u0451/g,'\u0435').replace(/[ʼ’'`]/g,'').replace(/[_\-./\\()\[\]:,;]+/g,' ').replace(/\s+/g,' ').trim();
    const tokens=text=>norm(text).split(' ').filter(token=>token&&!STOP.has(token));
    const STD_SYNONYMS=(lexicon.synonyms||[]).map(([name,pattern])=>[name,expression(pattern)]);
    const FIELD_CONCEPTS=(lexicon.concepts||[]).map(item=>({...item,header:expression(item.header),name:expression(item.name),title:expression(item.title)}));
    const UNSUPPORTED=lexicon.unsupported?expression(lexicon.unsupported):/^(image|photo|review|rating)$/;
    const EXPECTED_STD={title:['text'],introtext:['longtext','text'],fulltext:['longtext','text'],metadesc:['text','longtext'],metakey:['text'],alias:['text'],language:['text'],created:['date'],publish_up:['date'],publish_down:['date'],catid:['number','text'],created_by:['number'],access:['number'],state:['number']};
    const EXPECTED_FIELD={email:['email'],website:['url'],date:['date'],integer:['number'],decimal:['number']};
    function profileValues(values){
        const items=values.map(value=>String(value??'').trim()).filter(Boolean);
        if(!items.length)return '';
        const tests=[
            ['email',value=>/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)],
            ['url',value=>(/^(https?:\/\/|www\.)\S+$/i.test(value)||/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}(\/\S*)?$/i.test(value))&&!/\.(png|jpe?g|gif|webp|svg|bmp|ico|pdf|docx?|xlsx?|csv|txt|zip|rar|php)(\?\S*)?$/i.test(value)],
            ['date',value=>/^(\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?|\d{1,2}\.\d{1,2}\.\d{4})$/.test(value)],
            ['phone',value=>/^\+?[\d\s().-]{7,22}$/.test(value)&&(value.match(/\d/g)||[]).length>=9],
            ['number',value=>/^-?\d+([.,]\d+)?$/.test(value)]
        ];
        for(const [type,test] of tests)if(items.filter(test).length/items.length>=0.8)return type;
        const html=items.filter(value=>/<\/?(p|br|div|ul|li)\b/i.test(value)).length;
        const average=items.reduce((sum,value)=>sum+value.length,0)/items.length;
        return html/items.length>=0.5||average>150?'longtext':'text';
    }
    const STEPS=['file','mapping','values','settings','run'];
    class ListingBridgeApp {
        constructor(config,doc=global.document,fetcher=global.fetch.bind(global)) {
            this.config=config;this.doc=doc;this.fetcher=fetcher;this.catalog={standard:Object.keys(labels),categories:[],fields:{},global_fields:[],category_errors:{},category_warnings:{},profiles:[],jobs:[],warnings:[]};this.catalogReady=false;this.job=null;this.rows=[];this.samples=[];this.busy=false;this.stop=false;this.mapping={};this.defaults={};this.clearFields=[];this.pagination={page:0,pages:1};this.resultFilter='all';
        }
        $(id){return this.doc.getElementById('lb-'+id);}
        text(tag,text,className){const node=this.doc.createElement(tag);node.textContent=String(text??'');if(className)node.className=className;return node;}
        option(value,text){const node=this.text('option',text);node.value=String(value);return node;}
        async api(op,values={},file=null,signal=null){
            values={filter:this.resultFilter||'all',...values};const body=new FormData();body.append(this.config.token,'1');body.append('op',op);
            for(const [key,value] of Object.entries(values))body.append(key,typeof value==='object'?JSON.stringify(value):String(value??''));
            if(file)body.append('file',file);
            const response=file&&typeof global.XMLHttpRequest==='function'?await this.uploadRequest(body,signal):await this.fetcher(this.config.url,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body,signal});
            let json;try{json=await response.json();}catch{throw new Error(translateUI("The server did not return JSON. Check your session, WAF and PHP log."));}
            if(!response.ok||!json?.success){const error=new Error(json?.message||`HTTP ${response.status}`);error.status=response.status;throw error;}
            if(!json||json.data===undefined||json.data===null)throw new Error(translateUI("The server returned an incomplete response. Refresh the status before continuing."));
            return json.data;
        }
        uploadRequest(body,signal){
            return new Promise((resolve,reject)=>{
                const xhr=new global.XMLHttpRequest();let settled=false;
                const update=(loaded=0,total=0,waiting=false)=>{if(settled)return;this.uploadProgress={loaded,total,waiting};this.renderFlow();};
                const finish=(error)=>{
                    if(settled)return;settled=true;signal?.removeEventListener('abort',abort);this.uploadProgress=null;
                    if(error)reject(error);else resolve({status:xhr.status,ok:xhr.status>=200&&xhr.status<300,json:async()=>JSON.parse(xhr.responseText)});
                };
                const abort=()=>xhr.abort();
                xhr.upload.onprogress=event=>update(event.loaded,event.lengthComputable?event.total:0,false);
                xhr.upload.onload=()=>update(this.uploadProgress?.loaded||0,this.uploadProgress?.total||0,true);
                xhr.onload=()=>finish();
                xhr.onerror=()=>finish(new Error(translateUI("Could not upload the file. Check your connection and try again.")));
                xhr.onabort=()=>finish(new DOMException('Request aborted','AbortError'));
                try{
                    xhr.open('POST',this.config.url,true);xhr.withCredentials=true;xhr.setRequestHeader('Accept','application/json');
                    if(signal?.aborted){finish(new DOMException('Request aborted','AbortError'));return;}
                    signal?.addEventListener('abort',abort,{once:true});update();xhr.send(body);
                }catch(error){finish(error);}
            });
        }
        operationProgress(){
            if(this.operation==='transfer'&&this.transferProgress){const p=this.transferProgress;return {percent:p.phase==='collect'||p.phase==='reset'?null:(p.total?Math.min(100,p.done/p.total*100):100),phase:'transfer'};}
            const fraction=(done,total)=>{done=Number(done);total=Number(total);return Number.isFinite(done)&&Number.isFinite(total)&&total>0?Math.max(0,Math.min(100,done/total*100)):null;};
            if(this.uploadProgress)return {percent:this.uploadProgress.waiting?null:fraction(this.uploadProgress.loaded,this.uploadProgress.total),phase:this.uploadProgress.waiting?'waiting':'upload'};
            if(this.operationFailed||(!this.busy&&(this.dirty||this.pendingFile)))return {percent:null,phase:'idle'};
            const job=this.job,status=job?.status;if(!job)return {percent:null,phase:'idle'};
            // Do not reuse completed counters from an earlier phase or a previous job.
            const matching=!this.busy||['validate','import','jobaction'].includes(this.operation)||(['upload','prepare','open','refresh'].includes(this.operation)&&['uploaded','preparing','validating'].includes(status));
            if(!matching)return {percent:null,phase:'pending'};
            if(['publishing','rolling_back'].includes(status))return {percent:fraction(Number(job.job_action?.done||0)+Number(job.job_action?.errors||0),job.job_action?.total),phase:'jobaction'};
            if(['uploaded','preparing'].includes(status))return {percent:null,phase:'prepare'};
            if(status==='validating')return {percent:fraction(job.validated_count,job.total),phase:'validate'};
            if(status==='importing')return {percent:job.run_progress?fraction(job.run_progress.done,job.run_progress.total):null,phase:'import',done:job.run_progress?.done,total:job.run_progress?.total};
            if(!this.busy&&['validated','finished','finished_errors'].includes(status))return {percent:100,phase:'complete'};
            return {percent:null,phase:'pending'};
        }
        remainingTime(key,done,total,active){
            if(!active||!Number.isFinite(Number(done))||!Number.isFinite(Number(total))||Number(total)<=0)return '';
            done=Number(done);total=Number(total);
            if(done>=total)return '';
            this.progressSamples??=new Map();
            let sample=this.progressSamples.get(key);
            const now=Date.now();
            if(!sample||done<sample.done){sample={done,at:now};this.progressSamples.set(key,sample);}
            if(done<=sample.done||now<=sample.at)return translateUI("Calculating time remaining…");
            const seconds=Math.max(1,Math.ceil((total-done)*(now-sample.at)/1000/(done-sample.done)));
            const hours=Math.floor(seconds/3600),minutes=Math.floor(seconds%3600/60),secs=seconds%60;
            const clock=(hours?hours+':':'')+String(minutes).padStart(2,'0')+':'+String(secs).padStart(2,'0');
            return translateUI("Time remaining: {0}",clock);
        }
        renderOperationProgress(message,running){
            const state=this.operationProgress(),node=this.$('next-step'),track=this.$('operation-progress'),fill=this.$('operation-fill');
            const known=state.percent!==null,percent=known?Math.floor(state.percent):null;
            if(state.phase==='transfer')message=translateUI("Preparing images for transfer…");
            else if(this.uploadCancelled&&this.operation==='upload')message=translateUI("Cancelling upload and removing temporary data…");
            else if(state.phase==='upload')message=translateUI("Uploading file…");
            else if(state.phase==='waiting')message=translateUI("File transferred. Waiting for server processing…");
            else if(state.phase==='prepare'&&this.operation==='upload')message=translateUI("Preparing the uploaded file…");
            node.dataset.busy=String(running);node.dataset.indeterminate=String(running&&!known);node.setAttribute('aria-busy',String(running));
            const label=this.$('next-step-label');if(label.textContent!==message)label.textContent=message;this.$('next-step-percent').textContent=known?percent+'%':'';
            const eta=this.$('next-step-eta');if(eta)eta.textContent=state.phase==='import'?this.remainingTime('import:'+this.job?.id,state.done,state.total,running):'';
            track.hidden=!running&&!known;track.setAttribute('aria-valuetext',known?percent+'%':message);
            if(known)track.setAttribute('aria-valuenow',String(percent));else track.removeAttribute('aria-valuenow');
            fill.style.width=known?state.percent+'%':'';
        }
        notify(message,error=false){this.$('message').hidden=error||!message;this.$('error').hidden=!error||!message;this.$(error?'error':'message').textContent=message;}
        async task(fn,operation=''){if(this.busy)return;this.operation=operation;this.progressSamples=new Map();this.busy=true;this.stop=false;this.operationFailed=false;this.uploadProgress=null;this.notify('');this.renderButtons();try{await fn();}catch(e){this.operationFailed=true;this.notify(e.message+translateUI(" If the request was interrupted, refresh the status before continuing."),true);if(this.$('settings-dialog')?.open)this.settingsFeedback(e.message,true);if(operation==='storage_setup')this.folderStatus(e.message,'error');}finally{this.uploadProgress=null;this.operation='';this.busy=false;this.renderButtons();}}
        async init(){
            if(!this.retentionTimer)this.retentionTimer=global.setInterval(()=>this.renderRetentionNotice(),30000);
            const actionMenu=this.$('more-actions');
            this.doc.addEventListener?.('click',e=>{if(actionMenu?.open&&(!actionMenu.contains(e.target)||e.target.closest('button')))actionMenu.open=false;});
            this.doc.addEventListener?.('keydown',e=>{if(e.key==='Escape'&&actionMenu?.open){actionMenu.open=false;actionMenu.querySelector('summary').focus();}});

            this.$('update-close').addEventListener('click',()=>{this.updateAlertDismissed=true;this.$('update-notice').hidden=true;});
            this.$('update-ignore').addEventListener('click',()=>this.setUpdateChecks(false));
            this.$('open-settings').addEventListener('click',()=>this.openOwnSettings());
            const settingsTabs=[...this.doc.querySelectorAll('[data-settings-tab]')];
            this.settingsTabs=settingsTabs;
            if(this.activeSettingsTab===undefined)this.activeSettingsTab='general';
            const selectSettingsTab=tab=>{
                const target=tab?.dataset?.settingsTab;if(!target)return false;
                const current=this.activeSettingsTab||'general';
                if(target!==current&&!this.confirmDiscardSettings(current))return false;
                if(target!==current){this.resetSettingsTab(current);this.settingsFeedback('');}
                this.activeSettingsTab=target;
                for(const button of settingsTabs){const selected=button===tab;button.setAttribute('aria-selected',String(selected));button.tabIndex=selected?0:-1;const pane=this.$('settings-pane-'+button.dataset.settingsTab);if(pane)pane.hidden=!selected;}
                const body=this.doc.querySelector('.lb-settings-body');if(body)body.scrollTop=0;
                if(target==='storage'&&!this.storageSetup){this.pulseStorageRequirements();this.storageLoading=this.loadStorageSetup();}
                this.renderSetupProgress();this.updateSettingsDirtyUI();
                return true;
            };
            this.selectSettingsTab=selectSettingsTab;
            for(const [index,tab] of settingsTabs.entries()){
                tab.addEventListener('click',()=>selectSettingsTab(tab));
                tab.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight'||event.key==='ArrowDown')next=(index+1)%settingsTabs.length;if(event.key==='ArrowLeft'||event.key==='ArrowUp')next=(index+settingsTabs.length-1)%settingsTabs.length;if(event.key==='Home')next=0;if(event.key==='End')next=settingsTabs.length-1;if(next!==undefined){event.preventDefault();const target=settingsTabs[next];if(selectSettingsTab(target))target.focus();}});
            }
            const settingsDialog=this.$('settings-dialog');let backdropPress=false;
            const outsideSettings=event=>{const box=settingsDialog.getBoundingClientRect();return event.clientX<box.left||event.clientX>box.right||event.clientY<box.top||event.clientY>box.bottom;};
            settingsDialog.addEventListener('pointerdown',event=>{backdropPress=event.target===settingsDialog&&outsideSettings(event);});
            settingsDialog.addEventListener('click',event=>{if(backdropPress&&event.target===settingsDialog&&outsideSettings(event))this.closeOwnSettings();backdropPress=false;});
            this.$('setup-save').addEventListener('click',()=>this.saveSettings());
            for(const paneId of ['settings-pane-general','settings-pane-storage','settings-pane-retention','settings-pane-diagnostics']){
                const pane=this.$(paneId);if(!pane)continue;
                for(const type of ['input','change'])pane.addEventListener(type,event=>this.settingsFieldChanged(event));
            }
            this.$('setup-resume').addEventListener('click',()=>this.resumeStorageSetup());
            this.$('setup-pause').addEventListener('click',()=>{this.setupPaused=true;});
            this.$('setup-stop').addEventListener('click',()=>this.stopStorageSetup());
            this.$('setup-copy-rule').addEventListener('click',async()=>{try{await global.navigator.clipboard.writeText(this.$('setup-rule').textContent);}catch(error){this.settingsFeedback(error.message,true);}});
            this.$('settings-close').addEventListener('click',()=>this.closeOwnSettings());
            this.$('settings-dialog').addEventListener('cancel',event=>{event.preventDefault();this.closeOwnSettings();});
            this.$('storage-refresh').addEventListener('click',()=>this.refreshStorage());
            this.$('storage-clean').addEventListener('click',()=>this.cleanStorage());
            this.$('storage-pause').addEventListener('click',()=>{this.storageStop=true;});
            this.$('debug-download').addEventListener('click',()=>this.downloadLog());
            this.$('debug-reset').addEventListener('click',()=>this.resetDebugLog());
            this.$('purge-preview').addEventListener('click',()=>this.previewPurge());
            this.$('purge-start').addEventListener('click',()=>this.runPurge());
            this.$('purge-pause').addEventListener('click',()=>{this.purgeStop=true;this.renderOwnSettings();});
            this.$('purge-stop').addEventListener('click',()=>this.stopPurge());
            for(const id of ['purge-phrase','purge-ack'])this.$(id).addEventListener(id==='purge-phrase'?'input':'change',()=>this.renderOwnSettings());
            this.$('ui-language').value=this.config.languagePreference||'auto';
            for(const container of [this.$('counts'),this.$('secondary-counts')])container.addEventListener('click',e=>{const tile=e.target.closest('button[data-result-filter]');if(tile&&!tile.disabled)this.showResults(tile.dataset.resultFilter);});
            for(const event of ['input','change'])this.$('run-area').addEventListener(event,e=>{if(e.target.matches('[data-setting]')&&this.job){this.dirty=true;this.renderButtons();}});
            this.$('media-source').addEventListener('change',()=>this.renderMediaSource());
            this.$('media-folder-files').addEventListener('change',()=>{this.renderPicker(this.$('media-folder-files'));try{this.selectMediaFolder([...this.$('media-folder-files').files]);}catch(error){this.$('media-folder-files').value='';this.renderPicker(this.$('media-folder-files'));this.mediaFiles=null;this.mediaUploaded=new Set();this.renderMediaSource();this.notify(error.message,true);}});
            this.$('media-upload').addEventListener('click',()=>this.task(()=>this.uploadLocalImages(),'mediaupload'));
            this.$('transfer-close').addEventListener('click',()=>this.$('transfer-export-dialog').close());
            this.$('transfer-start').addEventListener('click',()=>{const options={media:this.$('transfer-media').value,report:this.$('transfer-report').checked?1:0};this.$('transfer-export-dialog').close();this.prepareTransferDownload(options);});
            this.$('transfer-pause').addEventListener('click',()=>{this.stop=true;this.renderButtons();});
            this.$('media-upload-stop').addEventListener('click',()=>{this.stop=true;this.renderMediaSource();});
            this.$('media-action').addEventListener('change',()=>this.renderMediaPolicy());
            this.$('publication').addEventListener('change',()=>{if(this.job){this.$('apply-publication').checked=true;this.dirty=true;this.renderButtons();}});
            this.actionLabels=Object.fromEntries(['import','import-create','import-update'].map(id=>[id,this.$(id).textContent]));
            this.$('change-file').addEventListener('click',()=>this.$('file').click());
            this.$('file').addEventListener('change',()=>{this.renderPicker(this.$('file'));this.pendingFile=Boolean(this.$('file').files.length);this.$('save-job').checked=false;this.$('transfer-confirm-ids').checked=false;this.renderButtons();});this.$('upload').addEventListener('click',()=>this.upload());this.$('cancel-upload').addEventListener('click',()=>this.cancelUpload());this.$('prepare').addEventListener('click',()=>this.loop('prepare'));this.$('resume-transfer').addEventListener('click',()=>this.loop('prepare'));
            this.$('missing-create').addEventListener('click',()=>this.resolveMissing('create'));this.$('missing-skip').addEventListener('click',()=>this.resolveMissing('skip'));
            this.$('result-filter').addEventListener('change',()=>this.filterResults());this.$('filtered-report').addEventListener('click',()=>this.download(this.resultFilter));this.$('save').addEventListener('click',()=>this.configure());this.$('validate').addEventListener('click',()=>this.validate());this.$('import').addEventListener('click',()=>this.startImport('all'));this.$('import-create').addEventListener('click',()=>this.startImport('create'));this.$('import-update').addEventListener('click',()=>this.startImport('update'));
            this.$('pause').addEventListener('click',()=>{this.stop=true;this.renderFlow();this.notify(translateUI("Pause requested: the current batch will finish first."));});
            this.$('refresh').addEventListener('click',()=>this.refresh());this.$('retry').addEventListener('click',()=>this.retry());this.$('report').addEventListener('click',()=>this.download());this.$('download-transfer').addEventListener('click',()=>this.$('transfer-export-dialog').showModal());
            this.$('quick-transfer').addEventListener('click',()=>this.$('transfer-export-dialog').showModal());
            this.$('quick-rollback').addEventListener('click',()=>this.runJobAction('rollback'));
            this.$('repeat-job').addEventListener('click',()=>this.repeatJob());this.$('publish-job').addEventListener('click',()=>this.runJobAction('publish'));this.$('rollback-job').addEventListener('click',()=>this.runJobAction('rollback'));this.$('resume-job-action').addEventListener('click',()=>this.resumeJobAction());
            this.$('history').addEventListener('change',e=>{if(e.target.value){this.$('workspace-menu').open=false;this.open(e.target.value);}});
            this.$('cleanup-all').addEventListener('change',()=>{this.cleanupSelected=new Set(this.$('cleanup-all').checked?(this.catalog.cleanup_jobs||this.catalog.jobs).map(j=>j.id):[]);this.renderCleanup();});this.$('cleanup-selected').addEventListener('click',()=>this.cleanJobs([...this.cleanupSelected||[]]));
            this.$('mapping').addEventListener('input',()=>{this.capture();this.renderReadiness();this.renderButtons();});this.$('mapping').addEventListener('change',e=>{if(e.target.dataset.target){if(e.target.value==='__skip')this.explicitSkips.add(e.target.dataset.target);else this.explicitSkips.delete(e.target.dataset.target);}this.capture();this.renderMapping(false);});this.$('mode').addEventListener('change',()=>{this.capture();this.renderMapping(false);});this.$('match').addEventListener('change',()=>{this.capture();this.renderMapping(false);});this.$('category').addEventListener('change',()=>{this.capture();this.renderMapping(true);});this.$('profile').addEventListener('change',e=>this.applyProfile(e.target.value));this.$('save-profile').addEventListener('click',()=>this.saveProfile());
            this.$('match-field').addEventListener('change',()=>{this.capture();this.renderMapping(false);});for(const [id,delta] of [['prev',-1],['next',1]])this.$(id).addEventListener('click',()=>this.page(delta));
            this.$('save-job').checked=false;
            this.$('final-clean').addEventListener('click',()=>this.finishCleanup());
            this.$('final-keep-rollback').addEventListener('change',()=>{if(this.$('final-keep-rollback').checked)this.$('final-keep-job').checked=true;});
            this.$('final-keep-job').addEventListener('change',()=>{if(!this.$('final-keep-job').checked)this.$('final-keep-rollback').checked=false;});
            for(const name of STEPS)this.$('tab-'+name).addEventListener('click',()=>this.selectTab(name));
            this.optionSelected=new Set();this.optionTouched=new Set();this.optionFilter='';
            this.$('to-settings').addEventListener('click',()=>{this.selectTab('settings',true);this.scrollToDashboard();});
            this.$('option-bulk-action').addEventListener('change',()=>this.renderBulkControls());
            this.$('option-bulk-empty').addEventListener('change',()=>this.renderOptionValues());
            this.$('option-bulk-target').addEventListener('change',event=>{this.bulkTargets??={};const field=this.currentOptionField();if(field)this.bulkTargets[field.name]=event.target.value;this.renderBulkControls();});
            this.$('bulk-create').addEventListener('click',()=>this.applyBulkOptions('create'));this.$('bulk-map').addEventListener('click',()=>this.applyBulkOptions('map'));this.$('bulk-skip').addEventListener('click',()=>this.applyBulkOptions('skip'));this.$('bulk-all').addEventListener('click',()=>{if(global.confirm(this.$('bulk-all').dataset.confirm))this.applyBulkOptions('create',true);});
            this.$('option-checkall').addEventListener('change',event=>this.selectOptionPage(event.target.checked));
            this.$('option-reload').addEventListener('click',()=>this.task(()=>this.readOptionValues()));
            this.$('option-field').addEventListener('change',()=>{this.$('option-search').value='';this.optionPage=0;this.optionSelected=new Set();this.optionTouched=new Set();this.renderOptionValues();});
            this.$('option-fieldlist').addEventListener('click',event=>{const pick=event.target.closest('[data-option-field-pick]');if(!pick||pick.getAttribute('aria-current')==='true')return;this.$('option-field').value=pick.dataset.optionFieldPick;this.$('option-field').dispatchEvent(new Event('change'));});
            for(const chip of this.doc.querySelectorAll('[data-option-filter]'))chip.addEventListener('click',()=>{this.optionFilter=chip.dataset.optionFilter;this.optionSelected.clear();this.optionTouched=new Set();this.optionPage=0;this.renderOptionValues();});
            this.$('option-search').addEventListener('input',()=>{this.optionSelected.clear();this.optionPage=0;this.renderOptionValues();});for(const [id,delta] of [['option-prev',-1],['option-next',1]])this.$(id).addEventListener('click',()=>{this.optionSelected.clear();this.optionPage=(this.optionPage||0)+delta;this.renderOptionValues();});this.$('option-check').addEventListener('click',()=>this.validate('values'));
            this.$('option-rows').addEventListener('click',e=>this.optionRowClick(e));this.$('option-rows').addEventListener('change',e=>this.optionRowChange(e));
            this.$('save-job').addEventListener('change',()=>this.saveJobPreference());
            this.$('category-from-file').addEventListener('change',()=>{this.capture();this.renderMapping(true);this.renderTabs();});
            this.$('category-mode').addEventListener('change',()=>{this.$('category-from-file').checked=this.$('category-mode').value==='file';this.capture();this.renderMapping(true);this.renderTabs();if(this.$('category-from-file').checked&&this.$('category-column').value!=='')this.task(()=>this.readCategoryValues());});
            this.$('category-column').addEventListener('change',()=>{this.categoryMap=[];this.capture();this.renderMapping(false);if(this.$('category-column').value!=='')this.task(()=>this.readCategoryValues());});
            this.$('category-map').addEventListener('change',()=>{this.capture();this.renderMapping(false);});
            this.$('sheet').addEventListener('change',()=>this.changeSheet());
            this.doc.querySelector('.lb-tabs').addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(e.key))return;const names=STEPS.filter(name=>!this.$('tab-'+name).disabled),index=names.indexOf(this.activeTab||'file');const next=e.key==='Home'?0:e.key==='End'?names.length-1:(index+(e.key==='ArrowRight'?1:-1)+names.length)%names.length;e.preventDefault();this.selectTab(names[next]);this.$('tab-'+names[next]).focus();});
            await this.task(async()=>{await this.loadCatalog();});
            if(this.catalog.setup?.setup_completed===false){await this.openOwnSettings('storage_setup');return;}
            await this.restoreLanguageSession();
            try {
                const key='lb-saved:'+global.location.pathname;
                if(global.sessionStorage.getItem(key)){
                    global.sessionStorage.removeItem(key);
                    this.showStorageSuccess=true;
                    await this.openOwnSettings('storage_setup');
                }
            } catch {}
            void this.checkUpdates();
        }
        storageSetupRequired(){return Boolean(this.setupPending)||( this.storageSetup?.settings?.setup_completed??this.ownSettings?.settings?.setup_completed??this.catalog.setup?.setup_completed??true)===false;}
        currentSettingsTab(){
            if(this.activeSettingsTab)return this.activeSettingsTab;
            const selected=this.doc.querySelector?.('[data-settings-tab][aria-selected="true"]');
            if(selected?.dataset?.settingsTab)return selected.dataset.settingsTab;
            return 'storage';
        }
        settingsValues(tab){
            if(tab==='general')return {ui_language:this.$('ui-language')?.value??'auto',update_checks:Boolean(this.$('update-checks')?.checked)};
            if(tab==='retention'){
                const raw=String(this.$('setup-days')?.value??'').trim();
                return {retention_mode:this.retentionModeValue(),retention_days:raw===''?'':Number(raw),default_keep_job:Boolean(this.$('setup-keep-job')?.checked),default_keep_rollback:Boolean(this.$('setup-keep-rollback')?.checked),default_remove_media:Boolean(this.$('setup-remove-media')?.checked)};
            }
            if(tab==='diagnostics')return {log_level:this.$('log-level')?.value||'normal'};
            if(tab==='storage'){
                const mode=this.$('setup-mode')?.value==='external'?'external':'internal';
                return {storage_mode:mode,storage_path:mode==='external'?String(this.$('setup-path')?.value??''):'',encrypt_storage:Boolean(this.$('setup-encrypt')?.checked)};
            }
            return {};
        }
        captureSettingsBaseline(tab){
            this.settingsBaseline??={};
            if(tab){this.settingsBaseline[tab]=JSON.parse(JSON.stringify(this.settingsValues(tab)));return;}
            for(const name of ['general','retention','diagnostics'])this.settingsBaseline[name]=JSON.parse(JSON.stringify(this.settingsValues(name)));
        }
        settingsDirty(tab=this.currentSettingsTab()){
            const base=this.settingsBaseline?.[tab];if(!base)return false;
            return JSON.stringify(base)!==JSON.stringify(this.settingsValues(tab));
        }
        confirmDiscardSettings(tab=this.currentSettingsTab()){
            if(!this.settingsDirty(tab))return true;
            if(typeof global.confirm!=='function')return true;
            return global.confirm(translateUI("Discard unsaved changes?"));
        }
        applySettingsValues(tab,values){
            if(!values)return;
            if(tab==='general'){
                if(this.$('ui-language'))this.$('ui-language').value=values.ui_language??'auto';
                if(this.$('update-checks'))this.$('update-checks').checked=Boolean(values.update_checks);
            }else if(tab==='retention'){
                this.applyRetentionSettings({retention_mode:values.retention_mode,retention_days:values.retention_days,default_keep_job:values.default_keep_job,default_keep_rollback:values.default_keep_rollback,default_remove_media:values.default_remove_media});
                this.renderSetupProgress();
            }else if(tab==='diagnostics'){
                if(this.$('log-level'))this.$('log-level').value=values.log_level||'normal';
                this.renderLogLevelOptions();
            }else if(tab==='storage'){
                if(this.$('setup-mode'))this.$('setup-mode').value=values.storage_mode==='external'?'external':'internal';
                if(this.$('setup-path'))this.$('setup-path').value=values.storage_mode==='external'?(values.storage_path||''):'';
                if(this.$('setup-encrypt'))this.$('setup-encrypt').checked=Boolean(values.encrypt_storage);
                if(this.$('setup-exposed'))this.$('setup-exposed').checked=false;
                if(this.setupCheck)this.setupCheck.direct=false;
                const settings=this.storageSetup?.settings||this.ownSettings?.settings||{};
                if(settings.setup_completed!==false)this.folderStatus(translateUI('Current folder: {0}',settings.storage_path||''),'ok');else this.folderStatus(translateUI('Not checked'));
                this.renderSetupProgress();
            }
        }
        resetSettingsTab(tab){
            const base=this.settingsBaseline?.[tab];if(!base)return;
            this.applySettingsValues(tab,base);
        }
        updateSettingsDirtyUI(){
            const active=this.currentSettingsTab();
            const dirty=active!=='danger'&&this.settingsDirty(active);
            const badge=this.$('settings-dirty');if(badge)badge.hidden=!dirty;
            if(dirty&&this.$('settings-saved'))this.$('settings-saved').hidden=true;
            for(const button of this.settingsTabs||[]){const name=button.dataset.settingsTab;const tabDirty=name!=='danger'&&this.settingsDirty(name);if(tabDirty)button.setAttribute('data-dirty','true');else button.removeAttribute?.('data-dirty');}
            this.renderSaveButton();
        }
        storageMigrationChanged(){return this.settingsDirty('storage');}
        renderSaveButton(){
            const button=this.$('setup-save');if(!button)return;
            const active=this.currentSettingsTab();
            if(active==='danger'){button.hidden=true;button.disabled=true;return;}
            const storageActive=active==='storage';
            const migrating=Boolean(this.setupPending&&this.setupPending.phase!=='probe');
            const completed=Boolean(this.storageSetup?.settings?.setup_completed);
            button.hidden=Boolean(storageActive&&migrating);
            let label='Save changes',disabled=true,blocked=false;
            if(storageActive){
                if(!completed)label='Complete setup';
                else if(this.storageMigrationChanged())label='Switch storage';
                blocked=Number(this.storageRequirementsBlocked||0)>0;
                disabled=Boolean(this.busy||!this.storageSetup||migrating||(completed&&!this.settingsDirty('storage')));
                if(button.classList?.toggle)button.classList.toggle('lb-apply--blocked',blocked);else if(blocked)button.classList?.add?.('lb-apply--blocked');else button.classList?.remove?.('lb-apply--blocked');
                button.setAttribute?.('aria-disabled',String(blocked||disabled));
            }else{
                disabled=Boolean(this.busy||!this.ownSettings||!this.settingsDirty(active));
                button.classList?.remove?.('lb-apply--blocked');
                button.setAttribute?.('aria-disabled',String(disabled));
            }
            const text=translateUI(label);if(button.textContent!==text)button.textContent=text;
            button.disabled=disabled;
        }
        showSavedStatus(message){
            const node=this.$('settings-saved');if(!node)return;
            node.textContent=message||translateUI("Settings saved");node.hidden=false;
            if(this.savedStatusTimer)global.clearTimeout(this.savedStatusTimer);
            this.savedStatusTimer=global.setTimeout(()=>{node.hidden=true;this.savedStatusTimer=null;},3000);
            this.savedStatusTimer?.unref?.();
        }
        effectiveRetentionMode(){
            const values=this.ownSettings?.settings||{};
            if(['minimal','immediate','extended'].includes(values.retention_mode))return values.retention_mode;
            if(truthySetting(values.zero_retention))return 'immediate';
            return (Number(values.retention_days)>1||Boolean(values.default_keep_job)||Boolean(values.default_keep_rollback))?'extended':'minimal';
        }
        retentionModeValue(){
            for(const mode of ['minimal','immediate','extended']){const radio=this.$('setup-retention-'+mode);if(radio?.checked)return mode;}
            const legacy=this.$('setup-retention-mode')?.value;if(['minimal','immediate','extended'].includes(legacy))return legacy;
            return 'minimal';
        }
        applyRetentionSettings(settings){
            if(!settings)return;
            const days=Number(settings.retention_days);const mode=['minimal','immediate','extended'].includes(settings.retention_mode)?settings.retention_mode:(truthySetting(settings.zero_retention)?'immediate':((Number.isFinite(days)&&days>1||settings.default_keep_job||settings.default_keep_rollback)?'extended':'minimal'));
            for(const name of ['minimal','immediate','extended']){const radio=this.$('setup-retention-'+name);if(radio)radio.checked=name===mode;}
            const legacy=this.$('setup-retention-mode');if(legacy)legacy.value=mode;
            for(const card of (this.doc.querySelectorAll?.('[data-retention-card]')||[])){const selected=card.dataset?.retentionCard===mode;card.classList?.toggle?.('lb-retention-card--selected',selected);}
            if(this.$('setup-days'))this.$('setup-days').value=String(Number.isInteger(days)&&days>=1&&days<=30?days:1);
            if(this.$('setup-keep-job'))this.$('setup-keep-job').checked=Boolean(settings.default_keep_job);
            if(this.$('setup-keep-rollback'))this.$('setup-keep-rollback').checked=Boolean(settings.default_keep_rollback);
            if(this.$('setup-remove-media'))this.$('setup-remove-media').checked=Boolean(settings.default_remove_media);
            if(this.$('setup-extended'))this.$('setup-extended').hidden=mode!=='extended';
        }
        applySettingsForm(settings){
            if(!settings)return;
            if(this.$('ui-language'))this.$('ui-language').value=settings.language||settings.ui_language||'auto';
            if(this.$('update-checks'))this.$('update-checks').checked=settings.update_checks!==false;
            this.applyRetentionSettings(settings);
            if(this.$('log-level'))this.$('log-level').value=settings.log_level||'normal';
            this.renderLogLevelOptions();
        }
        renderLogPolicy(level){
            const policies={off:translateUI("Logging is disabled."),normal:translateUI("Essential operations and errors. Only the current job log is cleared on completion; other job logs are preserved."),maximum:translateUI("Detailed stages, row values and plans, SQL operation types and traces. Only the current job log is cleared on completion."),progressive:translateUI("Maximum detail, accumulating records across jobs.")};
            const policy=this.$('log-policy');if(policy)policy.textContent=policies[level]||policies.normal;
            const warning=this.$('log-warning');if(warning)warning.hidden=level!=='progressive';
            const note=this.$('log-immediate-note');if(note)note.hidden=this.effectiveRetentionMode()!=='immediate';
        }
        renderLogLevelOptions(){
            const select=this.$('log-level');if(!select)return;
            const immediate=this.effectiveRetentionMode()==='immediate';
            const unavailable=translateUI("Available only with Minimal or Extended retention.");
            if(select.options)for(const option of select.options){
                if(option.value!=='maximum'&&option.value!=='progressive')continue;
                option.disabled=immediate;
                if(option.title!==undefined||immediate)option.title=immediate?unavailable:'';
            }
            if(immediate&&['maximum','progressive'].includes(select.value))select.value='normal';
            const note=this.$('log-immediate-note');if(note)note.hidden=!immediate;
            this.renderLogPolicy(select.value||'normal');
        }
        settingsFieldChanged(event){
            if(this.busy||!this.ownSettings)return;
            const target=event?.target,id=target?.id||'';
            const active=this.currentSettingsTab();
            if(active==='storage'){
                if(id==='lb-setup-mode'||id==='lb-setup-path'){
                    if(this.$('setup-exposed'))this.$('setup-exposed').checked=false;
                    if(this.setupCheck)this.setupCheck.direct=false;
                }
                this.folderStatus(translateUI('Not checked'));
            }
            this.settingsFeedback('');
            if(active==='storage'||active==='retention'){
                if(active==='retention'&&(id==='lb-setup-days'||target?.name==='retention_mode'))this.renderSetupProgress();
                else this.renderSetupProgress();
            }else if(active==='diagnostics'){
                this.renderLogLevelOptions();
            }
            this.updateSettingsDirtyUI();
        }
        async saveSettings(){
            if(this.busy)return false;
            const active=this.currentSettingsTab();
            if(active==='storage'){await this.saveStorageSetup();return true;}
            if(!this.ownSettings)return false;
            if(active==='general')return this.saveGeneralSettings();
            if(active==='retention')return this.saveRetentionSettings();
            if(active==='diagnostics')return this.saveDiagnosticsSettings();
            return false;
        }
        async saveGeneralSettings(){
            const values=this.settingsValues('general');
            const previous=this.ownSettings?.settings||{};
            await this.task(async()=>{
                const data=await this.api('savesettings',{settings:values});
                this.applySavedSettings(data);
                if(this.$('ui-language'))this.$('ui-language').value=data.settings.language||values.ui_language;
                if(this.$('update-checks'))this.$('update-checks').checked=data.settings.update_checks!==false;
                this.captureSettingsBaseline('general');
                this.settingsFeedback('');
                const languageChanged=(previous.language||'auto')!==(data.settings.language||'auto')||(values.ui_language!==(previous.language||'auto'));
                if(languageChanged){this.reloadForLanguage();return;}
                const wasChecks=previous.update_checks!==false,nowChecks=data.settings.update_checks!==false;
                if(wasChecks!==nowChecks){
                    this.updateAlertDismissed=false;this.updateCheckToken=(this.updateCheckToken||0)+1;
                    if(nowChecks){if(typeof this.checkUpdates==='function')void this.checkUpdates();}
                    else if(this.$('version'))this.ignoredUpdateBadge();
                }
                this.showSavedStatus();
            },'settings');
            if(this.ownSettings&&!this.settingsDirty('general'))this.updateSettingsDirtyUI();
            return true;
        }
        reloadForLanguage(){
            try{
                const state=this.job?{id:this.job.id,revision:this.job.revision,draft:this.job.settings_editable?this.settings():null,dirty:Boolean(this.dirty),tab:this.activeTab,filter:this.resultFilter}:null;
                if(state&&global.sessionStorage)global.sessionStorage.setItem('listingbridge.languageResume',JSON.stringify(state));
            }catch(error){if(this.dirty)throw error;}
            if(!global.location)return;
            if(typeof global.location.assign==='function'){const url=new URL(global.location.href);if(this.job)url.searchParams.set('rw_job',this.job.id);global.location.assign(url.href);}
            else if(typeof global.location.reload==='function')global.location.reload();
        }
        async saveRetentionSettings(){
            const values=this.settingsValues('retention');
            if(!['minimal','immediate','extended'].includes(values.retention_mode)){this.settingsFeedback(translateUI("Invalid retention mode."),true,'setup-retention-minimal');return false;}
            let days=values.retention_days;
            const validDays=Number.isInteger(days)&&days>=1&&days<=30;
            if(values.retention_mode==='extended'&&!validDays){this.settingsFeedback(translateUI("Retention days must be a whole number from 1 to 30."),true,'setup-days');return false;}
            if(!validDays)days=Number(this.settingsBaseline?.retention?.retention_days)||Number(this.ownSettings?.settings?.retention_days)||1;
            const payload={retention_mode:values.retention_mode,retention_days:days,default_keep_job:values.default_keep_job,default_keep_rollback:values.default_keep_rollback,default_remove_media:values.default_remove_media};
            let saved=true;
            await this.task(async()=>{
                const data=await this.api('savesettings',{settings:payload});
                this.applySavedSettings(data);
                this.applyRetentionSettings(data.settings);
                if(this.$('log-level'))this.$('log-level').value=data.settings.log_level||'normal';
                this.settingsFeedback('');
                this.captureSettingsBaseline('retention');this.captureSettingsBaseline('diagnostics');
                this.renderLogLevelOptions();
                this.renderStorageCurrent();this.renderStoragePreview();
                this.updateSettingsDirtyUI();
                this.showSavedStatus();
            },'settings');
            if(this.operationFailed)saved=false;
            return saved;
        }
        async saveDiagnosticsSettings(){
            const level=this.$('log-level')?.value||'normal';
            if(this.effectiveRetentionMode()==='immediate'&&['maximum','progressive'].includes(level)){this.settingsFeedback(translateUI("No retention allows only Off or Normal logging."),true,'log-level');return false;}
            await this.task(async()=>{
                const data=await this.api('savesettings',{settings:{log_level:level}});
                this.applySavedSettings(data);
                if(this.$('log-level'))this.$('log-level').value=data.settings.log_level||level;
                this.captureSettingsBaseline('diagnostics');
                this.settingsFeedback('');
                this.renderLogLevelOptions();
                this.updateSettingsDirtyUI();
                this.showSavedStatus();
            },'settings');
            return true;
        }
        applySavedSettings(data){
            if(!data?.settings)return;
            this.ownSettings=this.ownSettings||{};
            this.ownSettings.settings=data.settings;
            if(data.log)this.ownSettings.log=data.log;
            if(this.storageSetup)this.storageSetup.settings=data.settings;
        }
        closeOwnSettings(){
            if(this.storageSetupRequired()){
                if(this.currentSettingsTab()!=='storage'){const tab=this.doc.querySelector?.('[data-settings-tab="storage"]');if(tab&&this.selectSettingsTab)this.selectSettingsTab(tab);else if(this.activeSettingsTab==='storage')this.renderSetupProgress();}
                const notice=this.$('setup-required');if(notice){notice.hidden=false;notice.focus?.();notice.scrollIntoView?.({block:'nearest'});}
                return false;
            }
            if(this.busy)return false;
            const active=this.currentSettingsTab();
            if(!this.confirmDiscardSettings(active))return false;
            if(this.settingsDirty(active))this.resetSettingsTab(active);
            this.$('settings-dialog').close();
            const target=this.settingsReturnFocus||this.$('open-settings');
            this.settingsReturnFocus=null;
            target?.focus?.();
            return true;
        }
        settingsFeedback(message,error=false,focusId=''){
            const node=this.$('settings-feedback');if(!node)return;
            if(node.textContent!==String(message??''))node.textContent=String(message??'');
            node.hidden=!message;
            if(node.dataset)node.dataset.error=String(Boolean(error));
            if(node.setAttribute)node.setAttribute('role',error?'alert':'status');
            const clear=id=>{const field=this.$(id);if(!field?.removeAttribute)return;if(field.getAttribute?.('aria-invalid')==='true')field.removeAttribute('aria-invalid');};
            for(const id of ['setup-days','setup-path','setup-mode','log-level','ui-language','setup-retention-minimal'])clear(id);
            if(message&&error){
                if(focusId){const field=this.$(focusId);if(field){field.setAttribute?.('aria-invalid','true');field.focus?.();}}
                else if(node.focus)node.focus();
            }
        }
        async openOwnSettings(tabName=''){
            if(this.busy)return;
            const requested=tabName?(tabName==='storage_setup'?'storage':tabName):'general';
            this.activeSettingsTab=requested;this.settingsBaseline={};this.storageSavedInPlace=false;
            const dialog=this.$('settings-dialog');if(!dialog)return;
            let tab=null;
            if(tabName){
                const lookup=tabName==='storage_setup'?'[data-settings-tab="storage"],[data-settings-tab="storage_setup"]':'[data-settings-tab="'+tabName+'"]';
                tab=this.doc.querySelector?.(lookup)||null;
            }
            const activeElement=this.doc.activeElement;
            this.settingsReturnFocus=(activeElement&&activeElement!==this.doc.body?activeElement:null)||this.$('open-settings')||null;
            if(tab)dialog.classList?.add('lb-settings--booting');
            dialog.showModal();
            const existing=this.settingsBaseline;
            this.settingsFeedback('');
            try{
                await this.task(async()=>{
                    const data=await this.api('getsettings');this.ownSettings=data;this.purgeState=data.purge;
                    try{data.storage=(await this.api('storageinfo')).storage;}catch(error){this.settingsFeedback(error.message,true);}
                    this.applySettingsForm(data.settings);
                    this.captureSettingsBaseline();
                    this.renderOwnSettings();if(data.storage)this.renderStorage(data.storage);
                },'settings');
                if(tab&&this.selectSettingsTab){this.selectSettingsTab(tab);if(this.storageLoading)await this.storageLoading;}
                else this.updateSettingsDirtyUI();
            }finally{
                dialog.classList?.remove('lb-settings--booting');
                if(tab&&!this.operationFailed)tab.focus?.();
                const required=this.$('setup-required');if(required&&!required.hidden&&!this.operationFailed)required.focus?.();
            }
        }
        storageOptions(){
            const saved=this.storageSetup?.settings||this.ownSettings?.settings||{};
            const mode=this.$('setup-mode')?.value==='external'?'external':'internal';
            const retentionMode=['minimal','immediate','extended'].includes(saved.retention_mode)?saved.retention_mode:(truthySetting(saved.zero_retention)?'immediate':((Number(saved.retention_days)>1||Boolean(saved.default_keep_job)||Boolean(saved.default_keep_rollback))?'extended':'minimal'));
            const days=Number(saved.retention_days);
            return {mode,path:this.$('setup-path')?.value||'',encrypt:Boolean(this.$('setup-encrypt')?.checked),retention_mode:retentionMode,days:Number.isInteger(days)&&days>=1&&days<=30?days:1,keep_job:Boolean(saved.default_keep_job),keep_rollback:Boolean(saved.default_keep_rollback),remove_media:Boolean(saved.default_remove_media)};
        }
        storageChoiceSignature(){const options=this.storageOptions();return JSON.stringify([options.mode,options.path,options.encrypt,this.$('setup-exposed')?.checked]);}
        storageRequirements(){
            const missing=!this.$('setup-mode')?.value;
            const exposed=this.setupCheck?.direct&&this.$('setup-encrypt')?.checked&&!this.$('setup-exposed')?.checked;
            return [{block:'req-location',control:'setup-mode',active:missing,pending:missing},
                {block:'req-exposure',control:'setup-exposed',active:Boolean(exposed),pending:true}];
        }
        folderStatus(message,state=''){
            const node=this.$('setup-diagnostics');if(!node)return;
            node.textContent=message;
            if(node.dataset)node.dataset.state=state;
        }
        requiredSettingLabels(){return this.config.requiredLabels||translationOptions.requiredLabels||{};}
        renderStorageCurrent(){
            const settings=this.storageSetup?.settings||this.ownSettings?.settings||{};
            const completed=settings.setup_completed!==false;
            const mode=settings.storage_mode==='external'?'external':'internal';
            const encrypted=Boolean(settings.encrypt_storage);
            const state=this.$('storage-current-state');
            if(state)state.textContent=completed?(encrypted?translateUI("Configured · encrypted"):translateUI("Configured · not encrypted")):translateUI("Setup not completed");
            const path=this.$('storage-current-path');
            if(path)path.textContent=completed&&mode==='external'?(settings.storage_path||'-'):translateUI("Inside the site vault");
            const protection=this.$('storage-current-protection');
            if(protection)protection.textContent=translateUI("Encryption: {0}",encrypted?translateUI("On"):translateUI("Off"));
            const card=this.$('storage-current');if(card?.dataset){card.dataset.state=completed?'configured':'setup';card.dataset.mode=mode;}
        }
        storageLocationLabel(mode,path,encrypted){
            const location=mode==='external'?(path||translateUI("Outside the site")):translateUI("Inside the site vault");
            return location+' · '+(encrypted?translateUI("Encrypted"):translateUI("Not encrypted"));
        }
        renderStoragePreview(){
            const node=this.$('storage-preview');if(!node)return;
            const dirty=this.settingsDirty('storage');node.hidden=!dirty;if(!dirty){node.textContent='';return;}
            const settings=this.storageSetup?.settings||this.ownSettings?.settings||{};
            const completed=settings.setup_completed!==false;
            const values=this.settingsValues('storage');
            if(!completed){node.textContent=translateUI("First-time setup will create and verify the selected storage.");return;}
            const from=this.storageLocationLabel(settings.storage_mode==='external'?'external':'internal',settings.storage_path||'',Boolean(settings.encrypt_storage));
            const to=this.storageLocationLabel(values.storage_mode,values.storage_path,values.encrypt_storage);
            node.textContent=translateUI("Storage will switch from {0} to {1}. Files are copied and verified before cleanup.",from,to);
        }
        renderStorageRequirements(){
            const labels=this.requiredSettingLabels(),requirements=this.storageRequirements();let count=0;
            for(const item of requirements){
                const block=this.$(item.block);if(!block)continue;
                const pending=item.active&&item.pending;if(pending)count++;
                block.classList?.toggle?.('lb-req--pending',pending);block.classList?.remove?.('lb-req--done');
                if(!pending)block.classList?.remove?.('lb-req--pulse');
                if(item.block==='req-exposure')block.hidden=!(this.setupCheck?.direct&&this.$('setup-encrypt')?.checked);
                const badge=block.querySelector?.('.lb-req__badge');
                if(badge){badge.hidden=!item.active;badge.textContent=pending?(labels?.required||translateUI('Required')):'';}
                this.$(item.control)?.setAttribute?.('aria-invalid',String(pending));
            }
            this.storageRequirementsBlocked=count;
            this.renderSaveButton();
            return requirements.filter(item=>item.active&&item.pending);
        }
        pulseStorageRequirements(){this.renderStorageRequirements();for(const item of this.storageRequirements().filter(item=>item.active&&item.pending)){const block=this.$(item.block);if(!block?.classList)continue;block.classList.remove('lb-req--pulse');void block.offsetWidth;block.classList.add('lb-req--pulse');}}
        blockStorageApply(){const pending=this.renderStorageRequirements();if(!pending.length)return false;for(const item of pending){const block=this.$(item.block);if(!block?.classList)continue;block.classList.remove('lb-shake','lb-req--pulse');void block.offsetWidth;block.classList.add('lb-shake');block.addEventListener?.('animationend',()=>block.classList.remove('lb-shake'),{once:true});}this.$(pending[0].control)?.focus?.();return true;}
        async prepareStorageProtection(){
            if(this.setupPending){if(this.setupPending.phase==='cleanup')throw new Error(translateUI('The verified storage switch is committed. Resume cleanup to finish; stopping now is unavailable.'));await this.api('storagestop',{setup_token:this.setupPending.token});this.setupPending=null;}
            this.settingsFeedback('');
            this.folderStatus(translateUI('Checking folder.'));
            const options=this.storageOptions();this.setupCheck={signature:this.storageChoiceSignature(),options:JSON.stringify(options),valid:false,direct:false};this.setupPending=(await this.api('storagebegin',{options})).setup;this.storageSavedInPlace=Boolean(this.setupPending?.unchanged);
            if(this.setupPending?.settings)this.applySavedSettings({settings:this.setupPending.settings});
            if(this.setupPending?.path)this.folderStatus(translateUI('Folder available: {0}',this.setupPending.path),'ok');
            this.renderSetupProgress();
            if(this.setupPending?.phase==='probe')await this.checkStorageProbe(this.setupPending);
            if(this.setupCheck)this.setupCheck.valid=true;
            this.renderStorageRequirements();
        }
        async loadStorageSetup(refresh=false){
            if(this.storageSetup&&!refresh){this.renderSetupProgress();return;}
            const load=async()=>{
                const data=await this.api('storageprobe');this.storageSetup=data.setup;this.setupPending=data.setup.pending;
                const settings=data.setup.settings||{};
                const mode=this.setupPending?((this.setupPending.mode||settings.storage_mode)==='external'?'external':'internal'):(settings.storage_mode==='external'?'external':'internal');
                if(this.$('setup-mode'))this.$('setup-mode').value=mode;
                if(this.$('setup-path'))this.$('setup-path').value=(this.setupPending?this.setupPending.path:settings.storage_path)||'';
                if(this.setupPending){
                    this.folderStatus(this.setupPending.path||'');
                }else if(settings.setup_completed){
                    this.folderStatus(this.showStorageSuccess?translateUI('Settings saved. Using folder: {0}',settings.storage_path||''):translateUI('Current folder: {0}',settings.storage_path||''),'ok');
                    if(this.showStorageSuccess){
                        this.showStorageSuccess=false;
                        const toast=this.$('setup-toast');
                        if(toast){toast.textContent=translateUI('Settings saved');toast.hidden=false;global.setTimeout(()=>toast.hidden=true,3000);}
                    }
                }else this.folderStatus(translateUI('Not checked'));
                if(this.$('setup-path'))this.$('setup-path').placeholder=data.setup.external?.path||'';
                if(this.$('setup-encrypt')){this.$('setup-encrypt').checked=Boolean(settings.encrypt_storage);this.$('setup-encrypt').disabled=this.storageSetup?.encryption===false;}
                this.applyRetentionSettings(settings);
                if(this.setupPending){
                    if(this.$('setup-mode'))this.$('setup-mode').value=this.setupPending.mode==='external'?'external':'internal';
                    if(this.$('setup-path'))this.$('setup-path').value=this.setupPending.mode==='external'?(this.setupPending.path||''):'';
                }
                this.setupCheck=null;
                this.captureSettingsBaseline('storage');
                this.renderSetupProgress();
                this.updateSettingsDirtyUI();
            };
            if(this.busy)await load();else await this.task(load,'settings');
        }
        renderSetupProgress(){
            const state=this.setupPending;
            const external=this.$('setup-mode')?.value==='external';
            const migrating=Boolean(state&&state.phase!=='probe');
            const locked=this.busy||migrating;
            const retention=this.retentionModeValue();
            if(this.$('setup-path-field'))this.$('setup-path-field').hidden=!external;
            if(this.$('setup-resume'))this.$('setup-resume').hidden=!migrating||this.busy;
            if(this.$('setup-stop')){this.$('setup-stop').hidden=!state;this.$('setup-stop').disabled=state?.phase==='cleanup'||this.busy;}
            if(this.$('setup-pause'))this.$('setup-pause').hidden=!(migrating&&this.busy&&this.operation==='storage_setup');
            const encryptDisabled=locked||this.storageSetup?.encryption===false;
            for(const [id,disabled] of [['setup-mode',locked],['setup-encrypt',encryptDisabled],['setup-exposed',locked],['setup-remove-media',locked||!this.storageSetup]]){
                const node=this.$(id);if(node)node.disabled=disabled;
            }
            for(const mode of ['minimal','immediate','extended']){const radio=this.$('setup-retention-'+mode);if(radio)radio.disabled=locked||!this.storageSetup;}
            if(this.$('setup-path'))this.$('setup-path').disabled=locked||!external;
            for(const id of ['setup-days','setup-keep-job','setup-keep-rollback']){const node=this.$(id);if(node)node.disabled=locked||!this.storageSetup||retention!=='extended';}
            if(this.$('setup-extended'))this.$('setup-extended').hidden=retention!=='extended';
            for(const card of (this.doc.querySelectorAll?.('[data-retention-card]')||[]))card.classList?.toggle?.('lb-retention-card--selected',card.dataset?.retentionCard===retention);
            for(const node of (this.doc.querySelectorAll?.('[data-retention-hint]')||[]))if(node.hidden!==undefined)node.hidden=node.dataset?.retentionHint!==retention;
            const progress=this.$('setup-progress');
            if(progress){
                if(!state)progress.textContent='';
                else if(state.phase==='probe')progress.textContent=this.busy?translateUI('Checking protection.'):'';
                else if(state.phase==='cleanup')progress.textContent=translateUI('Cleaning up: {0} of {1}',state.done||0,state.total||0);
                else if(state.phase==='complete')progress.textContent=translateUI('Saving.');
                else progress.textContent=translateUI('Moving files: {0} of {1}',state.done||0,state.total||0);
            }
            this.renderStorageCurrent();this.renderStoragePreview();this.renderStorageRequirements();
        }
        async checkStorageProbe(state){
            this.renderSetupProgress();let status=0,readable=true;
            try{const response=await global.fetch(state.url,{cache:'no-store',credentials:'omit',redirect:'error'});status=response.status;readable=response.ok&&(await response.text()).includes(state.marker);}catch{}
            if(this.setupCheck)this.setupCheck.direct=!(status===403||status===404)||readable;
            this.renderStorageRequirements();
            const data=await this.api('storageconfirm',{setup_token:state.token,http_status:status,readable:readable?1:0,acknowledge:this.$('setup-exposed')?.checked?1:0});
            this.setupPending=data.setup;this.renderSetupProgress();
        }
        async advanceStorageSetup(){
            this.setupPaused=false;if(this.setupPending?.phase==='probe')await this.checkStorageProbe(this.setupPending);
            while(this.setupPending&&this.setupPending.phase!=='complete'&&!this.setupPaused){this.setupPending=(await this.api('storagebatch',{setup_token:this.setupPending.token})).setup;this.renderSetupProgress();}
            if(this.setupPending?.phase==='complete'&&this.storageSavedInPlace){this.setupPending=null;return;}
            if(this.setupPending?.phase==='complete'){
                this.setupPending=null;
                try{global.sessionStorage.setItem('lb-saved:'+global.location.pathname,'1');}catch{}
                global.location.reload();
            }
        }
        async saveStorageSetup(){
            if(this.blockStorageApply())return false;
            this.storageSavedInPlace=false;
            await this.task(async()=>{await this.prepareStorageProtection();await this.advanceStorageSetup();},'storage_setup');
            this.renderSetupProgress();
            if(this.storageSavedInPlace){
                this.storageSavedInPlace=false;this.showStorageSuccess=true;
                await this.task(async()=>{
                    const data=await this.api('getsettings');
                    if(data.settings)this.applySavedSettings(data);
                    if(data.purge!==undefined)this.purgeState=data.purge;
                    if(this.$('log-level'))this.$('log-level').value=data.settings?.log_level||'normal';
                    if(this.$('ui-language')&&data.settings)this.$('ui-language').value=data.settings.language||data.settings.ui_language||'auto';
                    if(this.$('update-checks')&&data.settings)this.$('update-checks').checked=data.settings.update_checks!==false;
                    this.captureSettingsBaseline('general');this.captureSettingsBaseline('retention');this.captureSettingsBaseline('diagnostics');
                    this.renderLogLevelOptions();this.renderOwnSettings();
                    await this.loadStorageSetup(true);
                    this.showSavedStatus(translateUI("Storage settings saved"));
                },'settings');
                this.updateSettingsDirtyUI();
            }
            return true;
        }
        async resumeStorageSetup(){this.settingsFeedback('');this.folderStatus(this.setupPending?.path||'');await this.task(()=>this.advanceStorageSetup(),'storage_setup');this.renderSetupProgress();}
        async stopStorageSetup(){await this.task(async()=>{await this.api('storagestop',{setup_token:this.setupPending.token});this.setupPending=null;this.setupCheck=null;this.settingsFeedback('');this.folderStatus(translateUI('Not checked'));this.renderSetupProgress();},'settings');}
        renderOwnSettings(){
            const dialog=this.$('settings-dialog');if(!dialog?.showModal)return;
            const setDisabled=(id,disabled)=>{const node=this.$(id);if(node)node.disabled=disabled;};
            setDisabled('open-settings',this.busy);setDisabled('settings-close',this.busy);
            if(this.$('setup-required'))this.$('setup-required').hidden=!this.storageSetupRequired();
            for(const id of ['log-level','debug-download','debug-reset','storage-refresh','storage-clean','update-checks'])setDisabled(id,this.busy||!this.ownSettings);
            setDisabled('ui-language',this.busy);
            if(this.$('debug-size'))this.$('debug-size').textContent=this.ownSettings?translateUI("Log size: {0} KB",Math.ceil((this.ownSettings.log?.bytes||0)/1024)):'';
            const level=this.ownSettings?.settings?.log_level||this.$('log-level')?.value||'normal';
            if(this.$('log-level')&&!this.busy)this.$('log-level').value=level;
            this.renderLogLevelOptions();
            if(this.$('storage-pause'))this.$('storage-pause').hidden=!(this.busy&&this.operation==='storage');
            const state=this.purgeState,preview=state?.phase==='preview',active=state?.phase==='running',recovery=state?.phase==='recovery';
            if(this.$('purge-preview'))this.$('purge-preview').disabled=this.busy||active;
            if(this.$('purge-confirm'))this.$('purge-confirm').hidden=!preview;
            for(const id of ['purge-phrase','purge-ack'])setDisabled(id,this.busy);
            if(this.$('purge-start'))this.$('purge-start').hidden=!preview&&!active;
            if(this.$('purge-start'))this.$('purge-start').disabled=this.busy||!state||(preview&&(this.$('purge-phrase')?.value!=='DELETE ALL JREVIEWS'||!this.$('purge-ack')?.checked))||(active&&this.ownSettings?.actor!==state.actor);
            if(this.$('purge-start'))this.$('purge-start').textContent=active?translateUI("Resume deletion"):translateUI("Permanently delete listed data");
            if(this.$('purge-pause')){this.$('purge-pause').hidden=!(this.busy&&this.operation==='purge');this.$('purge-pause').disabled=Boolean(this.purgeStop);}
            if(this.$('purge-stop')){this.$('purge-stop').hidden=!active&&!recovery;this.$('purge-stop').disabled=this.busy;}
            const counts=state?.counts;
            if(this.$('purge-summary'))this.$('purge-summary').textContent=counts?translateUI("Listings: {0} · Reviews: {1} · Media: {2} · Import jobs: {3}",counts.listings,counts.reviews,counts.media,counts.jobs):'';
            const total=(counts?.listings||0)+(counts?.jobs||0),done=(state?.done||0)+(state?.jobs_done||0),percent=total?Math.min(100,Math.floor(done/total*100)):100;
            const bar=this.$('purge-progress');
            if(bar){
                bar.hidden=!state||preview;bar.setAttribute('aria-valuemin','0');bar.setAttribute('aria-valuemax','100');bar.setAttribute('aria-valuenow',String(percent));if(bar.style?.setProperty)bar.style.setProperty('--lb-pct',percent+'%');else if(bar.style)bar.style['--lb-pct']=percent+'%';
                bar.setAttribute('aria-valuetext',percent+'%');
            }
            const fill=this.$('purge-fill');if(fill?.style)fill.style.width=percent+'%';
            if(this.$('purge-stats'))this.$('purge-stats').hidden=!state||preview;
            if(this.$('purge-percent'))this.$('purge-percent').textContent=percent+'%';
            if(this.$('purge-eta'))this.$('purge-eta').textContent=this.remainingTime('purge:'+state?.token,done,total,active&&this.busy&&this.operation==='purge'&&!this.purgeStop);
            let result=state&&!preview?translateUI("Listings deleted: {0} / {1}. Jobs cleared: {2} / {3}.",state.done||0,counts?.listings||0,state.jobs_done||0,counts?.jobs||0):'';
            if(state?.phase==='complete')result+=' '+translateUI("Cleanup complete.");
            if(state?.phase==='stopped')result+=' '+translateUI("Cleanup stopped. Deleted data has not been restored.");
            if(state?.error)result+=' '+state.error;
            if(this.$('purge-result'))this.$('purge-result').textContent=result;
            this.renderStorageCurrent();this.renderStoragePreview();
            if(this.storageSetup){this.renderSetupProgress();}
            else{this.renderSaveButton();}
            this.updateSettingsDirtyUI();
        }
        async setLogLevel(){
            const level=this.$('log-level').value;
            await this.task(async()=>{const data=await this.api('setloglevel',{level});this.ownSettings={...this.ownSettings,...data};if(this.storage){const old=this.storage.groups.logs.bytes;this.storage.groups.logs.bytes=data.log.bytes;this.storage.total_bytes+=data.log.bytes-old;this.renderStorage(this.storage);}this.settingsFeedback(translateUI("Logging level saved."));},'settings');
            this.$('log-level').value=this.ownSettings?.settings.log_level||'normal';this.renderOwnSettings();
        }
        async resetDebugLog(){await this.task(async()=>{const data=await this.api('resetdebug');this.ownSettings.log=data.log;if(this.storage){const old=this.storage.groups.logs.bytes;this.storage.groups.logs.bytes=data.log.bytes;this.storage.total_bytes+=data.log.bytes-old;this.renderStorage(this.storage);}this.settingsFeedback(translateUI("Log reset."));},'settings');}
        downloadLog(){
            const form=this.doc.createElement('form');form.method='POST';form.action=this.config.url;form.target='_blank';
            for(const [name,value] of Object.entries({[this.config.token]:'1',op:'downloaddebug'})){const input=this.doc.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);}this.doc.body.append(form);form.submit();form.remove();
        }
        formatBytes(value){const bytes=Math.max(0,Number(value)||0),units=['B','KB','MB','GB'];let n=bytes,i=0;while(n>=1024&&i<3){n/=1024;i++;}return n.toFixed(i?1:0)+' '+units[i];}
        renderStorage(storage){
            if(!storage)return;this.storage=storage;const root=this.$('storage-summary');if(!root?.replaceChildren)return;root.replaceChildren();
            const names={sources:translateUI("Source files"),temporary:translateUI("Temporary files"),logs:translateUI("Logs"),state:translateUI("Recovery state"),images:translateUI("Importer images"),database:translateUI("Import job data")};
            for(const [key,data] of Object.entries(storage.groups)){const item=this.text('div','','lb-storage-item');item.append(this.text('span',names[key]||key),this.text('strong',this.formatBytes(data.bytes)),this.text('small',translateUI(key==='database'?"Service records: {0}":"Files: {0}",data.count)));root.append(item);}
            if(storage.database){const details=this.doc.createElement('details');details.className='lb-storage-database';details.append(this.text('summary',translateUI("What is stored in the database")));const labels={jobs:translateUI("Jobs"),rows:translateUI("Source rows and snapshots"),keys:translateUI("Deduplication keys"),profiles:translateUI("Profiles")};for(const [key,part] of Object.entries(storage.database))details.append(this.text('p',(labels[key]||key)+': '+part.count+' · '+this.formatBytes(part.bytes),'lb-help'));root.append(details);}
            if(storage.scheduled_cleanup){const task=storage.scheduled_cleanup;root.append(this.text('p',translateUI("Scheduled cleanup: {0}. Next due: {1}.",Number(task.state)===1&&task.plugin_enabled?translateUI("Enabled"):translateUI("Disabled"),task.next_execution?task.next_execution+' UTC':'—'),'lb-help'));const link=this.text('a',translateUI("Open Joomla Scheduled Tasks"),'lb-inline-action');link.href='index.php?option=com_scheduler&view=tasks';root.append(link);}
            const total=this.text('p',translateUI("Total inventoried: {0}",this.formatBytes(storage.total_bytes)),'lb-help');root.append(total);
            if(storage.database_allocated_bytes!==null&&storage.database_allocated_bytes!==undefined)root.append(this.text('p',translateUI("Database tables and indexes, approximate: {0}",this.formatBytes(storage.database_allocated_bytes)),'lb-help'));
            if(storage.storage_path)root.append(this.text('p',translateUI("Private storage: {0}",storage.storage_path),'lb-help lb-storage-path'));
            if(storage.incomplete)root.append(this.text('p',translateUI("Image inventory is partial: the scan limit was reached."),'lb-help'));
        }
        async refreshStorage(){await this.task(async()=>{const data=await this.api('storageinfo');this.renderStorage(data.storage);},'settings');}
        async cleanStorage(){
            const mode=this.$('storage-mode').value;if(mode!=='garbage'&&!window.confirm(this.$('storage-confirm-text').textContent))return;
            this.storageStop=false;await this.task(async()=>{let data,totals={files:0,rows:0,jobs:0,bytes:0};
                do{data=await this.api('maintenance',{mode,confirmed:mode!=='garbage'?1:0});for(const key of Object.keys(totals))totals[key]+=data.maintenance[key]||0;if(data.maintenance.errors?.length)throw Error(data.maintenance.errors.join(' '));this.$('storage-result').textContent=translateUI("Files removed: {0}; rows: {1}; jobs: {2}; file space freed: {3}.",totals.files,totals.rows,totals.jobs,this.formatBytes(totals.bytes));}while(data.maintenance.more&&!this.storageStop);
                if(mode!=='garbage'&&!data.maintenance.more){
                    this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();
                    if(mode==='all'&&this.ownSettings)this.ownSettings.log={bytes:0};
                }
                this.maintenanceDone=true;await this.loadCatalog();
                this.renderStorage((await this.api('storageinfo')).storage);
            },'storage');
        }
        async previewPurge(){await this.task(async()=>{this.settingsFeedback('');const data=await this.api('purgepreview');this.purgeState=data.purge;this.$('purge-phrase').value='';this.$('purge-ack').checked=false;this.renderOwnSettings();},'settings');}
        async runPurge(){
            if(this.busy||!this.purgeState)return;this.purgeStop=false;
            await this.task(async()=>{
                this.settingsFeedback('');
                if(this.purgeState.phase==='preview'){const data=await this.api('purgebegin',{purge_token:this.purgeState.token,confirmation:this.$('purge-phrase').value,acknowledge:this.$('purge-ack').checked});this.purgeState=data.purge;this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();}
                this.renderOwnSettings();
                while(this.purgeState.phase==='running'&&!this.purgeStop){const data=await this.api('purgebatch',{purge_token:this.purgeState.token});this.purgeState=data.purge;this.renderOwnSettings();if(this.purgeState.error)throw new Error(this.purgeState.error);}
                if(this.purgeState.phase==='complete'){this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();await this.loadCatalog();this.settingsFeedback(translateUI("Cleanup complete."));}
            },'purge');
        }
        async stopPurge(){
            if(!this.purgeState||this.busy)return;
            if(!global.confirm(translateUI("Stop cleanup and unlock imports? Deleted data will not be restored. Import jobs will remain unavailable.")))return;
            await this.task(async()=>{const data=await this.api('purgestop',{purge_token:this.purgeState.token});this.purgeState=data.purge;this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();await this.loadCatalog();},'settings');
        }
        async setUpdateChecks(enabled){await this.task(async()=>{const data=await this.api('setupdatechecks',{enabled:enabled?1:0});this.ownSettings={...this.ownSettings,...data};enabled=data.settings.update_checks;this.$('update-checks').checked=enabled;this.updateAlertDismissed=false;this.updateCheckToken=(this.updateCheckToken||0)+1;if(enabled)await this.checkUpdates();else this.ignoredUpdateBadge();},'settings');}
        ignoredUpdateBadge(){const badge=this.$('version'),base=badge.dataset.versionLabel||(badge.dataset.versionLabel=badge.textContent.trim());badge.className='lb-version lb-version-ignored';badge.textContent=base;badge.title=translateUI("Automatic update checks are disabled. Re-enable them in Settings.");badge.setAttribute('aria-label',base+' · '+badge.title);this.$('update-notice').hidden=true;}
        async checkUpdates(){
            const badge=this.$('version');if(!badge)return;const sequence=this.updateCheckToken=(this.updateCheckToken||0)+1;
            const base=badge.dataset.versionLabel||(badge.dataset.versionLabel=badge.textContent.trim());
            const labels=this.config.updateLabels||{};const notice=this.$('update-notice'),message=this.$('update-message');
            badge.className='lb-version lb-version-checking';badge.title=[labels.checking,labels.open].filter(Boolean).join(' · ');badge.setAttribute('aria-label',base+' · '+badge.title);notice.hidden=true;
            let result;const controller=new AbortController();const timer=global.setTimeout(()=>controller.abort(),15000);
            try{result=await this.api('updatestatus',{},null,controller.signal);if(!['current','update','error','ignored'].includes(result?.state)||result.installed!==this.config.installedVersion)throw new Error(translateUI('Invalid update status'));if(result.state==='update'&&!/^\d+\.\d+\.\d+$/.test(result.latest))throw new Error(translateUI('Invalid release version'));}
            catch{result={state:'error'};}
            finally{global.clearTimeout(timer);}
            if(sequence!==this.updateCheckToken)return;if(result.state==='ignored'){this.ignoredUpdateBadge();return;}
            badge.className='lb-version lb-version-'+result.state;
            const format=(text)=>String(text||'').replace('{0}',result.latest||'');
            const statusLabel=result.state==='current'?labels.current:result.state==='update'?format(labels.available):labels.error;
            badge.title=[statusLabel,labels.open].filter(Boolean).join(' · ');
            badge.textContent=base+(result.state==='current'?'':' · '+statusLabel);badge.setAttribute('aria-label',base+' · '+badge.title);
            notice.className='lb-update-notice lb-update-'+result.state;
            message.textContent=result.state==='error'?labels.errorMessage:'';
            notice.hidden=result.state!=='error'||Boolean(this.updateAlertDismissed);
        }
        async changeLanguage(){
            if(this.busy)return;
            const language=this.$('ui-language').value;
            await this.task(async()=>{
                const state=this.job?{id:this.job.id,revision:this.job.revision,draft:this.job.settings_editable?this.settings():null,dirty:Boolean(this.dirty),tab:this.activeTab,filter:this.resultFilter}:null;
                if(state){try{global.sessionStorage.setItem('listingbridge.languageResume',JSON.stringify(state));}catch{if(this.dirty)throw new Error(translateUI("Save your mapping by validating it before changing the language."));}}
                await this.api('setlanguage',{language});
                const url=new URL(global.location.href);if(this.job)url.searchParams.set('rw_job',this.job.id);global.location.assign(url.href);
            });
        }
        async restoreLanguageSession(){
            let saved=null;try{saved=JSON.parse(global.sessionStorage.getItem('listingbridge.languageResume')||'null');global.sessionStorage.removeItem('listingbridge.languageResume');}catch{}
            const id=saved?.id||this.config.resumeJob;if(!id)return;
            await this.task(async()=>{
                const data=await this.api('status',{job_id:id});const original=data.job.settings;
                const restoreDraft=Boolean(saved?.draft&&data.job.settings_editable&&Number(saved.revision)===Number(data.job.revision));if(restoreDraft)data.job.settings=saved.draft;
                this.accept(data,true);this.job.settings=original;await this.readOptionValues();this.dirty=Boolean(saved?.dirty&&restoreDraft);
                if(this.active('prepare')||this.job.transfer_pending)await this.prepareFile();
                if(this.$('category-from-file').checked&&this.$('category-column').value!=='')await this.readCategoryValues();
                this.selectTab(saved?.tab||(this.job.has_run?'run':'file'));this.resultFilter=saved?.filter||'all';if(this.resultFilter!=='all')this.accept(await this.api('status',{job_id:id,page:0}));
                const url=new URL(global.location.href);url.searchParams.delete('rw_job');global.history.replaceState(null,'',url.href);
            });
        }
        async loadCatalog(){let data;let passes=0;do{data=await this.api('catalog',{startup:!this.maintenanceDone});passes++;}while(!this.maintenanceDone&&data.maintenance?.more&&passes<10);this.maintenanceDone=!data.maintenance?.more;this.setCatalog(data);if(data.maintenance?.errors?.length)this.notify(data.maintenance.errors.join(' '),true);}
        setCatalog(data){
            if(!data||!Array.isArray(data.standard)||!data.standard.length||!data.standard.every(name=>typeof name==='string')||!Array.isArray(data.categories)||!Array.isArray(data.jobs)||!Array.isArray(data.profiles)||!data.fields||typeof data.fields!=='object'||!Object.values(data.fields).every(Array.isArray)){
                this.catalogReady=false;
                throw new Error(translateUI("The server returned an invalid field catalog. Reload the component page after updating it."));
            }
            this.catalog={...data,global_fields:Array.isArray(data.global_fields)?data.global_fields:[],category_errors:data.category_errors||{},category_warnings:data.category_warnings||{},warnings:Array.isArray(data.warnings)?data.warnings:[]};this.catalogReady=true;this.renderCatalog();if(this.job){this.capture();this.renderMapping(false);}
        }
        renderCatalog(){
            this.$('warnings').textContent=(this.catalog.warnings||[]).join('\n');this.$('warnings').hidden=!(this.catalog.warnings||[]).length;
            this.$('history').replaceChildren(this.option('',translateUI("Select a job")));
            for(const job of this.catalog.jobs)this.$('history').append(this.option(job.id,`${job.filename} · ${states[job.status]||job.status} · ${job.created}`));
            const current=this.$('category').value;this.$('category').replaceChildren(this.option('',translateUI("Select a category")));
            for(const category of this.catalog.categories){const error=this.catalog.category_errors?.[String(category.id)];const option=this.option(category.id,`${category.title} (#${category.id})${error?translateUI(" — listing type is not configured"):''}`);option.disabled=Boolean(error);this.$('category').append(option);}
            this.$('category').value=current;this.$('profile').replaceChildren(this.option('',translateUI("No profile")));
            for(const profile of this.catalog.profiles)this.$('profile').append(this.option(profile.id,profile.title));
            if(!this.job)this.$('owner').value=this.catalog.user_id;
            this.renderCleanup();
        }
        renderCleanup(){
            this.cleanupSelected??=new Set();const jobs=this.catalog.cleanup_jobs||this.catalog.jobs;const available=new Set(jobs.map(j=>j.id));this.cleanupSelected=new Set([...this.cleanupSelected].filter(id=>available.has(id)));const list=this.$('cleanup-jobs');list.replaceChildren();
            for(const job of jobs){const row=this.text('div','','lb-cleanup-row'),label=this.text('label','','lb-checkbox'),checkbox=this.doc.createElement('input');checkbox.type='checkbox';checkbox.checked=this.cleanupSelected.has(job.id);checkbox.disabled=this.busy;checkbox.addEventListener('change',()=>{checkbox.checked?this.cleanupSelected.add(job.id):this.cleanupSelected.delete(job.id);this.renderCleanup();});label.append(checkbox,this.doc.createTextNode(`${job.filename} · ${states[job.status]||job.status} · ${job.created} · ${job.id.slice(0,8)}`));const clear=this.text('button',translateUI("Clear"),'lb-button');clear.type='button';clear.disabled=this.busy;clear.addEventListener('click',()=>this.cleanJobs([job.id]));row.append(label,clear);list.append(row);}
            if(!jobs.length)list.append(this.text('p',translateUI("No jobs to clear.")));this.$('cleanup-all').checked=jobs.length>0&&this.cleanupSelected.size===jobs.length;this.$('cleanup-all').disabled=this.busy||!jobs.length;this.$('cleanup-selected').disabled=this.busy||!this.cleanupSelected.size;this.$('cleanup-stop').disabled=this.busy;
        }
        async cleanJobs(ids){
            if(!ids.length)return;await this.task(async()=>{const active=this.job?.id;let data=await this.api('cleanjobs',{job_ids:ids,stop_unfinished:this.$('cleanup-stop').checked?1:0});
                let passes=0;while(data.maintenance?.more&&passes++<10)data=await this.api('catalog',{startup:true});this.maintenanceDone=!data.maintenance?.more;
                if(active&&ids.includes(active)){this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.optionFields=[];this.renderOptionValues();for(const node of this.$('counts').children){node.querySelector('strong').textContent='0';node.classList.remove('lb-metric-active','lb-metric-success','lb-metric-warning','lb-metric-error');}try{const url=new URL(global.location.href);url.searchParams.delete('rw_job');global.history.replaceState(null,'',url.href);}catch{}this.renderJob();}
                this.cleanupSelected=new Set();this.setCatalog(data);this.notify(translateUI("Jobs cleared: {0}. Articles and media have been preserved.",ids.length));
            },'cleanup');
        }
        accept(data,sync=false){
            if(data.job?.status==='cleaning'&&data.job.settings?.zero_retention&&!this.zeroCleanupPending){this.zeroCleanupPending=true;global.setTimeout(()=>this.resumeMinimalCleanup(),0);}
            if(sync)this.dirty=false;
            if(data.pagination?.filter&&data.pagination.filter!==this.resultFilter){data={...data,rows:this.rows,pagination:this.pagination};}
            if(this.job?.id!==data.job.id){this.optionFields=[];this.transferProgress=null;this.mediaFiles=null;this.mediaUploaded=new Set();this.$('media-folder-files').value='';this.renderPicker(this.$('media-folder-files'));}this.job=data.job;this.rows=data.rows||[];this.samples=data.samples||[];this.pagination=data.pagination||{page:0,pages:1};this.filterCounts=data.filter_counts||{};if(data.pagination?.filter)this.resultFilter=data.pagination.filter;
            if(sync){this.applyMediaSettings(this.job.settings);this.$('title-fallback').checked=this.job.settings.title_fallback??true;this.optionMapping=JSON.parse(JSON.stringify(this.job.settings.option_mapping||{}));this.$('mode').value=this.job.settings.mode||'auto';this.$('match').value=this.job.settings.match||'id';this.mapping={...(this.job.settings.mapping||{})};this.defaults={...(this.job.settings.defaults||{})};this.clearFields=[...(this.job.settings.clear_fields||[])];this.matchField=this.job.settings.match_field||'';this.$('category').value=String(this.job.settings.category_id||'');this.$('owner').value=this.job.settings.owner_id;this.$('publication').value=String(this.job.settings.state);this.$('apply-publication').checked=Boolean(this.job.settings.apply_publication);this.$('source').value=this.job.settings.source_namespace;this.$('copy-name').checked=Boolean(this.job.settings.copy_name);this.$('category-from-file').checked=Boolean(this.job.settings.category_from_file);this.$('save-job').checked=this.saveJobSelected(this.job.settings);this.restoreFields(this.job.settings);this.renderMapping(false);}
            if(sync)this.renderOptionValues();this.renderJob();
        }
        available(){
            if(!this.$('category-from-file').checked)return this.catalog.fields[String(this.$('category').value)]||[];
            const targets=new Set((this.categoryMap||[]).map(entry=>String(entry.category_id)));if((this.categoryValues||[]).some(entry=>entry.value==='')&&this.$('category').value)targets.add(this.$('category').value);const merged=new Map();for(const [category,fields] of Object.entries(this.catalog.fields)){if(!targets.has(category))continue;if(this.catalog.category_errors?.[category])continue;for(const field of fields){const old=merged.get(field.name);merged.set(field.name,{...field,required:Boolean(field.required||old?.required),categories:[...(old?.categories||[]),this.catalog.categories.find(c=>String(c.id)===category)?.title||category]});}}
            return [...merged.values()];
        }
        destination(name){if(name.startsWith('media_'))return translateUI("Import an image from URL");return name==='source_key'?translateUI("import journal · external key"):(name.startsWith('jr_')?'#__jreviews_content.':'#__content.')+name;}
        categoryWarning(){
            const ids=new Set([String(this.$('category').value),...(this.$('category-from-file').checked?(this.categoryMap||[]).map(entry=>String(entry.category_id)):[])]);
            const messages=[...ids].filter(Boolean).map(id=>this.catalog.category_errors?.[id]||this.catalog.category_warnings?.[id]).filter(Boolean);
            const node=this.$('category-warning');node.hidden=!messages.length;node.textContent=[...new Set(messages)].join('\n');
        }
        columnType(index){
            if(index<0||!Array.isArray(this.samples))return '';
            return profileValues(this.samples.map(sample=>Array.isArray(sample)?sample[index]:''));
        }
        candidates(fields){
            const mode=this.$('mode')?.value,match=this.$('match')?.value;const out=[];
            for(const name of this.catalog.standard){if(name==='id'&&(mode==='create'||match==='source_key'||match==='title'||match==='field'))continue;out.push({name,title:labels[name]||name,kind:'std',type:''});}
            for(const field of fields)out.push({name:field.name,title:field.title||field.name,kind:'field',type:field.type||''});
            return out;
        }
        expectedTypes(candidate){
            if(candidate.kind==='field'&&EXPECTED_FIELD[candidate.type])return EXPECTED_FIELD[candidate.type];
            if(candidate.kind==='std'&&EXPECTED_STD[candidate.name])return EXPECTED_STD[candidate.name];
            if(candidate.kind==='field')for(const concept of FIELD_CONCEPTS)if(concept.type&&(concept.name.test(candidate.name.toLowerCase())||concept.title.test(norm(candidate.title))))return [concept.type];
            return null;
        }
        scoreHeader(candidate,header,headerTokens){
            if(candidate.name==='id')return STD_SYNONYMS.some(([target,pattern])=>target==='id'&&pattern.test(header))?90:0;
            let best=0;const nameKey=norm(candidate.name.replace(/^jr_/,''));
            if(norm(candidate.name)===header||nameKey===header)best=candidate.kind==='std'?100:92;
            if(candidate.title&&norm(candidate.title)===header)best=Math.max(best,95);
            for(const [target,pattern] of STD_SYNONYMS)if(target===candidate.name&&pattern.test(header))best=Math.max(best,90);
            if(candidate.kind==='field'){
                for(const concept of FIELD_CONCEPTS)if(concept.header.test(header)&&(concept.name.test(candidate.name.toLowerCase())||concept.title.test(norm(candidate.title))))best=Math.max(best,88);
                const titleTokens=tokens(candidate.title);
                if(headerTokens.length&&titleTokens.length&&(headerTokens.every(token=>titleTokens.includes(token))||titleTokens.every(token=>headerTokens.includes(token))))best=Math.max(best,70);
            }
            return best;
        }
        suggestColumn(index,header,candidates){
            const normalized=norm(header),headerTokens=tokens(header),type=this.columnType(index),list=[];
            for(const candidate of candidates){
                const base=this.scoreHeader(candidate,normalized,headerTokens);const expected=this.expectedTypes(candidate);
                let score=0,valueOnly=false;
                if(base){
                    let delta=0;
                    if(type&&expected){const strict=expected.every(t=>HARD.includes(t));delta=expected.includes(type)?(strict?20:8):(strict?-45:-10);}
                    score=Math.max(0,Math.min(100,base+delta));
                }else if(!UNSUPPORTED.test(normalized)&&['url','email','phone'].includes(type)&&candidate.kind==='field'&&expected&&expected.includes(type)){score=62;valueOnly=true;}
                if(score>=40)list.push({target:candidate.name,title:candidate.title,score,valueOnly});
            }
            return list.sort((a,b)=>b.score-a.score);
        }
        autoMap(fields){
            const candidates=this.candidates(fields);const headers=this.job?this.job.headers:[];
            const lists=headers.map((header,index)=>this.suggestColumn(index,header,candidates));
            const pairs=[];lists.forEach((list,index)=>{for(const item of list)if(item.score>=60)pairs.push(Object.assign({index},item));});
            const valueOnly={};for(const pair of pairs)if(pair.valueOnly)valueOnly[pair.target]=(valueOnly[pair.target]||0)+1;
            pairs.sort((a,b)=>b.score-a.score||a.index-b.index);
            const assigned={},used=new Set();
            for(const pair of pairs){
                if(assigned[pair.index]!==undefined||used.has(pair.target))continue;
                if(pair.valueOnly&&valueOnly[pair.target]>1)continue;
                assigned[pair.index]=pair.target;used.add(pair.target);
            }
            return {assigned,lists};
        }
        guess(header,index=-1){
            const list=this.suggestColumn(index,header,this.candidates(this.available()));
            return list.length&&list[0].score>=60?list[0].target:'';
        }
        hintFor(index,selected,auto){
            const list=auto.lists[index]||[];const top=list[0];const header=norm(this.job.headers[index]);
            if(selected&&top&&auto.assigned[index]===selected){
                const others=list.slice(1,3).map(item=>item.title).join(', ');
                return translateUI("Confidence: {0} ({1}%){2}{3}",top.score>=85?translateUI("high"):translateUI("medium"),top.score,top.valueOnly?translateUI(" · based on values"):'',others?translateUI(" · also: ")+others:'');
            }
            if(!selected&&top)return translateUI("Suggestion: {0} ({1}%) — check the values",top.title,top.score);
            if(!selected&&header==='id')return translateUI("Not mapped automatically: choose Joomla ID or an external key manually.");
            if(!selected&&UNSUPPORTED.test(header))return translateUI("Choose a media destination for image URLs. Reviews and ratings are not imported.");
            return '';
        }
        renderNotes(){
            const node=this.$('mapping-notes');if(!node||!this.job)return;
            const lines=[],unsupported=[],mode=this.$('mode')?.value,match=this.$('match')?.value||'id',targets=Object.values(this.mapping||{});
            this.job.headers.forEach((header,index)=>{
                const selected=this.mapping[index]||'',normalized=norm(header),label=header||String(index+1);
                if(normalized==='id'&&mode!=='create'&&match==='id'&&selected!=='id'&&selected!=='source_key')lines.push(translateUI("Column \"{0}\" was not mapped automatically. For Joomla article IDs choose \"Existing Joomla article ID\"; for an external code (Work.ua, etc.) choose \"External source key\".",label));
                if(selected==='id'&&match!=='id'&&mode!=='create')lines.push(translateUI("Column \"{0}\" → #__content.id is not used: matching is {1}. Remove it or match by Joomla ID.",label,HOW[match]));else if(selected==='id')lines.push(mode==='create'?translateUI("Column \"{0}\" → #__content.id is not available in create-only mode.",label):translateUI("Column \"{0}\" → #__content.id: matching numbers update existing Joomla articles. Make sure these are Joomla IDs, not external codes.",label));
                if(!selected&&UNSUPPORTED.test(normalized))unsupported.push(label);
            });
            if(mode!=='create'&&match==='source_key'){
                if(!targets.includes('source_key'))lines.push(translateUI("External-key matching selected: map a column to \"External source key\"."));
                else lines.push(translateUI("External-key matching finds only articles created by this component earlier. Other rows create new articles; an existing title in the category is skipped as a duplicate."));
            }
            if(mode!=='create'&&match==='title'&&!targets.includes('title'))lines.push(translateUI("Title matching selected: map a column to the article title."));
            if(unsupported.length)lines.push(translateUI("Unmapped columns: {0}. Choose media destinations for images.",unsupported.join(', ')));
            node.textContent=lines.join('\n');node.hidden=!lines.length;
        }
        restoreFields(settings){
            this.fieldSources={};this.fieldMapping={};this.skipFields=[...(settings.skip_fields||[])];this.explicitSkips=new Set(settings.skip_fields||[]);
            const assignments=settings.field_mapping||Object.fromEntries(Object.entries(settings.mapping||{}).filter(([,name])=>name).map(([index,name])=>[name,Number(index)]));
            for(const [name,index] of Object.entries(assignments))this.fieldSources[name]='column:'+index;
            for(const name of Object.keys(settings.defaults||{}))if(!this.fieldSources[name])this.fieldSources[name]='__default';
            for(const name of this.skipFields)this.fieldSources[name]='__skip';
            this.copyNames=Boolean(settings.copy_name);this.categoryMap=[...(settings.category_map||[])];if(this.categoryJobId!==this.job?.id){this.categoryValues=[];this.categoryValuesKey=null;this.categoryJobId=this.job?.id;}
        }
        capture(){
            if(!this.fieldSources)this.fieldSources={};
            const fieldMapping={},defaults={},skip=[],legacy={};
            for(const select of this.$('mapping').querySelectorAll('select[data-target]')){
                const name=select.dataset.target,source=select.value;this.fieldSources[name]=source;
                if(source.startsWith('column:')){fieldMapping[name]=Number(source.slice(7));legacy[fieldMapping[name]]=name;}
                if(source==='__skip'&&name.startsWith('jr_')&&(this.$('mode').value!=='update'||this.explicitSkips?.has(name)))skip.push(name);
                const input=this.$('mapping').querySelector(`textarea[data-value-field="${name}"]`);
                if(source!=='__skip'&&source!==''&&source!=='__title'&&input?.value)defaults[name]=input.value;
            }
            if(this.$('category-from-file').checked&&this.$('category-column').value!==''){const index=Number(this.$('category-column').value);fieldMapping.catid=index;legacy[index]='catid';this.fieldSources.catid='column:'+index;}
            if(this.categoryValuesKey===this.categoryKey()){this.categoryMap=[...this.$('category-map').querySelectorAll('select[data-category-source]')].filter(select=>select.value!=='').map(select=>({source:select.dataset.categorySource,category_id:Number(select.value)}));}
            this.fieldMapping=fieldMapping;this.mapping=legacy;this.defaults=defaults;this.skipFields=skip;
            this.clearFields=[...this.$('mapping').querySelectorAll('input[data-clear-field]:checked')].map(input=>input.dataset.clearField).filter(name=>name in fieldMapping);
            this.matchField=this.$('match-field').value||this.matchField||'';
            this.$('copy-name').checked=Object.values(this.fieldSources).includes('__title');
        }
        requiredMapping(field){
            const mode=this.$('mode').value,match=this.$('match').value;
            if(field.name==='catid'&&this.$('category-from-file').checked)return true;
            if(mode!=='create'&&!(mode==='auto'&&match==='id')&&field.name===(match==='field'?this.matchField:match==='title'?'title':match==='source_key'?'source_key':'id'))return true;
            const key=match==='field'?this.matchField:match==='title'?'title':match==='source_key'?'source_key':'id';if(mode==='auto'&&this.fieldSources?.[key]?.startsWith('column:'))return false;
            return mode!=='update'&&(field.name==='title'||Boolean(field.required));
        }
        mappingProblems(){
            const problems=[];
            if(!this.$('category').value&&!this.$('category-from-file').checked)problems.push(translateUI("Select a category or enable categories from the file."));
            if(this.$('category-from-file').checked){if(this.$('category-column').value==='')problems.push(translateUI("Select the category column."));else if(this.categoryValuesKey!==this.categoryKey())problems.push(translateUI("Read the values from the selected category column first."));else{const missing=(this.categoryValues||[]).filter(entry=>entry.value!==''&&!(this.categoryMap||[]).some(map=>map.source===entry.value));if(missing.length)problems.push(translateUI("Map the categories: {0} values have no destination.",missing.length));if((this.categoryValues||[]).some(entry=>entry.value==='')&&!this.$('category').value)problems.push(translateUI("The file contains empty categories: select a fallback category."));}}
            if(this.catalog.category_errors?.[this.$('category').value])problems.push(translateUI("Fix the category configuration."));
            for(const field of this.mappingFields||[]){
                if(!this.requiredMapping(field))continue;
                const source=this.fieldSources?.[field.name]||'';
                if(source==='__skip'&&field.name.startsWith('jr_'))continue;
                if(source==='__title')continue;
                if(source.startsWith('column:'))continue;
                if(source==='__default'&&this.defaults[field.name])continue;
                problems.push(translateUI("Specify a source{0}: {1}.",field.name.startsWith('jr_')?translateUI(" or explicitly skip the field"):'',field.title));
            }
            return problems;
        }
        renderReadiness(){
            const problems=this.mappingProblems(),node=this.$('readiness');node.textContent=problems.length?problems.join('\n'):translateUI("Required fields are mapped or explicitly skipped. You can validate the file rows.");
            node.className='lb-alert '+(problems.length?'lb-warning':'lb-notice');
        }
        renderMapping(guess){
            if(!this.job)return;
            if(!this.fieldSources)this.restoreFields(this.job.settings);
            this.categoryWarning();this.renderCategoryControls();const fields=this.available(),mode=this.$('mode').value;
            const fieldSelect=this.$('match-field');fieldSelect.replaceChildren(this.option('',translateUI("Select a unique field")));
            for(const field of fields)if(['text','email','website','integer'].includes(field.type))fieldSelect.append(this.option(field.name,`${field.title} (${field.name})`));
            fieldSelect.value=this.matchField||'';this.$('match-field-label').hidden=mode==='create'||this.$('match').value!=='field';
            const standard=this.catalog.standard.filter(name=>!['created_by','state','catid'].includes(name)&&(name!=='id'||(mode!=='create'&&this.$('match').value==='id'))).map(name=>({name,title:labels[name]||name,type:'standard',required:false}));
            this.mappingFields=[...standard.slice(0,mode==='create'?1:2),...fields,...standard.slice(mode==='create'?1:2)];
            const names=new Set(this.mappingFields.map(field=>field.name));for(const name of Object.keys(this.fieldSources))if(name!=='catid'&&!name.startsWith('jr_')&&!names.has(name))delete this.fieldSources[name];
            const auto=guess?this.autoMap(fields).assigned:{};
            for(const [index,name] of Object.entries(auto))if(!this.fieldSources[name]||this.fieldSources[name]==='')this.fieldSources[name]='column:'+index;
            if(guess)this.renderCategoryControls();
            this.$('mapping').replaceChildren();this.$('defaults').replaceChildren();
            if(!this.$('category').value&&!this.$('category-from-file').checked){this.$('mapping-notes').textContent=translateUI("Select a category first: its listing type determines the fields.");this.$('mapping-notes').hidden=false;this.renderReadiness();this.renderButtons();return;}
            for(const field of this.mappingFields){
                let source=this.fieldSources[field.name];const required=this.requiredMapping(field),custom=field.name.startsWith('jr_');
                const supported=!custom||(!field.conditional&&['text','textarea','website','email','integer','decimal','date','select','selectmultiple','checkboxes','radiobuttons'].includes(field.type));
                if(source===undefined){source=mode!=='update'&&this.copyNames&&['jr_name','jr_nameagensy'].includes(field.name)?'__title':required||(mode==='auto'&&field.required)?'':'__skip';}
                if(mode==='update'&&source==='__default')source=required?'':'__skip';
                if(mode==='update'&&source==='__title')source='__skip';
                if(mode!=='update'&&field.required&&source==='__skip'&&!this.explicitSkips?.has(field.name))source=this.copyNames&&['jr_name','jr_nameagensy'].includes(field.name)?'__title':'';
                if(source==='__skip'&&required&&!custom)source='';
                if(!supported)source='__skip';this.fieldSources[field.name]=source;
                const row=this.text('tr','');row.dataset.field=field.name;
                const label=this.text('td',`${required?'* ':''}${field.title}`,required?'lb-required':'');label.append(this.text('small',this.destination(field.name),'lb-fieldname'));
                if(field.name.startsWith('media_'))label.append(this.text('small',translateUI("JPEG / PNG / WebP. Gallery: one URL per line or a JSON array. Empty keeps existing images."),'lb-hint'));
                if(field.categories)label.append(this.text('small',field.categories.join(' / '),'lb-fieldname'));
                if(!supported)label.append(this.text('small',translateUI("This field type is not supported yet; the field is skipped."),'lb-hint'));
                const cell=this.text('td',''),select=this.doc.createElement('select');select.dataset.target=field.name;select.dataset.setting='';
                select.append(this.option('',translateUI("Select a column")));
                if(!required||custom)select.append(this.option('__skip',translateUI("Skip this field")));
                if(!['id','catid'].includes(field.name)&&mode!=='update')select.append(this.option('__default',translateUI("New articles: enter a value")));
                if(mode!=='update'&&['jr_name','jr_nameagensy'].includes(field.name))select.append(this.option('__title',translateUI("Use the Joomla article title")));
                this.job.headers.forEach((header,index)=>select.append(this.option('column:'+index,`${index+1}. ${header||translateUI("(no header)")}`)));
                select.value=source;if(!supported){select.dataset.unsupported='';select.disabled=true;}cell.append(select);
                const sampleCell=this.text('td','');
                if(source.startsWith('column:')){const index=Number(source.slice(7));sampleCell.append(this.text('div',this.samples.slice(0,3).map(sample=>sample[index]??'').join('\n')||'—','lb-sample'));}
                if(source==='__default'||source.startsWith('column:')){const input=this.doc.createElement('textarea');input.rows=1;input.dataset.valueField=field.name;input.dataset.setting='';input.value=this.defaults[field.name]||'';input.placeholder=source==='__default'?translateUI("Enter a value"):translateUI("Default for an empty cell (creation)");sampleCell.append(input);}
                if(source==='__title')sampleCell.append(this.text('span',translateUI("Filled automatically from the selected title")));
                if(source==='__skip')sampleCell.append(this.text('span',custom&&field.required?translateUI("Explicitly skip a required JReviews field"):translateUI("Do not import")));
                const empty=this.text('td',mode==='create'?translateUI("Default or empty"):translateUI("Keep the existing value"));
                if(mode!=='create'&&source.startsWith('column:')&&(['introtext','fulltext','metakey','metadesc','publish_up','publish_down'].includes(field.name)||custom)&&!(this.$('match').value==='field'&&field.name===this.matchField)){
                    const label=this.text('label','','lb-checkbox'),checkbox=this.doc.createElement('input');checkbox.type='checkbox';checkbox.dataset.clearField=field.name;checkbox.dataset.setting='';checkbox.checked=this.clearFields.includes(field.name);label.append(checkbox,this.text('span',translateUI("Clear")));empty.replaceChildren(label);
                }
                row.append(label,cell,sampleCell,empty);this.$('mapping').append(row);
            }
            this.capture();this.renderNotes();this.renderReadiness();this.renderButtons();
        }

        renderJob(){
            const job=this.job;this.$('job').hidden=!job;this.$('job-info').hidden=!job;if(!job){this.$('results-area').hidden=true;this.$('secondary-counts').replaceChildren();for(const tile of this.$('counts').querySelectorAll('button')){tile.disabled=true;tile.querySelector('strong').textContent='0';tile.setAttribute('aria-pressed','false');}return;}
            this.$('filename').textContent=job.filename;this.$('state').textContent=states[job.status]||job.status;
            const pending=['uploaded','preparing'].includes(job.status);this.$('prepare-area').hidden=job.sheets.length<2&&job.status!=='uploaded';this.$('config-area').hidden=pending;this.$('run-area').hidden=false;this.$('results-area').hidden=pending;
            if(pending){
                const selected=this.sheetFormJob===job.id?this.$('sheet').value:'';this.sheetFormJob=job.id;this.$('sheet').replaceChildren();
                if(job.sheets.length>1&&!job.transfer_pending){const placeholder=this.option('',translateUI("Choose a worksheet…"));placeholder.disabled=true;this.$('sheet').append(placeholder);}
                for(const sheet of job.sheets)this.$('sheet').append(this.option(sheet.id,sheet.name));
                this.$('sheet').value=job.selected_sheet!==null&&job.selected_sheet!==undefined?String(job.selected_sheet):selected||(job.sheets.length===1?'0':'');
                this.$('sheet-label').hidden=job.sheets.length<2;this.$('progress-text').textContent=translateUI("Preparing: {0} · shared strings: {1} · records scanned: {2}",job.preparation.phase,job.preparation.strings,job.preparation.records);
            }else{
                const acting=['publishing','rolling_back'].includes(job.status);
                const run=job.status==='validating'?null:job.run_progress;
                this.$('progress-text').textContent=acting?translateUI("Processed: {0}. Errors: {1}.",job.job_action?.done||0,job.job_action?.errors||0):run?run.done+' / '+run.total:translateUI("Records: {0} · validated: {1}",job.total,job.validated_count);
            }
            const waiting=['staged','configured'].includes(job.status);this.$('validation-help').hidden=!waiting;this.$('validation-help').textContent=waiting?translateUI("Choose the mode and fields, then validate the changes. Articles are not changed until you apply the import."):'';this.renderResultMetrics(job);
            this.$('result-filter').value=this.resultFilter;for(const option of this.$('result-filter').options){const label=option.dataset.label||option.textContent;option.dataset.label=label;option.textContent=label+(this.filterCounts[option.value]!==undefined?` (${this.filterCounts[option.value]})`:'');}this.$('page-label').textContent=translateUI("Found {0} of {1} · Page {2} of {3}",this.pagination.total??this.job.total,this.job.total,this.pagination.page+1,this.pagination.pages);this.$('results').replaceChildren();
            for(const item of this.rows){const tr=this.text('tr','');tr.append(this.text('td',item.row_number),this.text('td',item.title),this.text('td',({rollback:translateUI("Rollback"),create:translateUI("Create"),update:translateUI("Update"),skip:translateUI("Skip"),requires_action:translateUI("Action required"),unchanged:translateUI("Unchanged")}[item.action]||item.status)+(Number(item.target_id||item.article_id)?` · #${item.target_id||item.article_id}`:'')+(item.status==='action_required'?'':' · '+item.status)),this.text('td',item.message));if(item.status==='missing'){const cell=tr.children[tr.children.length-1];for(const [choice,label] of [['create',translateUI("Create new")],['skip',translateUI("Skip")]]){const button=this.text('button',label,'lb-button');button.type='button';button.dataset.resolve='';button.disabled=this.busy||job.status!=='validated';button.addEventListener('click',()=>this.resolveMissing(choice,item.row_id));cell.append(button);}}const cell=this.text('td','');for(const issue of item.issues||[]){const block=this.text('p',(issue.title||issue.field)+' = '+issue.source);const button=this.text('button',translateUI(issue.kind==='job_conflict'?"Manage jobs":"Choose a solution"),'lb-button');button.type='button';button.dataset.issueField=issue.field;button.disabled=this.busy;button.addEventListener('click',()=>{if(issue.kind==='job_conflict'){this.$('workspace-menu').open=true;this.$('cleanup-panel').open=true;this.$('cleanup-panel').scrollIntoView({block:'start',behavior:'smooth'});}else this.openIssueField(issue.field,issue.sources?.[0]||issue.source);});if(issue.kind==='job_conflict'&&item.conflict_job){const resume=this.text('button',translateUI("Open previous job"),'lb-button');resume.type='button';resume.disabled=this.busy;resume.addEventListener('click',()=>this.open(item.conflict_job));block.append(resume);}block.append(this.doc.createTextNode(' '),button);cell.append(block);}if(item.match_value)cell.append(this.text('small',`${item.match_key}: ${item.match_value}`));for(const change of item.changes||[]){const details=this.doc.createElement('details');details.append(this.text('summary',labels[change.field]||change.field));if(['update','rollback'].includes(item.action))details.append(this.text('pre',translateUI("Before: ")+this.showValue(change.before)));details.append(this.text('pre',translateUI("After: ")+this.showValue(change.after)));cell.append(details);}for(const media of item.media||[]){const details=this.doc.createElement('details');details.append(this.text('summary',labels[media.target]||media.target),this.text('pre',media.url),this.text('small',media.result?(media.replacement_set&&['creating','incomplete'].includes(item.status)?'':translateUI("Image imported")):translateUI(media.local?"Will be copied from the selected folder":"Will be downloaded when import runs")));if(media.filename_mode)details.append(this.text('small',({keep:translateUI("Filename: original"),title:translateUI("Filename: article title"),numeric:translateUI("Filename: unique numeric identifier")})[media.filename_mode]));if(media.before||media.before_media){const before=media.before||('#'+media.before_media.media_id+' · '+[media.before_media.filename,media.before_media.file_extension].filter(Boolean).join('.'));details.append(this.text('pre',translateUI("Before: ")+before));}if(Array.isArray(media.previous_photos))details.append(this.text('small',this.$('media-action').dataset.setPreview.replace('{0}',String(media.previous_photos.length))));if(media.expected_filename&&!media.result)details.append(this.text('pre',translateUI('After: ')+media.expected_filename));if(media.result?.path)details.append(this.text('pre',translateUI('After: ')+media.result.path));if(media.make_main)details.append(this.text('small',this.$('media-main').parentElement.textContent.trim()));if(media.error)details.append(this.text('small',media.error));cell.append(details);}for(const option of item.new_options||[])cell.append(this.text('p',translateUI("New list option: {0}",option.text)));for(const skipped of item.skipped_option_values||[])cell.append(this.text('small',translateUI("Skipped value: ")+skipped.field+' = '+skipped.source,'lb-fieldname'));for(const name of item.skipped_fields||[])cell.append(this.text('small',translateUI("Skipped: ")+name,'lb-fieldname'));if(!(item.changes||[]).length&&!(item.media||[]).length&&['update','unchanged'].includes(item.action))cell.append(this.text('span',translateUI("No changes")));tr.append(cell);this.$('results').append(tr);}
            if(!this.rows.length){const tr=this.text('tr',''),td=this.text('td',translateUI("No rows match this filter."));td.colSpan=5;tr.append(td);this.$('results').append(tr);}
            this.renderButtons();
        }
        renderPicker(input){
            const label=input?.parentElement?.querySelector?.('.lb-picker-name');
            if(!label)return;
            const first=input.files?.[0];
            const name=first?.webkitRelativePath?.split('/')[0]||first?.name||label.dataset.empty;
            input.title=name;
            if(label.textContent!==name)label.textContent=name;
        }
        renderButtons(){
            if(this.$('setup-save'))this.renderSetupProgress();
            this.$('transfer-preparation').hidden=!this.transferProgress;this.$('transfer-pause').hidden=!(this.busy&&this.operation==='transfer');this.$('transfer-pause').disabled=Boolean(this.stop);
            this.renderMediaSource();
            const jobActions=this.job?.actions||{};
            const jobActionRunning=['publishing','rolling_back'].includes(this.job?.status);
            this.$('job-actions').hidden=!this.job||(!Object.values(jobActions).some(Boolean)&&!jobActionRunning);
            for(const kind of ['repeat','publish','rollback']){
                const button=this.$(kind+'-job');button.hidden=!jobActions[kind];button.disabled=this.busy||Boolean(this.dirty);
            }
            this.$('resume-job-action').hidden=!jobActionRunning;
            this.$('resume-job-action').disabled=this.busy;
            for(const node of this.$('cleanup-jobs').querySelectorAll('input,button'))node.disabled=this.busy;this.$('cleanup-all').disabled=this.busy;this.$('cleanup-stop').disabled=this.busy;this.$('cleanup-selected').disabled=this.busy||!this.cleanupSelected?.size;
            for(const tile of this.$('counts').querySelectorAll('button[data-result-filter]'))tile.disabled=!this.job;
            this.$('result-filter').disabled=!this.job;this.$('filtered-report').disabled=this.busy||!this.job||(this.pagination.total??this.job?.total)===0;const status=this.job?.status;const frozen=!(this.job?.settings_editable??['staged','configured'].includes(status));for(const input of this.doc.querySelectorAll('#listingbridge-import-root [data-edit]'))input.disabled=this.busy;this.$('upload').disabled=this.busy||this.catalog.setup?.setup_completed===false;
            this.$('save').hidden=Boolean(frozen||status==='validating');
            for(const input of this.doc.querySelectorAll('#listingbridge-import-root [data-setting]'))input.disabled=this.busy||frozen;
            this.$('settings-frozen').hidden=!this.job||!frozen||['uploaded','preparing'].includes(status);
            for(const button of this.$('results').querySelectorAll('[data-issue-field]'))button.disabled=this.busy;for(const button of this.doc.querySelectorAll('#listingbridge-import-root [data-resolve]'))button.disabled=this.busy||status!=='validated';
            this.$('missing-area').hidden=!(this.job?.counts.missing);for(const id of ['missing-create','missing-skip'])this.$(id).disabled=this.busy||status!=='validated'||!(this.job?.counts.missing);
            this.$('prev').disabled=!this.job||this.pagination.page===0;this.$('next').disabled=!this.job||this.pagination.page+1>=this.pagination.pages;this.$('save').disabled=this.busy||frozen||Boolean(this.mappingProblems().length);this.$('save-profile').disabled=this.busy||Boolean(this.dirty)||!this.job||!Object.keys(this.job.settings.mapping||{}).length;
            for(const name of ['category','category-from-file','category-mode','category-column','mode'])this.$(name).disabled=this.busy||Boolean(this.job&&frozen);for(const select of this.$('mapping').querySelectorAll('[data-unsupported]'))select.disabled=true;this.$('prepare').disabled=this.busy||(this.needsSheetChoice()&&this.$('sheet').value==='');this.$('sheet').disabled=this.busy||this.job?.transfer_pending||!['uploaded','staged','configured'].includes(status);
            const transferFile=/\.zip$/i.test(this.$('file').files[0]?.name||'');
            this.$('transfer-options').hidden=!transferFile;
            this.$('resume-transfer').hidden=!this.job?.transfer_pending;
            this.$('resume-transfer').disabled=this.busy;
            this.$('delimiter').disabled=this.busy||transferFile;
            this.$('validate').disabled=this.busy||!['staged','configured','validating','validated'].includes(status)||(!frozen&&Boolean(this.mappingProblems().length));this.$('match').disabled=this.busy||frozen||this.$('mode').value==='create';
            this.$('import').disabled=this.busy||Boolean(this.dirty)||!['validated','importing'].includes(status)||Boolean(this.job?.counts.missing)||!(this.job?.counts.valid||this.job?.counts.valid_update||this.job?.counts.creating||this.job?.counts.incomplete||this.job?.counts.import_error);
            const runnable=this.job?.runnable||{create:this.job?.counts.valid||0,update:this.job?.counts.valid_update||0};runnable.all??=runnable.create+runnable.update;
            for(const scope of ['create','update','all']){const button=this.$(scope==='all'?'import':'import-'+scope),available=scope==='all'?(runnable.create>0&&runnable.update>0):runnable[scope]>0;button.disabled=this.busy||Boolean(this.dirty)||!['validated','importing','finished','finished_errors'].includes(status)||!available;}
            this.$('pause').disabled=!this.busy||this.stop;this.$('refresh').disabled=this.busy||!this.job;this.$('report').disabled=this.busy||!this.job;this.$('retry').disabled=this.busy||Boolean(this.job?.cleanup_finalized)||Boolean(this.dirty)||!['finished_errors','validated','importing'].includes(status);if(this.job?.counts.action_error&&!((this.job.counts.error||0)+(this.job.counts.source_error||0)+(this.job.counts.incomplete||0)+(this.job.counts.import_error||0)))this.$('retry').disabled=true;
            this.renderOptionValues();this.renderFlow();this.renderTabs();this.renderOwnSettings();
        }
        categoryKey(){return this.job?this.job.id+':'+this.$('category-column').value:null;}
        renderCategoryControls(){
            const fromFile=this.$('category-from-file').checked;
            this.$('category-mode').value=fromFile?'file':'manual';
            const previous=this.$('category-column').value,source=this.fieldSources?.catid;
            const selected=source?.startsWith('column:')?source.slice(7):previous;
            this.$('category-column').replaceChildren(this.option('',translateUI("Select a column")));
            for(const [index,header] of this.job.headers.entries())this.$('category-column').append(this.option(index,`${index+1}. ${header||translateUI("(no header)")}`));
            this.$('category-column').value=selected;
            this.$('category-column-label').hidden=!fromFile;this.$('category-map-area').hidden=!fromFile;
            this.$('category-map').replaceChildren();
            if(!fromFile)return;
            if(this.$('category-column').value===''){this.$('category-map-status').textContent=translateUI("Select a column. All its values will be read, not just the first sample rows.");return;}
            if(this.categoryValuesKey!==this.categoryKey()){this.$('category-map-status').textContent=translateUI("Category values have not been read yet.");return;}
            this.$('category-map-status').textContent=translateUI("Distinct values: {0}. Map each value to a Joomla category.",(this.categoryValues||[]).length);
            for(const entry of this.categoryValues||[]){
                const row=this.text('tr','');row.append(this.text('td',entry.value||translateUI("(empty)")),this.text('td',entry.qty));const cell=this.text('td','');
                if(entry.value===''){cell.append(this.text('span',translateUI("The fallback category selected above will be used.")));}
                else {
                    const select=this.doc.createElement('select');select.dataset.categorySource=entry.value;select.dataset.setting='';select.append(this.option('',translateUI("Select a Joomla category")));
                    for(const category of this.catalog.categories){if(this.catalog.category_errors?.[String(category.id)])continue;select.append(this.option(category.id,`${category.title} (#${category.id})`));}
                    select.value=String((this.categoryMap||[]).find(map=>map.source===entry.value)?.category_id||'');cell.append(select);
                }
                row.append(cell);this.$('category-map').append(row);
            }
        }
        async readCategoryValues(){
            const column=this.$('category-column').value;if(!this.job||!this.$('category-from-file').checked||column==='')return;
            const key=this.categoryKey(),result=await this.api('categoryvalues',{job_id:this.job.id,column});
            if(key!==this.categoryKey())return;
            const values=new Map();for(const entry of result.values||[]){const value=String(entry.value??'').trim();values.set(value,(values.get(value)||0)+Number(entry.qty));}
            this.categoryValues=[...values].map(([value,qty])=>({value,qty}));this.categoryValuesKey=key;
            const previous=new Map((this.categoryMap||[]).map(entry=>[entry.source,entry.category_id]));this.categoryMap=[];
            for(const entry of this.categoryValues){
                if(!entry.value)continue;
                const remembered=previous.get(entry.value);
                const choices=this.catalog.categories.filter(category=>!this.catalog.category_errors?.[String(category.id)]&&(String(category.id)===entry.value||String(category.title).trim().toLocaleLowerCase()===entry.value.toLocaleLowerCase()));
                const id=remembered||((choices.length===1)?choices[0].id:null);
                if(id)this.categoryMap.push({source:entry.value,category_id:Number(id)});
            }
            this.renderMapping(false);
        }

        async readOptionValues(focus=false){
            const previousField=this.$('option-field').value,previousScope=this.optionScope;const data=await this.api('optionvalues',{job_id:this.job.id});const collator=new Intl.Collator(['uk','ru','en'],{numeric:true,sensitivity:'base'});this.optionScope=data.scope||(this.job?.settings_editable?'all':'pending');this.optionFields=(Array.isArray(data.fields)?data.fields:[]).map(field=>({...field,options:[...field.options].sort((a,b)=>collator.compare(a.text,b.text)||collator.compare(a.value,b.value)),values:[...field.values].sort((a,b)=>collator.compare(a.source,b.source))})).sort((a,b)=>collator.compare(a.title,b.title));if(previousScope!==this.optionScope||!this.optionFields.some(field=>field.name===previousField))this.$('option-search').value='';this.optionPage=0;this.optionSelected=new Set();this.optionTouched=new Set();
            this.renderOptionValues();if(focus&&this.optionFields.some(f=>f.values.some(e=>!e.automatic)))this.selectTab('values');
        }
        optionsEditable(){return Boolean(this.job?.settings_editable||(this.job?.options_editable&&this.optionScope==='pending'));}
        optionNeedsDecision(field,entry){const rule=this.optionDecision(field.name,entry);return !rule?.action||(rule.action==='map'&&!rule.target)||(entry.needs_empty&&rule.action==='skip'&&!rule.allow_empty);}
        async openIssueField(name,source=''){await this.task(async()=>{await this.readOptionValues();this.selectTab('values');this.$('option-search').value=source;this.$('option-field').value=name;this.optionPage=0;this.optionFilter='all';this.optionSelected=new Set();this.renderOptionValues();this.scrollToDashboard();this.$('option-fieldlist').querySelector('[aria-current=true]')?.focus({preventScroll:true});});}
        optionDecision(name,entry){return (this.optionMapping?.[name]||[]).find(rule=>rule.source===entry.source)||(entry.automatic?entry.decision:null)||null;}
        currentOptionField(){return (this.optionFields||[]).find(f=>f.name===this.$('option-field').value)||null;}
        optionKey(name,source){return name+'\u0000'+source;}
        upperFirst(text){const chars=Array.from(String(text??''));return chars.length?chars[0].toUpperCase()+chars.slice(1).join(''):'';}
        usableOptions(field){return (field?.options||[]).filter(o=>String(o.control_field??'').trim()==='');}
        guessOption(field,entry){
            const usable=this.usableOptions(field);
            if(entry.suggestion&&usable.some(o=>o.value===entry.suggestion.value))return entry.suggestion.value;
            const s=norm(entry.source);if(!s)return '';
            const exact=usable.filter(o=>norm(o.text)===s||norm(o.value)===s);if(exact.length===1)return exact[0].value;
            const near=usable.filter(o=>{const t=norm(o.text);if(t.length<3||s.length<3)return false;if(t.startsWith(s)||s.startsWith(t)||t.includes(s)||s.includes(t))return true;let cp=0;while(cp<t.length&&cp<s.length&&t[cp]===s[cp])cp++;return cp>=4&&cp>=Math.ceil(Math.min(t.length,s.length)*0.75);});
            return near.length===1?near[0].value:'';
        }
        setOptionRule(field,source,rule){
            this.optionMapping??={};const rules=(this.optionMapping[field.name]||[]).filter(r=>r.source!==source);
            rules.push({source,action:rule.action||'',target:rule.target||'',allow_empty:Boolean(rule.allow_empty)});
            this.optionMapping[field.name]=rules;this.optionTouched.add(this.optionKey(field.name,source));
        }
        optionRowClick(event){
            if(this.busy||!this.optionsEditable())return;
            const row=event.target.closest('[data-option-source]'),field=this.currentOptionField();if(!row||!field)return;
            const entry=field.values.find(v=>v.source===row.dataset.optionSource);if(!entry)return;
            const decision=this.optionDecision(field.name,entry)||{},set=event.target.closest('[data-option-set]'),accept=event.target.closest('[data-option-accept]');
            if(set){
                const action=set.dataset.optionSet;
                if(decision.action===action)this.setOptionRule(field,entry.source,{action:''});
                else this.setOptionRule(field,entry.source,{action,target:action==='map'?(decision.target||this.guessOption(field,entry)):'',allow_empty:action==='skip'&&Boolean(decision.allow_empty)});
            }else if(accept)this.setOptionRule(field,entry.source,{action:'map',target:accept.dataset.optionAccept});
            else return;
            this.dirty=true;this.renderOptionValues();this.renderButtons();
        }
        optionRowChange(event){
            const row=event.target.closest('[data-option-source]'),field=this.currentOptionField();if(!row||!field)return;
            const source=row.dataset.optionSource;
            if(event.target.matches('[data-option-pick]')){if(event.target.checked)this.optionSelected.add(source);else this.optionSelected.delete(source);this.renderOptionValues();return;}
            if(this.busy||!this.optionsEditable())return;
            if(event.target.matches('[data-option-target]'))this.setOptionRule(field,source,{action:'map',target:event.target.value});
            else if(event.target.matches('[data-option-empty]'))this.setOptionRule(field,source,{action:'skip',allow_empty:event.target.checked});
            else return;
            this.dirty=true;this.renderOptionValues();this.renderButtons();
        }
        selectOptionPage(checked){for(const entry of this.optionPageEntries||[]){if(checked)this.optionSelected.add(entry.source);else this.optionSelected.delete(entry.source);}this.renderOptionValues();}
        bulkOptionEntries(field){return (field?.values||[]).filter(entry=>!((entry.recognized??entry.automatic)&&!entry.needs_empty)&&this.optionNeedsDecision(field,entry));}
        applyBulkOptions(action,all=false){
            if(this.busy||!this.optionsEditable()||!['map','create','skip'].includes(action))return;
            const field=this.currentOptionField();if(!field)return;
            const entries=all?this.bulkOptionEntries(field):field.values.filter(entry=>this.optionSelected.has(entry.source));if(!entries.length)return;
            let target='';
            if(action==='map'){target=this.$('option-bulk-target').value;if(!this.usableOptions(field).some(o=>o.value===target)){this.notify(translateUI("Choose an existing field option."),true);return;}}
            const allowEmpty=action==='skip'&&Boolean(field.required&&this.$('option-bulk-empty').checked);
            for(const entry of entries)this.setOptionRule(field,entry.source,{action,target,allow_empty:allowEmpty});
            if(!all)this.optionSelected=new Set();
            this.dirty=true;this.renderButtons();this.renderOptionValues();
            this.notify(translateUI("Action applied to {0} values of “{1}”. Validate again before importing.",entries.length,field.title));
        }
        renderOptionValues(){
            this.$('option-scope-note').hidden=!this.job?.options_editable||Boolean(this.job?.settings_editable);this.$('option-scope-note').textContent=translateUI("Only values for remaining rows can be edited now.");this.$('option-check').textContent=this.job?.settings_editable?translateUI("Validate again"):translateUI("Validate remaining rows");
            const fields=this.optionFields||[],selector=this.$('option-field'),previous=selector.value;selector.replaceChildren();for(const f of fields)selector.append(this.option(f.name,f.title+' ('+f.name+')'));selector.value=fields.some(f=>f.name===previous)?previous:(fields[0]?.name||'');
            const field=fields.find(f=>f.name===selector.value)||null,frozen=Boolean(this.busy||!this.optionsEditable());
            this.optionSelected??=new Set();this.optionTouched??=new Set();
            const needs=(f,e)=>this.optionNeedsDecision(f,e),total=fields.reduce((n,f)=>n+f.values.length,0),pending=fields.reduce((n,f)=>n+f.values.filter(e=>needs(f,e)).length,0);
            const filter=this.optionFilter||(pending?'todo':'all');
            const fieldPending=field?field.values.filter(e=>needs(field,e)).length:0,counts={todo:fieldPending,done:field?field.values.length-fieldPending:0,all:field?field.values.length:0};
            for(const chip of this.doc.querySelectorAll('[data-option-filter]')){chip.setAttribute('aria-pressed',String(chip.dataset.optionFilter===filter));chip.querySelector('.lb-chip-n').textContent=String(counts[chip.dataset.optionFilter]);}
            const list=this.$('option-fieldlist');list.replaceChildren();
            for(const f of fields){const n=f.values.filter(e=>needs(f,e)).length,pick=this.text('button','','lb-field-item');pick.type='button';pick.dataset.optionFieldPick=f.name;pick.setAttribute('aria-current',String(f===field));pick.append(this.text('span',f.title),this.text('span',n?String(n):'✓','lb-field-badge'+(n?'':' lb-field-done')));list.append(pick);}
            list.hidden=!fields.length;
            const search=this.$('option-search').value.trim().toLocaleLowerCase();
            const entries=(field?.values||[]).filter(e=>{
                if(!e.source.toLocaleLowerCase().includes(search))return false;
                const need=needs(field,e);
                return filter==='all'||(filter==='todo'?(need||this.optionTouched.has(this.optionKey(field.name,e.source))):!need);
            });
            const pages=Math.max(1,Math.ceil(entries.length/50));this.optionPage=Math.max(0,Math.min(this.optionPage||0,pages-1));
            this.optionPageEntries=entries.slice(this.optionPage*50,(this.optionPage+1)*50);
            this.$('tab-values').textContent=translateUI("Field values")+(total?' ('+pending+'/'+total+')':'');
            const created=Object.values(this.optionMapping||{}).reduce((n,rules)=>n+rules.filter(r=>r.action==='create').length,0);
            this.$('option-status').textContent=total?translateUI("Values: {0}. Unresolved: {1}. Page {2} of {3}. Validate again after choosing.",total,pending,this.optionPage+1,pages)+(created?' '+translateUI("Options to be created: {0}.",created):''):(['validated','finished','finished_errors'].includes(this.job?.status)&&!this.job?.counts.action_required?translateUI("No field-value decisions are required. See the validation results in the tiles above."):translateUI("Values requiring a decision will appear here after validation."));
            this.$('option-catalog-info').textContent=field?translateUI("JReviews field #{0}. Dictionary options: {1}. All field options are shown, including those absent from the file.",field.fieldid||'?',field.options.length):'';
            this.$('option-reload').disabled=this.busy||!this.job;
            const box=this.$('option-rows');box.replaceChildren();
            for(const entry of this.optionPageEntries){
                const decision=this.optionDecision(field.name,entry),action=decision?.action||'',need=needs(field,entry),manual=(this.optionMapping?.[field.name]||[]).some(r=>r.source===entry.source);
                const row=this.text('div','','lb-vrow'+(need?' lb-vrow-todo':'')+(this.optionSelected.has(entry.source)?' lb-vrow-selected':''));row.dataset.optionField=field.name;row.dataset.optionSource=entry.source;
                const pick=this.doc.createElement('input');pick.type='checkbox';pick.dataset.optionPick='';pick.checked=this.optionSelected.has(entry.source);pick.disabled=frozen;pick.setAttribute('aria-label',entry.source);
                const body=this.text('div','','lb-vbody'),head=this.text('div','','lb-vhead');head.append(this.text('strong',entry.source),this.text('span',translateUI("{0} rows",entry.qty),'lb-vqty'));
                if(entry.automatic&&!manual)head.append(this.text('span',translateUI("Recognized automatically"),'lb-vqty'));
                const seg=this.text('div','','lb-seg');seg.setAttribute('role','group');
                for(const [value,label] of [['map',translateUI("Map to existing")],['create',translateUI("Create an option")],['skip',translateUI("Skip this value")]]){const b=this.text('button',label,action===value?'lb-seg-on':'');b.type='button';b.dataset.optionSet=value;b.disabled=frozen;b.setAttribute('aria-pressed',String(action===value));seg.append(b);}
                body.append(head,seg);
                const detail=this.text('div','','lb-vdetail');
                if(action==='map'){
                    const target=this.doc.createElement('select');target.dataset.optionTarget='';target.disabled=frozen;target.append(this.option('',translateUI("Choose an existing option")));
                    for(const o of field.options){const choice=this.option(o.value,o.text+' ['+o.value+']');if(String(o.control_field??'').trim()!==''){choice.disabled=true;choice.textContent+=' · '+translateUI("Dependent option");}target.append(choice);}
                    target.value=decision?.target||'';detail.append(target);
                }else if(action==='create'){
                    detail.append(this.text('span',translateUI("Option «{0}» will be created",this.upperFirst(entry.source)),'lb-preview'));
                }else if(action==='skip'){
                    detail.append(this.text('small',translateUI("Update: keep the previous value if all options are skipped. Create: leave empty."),'lb-hint'));
                    if(field.required){const label=this.text('label','','lb-checkbox'),check=this.doc.createElement('input');check.type='checkbox';check.dataset.optionEmpty='';check.checked=Boolean(decision.allow_empty);check.disabled=frozen;label.append(check,this.doc.createTextNode(translateUI("Allow this required field to be empty for new articles")));detail.append(label);}
                }else{
                    const guess=this.guessOption(field,entry),found=field.options.find(o=>o.value===guess);
                    if(found){detail.append(this.text('small',entry.suggestion?translateUI("Similar range — check the boundary: ")+found.text:translateUI("Looks like «{0}»",found.text),'lb-hint'));const accept=this.text('button',translateUI("Accept"),'lb-button');accept.type='button';accept.dataset.optionAccept=found.value;accept.disabled=frozen;detail.append(accept);}
                }
                if(detail.childNodes.length)body.append(detail);
                row.append(pick,body);box.append(row);
            }
            if(!this.optionPageEntries.length&&field)box.append(this.text('p',translateUI("Nothing here. Change the filter or search."),'lb-help lb-vempty'));
            box.hidden=!field;
            const onPageSources=new Set(this.optionPageEntries.map(entry=>entry.source));
            this.optionSelected=new Set([...this.optionSelected].filter(source=>onPageSources.has(source)));
            const selected=this.optionSelected.size;
            this.$('option-selected').textContent=selected?translateUI("Selected: {0}",selected):'';
            this.$('option-bulkbar').hidden=frozen||!field;
            this.$('option-selected-actions').hidden=!selected;
            const bulkTarget=this.$('option-bulk-target');bulkTarget.replaceChildren(this.option('',translateUI("Choose an existing option")));
            for(const o of field?.options||[]){const choice=this.option(o.value,o.text+' ['+o.value+']');choice.disabled=String(o.control_field??'').trim()!=='';bulkTarget.append(choice);}
            bulkTarget.value=this.bulkTargets?.[field?.name]??'';
            this.renderBulkControls();
            const allCount=this.bulkOptionEntries(field).length;
            this.$('bulk-all').textContent=translateUI("Create for all unresolved in this field ({0})",allCount);
            this.$('bulk-all').hidden=!allCount||Boolean(selected)||filter==='done';
            this.$('bulk-all').disabled=frozen||!allCount;
            const checkAll=this.$('option-checkall');
            const onPage=this.optionPageEntries.filter(entry=>this.optionSelected.has(entry.source)).length;
            checkAll.disabled=frozen||!this.optionPageEntries.length;
            checkAll.checked=onPage>0&&onPage===this.optionPageEntries.length;
            checkAll.indeterminate=onPage>0&&!checkAll.checked;
            this.$('option-reload').hidden=!field;
            this.$('option-prev').disabled=this.busy||this.optionPage===0;this.$('option-next').disabled=this.busy||this.optionPage+1>=pages;this.$('option-check').hidden=!this.dirty||!this.optionsEditable();this.$('option-check').disabled=this.busy||frozen||Boolean(this.job?.settings_editable&&this.mappingProblems().length);
            this.renderFlow();
        }
        renderBulkControls(){
            const action=this.$('option-bulk-action').value,field=this.currentOptionField();
            const disabled=this.busy||!this.optionsEditable()||!this.optionSelected?.size;
            const target=this.$('option-bulk-target');
            target.hidden=action!=='map';target.disabled=disabled;
            this.$('option-bulk-empty-label').hidden=action!=='skip'||!field?.required;
            this.$('option-bulk-empty').disabled=disabled;
            for(const kind of ['create','map','skip']){
                const button=this.$('bulk-'+kind);button.hidden=action!==kind;
                button.disabled=disabled||(kind==='map'&&!target.value);
            }
        }
        selectTab(name,focus=false){
            if(!STEPS.includes(name)||this.$('tab-'+name).disabled)return;
            const changed=this.activeTab!==name;
            this.activeTab=name;
            for(const key of STEPS){
                const active=key===name;
                this.$('panel-'+key).hidden=!active;
                this.$('tab-'+key).setAttribute('aria-selected',String(active));
                this.$('tab-'+key).tabIndex=active?0:-1;
            }
            const nav=this.$('tab-file').parentElement;
            nav.style.setProperty('--lb-step-progress',STEPS.indexOf(name)*25+'%');
            this.renderFlow();
            if(changed){
                const tab=this.$('tab-'+name),offset=tab.offsetLeft,overflow=offset+tab.offsetWidth-nav.clientWidth;
                if(overflow>nav.scrollLeft||offset<nav.scrollLeft)nav.scrollTo({left:offset-10,behavior:global.matchMedia?.('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
            }
            if(focus)this.$('tab-'+name).focus({preventScroll:true});
        }
        renderTabs(){
            const st=this.job?.status,cnt=this.job?.counts||{};
            const prepared=this.job&&!['uploaded','preparing'].includes(st);
            for(const key of ['mapping','values','settings'])this.$('tab-'+key).disabled=!prepared;
            this.$('tab-run').disabled=!this.job||!(this.job.transfer_available||this.job.has_run||this.job.job_action||['importing','finished','finished_errors'].includes(st));
            this.$('tab-file').classList.toggle('lb-step-done',Boolean(prepared));
            this.$('tab-mapping').classList.toggle('lb-step-done',Boolean(prepared&&st!=='staged'));
            this.$('tab-values').classList.toggle('lb-step-done',Boolean(['validated','importing','finished','finished_errors'].includes(st)&&!cnt.action_required&&!this.dirty));
            this.$('tab-values').classList.toggle('lb-step-attn',Boolean(cnt.action_required));
            this.$('tab-settings').classList.toggle('lb-step-done',this.$('tab-run').disabled===false&&!this.dirty);
            const tab=STEPS.includes(this.activeTab)&&!this.$('tab-'+this.activeTab).disabled?this.activeTab:'file';
            this.selectTab(tab);
            this.$('category-label').textContent=this.$('category-from-file').checked?translateUI("Fallback for empty cells (optional)"):translateUI("JReviews category");
            this.$('validation-help').hidden=true;
        }
        async saveJobPreference(){
            const save=this.$('save-job').checked;
            if(!this.job)return;
            await this.task(async()=>{this.accept(await this.api('savejob',{job_id:this.job.id,revision:this.job.revision,save_job:save}));await this.loadCatalog();this.notify(save?translateUI("Job saved in history."):translateUI("Job hidden from history. The current import can continue."));});
        }
        renderFlow(){
            this.renderFinalCleanup();
            const status=this.job?.status,counts=this.job?.counts||{};
            let action=null,message='';
            if(this.pendingFile||!status){action='upload';message=this.pendingFile?translateUI("File selected. Click \"Upload file\" — preparation starts automatically."):translateUI("Select a file and click \"Upload file\". Choose its category when mapping fields.");}
            else if(['uploaded','preparing'].includes(status)){action=null;message=this.busy?translateUI("Preparing the file automatically: reading columns and rows."):translateUI("Preparation is paused. Click \"Refresh status\" to continue.");}
            else if(['staged','configured'].includes(status)){action='save';message=this.mappingProblems().length?translateUI("File prepared. Open Mapping to choose sources for required fields or explicitly skip them."):translateUI("Mapping is ready. Click \"Validate mapping and changes\".");}
            else if(status==='validating'){action='validate';message=this.busy?translateUI("Validating rows and comparing values with the database."):translateUI("Validation is paused. Click \"Continue validation\".");}
            else if(status==='validated'){
                if(this.dirty){action=this.job?.settings_editable?'save':'option-check';message=translateUI("Mapping has changed. Validate it again before importing.");}
                else if(counts.missing){message=translateUI("Choose what to do with missing IDs, then continue the import.");}
                else if(counts.valid||counts.valid_update||counts.creating||counts.incomplete||counts.import_error){action='import';message=translateUI("Validation complete: create {0}, update {1}, unchanged {2}. Review the results below if needed, then start the import.",counts.valid||0,counts.valid_update||0,counts.unchanged||0);}
                else if(counts.action_required){action='option-check';message=translateUI("Action required: {0}. Choose solutions in Field values and validate again. Ready rows can be imported separately.",counts.action_required);}
                else if(counts.error||counts.source_error){action='retry';message=translateUI("No rows are ready to write. Review errors in the collapsed results section below.");}
                else message=translateUI("No writes are needed: rows are unchanged, duplicated or skipped. Results are below.");
            }
            else if(['publishing','rolling_back'].includes(status)){action='resume-job-action';message=translateUI("Processed: {0}. Errors: {1}. If paused, click Resume action.",this.job.job_action?.done||0,this.job.job_action?.errors||0);}
            else if(status==='importing'){action='import';message=this.busy?translateUI("Applying validated changes."):translateUI("Import is paused. Click \"Continue import\".");}
            else if(status==='cleaning'){message=translateUI("Cleaning import files and data…");}
            else if(status==='finished_errors'){action='retry';message=translateUI("Processing completed with errors. Review the results below or retry the errors.");}
            else message=translateUI("Import completed. Results and detailed changes are available in the collapsed section below.");
            if(this.dirty&&!this.job?.settings_editable&&this.job?.options_editable){action='option-check';message=translateUI("Decisions for remaining rows changed. Validate again in Field values.");}
            if(this.activeTab==='values'&&this.dirty&&this.optionsEditable()&&!this.$('option-check').disabled){action='option-check';message=translateUI("Mappings have changed. Click “{0}” to apply your decisions and recalculate the results.",this.$('option-check').textContent);}
            if(this.needsSheetChoice()){action='prepare';message=translateUI("This file has multiple worksheets. Choose a worksheet and click Continue.");}
            const running=Boolean(this.busy&&this.operation);
            if(running){const messages={upload:translateUI("Uploading and preparing the file…"),validate:translateUI("Validating the mapping and recalculating counters…"),import:this.job?.run_scope==='create'?translateUI("Creating articles. Counters update as processing continues…"):this.job?.run_scope==='update'?translateUI("Updating articles. Counters update as processing continues…"):translateUI("Updating and creating articles. Counters change as batches finish…"),prepare:translateUI("Preparing the selected worksheet…"),open:translateUI("Loading the job…"),refresh:translateUI("Refreshing job status…"),cleanup:translateUI("Cleaning import files and data…")};message=messages[this.operation]||translateUI("Processing data…");}
            this.$('next-step').dataset.busy=String(running);this.$('counts').setAttribute('aria-busy',String(running));
            if(action==='retry'&&this.job?.counts.action_error&&this.$('retry').disabled){action=this.job.job_action?.type==='publish'?'publish-job':null;message=translateUI("Retry publication or rollback under Job actions. Do not rerun the ordinary import.");}
            const executable=this.job?.runnable||{create:counts.valid||0,update:counts.valid_update||0};
            if(!this.dirty&&['validated','importing','finished','finished_errors'].includes(status)&&(executable.create>0||executable.update>0))action=executable.create>0&&executable.update>0?'import':executable.create>0?'import-create':'import-update';
            for(const id of ['upload','prepare','save','validate','import','import-create','import-update','retry','option-check','resume-job-action','publish-job'])this.$(id).classList.toggle('lb-primary',id===action);
            this.$('option-check').classList.toggle('lb-check-next',action==='option-check'&&!this.busy&&!this.$('option-check').disabled);
            this.$('tab-mapping').classList.toggle('lb-tab-next',action==='save'&&this.activeTab==='file');
            if(this.uploadCancelled&&this.operation==='upload')message=translateUI("Cancelling upload and removing temporary data…");
            this.renderOperationProgress(message,running);
            const loaded=Boolean(this.job&&!this.pendingFile);
            const picker=this.$('file-picker');if(picker)picker.hidden=loaded;
            const delimiter=this.$('delimiter-control');if(delimiter)delimiter.hidden=!/\.csv$/i.test(this.$('file')?.files?.[0]?.name||'');
            const change=this.$('change-file');if(change){change.hidden=!loaded;change.disabled=this.busy;}
            const sheetFile=this.$('sheet-file');if(sheetFile){sheetFile.hidden=!this.needsSheetChoice()||Boolean(this.pendingFile);sheetFile.textContent=this.job?.filename||'';sheetFile.title=this.job?.filename||'';}
            const prepareArea=this.$('prepare-area');if(prepareArea)prepareArea.hidden=!this.job||Boolean(this.pendingFile)||((this.job.sheets?.length||0)<2&&this.job.status!=='uploaded');
            const tab=this.activeTab||'file';
            const slot=this.$(tab+'-actions'),toolbar=this.$('operation-actions');
            this.$('transfer-panel').hidden=tab!=='run'||!this.job?.transfer_available;
            this.$('download-transfer').disabled=this.busy||Boolean(this.dirty);
            if(toolbar.parentElement!==slot)slot.append(toolbar);
            const statusSlot=this.$(tab==='run'?'run-status':'file-status'),statusBox=this.$('job-info');
            if(statusBox.parentElement!==statusSlot)statusSlot.append(statusBox);
            statusBox.hidden=!this.job||(tab==='file'&&this.needsSheetChoice()&&!this.pendingFile);
            const setup=tab==='settings',run=tab==='run',runningImport=status==='importing';
            this.$('prepare').hidden=status!=='uploaded'||Boolean(this.job?.transfer_pending);
            const visible={
                validate: (setup&&Boolean(this.job?.settings_editable))||status==='validating',
                retry: (setup||run)&&!this.$('retry').disabled&&Boolean(counts.error||counts.import_error||counts.incomplete),
                pause: Boolean(this.busy&&!this.stop&&['upload','prepare','validate','import','jobaction'].includes(this.operation)),
                refresh: (setup||run)&&!this.busy,
                report: run&&!this.busy,
            };
            for(const id of ['import','import-create','import-update']){
                const scope=id==='import'?'all':id.slice(7);
                const available=scope==='all'?executable.create>0&&executable.update>0:executable[scope]>0;
                const resume=run&&runningImport&&scope===this.job.run_scope;
                visible[id]=!this.busy&&(resume||(available&&((setup&&!runningImport)||(run&&!runningImport))&&['validated','finished','finished_errors'].includes(status)));
                if(resume)this.$(id).textContent=translateUI('Continue import');
                else this.$(id).textContent=this.actionLabels?.[id]||this.$(id).textContent;
                if(resume)this.$(id).disabled=Boolean(this.dirty);
            }
            this.$('validate').textContent=this.$('validate').dataset[status==='validating'?'resume':'check'];
            for(const [id,show] of Object.entries(visible))this.$(id).hidden=!show;
            toolbar.hidden=!this.job||!Object.values(visible).some(Boolean);
            const secondary=this.$('secondary-actions'),more=this.$('more-actions');
            if(secondary?.append){
                for(const id of ['refresh','retry','report']){const button=this.$(id),target=run?secondary:toolbar;if(button.parentElement!==target)target.append(button);}
                for(const id of ['import-create','import-update']){const button=this.$(id),target=run&&visible.import?secondary:toolbar;if(button.parentElement!==target)target.append(button);}
                more.hidden=!run||!this.job;
                if(this.busy)more.open=false;
            }

            this.$('missing-area').hidden=!setup||!counts.missing;
            this.$('to-settings').hidden=!this.job?.settings_editable;
            this.$('to-settings').disabled=this.busy;
        }

        showValue(value){return value==null?translateUI("[not set]"):value===''?translateUI("[empty]"):String(value);}
        async readResults(page=0){
            if(!this.job)return false;const id=this.job.id,filter=this.resultFilter,sequence=this.resultReadSequence=(this.resultReadSequence||0)+1;
            try{const data=await this.api('status',{job_id:id,page,filter});if(this.job?.id!==id||sequence!==this.resultReadSequence||filter!==this.resultFilter)return false;
                // Read-only requests must never replace a newer import revision or stop its loop.
                this.accept({...data,job:this.job});return true;
            }catch(error){if(this.job?.id===id&&sequence===this.resultReadSequence)this.notify(error.message,true);return false;}
        }
        async filterResults(){this.resultFilter=this.$('result-filter').value;return this.readResults(0);}
        async showResults(filter){
            if(!this.job)return;this.$('result-filter').value=filter;
            if(!await this.filterResults())return;
            this.$('results-area').open=true;this.$('results-area').scrollIntoView({behavior:global.matchMedia?.('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});this.$('result-filter').focus({preventScroll:true});
        }
        scrollToDashboard(){this.$('run-area').scrollIntoView({behavior:global.matchMedia?.('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});}
        async page(delta){return this.readResults(this.pagination.page+delta);}
        cancelUpload(){
            if(this.busy&&this.operation==='upload'){
                this.uploadCancelled=true;this.stop=true;this.uploadController?.abort();this.renderButtons();
                this.notify(translateUI("Cancelling upload and removing temporary data…"));return;
            }
            if(!this.busy&&this.pendingCancellationToken)this.task(async()=>{const token=this.pendingCancellationToken;await this.discardUpload(token);this.pendingCancellationToken=null;if(this.job?.id===token){this.job=null;this.rows=[];this.samples=[];this.renderJob();}await this.loadCatalog();this.notify(translateUI("Upload cancelled. Temporary files removed."));},'cleanup');
        }
        async discardUpload(token){
            for(let attempt=0;attempt<6;attempt++){
                try{const data=await this.api('cancelupload',{job_id:token});if(data.cleanup?.errors?.length)throw new Error(data.cleanup.errors.join('; '));if(data.cleanup?.pending){attempt--;continue;}return data;}
                catch(error){if(!/another job|\u0434\u0440\u0443\u0433\u043e\u0435 \u0437\u0430\u0434\u0430\u043d\u0438\u0435/i.test(error.message)||attempt===5)throw error;await new Promise(resolve=>global.setTimeout(resolve,500*(attempt+1)));}
            }
        }
        async upload(){
            if(this.busy)return;
            if(this.pendingCancellationToken){this.notify(translateUI("Transfer stopped, but cleanup is incomplete. Click Cancel upload again."),true);return;}
            this.uploadCancelled=false;this.uploadTicket=null;this.uploadController=new AbortController();
            await this.task(async()=>{
                let accepted=false;
                try{
                    this.resultFilter='all';const file=this.$('file').files[0];if(!file)throw new Error(translateUI("Select a file."));this.scrollToDashboard();
                    const reserved=await this.api('startupload');this.uploadTicket=reserved.upload_token;
                    if(this.uploadCancelled)throw new DOMException('Request aborted','AbortError');
                    let data;
                    if(/\.zip$/i.test(file.name))data=await this.api('uploadtransfer',{upload_token:this.uploadTicket,confirm_ids:this.$('transfer-confirm-ids').checked,save_job:this.$('save-job').checked},file,this.uploadController.signal);
                    else{
                        const category=this.$('category').value,mode=this.$('mode').value,publication=this.$('publication').value,applyPublication=this.$('apply-publication').checked;
                        data=await this.api('upload',{upload_token:this.uploadTicket,delimiter:this.$('delimiter').value,save_job:this.$('save-job').checked},file,this.uploadController.signal);
                        data.job.settings.category_id=Number(category)||0;data.job.settings.mode=mode;data.job.settings.state=Number(publication);data.job.settings.apply_publication=applyPublication;data.job.settings.category_from_file=this.$('category-from-file').checked;
                    }
                    if(this.uploadCancelled)throw new DOMException('Request aborted','AbortError');
                    accepted=true;this.pendingFile=false;this.$('file').value='';this.renderPicker(this.$('file'));this.selectTab('file');this.accept(data,true);this.notify('');await this.prepareFile();
                    if(this.uploadCancelled)throw new DOMException('Request aborted','AbortError');
                }catch(error){
                    if(this.uploadTicket&&(this.uploadCancelled||!accepted)){
                        try{await this.discardUpload(this.uploadTicket);}
                        catch(cleanupError){this.pendingCancellationToken=this.uploadTicket;throw new Error(translateUI("Transfer stopped, but cleanup is incomplete. Click Cancel upload again.")+' '+cleanupError.message);}
                    }
                    if(this.uploadCancelled){
                        if(this.job?.id===this.uploadTicket){this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();}
                        this.pendingFile=false;this.$('file').value='';this.renderPicker(this.$('file'));await this.loadCatalog();this.notify(translateUI("Upload cancelled. Temporary files removed."));return;
                    }
                    throw error;
                }finally{this.uploadController=null;this.uploadTicket=null;}
            },'upload');
        }
        renderRetentionNotice(){
            const panel=this.$('retention-actions'),job=this.job;if(!panel)return;
            const visible=Boolean(job&&['finished','finished_errors'].includes(job.status)&&!job.cleanup_finalized&&(job.retention_expires||job.retention_saved));
            panel.hidden=!visible;if(!visible)return;
            const seconds=Math.max(0,Number(job.retention_expires)-Math.floor(Date.now()/1000));
            const hours=Math.floor(seconds/3600),minutes=Math.ceil((seconds%3600)/60);
            this.$('retention-notice').textContent=job.retention_blocked?translateUI('Cleanup is paused while incomplete writes need recovery.'):job.retention_saved?translateUI("This job is saved until you remove it."):seconds?translateUI("Temporary import data will be cleaned up in approximately {0} h {1} min.",hours,minutes):translateUI("The retention period has ended. Cleanup is pending.");
            this.$('quick-transfer').hidden=!job.transfer_available;
            this.$('quick-transfer').disabled=this.busy||Boolean(this.dirty);
            this.$('quick-rollback').hidden=!job.actions?.rollback;
            this.$('quick-rollback').disabled=this.busy||Boolean(this.dirty);
        }
        renderFinalCleanup(){
            this.renderRetentionNotice();
            const cancel=this.$('cancel-upload');if(cancel){cancel.hidden=!(this.busy&&this.operation==='upload')&&!this.pendingCancellationToken;cancel.disabled=this.busy?(this.operation!=='upload'||Boolean(this.uploadCancelled)):false;}
            const panel=this.$('final-cleanup');if(!panel)return;
            panel.hidden=!this.job||(!['finished','finished_errors','cleaning'].includes(this.job.status)&&!(this.job.status==='validated'&&this.job.has_run))||Boolean(this.job.cleanup_finalized)||Boolean(this.busy&&this.operation!=='cleanup');
            const incomplete=this.$('final-incomplete');if(incomplete)incomplete.hidden=this.job?.status!=='validated';
            if(!panel.hidden&&this.cleanupFormJob!==this.job.id){
                this.cleanupFormJob=this.job.id;const policy=this.job.cleanup_policy;
                this.$('final-keep-job').checked=Boolean(policy?.keep_job??false);
                this.$('final-keep-rollback').checked=Boolean(policy?.keep_rollback);
                this.$('final-remove-media').checked=policy?.remove_media??false;
            }
            for(const id of ['final-keep-job','final-keep-rollback','final-remove-media'])this.$(id).disabled=this.busy||this.job?.status==='cleaning';
            this.$('final-clean').disabled=this.busy;
        }
        saveJobSelected(settings){return [true,1,'true','1'].includes(settings?.save_job);}
        async resumeMinimalCleanup(){
            if(this.busy){global.setTimeout(()=>this.resumeMinimalCleanup(),100);return;}
            const id=this.job?.id;if(!id){this.zeroCleanupPending=false;return;}
            try{await this.task(async()=>{
                let cleanup;
                do{
                    cleanup=await this.api('finishcleanup',{job_id:id,keep_job:0,keep_rollback:0,remove_media:0,stop_unfinished:0});
                    if(cleanup.errors?.length)throw Error(cleanup.errors.join(' '));
                }while(!cleanup.done);
                if(this.job?.id===id){this.job=null;this.rows=[];this.samples=[];this.renderJob();}
            },'cleanup');}finally{this.zeroCleanupPending=false;}
        }
        async finishCleanup(){
            if(!this.job||this.busy)return;
            const unfinished=this.job.status==='validated';
            const warning=unfinished?translateUI("Remaining rows will not be imported. If the job is retained, they will be marked as skipped.")+'\n\n':'';
            if(!global.confirm(warning+translateUI("Finish and clean this import? Source files, rows and rollback snapshots not selected for retention will be removed. Published listings and media will be kept.")))return;
            const id=this.job.id,options={job_id:id,stop_unfinished:unfinished,keep_job:this.$('final-keep-job').checked,keep_rollback:this.$('final-keep-rollback').checked,remove_media:this.$('final-remove-media').checked};
            await this.task(async()=>{
                let data;
                do{
                    data=await this.api('finishcleanup',options);
                    if(data.errors?.length)throw new Error(data.errors.join('; '));
                }while(!data.done);
                if(data.retained)this.accept(await this.api('status',{job_id:id}),true);
                else{this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();this.$('final-cleanup').hidden=true;}
                await this.loadCatalog();const r=data.report;
                this.notify(translateUI("Cleanup complete. Files removed: {0}; unpublished media removed: {1}; rows processed: {2}; media protected: {3}.",r.files,r.media,r.rows,r.protected_media)+(r.source_retained?' '+translateUI("The source was retained for the selected job or a dependent repeat import."):''));
            },'cleanup');
        }
        async repeatJob(){await this.task(async()=>{this.scrollToDashboard();this.resultFilter='all';this.accept(await this.api('repeatjob',{job_id:this.job.id,revision:this.job.revision}),true);this.selectTab('mapping',true);while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));await this.loadCatalog();await this.readOptionValues(true);this.notify(translateUI("The repeat job is ready. Review the results before writing."));},'validate');}
        async runJobAction(action){
            if(action==='rollback'&&!global.confirm(this.$('rollback-job').dataset.confirm))return;
            await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('beginjobaction',{job_id:this.job.id,revision:this.job.revision,action}));while(!this.stop&&['publishing','rolling_back'].includes(this.job.status))this.accept(await this.api('jobaction',{job_id:this.job.id,revision:this.job.revision}));},'jobaction');
        }
        async resumeJobAction(){await this.task(async()=>{this.scrollToDashboard();while(!this.stop&&['publishing','rolling_back'].includes(this.job.status))this.accept(await this.api('jobaction',{job_id:this.job.id,revision:this.job.revision}));},'jobaction');}
        async open(id){await this.task(async()=>{this.scrollToDashboard();this.resultFilter='all';this.accept(await this.api('status',{job_id:id}),true);if(['uploaded','preparing'].includes(this.job.status)||this.job.transfer_pending){this.selectTab('file');await this.prepareFile();}else{this.selectTab(this.job.has_run||this.job.job_action?'run':'mapping');if(this.$('category-from-file').checked&&this.$('category-column').value!=='')await this.readCategoryValues();}if(!['uploaded','preparing'].includes(this.job.status))await this.readOptionValues();this.notify('');},'open');}
        async refresh(){if(!this.job)return;await this.task(async()=>{this.scrollToDashboard();const data=await this.api('status',{job_id:this.job.id,page:this.pagination.page});this.accept(data,!this.dirty||!data.job.settings_editable);if(data.job.status==='importing')this.selectTab('run');if(this.active('prepare')||this.job.transfer_pending)await this.prepareFile();if(!this.job.settings_editable&&this.job.options_editable)await this.readOptionValues();},'refresh');}
        renderMediaSource(){
            const source=this.$('media-source')?.value||'url';this.$('media-bundle-info').hidden=source!=='bundle';this.$('media-bundle-info').textContent=translateUI("Images included in the transfer package: {0}. No upload is needed.",this.mediaBundleCount||0);this.$('media-folder-label').hidden=source!=='server';this.$('media-upload-area').hidden=source!=='upload';
            this.$('media-upload').disabled=this.busy||!this.job?.settings_editable||!this.mediaFiles?.length||(this.mediaUploaded?.size||0)>=this.mediaFiles.length;
            this.$('media-upload-stop').hidden=!(this.busy&&(this.operation==='mediaupload'||this.operation==='validate')&&this.mediaUploadRunning);this.$('media-upload-stop').disabled=Boolean(this.stop);
        }
        selectMediaFolder(files){
            const images=files.filter(file=>/\.(jpe?g|png|webp)$/i.test(file.name)),names=new Set();let total=0;
            if(!images.length)throw Error(translateUI("The folder contains no JPEG, PNG or WebP images."));
            if(images.length>5000)throw Error(translateUI("A folder can contain up to 5000 images."));
            for(const file of images){const key=file.name.toLowerCase();if(names.has(key))throw Error(translateUI("Duplicate image filename in the folder: {0}",file.name));names.add(key);if(!file.size||file.size>20*1024*1024)throw Error(translateUI("Image must be non-empty and at most 20 MiB: {0}",file.name));total+=file.size;}
            if(total>500*1024*1024)throw Error(translateUI("The folder total must not exceed 500 MiB."));
            this.notify('');this.mediaFiles=images;this.mediaUploaded=new Set();this.mediaUploadId=this.job?.id;this.$('media-source').value='upload';this.dirty=true;this.$('media-upload-status').textContent=translateUI("Selected images: {0}. Filenames must match the spreadsheet values exactly.",images.length);this.renderMediaSource();
        }
        async uploadLocalImages(){
            if(!this.job?.settings_editable)throw Error(translateUI("Images can be uploaded before importing starts."));
            this.mediaUploaded??=new Set();this.mediaUploadRunning=true;this.renderMediaSource();
            try{for(const file of this.mediaFiles||[]){if(this.stop)break;const key=file.name;if(this.mediaUploaded.has(key))continue;
                const data=await this.api('uploadimage',{job_id:this.job.id,revision:this.job.revision},file);this.accept(data);this.mediaUploaded.add(key);this.mediaUploadId=this.job.id;
                this.$('media-upload-status').textContent=translateUI("Images uploaded: {0} / {1}",this.mediaUploaded.size,this.mediaFiles.length);
            }}finally{this.mediaUploadRunning=false;this.renderMediaSource();}this.dirty=true;
        }
        applyMediaSettings(settings){
            const bundled=Object.keys(settings.media_bundle_map||{}).length;this.mediaBundleCount=bundled;this.$('media-bundle-option').hidden=!bundled;this.$('media-source').value=bundled&&settings.media_source==='upload'?'bundle':settings.media_source||'url';this.$('media-folder').value=settings.media_folder||'';this.mediaUploadId=settings.media_upload_id||this.job?.id;this.renderMediaSource();
            this.$('media-filename').value=settings.media_filename||'keep';
            this.$('media-action').value=settings.media_action==='replace'?'replace_main':settings.media_action||'default';
            this.$('media-main').checked=Boolean(settings.media_main);
            this.renderMediaPolicy();
        }
        renderMediaPolicy(){
            const policy=this.$('media-action').value;
            this.$('replace-all-help').hidden=policy!=='replace_all';
            this.$('replace-main-help').hidden=policy!=='replace_main';
            this.$('media-main-label').hidden=policy==='replace_main';
        }
        settings(){this.capture();return {mode:this.$('mode').value||'auto',media_source:this.$('media-source').value==='bundle'?'upload':this.$('media-source').value||'url',media_bundle_clear:this.$('media-source').value!=='bundle',media_folder:this.$('media-folder').value||'',media_upload_id:this.mediaUploadId||this.job?.id||'',media_action:this.$('media-action').value,media_main:this.$('media-main').checked,media_filename:this.$('media-filename').value||'keep',title_fallback:this.$('title-fallback').checked,match:this.$('match').value||'id',mapping:this.mapping,field_mapping:this.fieldMapping,skip_fields:this.skipFields,defaults:this.defaults,category_id:this.$('category').value,category_from_file:this.$('category-from-file').checked,category_map:this.categoryMap||[],owner_id:this.$('owner').value,state:this.$('publication').value,apply_publication:this.$('apply-publication').checked,source_namespace:this.$('source').value,copy_name:this.$('copy-name').checked,match_field:this.$('match-field').value,clear_fields:this.clearFields,create_options:false,option_mapping:Object.fromEntries(Object.entries(this.optionMapping||{}).map(([name,rules])=>[name,rules.filter(r=>r.action)]))};}
        async configure(){await this.validate('mapping');}
        async validate(origin=this.activeTab){await this.task(async()=>{
            if(this.$('media-source').value==='upload'&&this.mediaFiles?.length){await this.uploadLocalImages();if(this.stop)return;}
            if(!this.job.settings_editable&&this.job.options_editable){this.scrollToDashboard();const mapping=Object.fromEntries(Object.entries(this.optionMapping||{}).map(([name,rules])=>[name,rules.filter(r=>r.action)]));this.accept(await this.api('resolveoptions',{job_id:this.job.id,revision:this.job.revision,option_mapping:mapping}),true);while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));await this.readOptionValues(true);return;}
            const configure=this.job.status==='staged'||(this.job.status==='configured'&&this.dirty)||(this.job.status==='validated'&&this.job.settings_editable);if(configure&&this.mappingProblems().length)throw new Error(this.mappingProblems().join(' '));this.scrollToDashboard();if(configure)this.accept(await this.api('configure',{job_id:this.job.id,revision:this.job.revision,settings:this.settings()}),true);
            while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));
            if(!this.stop&&this.job.status==='validated'){
                await this.readOptionValues(false);
                if(origin==='mapping'||this.job.counts.action_required)this.selectTab('values',true);
            }
            this.notify(this.stop?translateUI("Validation paused after the batch. Click \"Continue validation\" to proceed."):'');
        },'validate');}
        active(op){return {prepare:['uploaded','preparing'],validate:['configured','validating'],import:['importing']}[op].includes(this.job.status);}
        needsSheetChoice(){return this.job?.status==='uploaded'&&!this.job.transfer_pending&&(this.job.sheets?.length||0)>1;}
        async prepareFile(){
            if(this.needsSheetChoice()&&this.$('sheet').value===''){this.selectTab('file');this.notify('');return;}
            while(!this.stop&&this.active('prepare'))this.accept(await this.api('prepare',{job_id:this.job.id,revision:this.job.revision,sheet:this.job.transfer_sheet??(this.$('sheet').value||0)}));
            if(this.job.transfer_pending&&this.stop)return;
            if(this.job.status==='staged'&&this.job.transfer_pending){
                this.accept(await this.api('restoretransfer',{job_id:this.job.id,revision:this.job.revision}),true);
                this.selectTab('settings',true);
                while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));
                if(this.job.status==='validated'){
                    if(this.$('category-from-file').checked&&this.$('category-column').value!=='')await this.readCategoryValues();
                    await this.readOptionValues(false);
                    this.selectTab('run',true);
                    this.notify(this.$('upload').dataset.transferMessage);
                }
                return;
            }
            if(this.job.status==='staged'){this.mapping={};this.defaults={};this.fieldSources={};this.explicitSkips=new Set();this.copyNames=true;this.clearFields=[];this.optionMapping={};this.optionFields=[];this.renderOptionValues();this.categoryMap=[];this.categoryValues=[];this.categoryValuesKey=null;this.$('category-column').value='';this.pagination={page:0,pages:1};this.renderMapping(true);this.selectTab('mapping');if(this.$('category-from-file').checked&&this.$('category-column').value!=='')await this.readCategoryValues();}
        }
        async changeSheet(){
            if(this.job?.status==='uploaded'){this.renderButtons();return;}
            if(!this.job||!['staged','configured'].includes(this.job.status))return;
            const sheet=this.$('sheet').value;
            await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('sheet',{job_id:this.job.id,revision:this.job.revision,sheet}),true);this.$('sheet').value=sheet;await this.prepareFile();},'prepare');
        }
        async loop(op){await this.task(async()=>{
            if(op==='prepare'){await this.prepareFile();return;}
            while(!this.stop&&this.active(op))this.accept(await this.api(op,{job_id:this.job.id,revision:this.job.revision}));
            if(this.stop)this.notify(translateUI("Processing paused after the batch. You can continue."));else this.notify('');
        },op);}
        async startImport(scope=null){
            if(!this.job||this.busy)return;
            if(this.dirty){this.notify(translateUI("Revalidate the changed mapping before importing."),true);return;}
            if(this.job.status==='importing'){this.selectTab('run',true);await this.loop('import');return;}
            const runnable=this.job.runnable||{create:this.job.counts.valid||0,update:this.job.counts.valid_update||0};
            if(scope===null)scope=runnable.create>0&&runnable.update>0?'all':runnable.create>0?'create':'update';
            if(scope==='all'&&!(runnable.create>0&&runnable.update>0)){this.notify(translateUI("Choose an available action: create or update."));return;}
            const create=scope==='update'?0:runnable.create,update=scope==='create'?0:runnable.update;
            if(!create&&!update){this.notify(translateUI("No records are ready for this operation. Check the mapping and errors."));return;}
            if(!global.confirm(translateUI("Apply import: create {0}, update {1}? Only validated changes of the selected type will be applied.",create,update)))return;
            await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('beginimport',{job_id:this.job.id,revision:this.job.revision,scope}));this.selectTab('run',true);while(!this.stop&&this.active('import'))this.accept(await this.api('import',{job_id:this.job.id,revision:this.job.revision}));if(!this.job.settings_editable&&this.job.options_editable)await this.readOptionValues();},'import');
        }
        async resolveMissing(choice,rowId=0){await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('resolve',{job_id:this.job.id,revision:this.job.revision,choice,row_id:rowId}));while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));this.notify(translateUI("Decision saved. Check counters and errors before starting. Creating articles requires a title and category."));},'validate');}
        async retry(){await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('retry',{job_id:this.job.id,revision:this.job.revision}));while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));if((this.job.runnable?.all??0)>0)this.selectTab('run',true);this.notify(translateUI("Errors revalidated. Completed creations and updates were not repeated."));},'validate');}
        async saveProfile(){await this.task(async()=>{this.setCatalog(await this.api('profile',{job_id:this.job.id,title:this.$('profile-title').value}));this.notify(translateUI("Profile saved."));});}
        applyProfile(id){
            const profile=this.catalog.profiles.find(p=>String(p.id)===String(id));if(!profile||!this.job)return;
            const settings=JSON.parse(profile.settings),oldHeaders=JSON.parse(profile.headers),mapping={};
            const assignments=settings.field_mapping||Object.fromEntries(Object.entries(settings.mapping||{}).filter(([,name])=>name).map(([index,name])=>[name,Number(index)]));
            for(const [name,index] of Object.entries(assignments)){const header=oldHeaders[Number(index)],positions=this.job.headers.map((h,i)=>h===header?i:-1).filter(i=>i>=0);if(positions.length===1)mapping[name]=positions[0];}
            this.applyMediaSettings(settings);if((settings.media_source||'url')==='upload')this.mediaUploadId=this.job?.id;this.$('title-fallback').checked=settings.title_fallback??true;this.optionMapping=JSON.parse(JSON.stringify(settings.option_mapping||{}));this.optionFields=[];this.renderOptionValues();this.$('mode').value=settings.mode||'auto';this.$('match').value=settings.match||'id';this.defaults={...settings.defaults};this.clearFields=[...(settings.clear_fields||[])];this.matchField=settings.match_field||'';this.$('category').value=String(settings.category_id);this.$('owner').value=settings.owner_id;this.$('publication').value=String(settings.state);this.$('apply-publication').checked=Boolean(settings.apply_publication);this.$('source').value=settings.source_namespace;this.$('category-from-file').checked=Boolean(settings.category_from_file);this.restoreFields({...settings,field_mapping:mapping});this.renderMapping(false);if(this.$('category-from-file').checked&&this.$('category-column').value!=='')this.task(()=>this.readCategoryValues());this.notify(translateUI("Profile matched by headers. Review its fields and category."));
        }
        renderResultMetrics(job){
            const counts=job.counts;const metrics=[[translateUI("Total"),job.total],[translateUI("Awaiting validation"),counts.staged||0],[translateUI("To create"),counts.valid||0],[translateUI("To update"),counts.valid_update||0],[translateUI("Unchanged"),counts.unchanged||0],[translateUI("Duplicates"),counts.duplicate||0],[translateUI("Action required"),counts.action_required||0],[translateUI("Errors"),(counts.source_error||0)+(counts.error||0)+(counts.import_error||0)+(counts.incomplete||0)+(counts.action_error||0)],[translateUI("Created"),counts.created||0],[translateUI("Updated"),counts.updated||0]];this.$('counts').replaceChildren();
            const links={[translateUI("Total")]:'all',[translateUI("Awaiting validation")]:'staged',[translateUI("Created")]:'created',[translateUI("Updated")]:'updated',[translateUI("Action required")]:'action',[translateUI("To create")]:'create',[translateUI("To update")]:'update',[translateUI("Unchanged")]:'unchanged',[translateUI("Duplicates")]:'duplicates',[translateUI("Errors")]:'errors'};
            for(const [name,value] of metrics){const filter=links[name],node=this.text(filter?'button':'div','','lb-metric');if(filter){node.type='button';node.classList.add('lb-metric-link');node.dataset.resultFilter=filter;node.setAttribute('aria-label',translateUI("Show {0}: {1}",name,value));node.setAttribute('aria-pressed',String(this.resultFilter===filter));}if(Number(value)>0){node.classList.add('lb-metric-active');if(name===translateUI("Errors"))node.classList.add('lb-metric-error');else if(name===translateUI("Action required"))node.classList.add('lb-metric-warning');else if([translateUI("Created"),translateUI("Updated")].includes(name))node.classList.add('lb-metric-success');}node.append(this.text('strong',value),this.text('small',name));this.$('counts').append(node);}
            this.$('secondary-counts').replaceChildren();for(const [name,value] of [[translateUI("Skipped"),counts.skipped],[translateUI("IDs not found"),counts.missing]])if(value){const tile=this.text('button',`${name}: ${value}`,'lb-button');tile.type='button';tile.dataset.resultFilter=name===translateUI("Skipped")?'skipped_only':'missing';tile.setAttribute('aria-pressed',String(this.resultFilter===tile.dataset.resultFilter));this.$('secondary-counts').append(tile);};if(job.media_progress?.total)this.$('secondary-counts').append(this.text('span',translateUI("Images: {0} of {1}",job.media_progress.done||0,job.media_progress.total)));
            if(job.job_action)this.$('secondary-counts').append(this.text('span',translateUI("Processed: {0}. Errors: {1}.",job.job_action.done||0,job.job_action.errors||0)));
        }
        async prepareTransferDownload(options={media:'available',report:0}){await this.task(async()=>{this.scrollToDashboard();do{const data=await this.api('preparetransfer',{job_id:this.job.id,revision:this.job.revision,...options});this.transferProgress=data.transfer;this.$('transfer-progress').textContent=['collect','reset'].includes(data.transfer.phase)?translateUI("Collecting images for transfer…"):translateUI("Transfer media: {0} / {1}",data.transfer.done,data.transfer.total);this.renderButtons();}while(!this.stop&&!this.transferProgress.ready);if(this.transferProgress.ready){if(this.transferProgress.skipped)this.notify(translateUI('Transfer package is ready. Unavailable images skipped: {0}.',this.transferProgress.skipped));this.download('all','downloadtransfer');}},'transfer');}
        download(filter='all',op='report'){const form=this.doc.createElement('form');form.method='POST';form.action=this.config.url;form.target='_blank';for(const [name,value] of Object.entries({[this.config.token]:'1',op,job_id:this.job.id,revision:this.job.revision,filter})){const field=this.doc.createElement('input');field.type='hidden';field.name=name;field.value=value;form.append(field);}this.doc.body.append(form);form.submit();form.remove();}
    }
    global.ListingBridgeApp=ListingBridgeApp;
    if(global.document){const start=()=>{if(global.document.getElementById('listingbridge-import-root')){const options=global.Joomla?.getOptions('com_listingbridge');if(options)new ListingBridgeApp(options).init();}};if(global.document.readyState==='loading')global.document.addEventListener('DOMContentLoaded',start);else start();}
})(typeof window!=='undefined'?window:globalThis);
