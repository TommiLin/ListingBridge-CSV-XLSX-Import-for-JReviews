(function (global) {
    'use strict';
    const translationOptions=global.Joomla?.getOptions('com_rateworkimport')||{};
    function translateUI(key,...values){const text=translationOptions.translations?.[key]??key;return text.replace(/\{(\d+)\}/g,(_,index)=>String(values[Number(index)]??''));}

    const labels={id:translateUI("ID существующего материала Joomla"),title:translateUI("Название материала"),introtext:translateUI("Краткое описание"),fulltext:translateUI("Полное описание"),alias:translateUI("Alias / адрес"),catid:translateUI("ID категории"),created_by:translateUI("ID автора"),created:translateUI("Дата создания (UTC)"),publish_up:translateUI("Начало публикации (UTC)"),publish_down:translateUI("Окончание публикации (UTC)"),metakey:translateUI("Мета-ключевые слова"),metadesc:translateUI("Мета-описание"),state:translateUI("Публикация: 0 / 1"),access:translateUI("ID уровня доступа"),language:translateUI("Код языка"),source_key:translateUI("Внешний ключ источника (не поле БД)")};
    Object.assign(labels,{media_jr_logo:translateUI('JReviews: логотип — URL'),media_jr_cover:translateUI('JReviews: обложка — URL'),media_jr_gallery:translateUI('JReviews: галерея — URL'),media_joomla_intro:translateUI('Joomla: вступительное изображение — URL'),media_joomla_full:translateUI('Joomla: основное изображение — URL')});
    const states={cleaning:translateUI('Очищаем файлы и данные импорта…'),publishing:translateUI('Публикация материалов'),rolling_back:translateUI('Откат изменений'),uploaded:translateUI("Файл загружен"),preparing:translateUI("Подготовка"),staged:translateUI("Данные подготовлены"),configured:translateUI("Настройки сохранены"),validating:translateUI("Проверка"),validated:translateUI("Проверка завершена"),importing:translateUI("Создание материалов"),finished:translateUI("Готово"),finished_errors:translateUI("Завершено с ошибками")};
    const HARD=['url','email','phone','date','number'];
    const HOW={id:translateUI("по ID Joomla"),source_key:translateUI("по внешнему ключу из журнала"),title:translateUI("по названию в категории"),field:translateUI("по полю JReviews")};
    const STOP=new Set(['id','of','the','and','и','і','та','в','у','по','для']);
    const norm=text=>String(text??'').toLowerCase().replace(/ё/g,'е').replace(/[ʼ’'`]/g,'').replace(/[_\-./\\()\[\]:,;]+/g,' ').replace(/\s+/g,' ').trim();
    const tokens=text=>norm(text).split(' ').filter(token=>token&&!STOP.has(token));
    const STD_SYNONYMS=[
        ['title',/^(name|title|company|company name|employer|employer name|listing title|назва|назва компанії|назва роботодавця|назва організації|название|название компании|название работодателя|название организации|компания|компанія|роботодавець|работодатель|организация|організація)$/],
        ['introtext',/^(description|desc|summary|about|about company|intro|introtext|short description|описание|описание компании|опис|опис компанії|короткий опис|краткое описание|про компанію|о компании)$/],
        ['fulltext',/^(fulltext|full text|full description|detailed description|полное описание|повний опис)$/],
        ['alias',/^(alias|slug|url alias|алиас|аліас)$/],
        ['metadesc',/^(metadesc|meta desc|meta description|seo description|мета опис|мета описание|метаопис|метаописание)$/],
        ['metakey',/^(metakey|meta key|meta keys|meta keywords|keywords|ключевые слова|ключові слова)$/],
        ['created',/^(created|created at|date created|дата создания|дата створення)$/],
        ['publish_up',/^(publish up|publish start|начало публикации|початок публікації)$/],
        ['publish_down',/^(publish down|publish end|окончание публикации|закінчення публікації)$/],
        ['catid',/^(catid|cat id|category id|category|категория|категорія|id категории|id категорії)$/],
        ['created_by',/^(created by|author id|id автора)$/],
        ['state',/^(state|published|опубликовано|опубліковано)$/],
        ['access',/^(access|access level|уровень доступа|рівень доступу)$/],
        ['language',/^(language|lang|язык|мова)$/],
        ['source_key',/^(external id|external key|external code|source id|source key|ext id|company id|employer id|work ua id|workua id|код|код компании|код компанії|внешний id|внешний код|внешний ключ|зовнішній id|зовнішній код|зовнішній ключ|id компании|id компанії|id работодателя|id роботодавця)$/],
        ['id',/^(joomla id|id joomla|article id|content id|id материала|id матеріалу|id статьи|id статті|id карточки|id картки)$/]
    ];
    STD_SYNONYMS.push(['media_jr_logo',/^(logo|logo url|logotype|логотип|лого|url логотипа)$/],['media_jr_cover',/^(cover|cover url|обложка|обкладинка)$/],['media_jr_gallery',/^(gallery|gallery urls|галерея|фотогалерея)$/],['media_joomla_intro',/^(joomla intro image|image intro|вступительное изображение)$/],['media_joomla_full',/^(joomla full image|image fulltext|основное изображение)$/]);
    const FIELD_CONCEPTS=[
        {type:'url',header:/^(website|web site|site|url|link|homepage|home page|official site|official website|official link|официальный сайт|официальный сайт компании|офіційний сайт|офіційний сайт компанії|сайт|вебсайт|веб сайт|ссылка|посилання)$/,name:/website/,title:/(сайт|website|web site)/},
        {type:'phone',header:/^(phone|phone number|tel|telephone|mobile|телефон|тел|номер телефона|номер телефону|мобильный|мобільний)$/,name:/(phone|tel|mobile)/,title:/(телефон|phone|tel)/},
        {type:'email',header:/^(email|e mail|mail|почта|пошта|электронная почта|електронна пошта)$/,name:/mail/,title:/(mail|почт|пошт)/},
        {type:'',header:/^(city|cities|vacancy cities|town|location|region|regions|vacancy regions|город|города|місто|міста|локация|локація|регион|регіон)$/,name:/(city|town|location|region)/,title:/(город|місто|city|локац|регион|регіон|region)/},
        {type:'',header:/^(address|адрес|адреса)$/,name:/addr/,title:/(адрес|адреса|address)/},
        {type:'',header:/^(employees|staff|company size|size|штат|сотрудников|количество сотрудников|співробітників|кількість співробітників)$/,name:/(employee|staff|size|worker)/,title:/(сотрудник|співробітник|employee|штат|размер|розмір)/},
        {type:'',header:/^(industry|sector|sphere|отрасль|галузь|сфера|сфера деятельности|сфера діяльності)$/,name:/(sector|industry|sphere)/,title:/(отрасл|галуз|сфер|industry|sector)/},
        {type:'',header:/^(founded|year founded|год основания|рік заснування|основана|заснована)$/,name:/(found|year)/,title:/(основан|заснован|founded|год|рік|year)/}
    ];
    const UNSUPPORTED=/(^| )(logo|logotype|logotipe|image|images|img|photo|picture|avatar|banner|логотип|лого|изображение|зображення|фото|картинка)( |$)|^(reviews?|отзывы|відгуки|rating|рейтинг|comments?|комментарии|коментарі)$/;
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
    class RateworkImportApp {
        constructor(config,doc=global.document,fetcher=global.fetch.bind(global)) {
            this.config=config;this.doc=doc;this.fetcher=fetcher;this.catalog={standard:Object.keys(labels),categories:[],fields:{},global_fields:[],category_errors:{},category_warnings:{},profiles:[],jobs:[],warnings:[]};this.catalogReady=false;this.job=null;this.rows=[];this.samples=[];this.busy=false;this.stop=false;this.mapping={};this.defaults={};this.clearFields=[];this.pagination={page:0,pages:1};this.resultFilter='all';
        }
        $(id){return this.doc.getElementById('rw-'+id);}
        text(tag,text,className){const node=this.doc.createElement(tag);node.textContent=String(text??'');if(className)node.className=className;return node;}
        option(value,text){const node=this.text('option',text);node.value=String(value);return node;}
        async api(op,values={},file=null,signal=null){
            values={filter:this.resultFilter||'all',...values};const body=new FormData();body.append(this.config.token,'1');body.append('op',op);
            for(const [key,value] of Object.entries(values))body.append(key,typeof value==='object'?JSON.stringify(value):String(value??''));
            if(file)body.append('file',file);
            const response=file&&typeof global.XMLHttpRequest==='function'?await this.uploadRequest(body,signal):await this.fetcher(this.config.url,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body,signal});
            let json;try{json=await response.json();}catch{throw new Error(translateUI("Сервер вернул не JSON. Проверьте сессию, WAF и журнал PHP."));}
            if(!response.ok||!json.success){const error=new Error(json.message||`HTTP ${response.status}`);error.status=response.status;throw error;}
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
                xhr.onerror=()=>finish(new Error(translateUI('Не удалось загрузить файл. Проверьте соединение и повторите попытку.')));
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
            if(status==='importing')return {percent:job.run_progress?fraction(job.run_progress.done,job.run_progress.total):null,phase:'import'};
            if(!this.busy&&['validated','finished','finished_errors'].includes(status))return {percent:100,phase:'complete'};
            return {percent:null,phase:'pending'};
        }
        renderOperationProgress(message,running){
            const state=this.operationProgress(),node=this.$('next-step'),track=this.$('operation-progress'),fill=this.$('operation-fill');
            const known=state.percent!==null,percent=known?Math.floor(state.percent):null;
            if(state.phase==='transfer')message=translateUI('Подготовка изображений для переноса…');
            else if(this.uploadCancelled&&this.operation==='upload')message=translateUI('Отменяем загрузку и удаляем временные данные…');
            else if(state.phase==='upload')message=translateUI('Загрузка файла…');
            else if(state.phase==='waiting')message=translateUI('Файл передан. Ожидаем обработки сервером…');
            else if(state.phase==='prepare'&&this.operation==='upload')message=translateUI('Подготавливаем загруженный файл…');
            node.dataset.busy=String(running);node.dataset.indeterminate=String(running&&!known);node.setAttribute('aria-busy',String(running));
            const label=this.$('next-step-label');if(label.textContent!==message)label.textContent=message;this.$('next-step-percent').textContent=known?percent+'%':'';
            track.hidden=!running&&!known;track.setAttribute('aria-valuetext',known?percent+'%':message);
            if(known)track.setAttribute('aria-valuenow',String(percent));else track.removeAttribute('aria-valuenow');
            fill.style.width=known?state.percent+'%':'';
        }
        notify(message,error=false){this.$('message').hidden=error||!message;this.$('error').hidden=!error||!message;this.$(error?'error':'message').textContent=message;}
        async task(fn,operation=''){if(this.busy)return;this.operation=operation;this.busy=true;this.stop=false;this.operationFailed=false;this.uploadProgress=null;this.notify('');this.renderButtons();try{await fn();}catch(e){this.operationFailed=true;this.notify(e.message+translateUI(" При обрыве запроса обновите статус перед продолжением."),true);if(this.$('settings-dialog')?.open)this.settingsFeedback(e.message,true);}finally{this.uploadProgress=null;this.operation='';this.busy=false;this.renderButtons();}}
        async init(){
            const actionMenu=this.$('more-actions');
            this.doc.addEventListener?.('click',e=>{if(actionMenu?.open&&(!actionMenu.contains(e.target)||e.target.closest('button')))actionMenu.open=false;});
            this.doc.addEventListener?.('keydown',e=>{if(e.key==='Escape'&&actionMenu?.open){actionMenu.open=false;actionMenu.querySelector('summary').focus();}});

            this.$('update-close').addEventListener('click',()=>{this.updateAlertDismissed=true;this.$('update-notice').hidden=true;});
            this.$('update-ignore').addEventListener('click',()=>this.setUpdateChecks(false));
            this.$('update-checks').addEventListener('change',()=>this.setUpdateChecks(this.$('update-checks').checked));
            this.$('open-settings').addEventListener('click',()=>this.openOwnSettings());
            const settingsTabs=[...this.doc.querySelectorAll('[data-settings-tab]')];
            const selectSettingsTab=tab=>{for(const button of settingsTabs){const selected=button===tab;button.setAttribute('aria-selected',String(selected));button.tabIndex=selected?0:-1;this.$('settings-pane-'+button.dataset.settingsTab).hidden=!selected;}this.doc.querySelector('.rw-settings-body').scrollTop=0;};
            for(const [index,tab] of settingsTabs.entries()){
                tab.addEventListener('click',()=>selectSettingsTab(tab));
                tab.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight')next=(index+1)%settingsTabs.length;if(event.key==='ArrowLeft')next=(index+settingsTabs.length-1)%settingsTabs.length;if(event.key==='Home')next=0;if(event.key==='End')next=settingsTabs.length-1;if(next!==undefined){event.preventDefault();selectSettingsTab(settingsTabs[next]);settingsTabs[next].focus();}});
            }
            const settingsDialog=this.$('settings-dialog');let backdropPress=false;
            const outsideSettings=event=>{const box=settingsDialog.getBoundingClientRect();return event.clientX<box.left||event.clientX>box.right||event.clientY<box.top||event.clientY>box.bottom;};
            settingsDialog.addEventListener('pointerdown',event=>{backdropPress=event.target===settingsDialog&&outsideSettings(event);});
            settingsDialog.addEventListener('click',event=>{if(backdropPress&&event.target===settingsDialog&&outsideSettings(event))settingsDialog.close();backdropPress=false;});
            this.$('settings-close').addEventListener('click',()=>this.$('settings-dialog').close());
            this.$('settings-dialog').addEventListener('cancel',event=>{if(this.busy)event.preventDefault();});
            this.$('storage-refresh').addEventListener('click',()=>this.refreshStorage());
            this.$('storage-clean').addEventListener('click',()=>this.cleanStorage());
            this.$('storage-reset-logs').addEventListener('click',()=>this.resetDebugLog());
            this.$('storage-pause').addEventListener('click',()=>{this.storageStop=true;});
            this.$('log-level').addEventListener('change',()=>this.setLogLevel());
            this.$('debug-download').addEventListener('click',()=>this.downloadLog());
            this.$('debug-reset').addEventListener('click',()=>this.resetDebugLog());
            this.$('purge-preview').addEventListener('click',()=>this.previewPurge());
            this.$('purge-start').addEventListener('click',()=>this.runPurge());
            this.$('purge-pause').addEventListener('click',()=>{this.purgeStop=true;this.renderOwnSettings();});
            this.$('purge-stop').addEventListener('click',()=>this.stopPurge());
            for(const id of ['purge-phrase','purge-ack'])this.$(id).addEventListener(id==='purge-phrase'?'input':'change',()=>this.renderOwnSettings());
            this.$('ui-language').value=this.config.languagePreference||'auto';this.$('ui-language').addEventListener('change',()=>this.changeLanguage());
            for(const container of [this.$('counts'),this.$('secondary-counts')])container.addEventListener('click',e=>{const tile=e.target.closest('button[data-result-filter]');if(tile&&!tile.disabled)this.showResults(tile.dataset.resultFilter);});
            for(const event of ['input','change'])this.$('run-area').addEventListener(event,e=>{if(e.target.matches('[data-setting]')&&this.job){this.dirty=true;this.renderButtons();}});
            this.$('media-source').addEventListener('change',()=>this.renderMediaSource());
            this.$('media-folder-files').addEventListener('change',()=>{try{this.selectMediaFolder([...this.$('media-folder-files').files]);}catch(error){this.$('media-folder-files').value='';this.mediaFiles=null;this.mediaUploaded=new Set();this.renderMediaSource();this.notify(error.message,true);}});
            this.$('media-upload').addEventListener('click',()=>this.task(()=>this.uploadLocalImages(),'mediaupload'));
            this.$('transfer-pause').addEventListener('click',()=>{this.stop=true;this.renderButtons();});
            this.$('media-upload-stop').addEventListener('click',()=>{this.stop=true;this.renderMediaSource();});
            this.$('media-action').addEventListener('change',()=>this.renderMediaPolicy());
            this.$('publication').addEventListener('change',()=>{if(this.job){this.$('apply-publication').checked=true;this.dirty=true;this.renderButtons();}});
            this.actionLabels=Object.fromEntries(['import','import-create','import-update'].map(id=>[id,this.$(id).textContent]));
            this.$('change-file').addEventListener('click',()=>this.$('file').click());
            this.$('file').addEventListener('change',()=>{this.pendingFile=Boolean(this.$('file').files.length);this.$('save-job').checked=false;this.$('transfer-confirm-ids').checked=false;this.renderButtons();});this.$('upload').addEventListener('click',()=>this.upload());this.$('cancel-upload').addEventListener('click',()=>this.cancelUpload());this.$('prepare').addEventListener('click',()=>this.loop('prepare'));this.$('resume-transfer').addEventListener('click',()=>this.loop('prepare'));
            this.$('missing-create').addEventListener('click',()=>this.resolveMissing('create'));this.$('missing-skip').addEventListener('click',()=>this.resolveMissing('skip'));
            this.$('result-filter').addEventListener('change',()=>this.filterResults());this.$('filtered-report').addEventListener('click',()=>this.download(this.resultFilter));this.$('save').addEventListener('click',()=>this.configure());this.$('validate').addEventListener('click',()=>this.validate());this.$('import').addEventListener('click',()=>this.startImport('all'));this.$('import-create').addEventListener('click',()=>this.startImport('create'));this.$('import-update').addEventListener('click',()=>this.startImport('update'));
            this.$('pause').addEventListener('click',()=>{this.stop=true;this.renderFlow();this.notify(translateUI("Пауза запрошена: текущий пакет будет завершён."));});
            this.$('refresh').addEventListener('click',()=>this.refresh());this.$('retry').addEventListener('click',()=>this.retry());this.$('report').addEventListener('click',()=>this.download());this.$('download-transfer').addEventListener('click',()=>this.prepareTransferDownload());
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
            this.doc.querySelector('.rw-tabs').addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(e.key))return;const names=STEPS.filter(name=>!this.$('tab-'+name).disabled),index=names.indexOf(this.activeTab||'file');const next=e.key==='Home'?0:e.key==='End'?names.length-1:(index+(e.key==='ArrowRight'?1:-1)+names.length)%names.length;e.preventDefault();this.selectTab(names[next]);this.$('tab-'+names[next]).focus();});
            await this.task(async()=>{await this.loadCatalog();});
            await this.restoreLanguageSession();
            void this.checkUpdates();
        }
        settingsFeedback(message,error=false){const node=this.$('settings-feedback');node.textContent=message;node.hidden=!message;node.dataset.error=String(error);}
        async openOwnSettings(){
            if(this.busy)return;this.$('settings-dialog').showModal();this.settingsFeedback('');
            await this.task(async()=>{const data=await this.api('getsettings');this.ownSettings=data;this.purgeState=data.purge;try{data.storage=(await this.api('storageinfo')).storage;}catch(error){this.settingsFeedback(error.message,true);}this.$('update-checks').checked=data.settings.update_checks!==false;this.$('log-level').value=data.settings.log_level||'normal';this.renderOwnSettings();if(data.storage)this.renderStorage(data.storage);},'settings');
        }
        renderOwnSettings(){
            if(!this.$('settings-dialog')?.showModal)return;
            this.$('open-settings').disabled=this.busy;this.$('settings-close').disabled=this.busy;
            for(const id of ['storage-mode','log-level','debug-download','debug-reset','storage-refresh','storage-clean','storage-reset-logs','update-checks'])this.$(id).disabled=this.busy||!this.ownSettings;
            this.$('ui-language').disabled=this.busy;
            this.$('debug-size').textContent=this.ownSettings?translateUI('Размер лога: {0} КБ',Math.ceil((this.ownSettings.log?.bytes||0)/1024)):'';
            const level=this.ownSettings?.settings.log_level||'normal';
            const policies={off:translateUI('Журналирование отключено.'),normal:translateUI('Основные операции и ошибки. Журнал текущего задания очищается после завершения; журналы других заданий сохраняются.'),maximum:translateUI('Подробные этапы, данные строк и планы, типы SQL-операций и трассировки. Журнал текущего задания очищается после завершения.'),progressive:translateUI('Детализация Maximum с накоплением записей между заданиями.')};
            this.$('log-policy').textContent=policies[level];this.$('log-warning').hidden=level!=='progressive';
            this.$('storage-pause').hidden=!(this.busy&&this.operation==='storage');
            const state=this.purgeState,preview=state?.phase==='preview',active=state?.phase==='running',recovery=state?.phase==='recovery';
            this.$('purge-preview').disabled=this.busy||active;
            this.$('purge-confirm').hidden=!preview;
            for(const id of ['purge-phrase','purge-ack'])this.$(id).disabled=this.busy;
            this.$('purge-start').hidden=!preview&&!active;
            this.$('purge-start').disabled=this.busy||!state||(preview&&(this.$('purge-phrase').value!=='DELETE ALL JREVIEWS'||!this.$('purge-ack').checked))||(active&&this.ownSettings?.actor!==state.actor);
            this.$('purge-start').textContent=active?translateUI('Продолжить удаление'):translateUI('Удалить перечисленные данные навсегда');
            this.$('purge-pause').hidden=!(this.busy&&this.operation==='purge');this.$('purge-pause').disabled=Boolean(this.purgeStop);
            this.$('purge-stop').hidden=!active&&!recovery;this.$('purge-stop').disabled=this.busy;
            const counts=state?.counts;
            this.$('purge-summary').textContent=counts?translateUI('Карточки: {0} · Отзывы: {1} · Медиа: {2} · Задания импорта: {3}',counts.listings,counts.reviews,counts.media,counts.jobs):'';
            const total=(counts?.listings||0)+(counts?.jobs||0),done=(state?.done||0)+(state?.jobs_done||0),percent=total?Math.min(100,Math.floor(done/total*100)):100;
            const bar=this.$('purge-progress');bar.hidden=!state||preview;bar.setAttribute('aria-valuemin','0');bar.setAttribute('aria-valuemax','100');bar.setAttribute('aria-valuenow',String(percent));this.$('purge-fill').style.width=percent+'%';
            let result=state&&!preview?translateUI('Удалено карточек: {0} / {1}. Очищено заданий: {2} / {3}.',state.done||0,counts?.listings||0,state.jobs_done||0,counts?.jobs||0):'';
            if(state?.phase==='complete')result+=' '+translateUI('Очистка завершена.');
            if(state?.phase==='stopped')result+=' '+translateUI('Очистка остановлена. Удалённые данные не восстановлены.');
            if(state?.error)result+=' '+state.error;
            this.$('purge-result').textContent=result;
        }
        async setLogLevel(){
            const level=this.$('log-level').value;
            await this.task(async()=>{const data=await this.api('setloglevel',{level});this.ownSettings={...this.ownSettings,...data};if(this.storage){const old=this.storage.groups.logs.bytes;this.storage.groups.logs.bytes=data.log.bytes;this.storage.total_bytes+=data.log.bytes-old;this.renderStorage(this.storage);}this.settingsFeedback(translateUI('Режим журналирования сохранён.'));},'settings');
            this.$('log-level').value=this.ownSettings?.settings.log_level||'normal';this.renderOwnSettings();
        }
        async resetDebugLog(){await this.task(async()=>{const data=await this.api('resetdebug');this.ownSettings.log=data.log;if(this.storage){const old=this.storage.groups.logs.bytes;this.storage.groups.logs.bytes=data.log.bytes;this.storage.total_bytes+=data.log.bytes-old;this.renderStorage(this.storage);}this.settingsFeedback(translateUI('Лог сброшен.'));},'settings');}
        downloadLog(){
            const form=this.doc.createElement('form');form.method='POST';form.action=this.config.url;form.target='_blank';
            for(const [name,value] of Object.entries({[this.config.token]:'1',op:'downloaddebug'})){const input=this.doc.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);}this.doc.body.append(form);form.submit();form.remove();
        }
        formatBytes(value){const bytes=Math.max(0,Number(value)||0),units=['B','KB','MB','GB'];let n=bytes,i=0;while(n>=1024&&i<3){n/=1024;i++;}return n.toFixed(i?1:0)+' '+units[i];}
        renderStorage(storage){
            if(!storage)return;this.storage=storage;const root=this.$('storage-summary');if(!root?.replaceChildren)return;root.replaceChildren();
            const names={sources:translateUI('Исходники'),temporary:translateUI('Временные файлы'),logs:translateUI('Журналы'),state:translateUI('Служебные состояния'),images:translateUI('Изображения импортера'),database:translateUI('Данные заданий')};
            for(const [key,data] of Object.entries(storage.groups)){const item=this.text('div','','rw-storage-item');item.append(this.text('span',names[key]||key),this.text('strong',this.formatBytes(data.bytes)),this.text('small',translateUI(key==='database'?'Служебных записей: {0}':'Файлов: {0}',data.count)));root.append(item);}
            if(storage.database){const details=this.doc.createElement('details');details.className='rw-storage-database';details.append(this.text('summary',translateUI('Что хранится в БД')));const labels={jobs:translateUI('Задания'),rows:translateUI('Строки и снимки'),keys:translateUI('Ключи защиты от дублей'),profiles:translateUI('Профили')};for(const [key,part] of Object.entries(storage.database))details.append(this.text('p',(labels[key]||key)+': '+part.count+' · '+this.formatBytes(part.bytes),'rw-help'));root.append(details);}
            if(storage.scheduled_cleanup){const task=storage.scheduled_cleanup;root.append(this.text('p',translateUI('Задание фоновой очистки: {0}. Следующий срок: {1}.',Number(task.state)===1&&task.plugin_enabled?translateUI('Включено'):translateUI('Отключено'),task.next_execution?task.next_execution+' UTC':'—'),'rw-help'));const link=this.text('a',translateUI('Открыть планировщик Joomla'),'rw-inline-action');link.href='index.php?option=com_scheduler&view=tasks';root.append(link);}
            const total=this.text('p',translateUI('Всего учтено: {0}',this.formatBytes(storage.total_bytes)),'rw-help');root.append(total);
            if(storage.database_allocated_bytes!==null&&storage.database_allocated_bytes!==undefined)root.append(this.text('p',translateUI('Таблицы и индексы БД, приблизительно: {0}',this.formatBytes(storage.database_allocated_bytes)),'rw-help'));
            if(storage.storage_path)root.append(this.text('p',translateUI('Приватное хранилище: {0}',storage.storage_path),'rw-help rw-storage-path'));
            if(storage.incomplete)root.append(this.text('p',translateUI('Расчёт изображений частичный: достигнут лимит сканирования.'),'rw-help'));
        }
        async refreshStorage(){await this.task(async()=>{const data=await this.api('storageinfo');this.renderStorage(data.storage);},'settings');}
        async cleanStorage(){
            const mode=this.$('storage-mode').value;if(mode!=='garbage'&&!window.confirm(this.$('storage-confirm-text').textContent))return;
            this.storageStop=false;await this.task(async()=>{let data,totals={files:0,rows:0,jobs:0,bytes:0};
                do{data=await this.api('maintenance',{mode,confirmed:mode!=='garbage'?1:0});for(const key of Object.keys(totals))totals[key]+=data.maintenance[key]||0;if(data.maintenance.errors?.length)throw Error(data.maintenance.errors.join(' '));this.$('storage-result').textContent=translateUI('Удалено файлов: {0}; строк: {1}; заданий: {2}; освобождено файлов: {3}.',totals.files,totals.rows,totals.jobs,this.formatBytes(totals.bytes));}while(data.maintenance.more&&!this.storageStop);
                if(data.storage)this.renderStorage(data.storage);else this.renderStorage((await this.api('storageinfo')).storage);this.maintenanceDone=true;await this.loadCatalog();
            },'storage');
        }
        async previewPurge(){await this.task(async()=>{this.settingsFeedback('');const data=await this.api('purgepreview');this.purgeState=data.purge;this.$('purge-phrase').value='';this.$('purge-ack').checked=false;this.renderOwnSettings();},'settings');}
        async runPurge(){
            if(this.busy||!this.purgeState)return;this.purgeStop=false;
            await this.task(async()=>{
                this.settingsFeedback('');
                if(this.purgeState.phase==='preview'){const data=await this.api('purgebegin',{purge_token:this.purgeState.token,confirmation:this.$('purge-phrase').value,acknowledge:this.$('purge-ack').checked});this.purgeState=data.purge;this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();}
                while(this.purgeState.phase==='running'&&!this.purgeStop){const data=await this.api('purgebatch',{purge_token:this.purgeState.token});this.purgeState=data.purge;this.renderOwnSettings();if(this.purgeState.error)throw new Error(this.purgeState.error);}
                if(this.purgeState.phase==='complete'){this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();await this.loadCatalog();this.settingsFeedback(translateUI('Очистка завершена.'));}
            },'purge');
        }
        async stopPurge(){
            if(!this.purgeState||this.busy)return;
            if(!global.confirm(translateUI('Остановить очистку и разблокировать импорт? Уже удалённые данные не восстановятся. Задания импорта останутся недоступными.')))return;
            await this.task(async()=>{const data=await this.api('purgestop',{purge_token:this.purgeState.token});this.purgeState=data.purge;this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();await this.loadCatalog();},'settings');
        }
        async setUpdateChecks(enabled){await this.task(async()=>{const data=await this.api('setupdatechecks',{enabled:enabled?1:0});this.ownSettings={...this.ownSettings,...data};enabled=data.settings.update_checks;this.$('update-checks').checked=enabled;this.updateAlertDismissed=false;this.updateCheckToken=(this.updateCheckToken||0)+1;if(enabled)await this.checkUpdates();else this.ignoredUpdateBadge();},'settings');}
        ignoredUpdateBadge(){const badge=this.$('version'),base=badge.dataset.versionLabel||(badge.dataset.versionLabel=badge.textContent.trim());badge.className='rw-version rw-version-ignored';badge.textContent=base;badge.title=translateUI('Автоматическая проверка обновлений отключена. Включить её можно в настройках.');badge.setAttribute('aria-label',base+' · '+badge.title);this.$('update-notice').hidden=true;}
        async checkUpdates(){
            const badge=this.$('version');if(!badge)return;const sequence=this.updateCheckToken=(this.updateCheckToken||0)+1;
            const base=badge.dataset.versionLabel||(badge.dataset.versionLabel=badge.textContent.trim());
            const labels=this.config.updateLabels||{};const notice=this.$('update-notice'),message=this.$('update-message');
            badge.className='rw-version rw-version-checking';badge.title=[labels.checking,labels.open].filter(Boolean).join(' · ');badge.setAttribute('aria-label',base+' · '+badge.title);notice.hidden=true;
            let result;const controller=new AbortController();const timer=global.setTimeout(()=>controller.abort(),15000);
            try{result=await this.api('updatestatus',{},null,controller.signal);if(!['current','update','error','ignored'].includes(result?.state)||result.installed!==this.config.installedVersion)throw new Error('Invalid update status');if(result.state==='update'&&!/^\d+\.\d+\.\d+$/.test(result.latest))throw new Error('Invalid release version');}
            catch{result={state:'error'};}
            finally{global.clearTimeout(timer);}
            if(sequence!==this.updateCheckToken)return;if(result.state==='ignored'){this.ignoredUpdateBadge();return;}
            badge.className='rw-version rw-version-'+result.state;
            const format=(text)=>String(text||'').replace('{0}',result.latest||'');
            const statusLabel=result.state==='current'?labels.current:result.state==='update'?format(labels.available):labels.error;
            badge.title=[statusLabel,labels.open].filter(Boolean).join(' · ');
            badge.textContent=base+(result.state==='current'?'':' · '+statusLabel);badge.setAttribute('aria-label',base+' · '+badge.title);
            notice.className='rw-update-notice rw-update-'+result.state;
            message.textContent=result.state==='error'?labels.errorMessage:'';
            notice.hidden=result.state!=='error'||Boolean(this.updateAlertDismissed);
        }
        async changeLanguage(){
            if(this.busy)return;
            const language=this.$('ui-language').value;
            await this.task(async()=>{
                const state=this.job?{id:this.job.id,revision:this.job.revision,draft:this.job.settings_editable?this.settings():null,dirty:Boolean(this.dirty),tab:this.activeTab,filter:this.resultFilter}:null;
                if(state){try{global.sessionStorage.setItem('rateworkimport.languageResume',JSON.stringify(state));}catch{if(this.dirty)throw new Error(translateUI("Сначала сохраните сопоставление проверкой, затем смените язык."));}}
                await this.api('setlanguage',{language});
                const url=new URL(global.location.href);if(this.job)url.searchParams.set('rw_job',this.job.id);global.location.assign(url.href);
            });
        }
        async restoreLanguageSession(){
            let saved=null;try{saved=JSON.parse(global.sessionStorage.getItem('rateworkimport.languageResume')||'null');global.sessionStorage.removeItem('rateworkimport.languageResume');}catch{}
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
                throw new Error(translateUI("Сервер вернул неверный каталог полей. Перезагрузите страницу компонента после обновления."));
            }
            this.catalog={...data,global_fields:Array.isArray(data.global_fields)?data.global_fields:[],category_errors:data.category_errors||{},category_warnings:data.category_warnings||{},warnings:Array.isArray(data.warnings)?data.warnings:[]};this.catalogReady=true;this.renderCatalog();if(this.job){this.capture();this.renderMapping(false);}
        }
        renderCatalog(){
            this.$('warnings').textContent=(this.catalog.warnings||[]).join('\n');this.$('warnings').hidden=!(this.catalog.warnings||[]).length;
            this.$('history').replaceChildren(this.option('',translateUI("Выберите задание")));
            for(const job of this.catalog.jobs)this.$('history').append(this.option(job.id,`${job.filename} · ${states[job.status]||job.status} · ${job.created}`));
            const current=this.$('category').value;this.$('category').replaceChildren(this.option('',translateUI("Выберите категорию")));
            for(const category of this.catalog.categories){const error=this.catalog.category_errors?.[String(category.id)];const option=this.option(category.id,`${category.title} (#${category.id})${error?translateUI(" — тип карточки не настроен"):''}`);option.disabled=Boolean(error);this.$('category').append(option);}
            this.$('category').value=current;this.$('profile').replaceChildren(this.option('',translateUI("Без профиля")));
            for(const profile of this.catalog.profiles)this.$('profile').append(this.option(profile.id,profile.title));
            if(!this.job)this.$('owner').value=this.catalog.user_id;
            this.renderCleanup();
        }
        renderCleanup(){
            this.cleanupSelected??=new Set();const jobs=this.catalog.cleanup_jobs||this.catalog.jobs;const available=new Set(jobs.map(j=>j.id));this.cleanupSelected=new Set([...this.cleanupSelected].filter(id=>available.has(id)));const list=this.$('cleanup-jobs');list.replaceChildren();
            for(const job of jobs){const row=this.text('div','','rw-cleanup-row'),label=this.text('label','','rw-checkbox'),checkbox=this.doc.createElement('input');checkbox.type='checkbox';checkbox.checked=this.cleanupSelected.has(job.id);checkbox.disabled=this.busy;checkbox.addEventListener('change',()=>{checkbox.checked?this.cleanupSelected.add(job.id):this.cleanupSelected.delete(job.id);this.renderCleanup();});label.append(checkbox,this.doc.createTextNode(`${job.filename} · ${states[job.status]||job.status} · ${job.created} · ${job.id.slice(0,8)}`));const clear=this.text('button',translateUI('Очистить'),'rw-button');clear.type='button';clear.disabled=this.busy;clear.addEventListener('click',()=>this.cleanJobs([job.id]));row.append(label,clear);list.append(row);}
            if(!jobs.length)list.append(this.text('p',translateUI('Нет заданий для очистки.')));this.$('cleanup-all').checked=jobs.length>0&&this.cleanupSelected.size===jobs.length;this.$('cleanup-all').disabled=this.busy||!jobs.length;this.$('cleanup-selected').disabled=this.busy||!this.cleanupSelected.size;this.$('cleanup-stop').disabled=this.busy;
        }
        async cleanJobs(ids){
            if(!ids.length)return;await this.task(async()=>{const active=this.job?.id;let data=await this.api('cleanjobs',{job_ids:ids,stop_unfinished:this.$('cleanup-stop').checked?1:0});
                let passes=0;while(data.maintenance?.more&&passes++<10)data=await this.api('catalog',{startup:true});this.maintenanceDone=!data.maintenance?.more;
                if(active&&ids.includes(active)){this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.optionFields=[];this.renderOptionValues();for(const node of this.$('counts').children){node.querySelector('strong').textContent='0';node.classList.remove('rw-metric-active','rw-metric-success','rw-metric-warning','rw-metric-error');}try{const url=new URL(global.location.href);url.searchParams.delete('rw_job');global.history.replaceState(null,'',url.href);}catch{}this.renderJob();}
                this.cleanupSelected=new Set();this.setCatalog(data);this.notify(translateUI('Задания очищены: {0}. Материалы и медиа сохранены.',ids.length));
            },'cleanup');
        }
        accept(data,sync=false){
            if(sync)this.dirty=false;
            if(this.job?.id!==data.job.id){this.optionFields=[];this.transferProgress=null;this.mediaFiles=null;this.mediaUploaded=new Set();this.$('media-folder-files').value='';}this.job=data.job;this.rows=data.rows||[];this.samples=data.samples||[];this.pagination=data.pagination||{page:0,pages:1};this.filterCounts=data.filter_counts||{};if(data.pagination?.filter)this.resultFilter=data.pagination.filter;
            if(sync){this.applyMediaSettings(this.job.settings);this.$('title-fallback').checked=this.job.settings.title_fallback??true;this.optionMapping=JSON.parse(JSON.stringify(this.job.settings.option_mapping||{}));this.$('mode').value=this.job.settings.mode||'auto';this.$('match').value=this.job.settings.match||'id';this.mapping={...(this.job.settings.mapping||{})};this.defaults={...(this.job.settings.defaults||{})};this.clearFields=[...(this.job.settings.clear_fields||[])];this.matchField=this.job.settings.match_field||'';this.$('category').value=String(this.job.settings.category_id||'');this.$('owner').value=this.job.settings.owner_id;this.$('publication').value=String(this.job.settings.state);this.$('apply-publication').checked=Boolean(this.job.settings.apply_publication);this.$('source').value=this.job.settings.source_namespace;this.$('copy-name').checked=Boolean(this.job.settings.copy_name);this.$('category-from-file').checked=Boolean(this.job.settings.category_from_file);this.$('save-job').checked=this.saveJobSelected(this.job.settings);this.restoreFields(this.job.settings);this.renderMapping(false);}
            if(sync)this.renderOptionValues();this.renderJob();
        }
        available(){
            if(!this.$('category-from-file').checked)return this.catalog.fields[String(this.$('category').value)]||[];
            const targets=new Set((this.categoryMap||[]).map(entry=>String(entry.category_id)));if((this.categoryValues||[]).some(entry=>entry.value==='')&&this.$('category').value)targets.add(this.$('category').value);const merged=new Map();for(const [category,fields] of Object.entries(this.catalog.fields)){if(!targets.has(category))continue;if(this.catalog.category_errors?.[category])continue;for(const field of fields){const old=merged.get(field.name);merged.set(field.name,{...field,required:Boolean(field.required||old?.required),categories:[...(old?.categories||[]),this.catalog.categories.find(c=>String(c.id)===category)?.title||category]});}}
            return [...merged.values()];
        }
        destination(name){if(name.startsWith('media_'))return translateUI('Импорт изображения по URL');return name==='source_key'?translateUI("журнал импорта · внешний ключ"):(name.startsWith('jr_')?'#__jreviews_content.':'#__content.')+name;}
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
                return translateUI("Уверенность: {0} ({1}%){2}{3}",top.score>=85?translateUI("высокая"):translateUI("средняя"),top.score,top.valueOnly?translateUI(" · по значениям"):'',others?translateUI(" · также: ")+others:'');
            }
            if(!selected&&top)return translateUI("Возможно: {0} ({1}%) — проверьте значения",top.title,top.score);
            if(!selected&&header==='id')return translateUI("Автоматически не сопоставляется: выберите ID Joomla или внешний ключ вручную.");
            if(!selected&&UNSUPPORTED.test(header))return translateUI("Для URL изображения выберите назначение медиа. Отзывы и рейтинги не импортируются.");
            return '';
        }
        renderNotes(){
            const node=this.$('mapping-notes');if(!node||!this.job)return;
            const lines=[],unsupported=[],mode=this.$('mode')?.value,match=this.$('match')?.value||'id',targets=Object.values(this.mapping||{});
            this.job.headers.forEach((header,index)=>{
                const selected=this.mapping[index]||'',normalized=norm(header),label=header||String(index+1);
                if(normalized==='id'&&mode!=='create'&&match==='id'&&selected!=='id'&&selected!=='source_key')lines.push(translateUI("Колонка «{0}» не сопоставлена автоматически. Если это ID материалов Joomla — выберите «ID существующего материала Joomla»; если внешний код (Work.ua и т.п.) — «Внешний ключ источника».",label));
                if(selected==='id'&&match!=='id'&&mode!=='create')lines.push(translateUI("Колонка «{0}» → #__content.id не используется: выбран поиск {1}. Уберите её или выберите поиск по ID Joomla.",label,HOW[match]));else if(selected==='id')lines.push(mode==='create'?translateUI("Колонка «{0}» → #__content.id недоступна в режиме «Только создание».",label):translateUI("Колонка «{0}» → #__content.id: найденные числа обновят существующие материалы Joomla. Убедитесь, что это ID Joomla, а не внешний код.",label));
                if(!selected&&UNSUPPORTED.test(normalized))unsupported.push(label);
            });
            if(mode!=='create'&&match==='source_key'){
                if(!targets.includes('source_key'))lines.push(translateUI("Выбран поиск по внешнему ключу: сопоставьте колонку с «Внешний ключ источника»."));
                else lines.push(translateUI("Поиск по внешнему ключу находит только материалы, созданные этим компонентом раньше (по журналу). Остальные строки будут созданными заново; одинаковое название в категории пропускается как дубль."));
            }
            if(mode!=='create'&&match==='title'&&!targets.includes('title'))lines.push(translateUI("Выбран поиск по названию: сопоставьте колонку с названием материала."));
            if(unsupported.length)lines.push(translateUI("Колонки без назначения: {0}. Для изображений выберите назначение медиа.",unsupported.join(', ')));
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
            if(!this.$('category').value&&!this.$('category-from-file').checked)problems.push(translateUI("Выберите категорию или включите категорию из файла."));
            if(this.$('category-from-file').checked){if(this.$('category-column').value==='')problems.push(translateUI("Выберите колонку категорий."));else if(this.categoryValuesKey!==this.categoryKey())problems.push(translateUI("Нужно прочитать значения выбранной колонки категорий."));else{const missing=(this.categoryValues||[]).filter(entry=>entry.value!==''&&!(this.categoryMap||[]).some(map=>map.source===entry.value));if(missing.length)problems.push(translateUI("Сопоставьте категории: {0} значений без назначения.",missing.length));if((this.categoryValues||[]).some(entry=>entry.value==='')&&!this.$('category').value)problems.push(translateUI("В файле есть пустые категории: выберите категорию по умолчанию."));}}
            if(this.catalog.category_errors?.[this.$('category').value])problems.push(translateUI("Исправьте настройку категории."));
            for(const field of this.mappingFields||[]){
                if(!this.requiredMapping(field))continue;
                const source=this.fieldSources?.[field.name]||'';
                if(source==='__skip'&&field.name.startsWith('jr_'))continue;
                if(source==='__title')continue;
                if(source.startsWith('column:'))continue;
                if(source==='__default'&&this.defaults[field.name])continue;
                problems.push(translateUI("Укажите источник{0}: {1}.",field.name.startsWith('jr_')?translateUI(" или явный пропуск"):'',field.title));
            }
            return problems;
        }
        renderReadiness(){
            const problems=this.mappingProblems(),node=this.$('readiness');node.textContent=problems.length?problems.join('\n'):translateUI("Обязательные поля сопоставлены или явно пропущены. Можно проверить строки файла.");
            node.className='rw-alert '+(problems.length?'rw-warning':'rw-notice');
        }
        renderMapping(guess){
            if(!this.job)return;
            if(!this.fieldSources)this.restoreFields(this.job.settings);
            this.categoryWarning();this.renderCategoryControls();const fields=this.available(),mode=this.$('mode').value;
            const fieldSelect=this.$('match-field');fieldSelect.replaceChildren(this.option('',translateUI("Выберите уникальное поле")));
            for(const field of fields)if(['text','email','website','integer'].includes(field.type))fieldSelect.append(this.option(field.name,`${field.title} (${field.name})`));
            fieldSelect.value=this.matchField||'';this.$('match-field-label').hidden=mode==='create'||this.$('match').value!=='field';
            const standard=this.catalog.standard.filter(name=>!['created_by','state','catid'].includes(name)&&(name!=='id'||(mode!=='create'&&this.$('match').value==='id'))).map(name=>({name,title:labels[name]||name,type:'standard',required:false}));
            this.mappingFields=[...standard.slice(0,mode==='create'?1:2),...fields,...standard.slice(mode==='create'?1:2)];
            const names=new Set(this.mappingFields.map(field=>field.name));for(const name of Object.keys(this.fieldSources))if(name!=='catid'&&!name.startsWith('jr_')&&!names.has(name))delete this.fieldSources[name];
            const auto=guess?this.autoMap(fields).assigned:{};
            for(const [index,name] of Object.entries(auto))if(!this.fieldSources[name]||this.fieldSources[name]==='')this.fieldSources[name]='column:'+index;
            if(guess)this.renderCategoryControls();
            this.$('mapping').replaceChildren();this.$('defaults').replaceChildren();
            if(!this.$('category').value&&!this.$('category-from-file').checked){this.$('mapping-notes').textContent=translateUI("Сначала выберите категорию: список полей зависит от типа карточки.");this.$('mapping-notes').hidden=false;this.renderReadiness();this.renderButtons();return;}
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
                const label=this.text('td',`${required?'* ':''}${field.title}`,required?'rw-required':'');label.append(this.text('small',this.destination(field.name),'rw-fieldname'));
                if(field.name.startsWith('media_'))label.append(this.text('small',translateUI('JPEG / PNG / WebP. Для галереи: URL с новой строки или JSON-массив. Пусто — сохранить прежнее.'),'rw-hint'));
                if(field.categories)label.append(this.text('small',field.categories.join(' / '),'rw-fieldname'));
                if(!supported)label.append(this.text('small',translateUI("Этот тип пока не поддерживается; поле пропущено."),'rw-hint'));
                const cell=this.text('td',''),select=this.doc.createElement('select');select.dataset.target=field.name;select.dataset.setting='';
                select.append(this.option('',translateUI("Выберите колонку")));
                if(!required||custom)select.append(this.option('__skip',translateUI("Пропустить поле")));
                if(!['id','catid'].includes(field.name)&&mode!=='update')select.append(this.option('__default',translateUI("Для новых: значение вручную")));
                if(mode!=='update'&&['jr_name','jr_nameagensy'].includes(field.name))select.append(this.option('__title',translateUI("Из названия материала Joomla")));
                this.job.headers.forEach((header,index)=>select.append(this.option('column:'+index,`${index+1}. ${header||translateUI("(без заголовка)")}`)));
                select.value=source;if(!supported){select.dataset.unsupported='';select.disabled=true;}cell.append(select);
                const sampleCell=this.text('td','');
                if(source.startsWith('column:')){const index=Number(source.slice(7));sampleCell.append(this.text('div',this.samples.slice(0,3).map(sample=>sample[index]??'').join('\n')||'—','rw-sample'));}
                if(source==='__default'||source.startsWith('column:')){const input=this.doc.createElement('textarea');input.rows=1;input.dataset.valueField=field.name;input.dataset.setting='';input.value=this.defaults[field.name]||'';input.placeholder=source==='__default'?translateUI("Введите значение"):translateUI("Default для пустой ячейки (создание)");sampleCell.append(input);}
                if(source==='__title')sampleCell.append(this.text('span',translateUI("Автоматически из выбранного названия")));
                if(source==='__skip')sampleCell.append(this.text('span',custom&&field.required?translateUI("Явный пропуск обязательного поля JReviews"):translateUI("Не импортировать")));
                const empty=this.text('td',mode==='create'?translateUI("Default или пустое"):translateUI("Сохранить прежнее"));
                if(mode!=='create'&&source.startsWith('column:')&&(['introtext','fulltext','metakey','metadesc','publish_up','publish_down'].includes(field.name)||custom)&&!(this.$('match').value==='field'&&field.name===this.matchField)){
                    const label=this.text('label','','rw-checkbox'),checkbox=this.doc.createElement('input');checkbox.type='checkbox';checkbox.dataset.clearField=field.name;checkbox.dataset.setting='';checkbox.checked=this.clearFields.includes(field.name);label.append(checkbox,this.text('span',translateUI("Очистить")));empty.replaceChildren(label);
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
                if(job.sheets.length>1&&!job.transfer_pending){const placeholder=this.option('',translateUI('Выберите лист…'));placeholder.disabled=true;this.$('sheet').append(placeholder);}
                for(const sheet of job.sheets)this.$('sheet').append(this.option(sheet.id,sheet.name));
                this.$('sheet').value=job.selected_sheet!==null&&job.selected_sheet!==undefined?String(job.selected_sheet):selected||(job.sheets.length===1?'0':'');
                this.$('sheet-label').hidden=job.sheets.length<2;this.$('progress-text').textContent=translateUI("Подготовка: {0} · строк справочника: {1} · записей просмотрено: {2}",job.preparation.phase,job.preparation.strings,job.preparation.records);
            }else{
                const acting=['publishing','rolling_back'].includes(job.status);
                const run=job.status==='validating'?null:job.run_progress;
                this.$('progress-text').textContent=acting?translateUI('Обработано: {0}. Ошибок: {1}.',job.job_action?.done||0,job.job_action?.errors||0):run?run.done+' / '+run.total:translateUI("Записей: {0} · проверено: {1}",job.total,job.validated_count);
            }
            const waiting=['staged','configured'].includes(job.status);this.$('validation-help').hidden=!waiting;this.$('validation-help').textContent=waiting?translateUI("Выберите режим и поля, затем нажмите «Проверить и показать изменения». До применения материалы не изменяются."):'';this.renderResultMetrics(job);
            this.$('result-filter').value=this.resultFilter;for(const option of this.$('result-filter').options){const label=option.dataset.label||option.textContent;option.dataset.label=label;option.textContent=label+(this.filterCounts[option.value]!==undefined?` (${this.filterCounts[option.value]})`:'');}this.$('page-label').textContent=translateUI("Найдено {0} из {1} · Страница {2} из {3}",this.pagination.total??this.job.total,this.job.total,this.pagination.page+1,this.pagination.pages);this.$('results').replaceChildren();
            for(const item of this.rows){const tr=this.text('tr','');tr.append(this.text('td',item.row_number),this.text('td',item.title),this.text('td',({rollback:translateUI('Откат'),create:translateUI("Создать"),update:translateUI("Обновить"),skip:translateUI("Пропустить"),requires_action:translateUI("Требует действия"),unchanged:translateUI("Без изменений")}[item.action]||item.status)+(Number(item.target_id||item.article_id)?` · #${item.target_id||item.article_id}`:'')+(item.status==='action_required'?'':' · '+item.status)),this.text('td',item.message));if(item.status==='missing'){const cell=tr.children[tr.children.length-1];for(const [choice,label] of [['create',translateUI("Создать новый")],['skip',translateUI("Пропустить")]]){const button=this.text('button',label,'rw-button');button.type='button';button.dataset.resolve='';button.disabled=this.busy||job.status!=='validated';button.addEventListener('click',()=>this.resolveMissing(choice,item.row_id));cell.append(button);}}const cell=this.text('td','');for(const issue of item.issues||[]){const block=this.text('p',(issue.title||issue.field)+' = '+issue.source);const button=this.text('button',translateUI(issue.kind==='job_conflict'?'Управление заданиями':'Выбрать решение'),'rw-button');button.type='button';button.dataset.issueField=issue.field;button.disabled=this.busy;button.addEventListener('click',()=>{if(issue.kind==='job_conflict'){this.$('workspace-menu').open=true;this.$('cleanup-panel').open=true;this.$('cleanup-panel').scrollIntoView({block:'start',behavior:'smooth'});}else this.openIssueField(issue.field,issue.sources?.[0]||issue.source);});if(issue.kind==='job_conflict'&&item.conflict_job){const resume=this.text('button',translateUI('Открыть прежнее задание'),'rw-button');resume.type='button';resume.disabled=this.busy;resume.addEventListener('click',()=>this.open(item.conflict_job));block.append(resume);}block.append(this.doc.createTextNode(' '),button);cell.append(block);}if(item.match_value)cell.append(this.text('small',`${item.match_key}: ${item.match_value}`));for(const change of item.changes||[]){const details=this.doc.createElement('details');details.append(this.text('summary',labels[change.field]||change.field));if(['update','rollback'].includes(item.action))details.append(this.text('pre',translateUI("Было: ")+this.showValue(change.before)));details.append(this.text('pre',translateUI("Станет: ")+this.showValue(change.after)));cell.append(details);}for(const media of item.media||[]){const details=this.doc.createElement('details');details.append(this.text('summary',labels[media.target]||media.target),this.text('pre',media.url),this.text('small',media.result?(media.replacement_set&&['creating','incomplete'].includes(item.status)?'':translateUI('Изображение импортировано')):translateUI(media.local?'Будет скопировано из выбранной папки':'Будет скачано при запуске импорта')));if(media.filename_mode)details.append(this.text('small',({keep:translateUI('Имя файла: исходное'),title:translateUI('Имя файла: название материала'),numeric:translateUI('Имя файла: уникальный цифровой идентификатор')})[media.filename_mode]));if(media.before||media.before_media){const before=media.before||('#'+media.before_media.media_id+' · '+[media.before_media.filename,media.before_media.file_extension].filter(Boolean).join('.'));details.append(this.text('pre',translateUI('Было: ')+before));}if(Array.isArray(media.previous_photos))details.append(this.text('small',this.$('media-action').dataset.setPreview.replace('{0}',String(media.previous_photos.length))));if(media.expected_filename&&!media.result)details.append(this.text('pre',translateUI('Стало: ')+media.expected_filename));if(media.result?.path)details.append(this.text('pre',translateUI('Стало: ')+media.result.path));if(media.make_main)details.append(this.text('small',this.$('media-main').parentElement.textContent.trim()));if(media.error)details.append(this.text('small',media.error));cell.append(details);}for(const option of item.new_options||[])cell.append(this.text('p',translateUI("Новый вариант списка: {0}",option.text)));for(const skipped of item.skipped_option_values||[])cell.append(this.text('small',translateUI('Пропущено значение: ')+skipped.field+' = '+skipped.source,'rw-fieldname'));for(const name of item.skipped_fields||[])cell.append(this.text('small',translateUI("Пропущено: ")+name,'rw-fieldname'));if(!(item.changes||[]).length&&!(item.media||[]).length&&['update','unchanged'].includes(item.action))cell.append(this.text('span',translateUI("Изменений нет")));tr.append(cell);this.$('results').append(tr);}
            if(!this.rows.length){const tr=this.text('tr',''),td=this.text('td',translateUI("Строк по выбранному фильтру нет."));td.colSpan=5;tr.append(td);this.$('results').append(tr);}
            this.renderButtons();
        }
        renderButtons(){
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
            for(const tile of this.$('counts').querySelectorAll('button[data-result-filter]'))tile.disabled=this.busy||!this.job;
            this.$('result-filter').disabled=this.busy||!this.job;this.$('filtered-report').disabled=this.busy||!this.job||(this.pagination.total??this.job?.total)===0;const status=this.job?.status;const frozen=!(this.job?.settings_editable??['staged','configured'].includes(status));for(const input of this.doc.querySelectorAll('#ratework-import-root [data-edit]'))input.disabled=this.busy;
            this.$('save').hidden=Boolean(frozen||status==='validating');
            for(const input of this.doc.querySelectorAll('#ratework-import-root [data-setting]'))input.disabled=this.busy||frozen;
            this.$('settings-frozen').hidden=!this.job||!frozen||['uploaded','preparing'].includes(status);
            for(const button of this.$('results').querySelectorAll('[data-issue-field]'))button.disabled=this.busy;for(const button of this.doc.querySelectorAll('#ratework-import-root [data-resolve]'))button.disabled=this.busy||status!=='validated';
            this.$('missing-area').hidden=!(this.job?.counts.missing);for(const id of ['missing-create','missing-skip'])this.$(id).disabled=this.busy||status!=='validated'||!(this.job?.counts.missing);
            this.$('prev').disabled=this.busy||this.pagination.page===0;this.$('next').disabled=this.busy||this.pagination.page+1>=this.pagination.pages;this.$('save').disabled=this.busy||frozen||Boolean(this.mappingProblems().length);this.$('save-profile').disabled=this.busy||Boolean(this.dirty)||!this.job||!Object.keys(this.job.settings.mapping||{}).length;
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
            this.$('category-column').replaceChildren(this.option('',translateUI("Выберите колонку")));
            for(const [index,header] of this.job.headers.entries())this.$('category-column').append(this.option(index,`${index+1}. ${header||translateUI("(без заголовка)")}`));
            this.$('category-column').value=selected;
            this.$('category-column-label').hidden=!fromFile;this.$('category-map-area').hidden=!fromFile;
            this.$('category-map').replaceChildren();
            if(!fromFile)return;
            if(this.$('category-column').value===''){this.$('category-map-status').textContent=translateUI("Выберите колонку. Будут прочитаны все её значения, а не только примеры первых строк.");return;}
            if(this.categoryValuesKey!==this.categoryKey()){this.$('category-map-status').textContent=translateUI("Значения категорий ещё не прочитаны.");return;}
            this.$('category-map-status').textContent=translateUI("Разных значений: {0}. Сопоставьте каждое значение с категорией Joomla.",(this.categoryValues||[]).length);
            for(const entry of this.categoryValues||[]){
                const row=this.text('tr','');row.append(this.text('td',entry.value||translateUI("(пусто)")),this.text('td',entry.qty));const cell=this.text('td','');
                if(entry.value===''){cell.append(this.text('span',translateUI("Используется категория для пустых ячеек, выбранная выше.")));}
                else {
                    const select=this.doc.createElement('select');select.dataset.categorySource=entry.value;select.dataset.setting='';select.append(this.option('',translateUI("Выберите категорию Joomla")));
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
            if(action==='map'){target=this.$('option-bulk-target').value;if(!this.usableOptions(field).some(o=>o.value===target)){this.notify(translateUI('Выберите существующий вариант поля.'),true);return;}}
            const allowEmpty=action==='skip'&&Boolean(field.required&&this.$('option-bulk-empty').checked);
            for(const entry of entries)this.setOptionRule(field,entry.source,{action,target,allow_empty:allowEmpty});
            if(!all)this.optionSelected=new Set();
            this.dirty=true;this.renderButtons();this.renderOptionValues();
            this.notify(translateUI('Решение применено к {0} значениям поля «{1}». Повторите проверку перед импортом.',entries.length,field.title));
        }
        renderOptionValues(){
            this.$('option-scope-note').hidden=!this.job?.options_editable||Boolean(this.job?.settings_editable);this.$('option-scope-note').textContent=translateUI('Сейчас редактируются значения только оставшихся строк.');this.$('option-check').textContent=this.job?.settings_editable?translateUI('Повторно проверить'):translateUI('Проверить оставшиеся строки');
            const fields=this.optionFields||[],selector=this.$('option-field'),previous=selector.value;selector.replaceChildren();for(const f of fields)selector.append(this.option(f.name,f.title+' ('+f.name+')'));selector.value=fields.some(f=>f.name===previous)?previous:(fields[0]?.name||'');
            const field=fields.find(f=>f.name===selector.value)||null,frozen=Boolean(this.busy||!this.optionsEditable());
            this.optionSelected??=new Set();this.optionTouched??=new Set();
            const needs=(f,e)=>this.optionNeedsDecision(f,e),total=fields.reduce((n,f)=>n+f.values.length,0),pending=fields.reduce((n,f)=>n+f.values.filter(e=>needs(f,e)).length,0);
            const filter=this.optionFilter||(pending?'todo':'all');
            const fieldPending=field?field.values.filter(e=>needs(field,e)).length:0,counts={todo:fieldPending,done:field?field.values.length-fieldPending:0,all:field?field.values.length:0};
            for(const chip of this.doc.querySelectorAll('[data-option-filter]')){chip.setAttribute('aria-pressed',String(chip.dataset.optionFilter===filter));chip.querySelector('.rw-chip-n').textContent=String(counts[chip.dataset.optionFilter]);}
            const list=this.$('option-fieldlist');list.replaceChildren();
            for(const f of fields){const n=f.values.filter(e=>needs(f,e)).length,pick=this.text('button','','rw-field-item');pick.type='button';pick.dataset.optionFieldPick=f.name;pick.setAttribute('aria-current',String(f===field));pick.append(this.text('span',f.title),this.text('span',n?String(n):'✓','rw-field-badge'+(n?'':' rw-field-done')));list.append(pick);}
            list.hidden=!fields.length;
            const search=this.$('option-search').value.trim().toLocaleLowerCase();
            const entries=(field?.values||[]).filter(e=>{
                if(!e.source.toLocaleLowerCase().includes(search))return false;
                const need=needs(field,e);
                return filter==='all'||(filter==='todo'?(need||this.optionTouched.has(this.optionKey(field.name,e.source))):!need);
            });
            const pages=Math.max(1,Math.ceil(entries.length/50));this.optionPage=Math.max(0,Math.min(this.optionPage||0,pages-1));
            this.optionPageEntries=entries.slice(this.optionPage*50,(this.optionPage+1)*50);
            this.$('tab-values').textContent=translateUI('Значения полей')+(total?' ('+pending+'/'+total+')':'');
            const created=Object.values(this.optionMapping||{}).reduce((n,rules)=>n+rules.filter(r=>r.action==='create').length,0);
            this.$('option-status').textContent=total?translateUI('Значений: {0}. Без решения: {1}. Страница {2} из {3}. После выбора повторите проверку.',total,pending,this.optionPage+1,pages)+(created?' '+translateUI('Будет создано вариантов: {0}.',created):''):(['validated','finished','finished_errors'].includes(this.job?.status)&&!this.job?.counts.action_required?translateUI('Значения полей не требуют решения. Результат проверки виден в плитках сверху.'):translateUI('После проверки здесь появятся значения, требующие сопоставления.'));
            this.$('option-catalog-info').textContent=field?translateUI('Поле JReviews #{0}. Вариантов в справочнике: {1}. Показаны все варианты поля, включая отсутствующие в файле.',field.fieldid||'?',field.options.length):'';
            this.$('option-reload').disabled=this.busy||!this.job;
            const box=this.$('option-rows');box.replaceChildren();
            for(const entry of this.optionPageEntries){
                const decision=this.optionDecision(field.name,entry),action=decision?.action||'',need=needs(field,entry),manual=(this.optionMapping?.[field.name]||[]).some(r=>r.source===entry.source);
                const row=this.text('div','','rw-vrow'+(need?' rw-vrow-todo':'')+(this.optionSelected.has(entry.source)?' rw-vrow-selected':''));row.dataset.optionField=field.name;row.dataset.optionSource=entry.source;
                const pick=this.doc.createElement('input');pick.type='checkbox';pick.dataset.optionPick='';pick.checked=this.optionSelected.has(entry.source);pick.disabled=frozen;pick.setAttribute('aria-label',entry.source);
                const body=this.text('div','','rw-vbody'),head=this.text('div','','rw-vhead');head.append(this.text('strong',entry.source),this.text('span',translateUI('{0} стр.',entry.qty),'rw-vqty'));
                if(entry.automatic&&!manual)head.append(this.text('span',translateUI('Распознано автоматически'),'rw-vqty'));
                const seg=this.text('div','','rw-seg');seg.setAttribute('role','group');
                for(const [value,label] of [['map',translateUI('Сопоставить')],['create',translateUI('Создать вариант')],['skip',translateUI('Пропустить значение')]]){const b=this.text('button',label,action===value?'rw-seg-on':'');b.type='button';b.dataset.optionSet=value;b.disabled=frozen;b.setAttribute('aria-pressed',String(action===value));seg.append(b);}
                body.append(head,seg);
                const detail=this.text('div','','rw-vdetail');
                if(action==='map'){
                    const target=this.doc.createElement('select');target.dataset.optionTarget='';target.disabled=frozen;target.append(this.option('',translateUI('Выберите существующий вариант')));
                    for(const o of field.options){const choice=this.option(o.value,o.text+' ['+o.value+']');if(String(o.control_field??'').trim()!==''){choice.disabled=true;choice.textContent+=' · '+translateUI('Зависимый вариант');}target.append(choice);}
                    target.value=decision?.target||'';detail.append(target);
                }else if(action==='create'){
                    detail.append(this.text('span',translateUI('Будет создан вариант «{0}»',this.upperFirst(entry.source)),'rw-preview'));
                }else if(action==='skip'){
                    detail.append(this.text('small',translateUI('Обновление: сохранить прежнее, если все варианты пропущены. Создание: оставить пустым.'),'rw-hint'));
                    if(field.required){const label=this.text('label','','rw-checkbox'),check=this.doc.createElement('input');check.type='checkbox';check.dataset.optionEmpty='';check.checked=Boolean(decision.allow_empty);check.disabled=frozen;label.append(check,this.doc.createTextNode(translateUI('Разрешить пустое обязательное поле при создании')));detail.append(label);}
                }else{
                    const guess=this.guessOption(field,entry),found=field.options.find(o=>o.value===guess);
                    if(found){detail.append(this.text('small',entry.suggestion?translateUI('Похожий диапазон — проверьте границу: ')+found.text:translateUI('Похоже на «{0}»',found.text),'rw-hint'));const accept=this.text('button',translateUI('Принять'),'rw-button');accept.type='button';accept.dataset.optionAccept=found.value;accept.disabled=frozen;detail.append(accept);}
                }
                if(detail.childNodes.length)body.append(detail);
                row.append(pick,body);box.append(row);
            }
            if(!this.optionPageEntries.length&&field)box.append(this.text('p',translateUI('Здесь пусто. Переключите фильтр или поиск.'),'rw-help rw-vempty'));
            box.hidden=!field;
            const onPageSources=new Set(this.optionPageEntries.map(entry=>entry.source));
            this.optionSelected=new Set([...this.optionSelected].filter(source=>onPageSources.has(source)));
            const selected=this.optionSelected.size;
            this.$('option-selected').textContent=selected?translateUI('Выбрано: {0}',selected):'';
            this.$('option-bulkbar').hidden=frozen||!field;
            this.$('option-selected-actions').hidden=!selected;
            const bulkTarget=this.$('option-bulk-target');bulkTarget.replaceChildren(this.option('',translateUI('Выберите существующий вариант')));
            for(const o of field?.options||[]){const choice=this.option(o.value,o.text+' ['+o.value+']');choice.disabled=String(o.control_field??'').trim()!=='';bulkTarget.append(choice);}
            bulkTarget.value=this.bulkTargets?.[field?.name]??'';
            this.renderBulkControls();
            const allCount=this.bulkOptionEntries(field).length;
            this.$('bulk-all').textContent=translateUI('Создать для всех нерешённых в поле ({0})',allCount);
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
            nav.style.setProperty('--rw-step-progress',STEPS.indexOf(name)*25+'%');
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
            this.$('tab-file').classList.toggle('rw-step-done',Boolean(prepared));
            this.$('tab-mapping').classList.toggle('rw-step-done',Boolean(prepared&&st!=='staged'));
            this.$('tab-values').classList.toggle('rw-step-done',Boolean(['validated','importing','finished','finished_errors'].includes(st)&&!cnt.action_required&&!this.dirty));
            this.$('tab-values').classList.toggle('rw-step-attn',Boolean(cnt.action_required));
            this.$('tab-settings').classList.toggle('rw-step-done',this.$('tab-run').disabled===false&&!this.dirty);
            const tab=STEPS.includes(this.activeTab)&&!this.$('tab-'+this.activeTab).disabled?this.activeTab:'file';
            this.selectTab(tab);
            this.$('category-label').textContent=this.$('category-from-file').checked?translateUI("Категория для пустых ячеек (необязательно)"):translateUI("Категория JReviews");
            this.$('validation-help').hidden=true;
        }
        async saveJobPreference(){
            const save=this.$('save-job').checked;
            if(!this.job)return;
            await this.task(async()=>{this.accept(await this.api('savejob',{job_id:this.job.id,revision:this.job.revision,save_job:save}));await this.loadCatalog();this.notify(save?translateUI("Задание сохранено в истории."):translateUI("Задание скрыто из истории. Текущий импорт можно продолжить."));});
        }
        renderFlow(){
            this.renderFinalCleanup();
            const status=this.job?.status,counts=this.job?.counts||{};
            let action=null,message='';
            if(this.pendingFile||!status){action='upload';message=this.pendingFile?translateUI("Выбран файл. Нажмите «Загрузить файл» — подготовка начнётся автоматически."):translateUI("Выберите файл и нажмите «Загрузить файл». Категорию укажете при сопоставлении.");}
            else if(['uploaded','preparing'].includes(status)){action=null;message=this.busy?translateUI("Автоматически подготавливаем файл: читаем колонки и строки."):translateUI("Подготовка приостановлена. Нажмите «Обновить статус», чтобы продолжить.");}
            else if(['staged','configured'].includes(status)){action='save';message=this.mappingProblems().length?translateUI("Файл подготовлен. Во вкладке «Сопоставление» выберите источники обязательных полей или явный пропуск."):translateUI("Сопоставление готово. Нажмите «Проверить сопоставление и изменения».");}
            else if(status==='validating'){action='validate';message=this.busy?translateUI("Проверяем строки и сравниваем значения с базой."):translateUI("Проверка приостановлена. Нажмите «Продолжить проверку».");}
            else if(status==='validated'){
                if(this.dirty){action=this.job?.settings_editable?'save':'option-check';message=translateUI("Сопоставление изменено. Повторите проверку перед запуском импорта.");}
                else if(counts.missing){message=translateUI("Выберите действие для ненайденных ID, затем продолжите импорт.");}
                else if(counts.valid||counts.valid_update||counts.creating||counts.incomplete||counts.import_error){action='import';message=translateUI("Проверка завершена: создать {0}, обновить {1}, без изменений {2}. При необходимости раскройте результаты внизу и начните импорт.",counts.valid||0,counts.valid_update||0,counts.unchanged||0);}
                else if(counts.action_required){action='option-check';message=translateUI('Требуют действия: {0}. Во вкладке «Значения полей» выберите решения и повторите проверку. Готовые строки можно импортировать отдельно.',counts.action_required);}
                else if(counts.error||counts.source_error){action='retry';message=translateUI("Нет готовых строк для записи. Просмотрите ошибки в свёрнутом блоке результатов внизу.");}
                else message=translateUI("Запись не требуется: строки без изменений, дубли или пропуски. Результаты — внизу.");
            }
            else if(['publishing','rolling_back'].includes(status)){action='resume-job-action';message=translateUI('Обработано: {0}. Ошибок: {1}. При остановке нажмите «Продолжить действие».',this.job.job_action?.done||0,this.job.job_action?.errors||0);}
            else if(status==='importing'){action='import';message=this.busy?translateUI("Применяем проверенные изменения."):translateUI("Импорт приостановлен. Нажмите «Продолжить импорт».");}
            else if(status==='cleaning'){message=translateUI('Очищаем файлы и данные импорта…');}
            else if(status==='finished_errors'){action='retry';message=translateUI("Обработка завершена с ошибками. Результаты — внизу; ошибки можно перепроверить.");}
            else message=translateUI("Импорт завершён. Результаты и подробные изменения доступны в свёрнутом блоке внизу.");
            if(this.dirty&&!this.job?.settings_editable&&this.job?.options_editable){action='option-check';message=translateUI('Решения для оставшихся строк изменены. Повторите проверку во вкладке «Значения полей».');}
            if(this.activeTab==='values'&&this.dirty&&this.optionsEditable()&&!this.$('option-check').disabled){action='option-check';message=translateUI('Сопоставления изменены. Нажмите «{0}», чтобы применить решения и пересчитать результаты.',this.$('option-check').textContent);}
            if(this.needsSheetChoice()){action='prepare';message=translateUI('В файле несколько листов. Выберите лист и нажмите «Продолжить».');}
            const running=Boolean(this.busy&&this.operation);
            if(running){const messages={upload:translateUI("Загружаем и подготавливаем файл…"),validate:translateUI("Проверяем сопоставление и пересчитываем счётчики…"),import:this.job?.run_scope==='create'?translateUI("Выполняется создание. Счётчики обновляются по мере обработки…"):this.job?.run_scope==='update'?translateUI("Выполняется обновление. Счётчики обновляются по мере обработки…"):translateUI("Выполняется обновление и создание. Счётчики обновляются по мере обработки…"),prepare:translateUI("Подготавливаем данные выбранного листа…"),open:translateUI("Загружаем задание…"),refresh:translateUI("Обновляем состояние задания…"),cleanup:translateUI('Очищаем файлы и данные импорта…')};message=messages[this.operation]||translateUI("Обрабатываем данные…");}
            this.$('next-step').dataset.busy=String(running);this.$('counts').setAttribute('aria-busy',String(running));
            if(action==='retry'&&this.job?.counts.action_error&&this.$('retry').disabled){action=this.job.job_action?.type==='publish'?'publish-job':null;message=translateUI('Повторите публикацию или откат в разделе «Действия с заданием». Обычный импорт повторять не нужно.');}
            const executable=this.job?.runnable||{create:counts.valid||0,update:counts.valid_update||0};
            if(!this.dirty&&['validated','importing','finished','finished_errors'].includes(status)&&(executable.create>0||executable.update>0))action=executable.create>0&&executable.update>0?'import':executable.create>0?'import-create':'import-update';
            for(const id of ['upload','prepare','save','validate','import','import-create','import-update','retry','option-check','resume-job-action','publish-job'])this.$(id).classList.toggle('rw-primary',id===action);
            this.$('option-check').classList.toggle('rw-check-next',action==='option-check'&&!this.busy&&!this.$('option-check').disabled);
            this.$('tab-mapping').classList.toggle('rw-tab-next',action==='save'&&this.activeTab==='file');
            if(this.uploadCancelled&&this.operation==='upload')message=translateUI('Отменяем загрузку и удаляем временные данные…');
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
                if(resume)this.$(id).textContent=translateUI('Продолжить импорт');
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

        showValue(value){return value==null?translateUI("[не задано]"):value===''?translateUI("[пусто]"):String(value);}
        async filterResults(){
            if(!this.job)return false;const previous=this.pagination.filter||'all';this.resultFilter=this.$('result-filter').value;let loaded=false;
            await this.task(async()=>{try{this.accept(await this.api('status',{job_id:this.job.id,page:0}));loaded=true;}catch(e){this.resultFilter=previous;this.$('result-filter').value=previous;throw e;}});return loaded;
        }
        async showResults(filter){
            if(!this.job||this.busy)return;this.$('result-filter').value=filter;
            if(!await this.filterResults())return;
            this.$('results-area').open=true;this.$('results-area').scrollIntoView({behavior:global.matchMedia?.('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});this.$('result-filter').focus({preventScroll:true});
        }
        scrollToDashboard(){this.$('run-area').scrollIntoView({behavior:global.matchMedia?.('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});}
        async page(delta){await this.task(async()=>{this.accept(await this.api('status',{job_id:this.job.id,page:this.pagination.page+delta}));});}
        cancelUpload(){
            if(this.busy&&this.operation==='upload'){
                this.uploadCancelled=true;this.stop=true;this.uploadController?.abort();this.renderButtons();
                this.notify(translateUI('Отменяем загрузку и удаляем временные данные…'));return;
            }
            if(!this.busy&&this.pendingCancellationToken)this.task(async()=>{const token=this.pendingCancellationToken;await this.discardUpload(token);this.pendingCancellationToken=null;if(this.job?.id===token){this.job=null;this.rows=[];this.samples=[];this.renderJob();}await this.loadCatalog();this.notify(translateUI('Загрузка отменена. Временные файлы удалены.'));},'cleanup');
        }
        async discardUpload(token){
            for(let attempt=0;attempt<6;attempt++){
                try{const data=await this.api('cancelupload',{job_id:token});if(data.cleanup?.errors?.length)throw new Error(data.cleanup.errors.join('; '));if(data.cleanup?.pending){attempt--;continue;}return data;}
                catch(error){if(!/another job|другое задание/i.test(error.message)||attempt===5)throw error;await new Promise(resolve=>global.setTimeout(resolve,500*(attempt+1)));}
            }
        }
        async upload(){
            if(this.busy)return;
            if(this.pendingCancellationToken){this.notify(translateUI('Передача остановлена, но очистка не завершена. Нажмите «Отменить загрузку» ещё раз.'),true);return;}
            this.uploadCancelled=false;this.uploadTicket=null;this.uploadController=new AbortController();
            await this.task(async()=>{
                let accepted=false;
                try{
                    this.resultFilter='all';const file=this.$('file').files[0];if(!file)throw new Error(translateUI('Выберите файл.'));this.scrollToDashboard();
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
                    accepted=true;this.pendingFile=false;this.$('file').value='';this.selectTab('file');this.accept(data,true);this.notify('');await this.prepareFile();
                    if(this.uploadCancelled)throw new DOMException('Request aborted','AbortError');
                }catch(error){
                    if(this.uploadTicket&&(this.uploadCancelled||!accepted)){
                        try{await this.discardUpload(this.uploadTicket);}
                        catch(cleanupError){this.pendingCancellationToken=this.uploadTicket;throw new Error(translateUI('Передача остановлена, но очистка не завершена. Нажмите «Отменить загрузку» ещё раз.')+' '+cleanupError.message);}
                    }
                    if(this.uploadCancelled){
                        if(this.job?.id===this.uploadTicket){this.job=null;this.rows=[];this.samples=[];this.dirty=false;this.renderJob();}
                        this.pendingFile=false;this.$('file').value='';await this.loadCatalog();this.notify(translateUI('Загрузка отменена. Временные файлы удалены.'));return;
                    }
                    throw error;
                }finally{this.uploadController=null;this.uploadTicket=null;}
            },'upload');
        }
        renderFinalCleanup(){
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
        async finishCleanup(){
            if(!this.job||this.busy)return;
            const unfinished=this.job.status==='validated';
            const warning=unfinished?translateUI('Оставшиеся строки не будут импортированы. При сохранении задания они будут отмечены как пропущенные.')+'\n\n':'';
            if(!global.confirm(warning+translateUI('Завершить импорт и очистить данные? Не выбранные для сохранения исходники, строки и снимки отката будут удалены. Опубликованные материалы и медиа сохранятся.')))return;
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
                this.notify(translateUI('Очистка завершена. Удалено файлов: {0}, неопубликованных медиа: {1}, обработано строк: {2}. Защищённых медиа: {3}.',r.files,r.media,r.rows,r.protected_media)+(r.source_retained?' '+translateUI('Исходник сохранён для выбранного задания или зависимого повтора.'):''));
            },'cleanup');
        }
        async repeatJob(){await this.task(async()=>{this.scrollToDashboard();this.resultFilter='all';this.accept(await this.api('repeatjob',{job_id:this.job.id,revision:this.job.revision}),true);this.selectTab('mapping',true);while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));await this.loadCatalog();await this.readOptionValues(true);this.notify(translateUI('Повторное задание подготовлено. Проверьте результаты перед записью.'));},'validate');}
        async runJobAction(action){
            if(action==='rollback'&&!global.confirm(this.$('rollback-job').dataset.confirm))return;
            await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('beginjobaction',{job_id:this.job.id,revision:this.job.revision,action}));while(!this.stop&&['publishing','rolling_back'].includes(this.job.status))this.accept(await this.api('jobaction',{job_id:this.job.id,revision:this.job.revision}));},'jobaction');
        }
        async resumeJobAction(){await this.task(async()=>{this.scrollToDashboard();while(!this.stop&&['publishing','rolling_back'].includes(this.job.status))this.accept(await this.api('jobaction',{job_id:this.job.id,revision:this.job.revision}));},'jobaction');}
        async open(id){await this.task(async()=>{this.scrollToDashboard();this.resultFilter='all';this.accept(await this.api('status',{job_id:id}),true);if(['uploaded','preparing'].includes(this.job.status)||this.job.transfer_pending){this.selectTab('file');await this.prepareFile();}else{this.selectTab(this.job.has_run||this.job.job_action?'run':'mapping');if(this.$('category-from-file').checked&&this.$('category-column').value!=='')await this.readCategoryValues();}if(!['uploaded','preparing'].includes(this.job.status))await this.readOptionValues();this.notify('');},'open');}
        async refresh(){if(!this.job)return;await this.task(async()=>{this.scrollToDashboard();const data=await this.api('status',{job_id:this.job.id,page:this.pagination.page});this.accept(data,!this.dirty||!data.job.settings_editable);if(data.job.status==='importing')this.selectTab('run');if(this.active('prepare')||this.job.transfer_pending)await this.prepareFile();if(!this.job.settings_editable&&this.job.options_editable)await this.readOptionValues();},'refresh');}
        renderMediaSource(){
            const source=this.$('media-source')?.value||'url';this.$('media-bundle-info').hidden=source!=='bundle';this.$('media-bundle-info').textContent=translateUI('Изображений в пакете переноса: {0}. Повторная загрузка не нужна.',this.mediaBundleCount||0);this.$('media-folder-label').hidden=source!=='server';this.$('media-upload-area').hidden=source!=='upload';
            this.$('media-upload').disabled=this.busy||!this.job?.settings_editable||!this.mediaFiles?.length||(this.mediaUploaded?.size||0)>=this.mediaFiles.length;
            this.$('media-upload-stop').hidden=!(this.busy&&(this.operation==='mediaupload'||this.operation==='validate')&&this.mediaUploadRunning);this.$('media-upload-stop').disabled=Boolean(this.stop);
        }
        selectMediaFolder(files){
            const images=files.filter(file=>/\.(jpe?g|png|webp)$/i.test(file.name)),names=new Set();let total=0;
            if(!images.length)throw Error(translateUI('В папке нет изображений JPEG, PNG или WebP.'));
            if(images.length>5000)throw Error(translateUI('В папке допускается до 5000 изображений.'));
            for(const file of images){const key=file.name.toLowerCase();if(names.has(key))throw Error(translateUI('Повтор имени файла в папке: {0}',file.name));names.add(key);if(!file.size||file.size>20*1024*1024)throw Error(translateUI('Изображение должно быть непустым и не больше 20 МиБ: {0}',file.name));total+=file.size;}
            if(total>500*1024*1024)throw Error(translateUI('Общий размер папки — не больше 500 МиБ.'));
            this.notify('');this.mediaFiles=images;this.mediaUploaded=new Set();this.mediaUploadId=this.job?.id;this.$('media-source').value='upload';this.dirty=true;this.$('media-upload-status').textContent=translateUI('Выбрано изображений: {0}. Имена должны точно совпадать со значениями в таблице.',images.length);this.renderMediaSource();
        }
        async uploadLocalImages(){
            if(!this.job?.settings_editable)throw Error(translateUI('Загрузка изображений доступна до начала импорта.'));
            this.mediaUploaded??=new Set();this.mediaUploadRunning=true;this.renderMediaSource();
            try{for(const file of this.mediaFiles||[]){if(this.stop)break;const key=file.name;if(this.mediaUploaded.has(key))continue;
                const data=await this.api('uploadimage',{job_id:this.job.id,revision:this.job.revision},file);this.accept(data);this.mediaUploaded.add(key);this.mediaUploadId=this.job.id;
                this.$('media-upload-status').textContent=translateUI('Загружено изображений: {0} / {1}',this.mediaUploaded.size,this.mediaFiles.length);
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
            this.notify(this.stop?translateUI("Проверка приостановлена после пакета. Нажмите «Продолжить проверку», чтобы продолжить."):'');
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
            if(this.stop)this.notify(translateUI("Обработка остановлена после пакета. Можно продолжить."));else this.notify('');
        },op);}
        async startImport(scope=null){
            if(!this.job||this.busy)return;
            if(this.dirty){this.notify(translateUI("Повторите проверку изменённого сопоставления перед импортом."),true);return;}
            if(this.job.status==='importing'){this.selectTab('run',true);await this.loop('import');return;}
            const runnable=this.job.runnable||{create:this.job.counts.valid||0,update:this.job.counts.valid_update||0};
            if(scope===null)scope=runnable.create>0&&runnable.update>0?'all':runnable.create>0?'create':'update';
            if(scope==='all'&&!(runnable.create>0&&runnable.update>0)){this.notify(translateUI('Выберите доступное действие: создание или обновление.'));return;}
            const create=scope==='update'?0:runnable.create,update=scope==='create'?0:runnable.update;
            if(!create&&!update){this.notify(translateUI("Для выбранного запуска нет готовых записей. Проверьте сопоставление и ошибки."));return;}
            if(!global.confirm(translateUI("Применить импорт: создать {0}, обновить {1}? Будут применены только проверенные изменения выбранного типа.",create,update)))return;
            await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('beginimport',{job_id:this.job.id,revision:this.job.revision,scope}));this.selectTab('run',true);while(!this.stop&&this.active('import'))this.accept(await this.api('import',{job_id:this.job.id,revision:this.job.revision}));if(!this.job.settings_editable&&this.job.options_editable)await this.readOptionValues();},'import');
        }
        async resolveMissing(choice,rowId=0){await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('resolve',{job_id:this.job.id,revision:this.job.revision,choice,row_id:rowId}));while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));this.notify(translateUI("Решение сохранено. Проверьте счётчики и ошибки перед запуском. При создании требуется название и категория."));},'validate');}
        async retry(){await this.task(async()=>{this.scrollToDashboard();this.accept(await this.api('retry',{job_id:this.job.id,revision:this.job.revision}));while(!this.stop&&this.active('validate'))this.accept(await this.api('validate',{job_id:this.job.id,revision:this.job.revision}));if((this.job.runnable?.all??0)>0)this.selectTab('run',true);this.notify(translateUI("Ошибки перепроверены. Завершённые создания и обновления повторно не выполнялись."));},'validate');}
        async saveProfile(){await this.task(async()=>{this.setCatalog(await this.api('profile',{job_id:this.job.id,title:this.$('profile-title').value}));this.notify(translateUI("Профиль сохранён."));});}
        applyProfile(id){
            const profile=this.catalog.profiles.find(p=>String(p.id)===String(id));if(!profile||!this.job)return;
            const settings=JSON.parse(profile.settings),oldHeaders=JSON.parse(profile.headers),mapping={};
            const assignments=settings.field_mapping||Object.fromEntries(Object.entries(settings.mapping||{}).filter(([,name])=>name).map(([index,name])=>[name,Number(index)]));
            for(const [name,index] of Object.entries(assignments)){const header=oldHeaders[Number(index)],positions=this.job.headers.map((h,i)=>h===header?i:-1).filter(i=>i>=0);if(positions.length===1)mapping[name]=positions[0];}
            this.applyMediaSettings(settings);if((settings.media_source||'url')==='upload')this.mediaUploadId=this.job?.id;this.$('title-fallback').checked=settings.title_fallback??true;this.optionMapping=JSON.parse(JSON.stringify(settings.option_mapping||{}));this.optionFields=[];this.renderOptionValues();this.$('mode').value=settings.mode||'auto';this.$('match').value=settings.match||'id';this.defaults={...settings.defaults};this.clearFields=[...(settings.clear_fields||[])];this.matchField=settings.match_field||'';this.$('category').value=String(settings.category_id);this.$('owner').value=settings.owner_id;this.$('publication').value=String(settings.state);this.$('apply-publication').checked=Boolean(settings.apply_publication);this.$('source').value=settings.source_namespace;this.$('category-from-file').checked=Boolean(settings.category_from_file);this.restoreFields({...settings,field_mapping:mapping});this.renderMapping(false);if(this.$('category-from-file').checked&&this.$('category-column').value!=='')this.task(()=>this.readCategoryValues());this.notify(translateUI("Профиль сопоставлен по заголовкам. Проверьте поля и категорию."));
        }
        renderResultMetrics(job){
            const counts=job.counts;const metrics=[[translateUI("Всего"),job.total],[translateUI("Ожидают проверки"),counts.staged||0],[translateUI("К созданию"),counts.valid||0],[translateUI("К обновлению"),counts.valid_update||0],[translateUI("Без изменений"),counts.unchanged||0],[translateUI("Дубли"),counts.duplicate||0],[translateUI("Требуют действия"),counts.action_required||0],[translateUI("Ошибки"),(counts.source_error||0)+(counts.error||0)+(counts.import_error||0)+(counts.incomplete||0)+(counts.action_error||0)],[translateUI("Создано"),counts.created||0],[translateUI("Обновлено"),counts.updated||0]];this.$('counts').replaceChildren();
            const links={[translateUI("Всего")]:'all',[translateUI("Ожидают проверки")]:'staged',[translateUI("Создано")]:'created',[translateUI("Обновлено")]:'updated',[translateUI("Требуют действия")]:'action',[translateUI("К созданию")]:'create',[translateUI("К обновлению")]:'update',[translateUI("Без изменений")]:'unchanged',[translateUI("Дубли")]:'duplicates',[translateUI("Ошибки")]:'errors'};
            for(const [name,value] of metrics){const filter=links[name],node=this.text(filter?'button':'div','','rw-metric');if(filter){node.type='button';node.classList.add('rw-metric-link');node.dataset.resultFilter=filter;node.setAttribute('aria-label',translateUI("Показать {0}: {1}",name,value));node.setAttribute('aria-pressed',String(this.resultFilter===filter));}if(Number(value)>0){node.classList.add('rw-metric-active');if(name===translateUI("Ошибки"))node.classList.add('rw-metric-error');else if(name===translateUI("Требуют действия"))node.classList.add('rw-metric-warning');else if([translateUI("Создано"),translateUI("Обновлено")].includes(name))node.classList.add('rw-metric-success');}node.append(this.text('strong',value),this.text('small',name));this.$('counts').append(node);}
            this.$('secondary-counts').replaceChildren();for(const [name,value] of [[translateUI("Пропущены"),counts.skipped],[translateUI("ID не найдены"),counts.missing]])if(value){const tile=this.text('button',`${name}: ${value}`,'rw-button');tile.type='button';tile.dataset.resultFilter=name===translateUI('Пропущены')?'skipped_only':'missing';tile.setAttribute('aria-pressed',String(this.resultFilter===tile.dataset.resultFilter));this.$('secondary-counts').append(tile);};if(job.media_progress?.total)this.$('secondary-counts').append(this.text('span',translateUI('Изображения: {0} из {1}',job.media_progress.done||0,job.media_progress.total)));
            if(job.job_action)this.$('secondary-counts').append(this.text('span',translateUI('Обработано: {0}. Ошибок: {1}.',job.job_action.done||0,job.job_action.errors||0)));
        }
        async prepareTransferDownload(){await this.task(async()=>{this.scrollToDashboard();do{const data=await this.api('preparetransfer',{job_id:this.job.id,revision:this.job.revision});this.transferProgress=data.transfer;this.$('transfer-progress').textContent=['collect','reset'].includes(data.transfer.phase)?translateUI('Собираем список изображений для переноса…'):translateUI('Медиа для переноса: {0} / {1}',data.transfer.done,data.transfer.total);this.renderButtons();}while(!this.stop&&!this.transferProgress.ready);if(this.transferProgress.ready)this.download('all','downloadtransfer');},'transfer');}
        download(filter='all',op='report'){const form=this.doc.createElement('form');form.method='POST';form.action=this.config.url;form.target='_blank';for(const [name,value] of Object.entries({[this.config.token]:'1',op,job_id:this.job.id,revision:this.job.revision,filter})){const field=this.doc.createElement('input');field.type='hidden';field.name=name;field.value=value;form.append(field);}this.doc.body.append(form);form.submit();form.remove();}
    }
    global.RateworkImportApp=RateworkImportApp;
    if(global.document){const start=()=>{if(global.document.getElementById('ratework-import-root')){const options=global.Joomla?.getOptions('com_rateworkimport');if(options)new RateworkImportApp(options).init();}};if(global.document.readyState==='loading')global.document.addEventListener('DOMContentLoaded',start);else start();}
})(typeof window!=='undefined'?window:globalThis);
