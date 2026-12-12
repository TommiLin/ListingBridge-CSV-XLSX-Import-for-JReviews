<?php
namespace Joomla\CMS { class Factory {public static $app;public static function getApplication(){return self::$app;}} }
namespace Joomla\CMS\MVC\Controller { class BaseController {} }
namespace Joomla\CMS\Session { class Session {public static bool $valid=true;public static function checkToken($method){return self::$valid;}} }
namespace {
define('_JEXEC',1);define('JPATH_ADMINISTRATOR',__DIR__.'/nonexistent-site');
require __DIR__.'/../tests-component/admin/src/Testing/Suite.php';
require __DIR__.'/../tests-component/admin/src/Controller/TestsController.php';
class Closed extends \Exception {}
class FakeApp {
 public bool $allowed=true;public string $method='POST';public string $id='';public array $headers=[];public $post;
 public function __construct(){$this->post=$this;}
 public function getIdentity(){return $this;}public function authorise($action){return $this->allowed;}
 public function getInput(){return $this;}public function getMethod(){return $this->method;}public function getString($key,$default){return $this->id;}
 public function setHeader($key,$value,$replace){$this->headers[$key]=$value;}public function sendHeaders(){}public function close(){throw new Closed();}
}
function request(bool $allowed,string $method,bool $token,string $id): array {
 $app=new FakeApp();$app->allowed=$allowed;$app->method=$method;$app->id=$id;\Joomla\CMS\Factory::$app=$app;\Joomla\CMS\Session\Session::$valid=$token;
 ob_start();try{(new \ListingBridge\Component\Listingbridgetests\Administrator\Controller\TestsController())->run();}catch(Closed $e){}$body=ob_get_clean();
 return [http_response_code(),json_decode($body,true,512,JSON_THROW_ON_ERROR),$app->headers];
}
$id=\ListingBridge\Component\Listingbridgetests\Administrator\Testing\Suite::catalog()[0]['id'];
foreach([[false,'POST',true,$id,403],[true,'GET',true,$id,405],[true,'POST',false,$id,403],[true,'POST',true,'unknown',400]] as [$allow,$method,$token,$test,$expected]){
 [$code,$body,$headers]=request($allow,$method,$token,$test);if($code!==$expected || $body['status']!=='error')throw new \RuntimeException('Endpoint access guard failed');
 if($headers['Cache-Control']!=='no-store')throw new \RuntimeException('Missing no-store');
}
[$code,$body]=request(true,'POST',true,$id);if($code!==200 || $body['id']!==$id || $body['status']!=='fail')throw new \RuntimeException('Missing importer response failed');
echo 'PASS: AJAX permissions, POST, CSRF, unknown ID, missing importer, JSON and no-store'.PHP_EOL;
}
