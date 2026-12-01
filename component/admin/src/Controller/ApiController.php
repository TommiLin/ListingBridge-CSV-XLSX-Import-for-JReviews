<?php
namespace Ratework\Component\Rateworkimport\Administrator\Controller;
defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Ratework\Component\Rateworkimport\Administrator\Service\ImportService;
use Ratework\Component\Rateworkimport\Administrator\Service\I18n;
use Ratework\Component\Rateworkimport\Administrator\Service\UpdateStatus;

class ApiController extends BaseController
{
    public function dispatch(): void
    {
        $app = $this->app;
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        try {
            if (!$app->getIdentity()->authorise('core.admin')) { throw new \RuntimeException('Требуется доступ Super User.', 403); }
            if ($this->input->getMethod() !== 'POST' || !Session::checkToken('post')) { throw new \RuntimeException('Сессия истекла. Перезагрузите страницу.', 403); }
            $op = $this->input->post->getCmd('op', 'catalog');
            if($op==='updatestatus'){
                $session=$app->getSession();$cache=$session->get('com_rateworkimport.update_status');
                $age=is_array($cache)?time()-(int)($cache['time']??0):PHP_INT_MAX;
                $ttl=($cache['result']['state']??'error')==='error'?60:300;
                if(!is_array($cache) || ($cache['result']['installed']??'')!==UpdateStatus::VERSION || $age<0 || $age>=$ttl){
                    $cache=['time'=>time(),'result'=>(new UpdateStatus())->check()];$session->set('com_rateworkimport.update_status',$cache);
                }
                echo new JsonResponse($cache['result'],null,false,true);$app->close();return;
            }
            $service = new ImportService();
            $id = $this->input->post->getString('job_id', '');
            $revision = $this->input->post->getInt('revision', -1);
            $filter=$this->input->post->getCmd('filter','all');
            if (!array_key_exists($filter,ImportService::RESULT_FILTERS)) { throw new \RuntimeException('Неизвестный фильтр результатов.'); }
            switch ($op) {
                case 'catalog': $result = $service->catalog(); break;
                case 'upload': $result = $service->upload($this->input->files->get('file', null, 'array'), $this->input->post->getString('delimiter', 'auto'),$this->input->post->getBool('save_job',true)); break;
                case 'uploadtransfer': $result=$service->uploadTransfer($this->input->files->get('file',null,'array'),
                    $this->input->post->getBool('confirm_ids',false),$this->input->post->getBool('save_job',true)); break;
                case 'restoretransfer': $result=$service->restoreTransfer($id,$revision); break;
                case 'prepare': $result = $service->prepare($id, $revision, $this->input->post->getInt('sheet', 0)); break;
                case 'configure':
                    $settings = json_decode($this->input->post->get('settings', '{}', 'RAW'), true, 64, JSON_THROW_ON_ERROR);
                    if (!is_array($settings)) { throw new \RuntimeException('Неверные настройки.'); }
                    $result = $service->configure($id, $settings, $revision); break;
                case 'validate': $result = $service->validateBatch($id, $revision); break;
                case 'import': $result = $service->importBatch($id, $revision); break;
                case 'beginimport': $result=$service->beginImport($id,$revision,$this->input->post->getCmd('scope','all'));break;
                case 'resolveoptions': $mapping=json_decode($this->input->post->get('option_mapping','{}','RAW'),true,64,JSON_THROW_ON_ERROR);$result=$service->resolveOptions($id,$revision,$mapping);break;
                case 'optionvalues': $result=$service->optionValues($id);break;
                case 'setlanguage': $result=$service->setLanguage($this->input->post->getString('language','auto'));break;
                case 'resolve': $result=$service->resolveMissing($id,$revision,$this->input->post->getCmd('choice',''),$this->input->post->getInt('row_id',0)); break;
                case 'retry': $result = $service->retry($id, $revision); break;
                case 'cleanjobs': $ids=json_decode($this->input->post->get('job_ids','[]','RAW'),true,32,JSON_THROW_ON_ERROR);if(!is_array($ids)||!array_is_list($ids))throw new \RuntimeException('Неверный список заданий.');$result=$service->cleanJobs($ids,$this->input->post->getBool('stop_unfinished',false));break;
                case 'repeatjob': $result=$service->repeatJob($id,$revision);break;
                case 'beginjobaction': $result=$service->beginJobAction($id,$revision,$this->input->post->getCmd('action',''));break;
                case 'jobaction': $result=$service->jobActionBatch($id,$revision);break;
                case 'status': $result = $service->status($id,max(0,$this->input->post->getInt('page',0)),$filter); break;
                case 'profile': $service->saveProfile($id, $this->input->post->getString('title', '')); $result = $service->catalog(); break;
                case 'savejob': $result=$service->saveJobPreference($id,$revision,$this->input->post->getBool('save_job',true));break;
                case 'categoryvalues': $result=$service->categoryValues($id,$this->input->post->getInt('column',-1));break;
                case 'sheet': $result=$service->resetSheet($id,$revision,$this->input->post->getInt('sheet',-1));break;
                case 'downloadtransfer': $service->downloadTransfer($id,$revision); $app->close(); return;
                case 'report': $service->downloadReport($id,$filter); $app->close(); return;
                default: throw new \RuntimeException('Неизвестная операция.', 400);
            }
            if ($filter!=='all' && $op!=='status' && isset($result['job']['id'])) { $result=$service->status($result['job']['id'],0,$filter); }
            if (isset($result['rows'])) { foreach ($result['rows'] as &$row) { $row['message']=I18n::translate($row['message'] ?? '');if(isset($row['issues']))foreach($row['issues'] as &$issue)$issue['message']=I18n::translate($issue['message']);unset($issue); } unset($row); }
            foreach (['warnings','category_errors'] as $key) { if (isset($result[$key])) { $result[$key]=(array)$result[$key];foreach ($result[$key] as &$message) { $message=I18n::translate($message); } unset($message);if($key==='category_errors')$result[$key]=(object)$result[$key]; } }
            echo new JsonResponse($result, null, false, true);
        } catch (\Throwable $e) {
            $code = in_array($e->getCode(), [400, 403, 404, 409], true) ? $e->getCode() : 422;
            $app->setHeader('status', (string)$code, true);
            echo new JsonResponse(null, I18n::translate(mb_substr($e->getMessage(), 0, 1800)), true, true);
        }
        $app->close();
    }
}
