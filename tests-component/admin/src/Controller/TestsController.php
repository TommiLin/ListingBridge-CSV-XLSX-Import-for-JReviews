<?php
namespace ListingBridge\Component\Listingbridgetests\Administrator\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;
use ListingBridge\Component\Listingbridgetests\Administrator\Testing\Suite;
class TestsController extends BaseController
{
    public function run(): void
    {
        $app=Factory::getApplication();$code=200;
        try{
            if(!$app->getIdentity()->authorise('core.admin'))throw new \RuntimeException('Super User access required',403);
            if($app->getInput()->getMethod()!=='POST')throw new \RuntimeException('POST required',405);
            if(!Session::checkToken('post'))throw new \RuntimeException('Invalid CSRF token: refresh the page',403);
            $id=$app->getInput()->post->getString('id','');
            if(!in_array($id,array_column(Suite::catalog(),'id'),true))throw new \RuntimeException('Unknown test',400);
            $rows=Suite::run(JPATH_ADMINISTRATOR.'/components/com_listingbridge',$id);$row=$rows[0];
            $result=['id'=>$id,'status'=>strtolower($row['status']),'duration'=>$row['duration'],'messages'=>[['level'=>$row['status']==='PASS'?'ok':'fail','text'=>$row['message']]]];
        }catch(\Throwable $e){$code=in_array($e->getCode(),[400,403,405],true)?$e->getCode():500;$result=['status'=>'error','duration'=>0,'messages'=>[['level'=>'fail','text'=>Suite::englishMessage($e)]]];}
        http_response_code($code);$app->setHeader('Content-Type','application/json; charset=utf-8',true);$app->setHeader('Cache-Control','no-store',true);$app->sendHeaders();echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);$app->close();
    }
}
