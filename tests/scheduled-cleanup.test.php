<?php
namespace Joomla\CMS\Plugin {class CMSPlugin {public object $app;public array $messages=[];public function getApplication(){return $this->app;}}}
namespace Joomla\Event {interface SubscriberInterface{public static function getSubscribedEvents():array;}}
namespace Joomla\Component\Scheduler\Administrator\Event {class ExecuteTaskEvent{}}
namespace Joomla\Component\Scheduler\Administrator\Traits {trait TaskPluginTrait{public function logTask($message,$level='info'){$this->messages[]=[$message,$level];}}}
namespace Joomla\Component\Scheduler\Administrator\Task {class Status{const OK=0,WILL_RESUME=123,KNOCKOUT=5;}}
namespace ListingBridge\Component\Listingbridge\Administrator\Service {class Database{}class MaintenanceService{public static array $result=[];public static ?\Throwable $failure=null;public function __construct($db,$actor){if($actor!==0)throw new \RuntimeException('Scheduled maintenance must cover all owners.');}public function run(){if(self::$failure)throw self::$failure;return self::$result;}}}
namespace {
define('_JEXEC',1);require __DIR__.'/../component/admin/task-plugin/src/Extension/Cleanup.php';
use ListingBridge\Plugin\Task\Listingbridge\Extension\Cleanup;use ListingBridge\Component\Listingbridge\Administrator\Service\MaintenanceService;
$plugin=new Cleanup;$plugin->app=new class{public function bootComponent($name){if($name!=='com_listingbridge')throw new RuntimeException('Wrong component');}};$method=(new ReflectionClass($plugin))->getMethod('cleanup');$event=new \Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
foreach([[['more'=>false],0],[['more'=>true],123],[['errors'=>['fixture']],5]] as [$result,$expected]){MaintenanceService::$result=$result;if($method->invoke($plugin,$event)!==$expected)throw new RuntimeException('Wrong scheduled status');}
MaintenanceService::$failure=new RuntimeException('Busy',409);if($method->invoke($plugin,$event)!==0)throw new RuntimeException('Import conflict must skip safely');MaintenanceService::$failure=new RuntimeException('SQLSTATE secret');if($method->invoke($plugin,$event)!==5)throw new RuntimeException('Unexpected failures must be visible to scheduler');if(str_contains(json_encode($plugin->messages),'SQLSTATE'))throw new RuntimeException('Raw database details leaked to task output');echo "PASS: scheduled cleanup covers all owners, bounded resumption, safe lock conflicts and controlled failure reporting\n";
}
