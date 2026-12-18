<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Controller;
defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use ListingBridge\Component\Listingbridge\Administrator\Service\ImportService;
use ListingBridge\Component\Listingbridge\Administrator\Service\I18n;
use ListingBridge\Component\Listingbridge\Administrator\Service\UpdateStatus;
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,AppSettings,DebugLog,PurgeService};

class ApiController extends BaseController
{
    public function dispatch(): void
    {
        $app = $this->app;
        $started=microtime(true);$op='unknown';$trace=false;
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        try {
            if (!$app->getIdentity()->authorise('core.admin')) { throw new \RuntimeException('Super User access is required.', 403); }
            if ($this->input->getMethod() !== 'POST' || !Session::checkToken('post')) { throw new \RuntimeException('Your session expired. Reload the page.', 403); }
            $op = $this->input->post->getCmd('op', 'catalog');
            if(class_exists(DebugLog::class))DebugLog::scope($this->input->post->getString('job_id',''));
            $trace=!in_array($op,['getsettings','savesettings','downloaddebug','resetdebug','storageinfo','maintenance','catalog','storageprobe','storagebegin','storageconfirm','storagebatch','storagestop'],true);
            if($trace&&class_exists(DebugLog::class))DebugLog::write('api.start',['op'=>$op,'job_id'=>$this->input->post->getString('job_id',''),'actor'=>(int)($app->getIdentity()->id??0)]);
            if(in_array($op,['storageprobe','storagebegin','storageconfirm','storagebatch','storagestop','getsettings','savesettings','storageinfo','maintenance','setupdatechecks','setdebug','setloglevel','downloaddebug','resetdebug','purgepreview','purgebegin','purgebatch','purgestop'],true)){
                $db=new Database;$settings=new AppSettings($db);$purge=new PurgeService($db,(int)$app->getIdentity()->id);$token=$this->input->post->getString('purge_token','');
                switch($op){
                    case 'getsettings':$result=['settings'=>$settings->get(),'log'=>$settings->get()['setup_completed']?DebugLog::info():['bytes'=>0],'purge'=>$purge->status(),'actor'=>(int)$app->getIdentity()->id];break;
                    case 'savesettings':$input=json_decode($this->input->post->get('settings','{}','RAW'),true,16,JSON_THROW_ON_ERROR);if(!is_array($input)||array_is_list($input)&&$input!==[])throw new \RuntimeException('Invalid settings payload.',400);$saved=$settings->save($input);$result=['settings'=>$saved,'log'=>DebugLog::info()];break;
                    case 'storageprobe':$result=['setup'=>(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageSetup($db,(int)$app->getIdentity()->id))->probe()];break;
                    case 'storagebegin':$options=json_decode($this->input->post->getString('options','{}'),true,16,JSON_THROW_ON_ERROR);$result=['setup'=>(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageSetup($db,(int)$app->getIdentity()->id))->begin($options)];break;
                    case 'storageconfirm':$result=['setup'=>(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageSetup($db,(int)$app->getIdentity()->id))->confirm($this->input->post->getString('setup_token',''),$this->input->post->getInt('http_status',0),$this->input->post->getBool('readable',true),$this->input->post->getBool('acknowledge',false))];break;
                    case 'storagebatch':$result=['setup'=>(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageSetup($db,(int)$app->getIdentity()->id))->batch($this->input->post->getString('setup_token',''))];break;
                    case 'storagestop':$result=['setup'=>(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageSetup($db,(int)$app->getIdentity()->id))->stop($this->input->post->getString('setup_token',''))];break;
                    case 'setupdatechecks':$result=['settings'=>$settings->updateChecks(filter_var($this->input->post->getString('enabled','1'),FILTER_VALIDATE_BOOLEAN))];$app->getSession()->set('com_listingbridge.update_status',null);break;
                    case 'storageinfo':$result=['storage'=>(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageService($db))->inspect()];break;
                    case 'maintenance':$clean=(new \ListingBridge\Component\Listingbridge\Administrator\Service\MaintenanceService($db,(int)$app->getIdentity()->id))->run($this->input->post->getCmd('mode','garbage'),$this->input->post->getBool('confirmed',false));$result=['maintenance'=>$clean];if(empty($clean['more']))$result['storage']=(new \ListingBridge\Component\Listingbridge\Administrator\Service\StorageService($db))->inspect();break;
                    case 'setdebug':$result=['settings'=>$settings->debug($this->input->post->getBool('enabled',false))];DebugLog::write('debug.changed',['actor'=>(int)$app->getIdentity()->id]);$result['log']=DebugLog::info();break;
                    case 'setloglevel':$result=['settings'=>$settings->logging($this->input->post->getCmd('level','normal'))];DebugLog::write('log.level',['actor'=>(int)$app->getIdentity()->id,'status'=>$result['settings']['log_level']]);$result['log']=DebugLog::info();break;
                    case 'resetdebug':$result=['log'=>DebugLog::clear()];break;
                    case 'downloaddebug':
                        $pending=\Joomla\CMS\Component\ComponentHelper::getParams('com_listingbridge')->get('storage_pending');
                        DebugLog::download($pending?(array)$pending:($settings->get()['setup_completed']?null:[]));$app->close();return;
                    case 'purgepreview':$result=['purge'=>$purge->preview()];break;
                    case 'purgebegin':$result=['purge'=>$purge->begin($token,$this->input->post->getString('confirmation',''),$this->input->post->getBool('acknowledge',false))];break;
                    case 'purgebatch':$result=['purge'=>$purge->batch($token)];break;
                    case 'purgestop':$result=['purge'=>$purge->stop($token)];break;
                }
                if(class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::class))\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::release();echo new JsonResponse($result,null,false,true);$app->close();return;
            }
            if($op==='updatestatus'){
                if(class_exists(AppSettings::class)&&!(new AppSettings(new Database))->get()['update_checks']){if(class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::class))\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::release();echo new JsonResponse(['state'=>'ignored','installed'=>UpdateStatus::VERSION,'latest'=>null],null,false,true);$app->close();return;}
                $session=$app->getSession();$cache=$session->get('com_listingbridge.update_status');
                $age=is_array($cache)?time()-(int)($cache['time']??0):PHP_INT_MAX;
                $ttl=($cache['result']['state']??'error')==='error'?60:300;
                if(!is_array($cache) || ($cache['result']['installed']??'')!==UpdateStatus::VERSION || $age<0 || $age>=$ttl){
                    $cache=['time'=>time(),'result'=>(new UpdateStatus())->check()];$session->set('com_listingbridge.update_status',$cache);
                }
                if(class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::class))\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::release();echo new JsonResponse($cache['result'],null,false,true);$app->close();return;
            }
            if(class_exists(AppSettings::class)&&!in_array($op,['catalog','status','report'],true)&&!(new AppSettings(new Database))->get()['setup_completed'])throw new \RuntimeException('Complete or resume storage setup before importing.',409);
            $service = new ImportService();
            $id = $this->input->post->getString('job_id', '');
            $revision = $this->input->post->getInt('revision', -1);
            $filter=$this->input->post->getCmd('filter','all');
            if (!array_key_exists($filter,ImportService::RESULT_FILTERS)) { throw new \RuntimeException('Unknown results filter.'); }
            switch ($op) {
                case 'uploadimage': $result=$service->uploadImage($id,$revision,$this->input->files->get('file',null,'array'));break;
                case 'startupload': $result=$service->reserveUpload();break;
                case 'cancelupload': $result=$service->cancelUpload($id);break;
                case 'finishcleanup': $result=$service->finishCleanup($id,$this->input->post->getBool('keep_job',false),$this->input->post->getBool('keep_rollback',false),$this->input->post->getBool('remove_media',false),$this->input->post->getBool('stop_unfinished',false));break;
                case 'catalog': if($this->input->post->getBool('startup',false)){try{$maintenance=(new \ListingBridge\Component\Listingbridge\Administrator\Service\MaintenanceService(new Database,(int)$app->getIdentity()->id))->run();}catch(\Throwable $error){$maintenance=['more'=>false,'errors'=>[$error->getMessage()]];}}$result=$service->catalog();if(isset($maintenance))$result['maintenance']=$maintenance;break;
                case 'upload': $result = $service->upload($this->input->files->get('file', null, 'array'), $this->input->post->getString('delimiter', 'auto'),$this->input->post->getBool('save_job',false),$this->input->post->getString('upload_token','')?:null); break;
                case 'uploadtransfer': $result=$service->uploadTransfer($this->input->files->get('file',null,'array'),
                    $this->input->post->getBool('confirm_ids',false),$this->input->post->getBool('save_job',false),$this->input->post->getString('upload_token','')?:null); break;
                case 'restoretransfer': $result=$service->restoreTransfer($id,$revision); break;
                case 'prepare': $result = $service->prepare($id, $revision, $this->input->post->getInt('sheet', -1)); break;
                case 'configure':
                    $settings = json_decode($this->input->post->get('settings', '{}', 'RAW'), true, 64, JSON_THROW_ON_ERROR);
                    if (!is_array($settings)) { throw new \RuntimeException('Invalid settings.'); }
                    $result = $service->configure($id, $settings, $revision); break;
                case 'validate': $result = $service->validateBatch($id, $revision); break;
                case 'import': $result = $service->importBatch($id, $revision); break;
                case 'beginimport': $result=$service->beginImport($id,$revision,$this->input->post->getCmd('scope','all'));break;
                case 'resolveoptions': $mapping=json_decode($this->input->post->get('option_mapping','{}','RAW'),true,64,JSON_THROW_ON_ERROR);$result=$service->resolveOptions($id,$revision,$mapping);break;
                case 'optionvalues': $result=$service->optionValues($id);break;
                case 'setlanguage': $result=$service->setLanguage($this->input->post->getString('language','auto'));break;
                case 'resolve': $result=$service->resolveMissing($id,$revision,$this->input->post->getCmd('choice',''),$this->input->post->getInt('row_id',0)); break;
                case 'retry': $result = $service->retry($id, $revision); break;
                case 'cleanjobs': $ids=json_decode($this->input->post->get('job_ids','[]','RAW'),true,32,JSON_THROW_ON_ERROR);if(!is_array($ids)||!array_is_list($ids))throw new \RuntimeException('Invalid job list.');$result=$service->cleanJobs($ids,$this->input->post->getBool('stop_unfinished',false));break;
                case 'repeatjob': $result=$service->repeatJob($id,$revision);break;
                case 'beginjobaction': $result=$service->beginJobAction($id,$revision,$this->input->post->getCmd('action',''));break;
                case 'jobaction': $result=$service->jobActionBatch($id,$revision);break;
                case 'status': $result = $service->status($id,max(0,$this->input->post->getInt('page',0)),$filter); break;
                case 'profile': $service->saveProfile($id, $this->input->post->getString('title', '')); $result = $service->catalog(); break;
                case 'savejob': $result=$service->saveJobPreference($id,$revision,$this->input->post->getBool('save_job',false));break;
                case 'categoryvalues': $result=$service->categoryValues($id,$this->input->post->getInt('column',-1));break;
                case 'sheet': $result=$service->resetSheet($id,$revision,$this->input->post->getInt('sheet',-1));break;
                case 'preparetransfer': $result=$service->prepareTransfer($id,$revision,['media'=>$this->input->post->getCmd('media','available'),'report'=>$this->input->post->getBool('report',false)]);break;
                case 'downloadtransfer': $service->downloadTransfer($id,$revision); $app->close(); return;
                case 'report': $service->downloadReport($id,$filter); $app->close(); return;
                default: throw new \RuntimeException('Unknown operation.', 400);
            }
            if ($filter!=='all' && $op!=='status' && isset($result['job']['id'])) { $result=$service->status($result['job']['id'],0,$filter); }
            if (isset($result['rows'])) { foreach ($result['rows'] as &$row) { $row['message']=I18n::translate($row['message'] ?? '');if(isset($row['issues']))foreach($row['issues'] as &$issue)$issue['message']=I18n::translate($issue['message']);unset($issue); } unset($row); }
            foreach (['warnings','category_errors','category_warnings'] as $key) { if (isset($result[$key])) { $result[$key]=(array)$result[$key];foreach ($result[$key] as &$message) { $message=I18n::translate($message); } unset($message);if(in_array($key,['category_errors','category_warnings'],true))$result[$key]=(object)$result[$key]; } }
            if($trace&&class_exists(DebugLog::class))DebugLog::write('api.done',['op'=>$op,'duration_ms'=>(int)((microtime(true)-$started)*1000)]);
            if(class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::class))\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::release();echo new JsonResponse($result, null, false, true);
        } catch (\Throwable $e) {
            $reference='LB-'.bin2hex(random_bytes(5));$friendly=class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\DiagnosticError::class)?\ListingBridge\Component\Listingbridge\Administrator\Service\DiagnosticError::present($e,$reference):null;
            if(class_exists(DebugLog::class))DebugLog::write('api.error',['op'=>$op,'diagnostic_id'=>$reference,'duration_ms'=>(int)((microtime(true)-$started)*1000)],$e);
            $code = in_array($e->getCode(), [400, 403, 404, 409], true) ? $e->getCode() : ($friendly!==null?(str_contains($e->getMessage(),'InnoDB is required')?409:500):422);
            $app->setHeader('status', (string)$code, true);
            try{if(class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::class))\ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles::release();}catch(\Throwable $flushError){error_log('ListingBridge storage flush failed: '.get_class($flushError));}echo new JsonResponse(null, $friendly??I18n::translate(mb_substr($e->getMessage(), 0, 1800)), true, true);
        }
        $app->close();
    }
}
