<?php
// CLI only: minimal application secret for isolated temporary XLSX fixtures.
namespace Joomla\CMS;
if(PHP_SAPI!=='cli')die('CLI only');
if(!defined('JPATH_ROOT'))define('JPATH_ROOT',realpath(__DIR__));
if(!defined('LISTINGBRIDGE_STORAGE_PATH'))define('LISTINGBRIDGE_STORAGE_PATH',rtrim(sys_get_temp_dir(),'/\\').'/listingbridge-cli-storage-'.substr(hash('sha256',JPATH_ROOT),0,16));
class Factory { public static function getApplication(){return new class {public function get($key){return 'listingbridge-cli-tests';}};} }
