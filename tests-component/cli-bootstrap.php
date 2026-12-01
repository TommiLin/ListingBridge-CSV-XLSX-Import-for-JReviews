<?php
// CLI only: minimal application secret for isolated temporary XLSX fixtures.
namespace Joomla\CMS;
if(PHP_SAPI!=='cli')die('CLI only');
if(!defined('JPATH_ROOT'))define('JPATH_ROOT',realpath(__DIR__));
class Factory { public static function getApplication(){return new class {public function get($key){return 'listingbridge-cli-tests';}};} }
