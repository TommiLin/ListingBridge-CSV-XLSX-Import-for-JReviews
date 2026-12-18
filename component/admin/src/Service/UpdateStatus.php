<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\Http\HttpFactory;
/** Read-only GitHub status. Never installs or downloads extension code. */
final class UpdateStatus
{
    public const VERSION='1.0.10';
    public const RELEASES_URL='https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/latest';
    private const API_URL='https://api.github.com/repos/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/latest';
    private $request;
    public function __construct(?callable $request=null)
    {
        $this->request=$request??static function(): array {
            $response=(new HttpFactory())->getHttp()->get(self::API_URL,['Accept'=>'application/vnd.github+json','User-Agent'=>'ListingBridge/'.self::VERSION],8);
            return [(int)$response->getStatusCode(),(string)$response->getBody()];
        };
    }
    public function check(string $installed=self::VERSION): array
    {
        try {
            [$code,$body]=($this->request)();
            if($code!==200 || strlen($body)>1024*1024)throw new \RuntimeException('GitHub response unavailable');
            $release=json_decode($body,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($release) || ($release['draft']??null)!==false || ($release['prerelease']??null)!==false
                || !is_string($release['tag_name']??null) || !preg_match('/^v?((?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*))$/D',$release['tag_name'],$m))throw new \RuntimeException('Invalid stable release');
            if(!is_array($release['assets']??null))throw new \RuntimeException('Missing release assets');
            $latest=$m[1];$ready=false;
            foreach($release['assets']??[] as $asset)if(is_array($asset) && ($asset['name']??'')==='listingbridge-'.$latest.'.zip' && ($asset['state']??'')==='uploaded'){$ready=true;break;}
            if(!$ready)throw new \RuntimeException('Release package is not published');
            return ['state'=>version_compare($latest,$installed,'>')?'update':'current','installed'=>$installed,'latest'=>$latest];
        }catch(\Throwable $e){try{if(class_exists(DebugLog::class))DebugLog::write('update.check.failed',['http_status'=>$code??null,'error'=>$e->getMessage()]);}catch(\Throwable $ignored){}return ['state'=>'error','installed'=>$installed,'latest'=>null];}
    }
}
