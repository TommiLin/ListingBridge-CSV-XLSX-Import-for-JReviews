<?php
namespace ListingBridge\Plugin\Task\Listingbridge\Extension;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,MaintenanceService};
defined('_JEXEC') or die;

/** Scheduled housekeeping uses the same bounded, conservative service as the UI. */
final class Cleanup extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;
    protected $autoloadLanguage=true;
    private const TASKS_MAP=['listingbridge.cleanup'=>['langConstPrefix'=>'PLG_TASK_LISTINGBRIDGE_CLEANUP','method'=>'cleanup']];
    public static function getSubscribedEvents():array{return ['onTaskOptionsList'=>'advertiseRoutines','onExecuteTask'=>'standardRoutineHandler','onContentPrepareForm'=>'enhanceTaskItemForm'];}
    private function cleanup(ExecuteTaskEvent $event):int
    {
        try{$this->getApplication()->bootComponent('com_listingbridge');$result=(new MaintenanceService(new Database,0))->run();if(!empty($result['errors'])){$this->logTask('ListingBridge cleanup could not finish; check private storage permissions.','warning');return Status::KNOCKOUT;}return !empty($result['more'])?Status::WILL_RESUME:Status::OK;}
        catch(\Throwable $error){if($error->getCode()===409){$this->logTask('ListingBridge cleanup skipped while import or purge is active.');return Status::OK;}$this->logTask('ListingBridge cleanup failed. Check component storage and database access.','error');return Status::KNOCKOUT;}
    }
}
