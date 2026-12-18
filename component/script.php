<?php
defined('_JEXEC') or die;

class Com_ListingbridgeInstallerScript
{
    private string $storagePath='';
    private string $previousStorage='';
    private string $source='';
    private array $storageParams=[];
    public function preflight($type, $parent): bool
    {
        if ($type === 'uninstall') { return true; }
        if (PHP_VERSION_ID < 80100 || PHP_INT_SIZE<8 || !defined('JVERSION') || version_compare(JVERSION, '5.0', '<') || version_compare(JVERSION, '7.0', '>=')) {
            throw new \RuntimeException('ListingBridge — CSV & XLSX Import for JReviews 1.0.11 requires Joomla 5 or 6 and PHP 8.1+.');
        }
        if (!extension_loaded('mbstring')) { throw new \RuntimeException('PHP mbstring is required.'); }
        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        if ($db->getServerType() !== 'mysql') { throw new \RuntimeException('This release supports MySQL/MariaDB only.'); }
        $source=$parent->getParent()->getPath('source');$this->source=$source;$class='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\StorageLocation';
        if(!class_exists($class))require_once $source.'/admin/src/Service/StorageLocation.php';
        require_once $source.'/admin/src/Service/LegacyMigration.php';
        $legacy=\ListingBridge\Component\Listingbridge\Administrator\Service\LegacyMigration::parameters($db);
        $params=json_decode((string)$db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_listingbridge'")->loadResult(),true)?:$legacy;
        $this->previousStorage=(string)($params['storage_path']??'');
        $this->storagePath=defined('LISTINGBRIDGE_STORAGE_PATH')?(string)LISTINGBRIDGE_STORAGE_PATH:$class::preferred(JPATH_ROOT,$_SERVER['DOCUMENT_ROOT']??null);
        $existing=($params['setup_completed']??true)&&$this->previousStorage!==''&&@is_dir($this->previousStorage)&&@is_writable($this->previousStorage);
        if(defined('LISTINGBRIDGE_STORAGE_PATH')){try{$class::ensure($this->storagePath);$existing=true;}catch(\Throwable $ignored){$existing=false;}}
        $this->storagePath=$existing&&!defined('LISTINGBRIDGE_STORAGE_PATH')?$this->previousStorage:$this->storagePath;
        $this->storageParams=['storage_path'=>$this->storagePath,'setup_completed'=>$existing,'storage_mode'=>$existing?(str_starts_with(str_replace('\\','/',$this->storagePath),str_replace('\\','/',JPATH_ROOT).'/')?'internal':'external'):'unconfigured'];
        if(!empty($params['storage_pending'])){$this->storagePath=$this->previousStorage;$this->storageParams=['storage_path'=>$this->previousStorage,'setup_completed'=>false,'storage_mode'=>$params['storage_mode']??'unconfigured'];}
        return true;
    }
    public function postflight($type,$parent):bool
    {
        if($type==='uninstall')return true;
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $row=$db->setQuery("SELECT extension_id,params FROM #__extensions WHERE type='component' AND element='com_listingbridge'")->loadAssoc();
        $storageLock=\ListingBridge\Component\Listingbridge\Administrator\Service\LegacyMigration::lockName($db);
        if((int)$db->setQuery('SELECT GET_LOCK('.$db->quote($storageLock).',5)')->loadResult()!==1)throw new \RuntimeException('Storage migration is waiting for another import. Try again shortly.',409);
        try{
        \ListingBridge\Component\Listingbridge\Administrator\Service\LegacyMigration::migrate($db);
        if(!empty($this->storageParams['setup_completed'])){
        if($this->previousStorage!=='' )\ListingBridge\Component\Listingbridge\Administrator\Service\StorageLocation::migrate($this->storagePath,$this->previousStorage);
        \ListingBridge\Component\Listingbridge\Administrator\Service\StorageLocation::migrate($this->storagePath,\ListingBridge\Component\Listingbridge\Administrator\Service\StorageLocation::legacy());
        }
        $params=array_replace(\ListingBridge\Component\Listingbridge\Administrator\Service\LegacyMigration::parameters($db),json_decode($row['params']?:'{}',true)?:[]);$params=array_replace($params,$this->storageParams);
        $source=$this->source!==''?$this->source:__DIR__;
        if(!class_exists(\ListingBridge\Component\Listingbridge\Administrator\Service\RetentionPolicy::class))require_once $source.'/admin/src/Service/RetentionPolicy.php';
        \ListingBridge\Component\Listingbridge\Administrator\Service\RetentionPolicy::normalize($params);
        $record=(object)['extension_id'=>(int)$row['extension_id'],'params'=>json_encode($params,JSON_THROW_ON_ERROR)];$db->updateObject('#__extensions',$record,'extension_id');

        }finally{$db->setQuery('SELECT RELEASE_LOCK('.$db->quote($storageLock).')')->loadResult();}
        $existing=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='plugin' AND folder='task' AND element='listingbridge'")->loadResult();
        $installer=new \Joomla\CMS\Installer\Installer;
        $installer->setDatabase($db);
        if(!$installer->install(JPATH_ADMINISTRATOR.'/components/com_listingbridge/task-plugin'))throw new \RuntimeException('ListingBridge cleanup task plugin could not be installed.');
        if(!$existing)$db->setQuery("UPDATE #__extensions SET enabled=1 WHERE type='plugin' AND folder='task' AND element='listingbridge'")->execute();
        if(!\Joomla\CMS\Component\ComponentHelper::isEnabled('com_scheduler')){\Joomla\CMS\Factory::getApplication()->enqueueMessage('ListingBridge cleanup is installed. Enable Joomla Scheduled Tasks and configure a scheduler trigger for background cleanup.','warning');return true;}
        if(!(int)$db->setQuery("SELECT id FROM #__scheduler_tasks WHERE type='listingbridge.cleanup'")->loadResult()){
            $model=\Joomla\CMS\Factory::getApplication()->bootComponent('com_scheduler')->getMVCFactory()->createModel('Task','Administrator',['ignore_request'=>true]);
            if(!$model||!$model->save(['id'=>0,'title'=>'ListingBridge daily cleanup','type'=>'listingbridge.cleanup','state'=>1,'priority'=>-1,'params'=>[],'execution_rules'=>['rule-type'=>'interval-days','interval-days'=>1,'exec-day'=>gmdate('d'),'exec-time'=>'03:00']]))throw new \RuntimeException('ListingBridge daily cleanup task could not be registered.');
        }
        try{\Joomla\CMS\Factory::getCache('_system')->clean();}catch(\Throwable $ignored){}
        return true;
    }
    public function uninstall($parent):bool
    {
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery("UPDATE #__scheduler_tasks SET state=0 WHERE type='listingbridge.cleanup'")->execute();
        $id=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='plugin' AND folder='task' AND element='listingbridge'")->loadResult();
        if($id){
            $installer=new \Joomla\CMS\Installer\Installer;
            $installer->setDatabase($db);
            $installer->uninstall('plugin',$id);
        }
        return true;
    }

}
