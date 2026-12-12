<?php
namespace Joomla\Http {
class HttpFactory {
 public static int $calls=0;public static array $response=[200,'{}'];
 public function getHttp(){return new class {public function get($url,$headers,$timeout){
  if(!str_starts_with($url,'https://api.github.com/repos/TommiLin/') || $timeout!==8 || !isset($headers['User-Agent']))throw new \RuntimeException('Bad HTTP request');
  HttpFactory::$calls++;return new class {public function getStatusCode(){return HttpFactory::$response[0];}public function getBody(){return HttpFactory::$response[1];}};
 }};}
}
}
namespace Joomla\CMS\MVC\Controller {class BaseController {protected $app;protected $input;public function __construct($app){$this->app=$app;$this->input=$app;}}}
namespace Joomla\CMS\Response {class JsonResponse {public function __construct(public $data,public $message=null,public bool $error=false,$ignore=true){}public function __toString(){return json_encode(['success'=>!$this->error,'data'=>$this->data,'message'=>$this->message]);}}}
namespace Joomla\CMS\Session {class Session {public static bool $valid=true;public static function checkToken($kind){return self::$valid;}}}
namespace ListingBridge\Component\Listingbridge\Administrator\Service {class I18n {public static function translate($text){return $text;}}}
namespace {
define('_JEXEC',1);
require __DIR__.'/../component/admin/src/Service/UpdateStatus.php';require __DIR__.'/../component/admin/src/Controller/ApiController.php';
class FakeSession {public array $data=[];public function get($key){return $this->data[$key]??null;}public function set($key,$value){$this->data[$key]=$value;}}
class FakeApp {
 public $post;public bool $allowed=true;public string $method='POST';public array $headers=[];public FakeSession $session;
 public function __construct(){$this->post=$this;$this->session=new FakeSession();}
 public function getIdentity(){return $this;}public function authorise($key){return $this->allowed;}public function getMethod(){return $this->method;}
 public function getCmd($key,$default){return $key==='op'?'updatestatus':$default;}public function getSession(){return $this->session;}
 public function setHeader($key,$value,$replace){$this->headers[$key]=$value;}public function close(){}
}
function request($app): array {ob_start();(new \ListingBridge\Component\Listingbridge\Administrator\Controller\ApiController($app))->dispatch();return json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);}
function expect($value,$actual){if($value!==$actual)throw new \RuntimeException('Expected '.json_encode($value).'; got '.json_encode($actual));}
function release($version){return [200,json_encode(['tag_name'=>'v'.$version,'draft'=>false,'prerelease'=>false,'assets'=>[['name'=>'listingbridge-'.$version.'.zip','state'=>'uploaded']]])];}
$installed=\ListingBridge\Component\Listingbridge\Administrator\Service\UpdateStatus::VERSION;$parts=explode('.',$installed);$parts[2]=(int)$parts[2]+1;$next=implode('.',$parts);
$app=new FakeApp();$app->allowed=false;expect(false,request($app)['success']);expect(0,\Joomla\Http\HttpFactory::$calls);
$app->allowed=true;$app->method='GET';expect(false,request($app)['success']);
$app->method='POST';\Joomla\CMS\Session\Session::$valid=false;expect(false,request($app)['success']);expect(0,\Joomla\Http\HttpFactory::$calls);
\Joomla\CMS\Session\Session::$valid=true;\Joomla\Http\HttpFactory::$response=release($installed);expect('current',request($app)['data']['state']);expect(1,\Joomla\Http\HttpFactory::$calls);
expect('current',request($app)['data']['state']);expect(1,\Joomla\Http\HttpFactory::$calls);
$key='com_listingbridge.update_status';$app->session->data[$key]['time']=time()-301;\Joomla\Http\HttpFactory::$response=release($next);expect('update',request($app)['data']['state']);expect(2,\Joomla\Http\HttpFactory::$calls);
$app->session->data[$key]['time']=time()-301;\Joomla\Http\HttpFactory::$response=[500,''];expect('error',request($app)['data']['state']);expect(3,\Joomla\Http\HttpFactory::$calls);
expect('error',request($app)['data']['state']);expect(3,\Joomla\Http\HttpFactory::$calls);
$app->session->data[$key]['time']=time()-61;\Joomla\Http\HttpFactory::$response=release($installed);expect('current',request($app)['data']['state']);expect(4,\Joomla\Http\HttpFactory::$calls);
$app->session->data[$key]['result']['installed']='1.0.2';expect('current',request($app)['data']['state']);expect(5,\Joomla\Http\HttpFactory::$calls);
expect('no-store',$app->headers['Cache-Control']);
echo 'PASS: update API permissions, CSRF, POST, current/update/error, cache lifetimes and invalidation'.PHP_EOL;
}
