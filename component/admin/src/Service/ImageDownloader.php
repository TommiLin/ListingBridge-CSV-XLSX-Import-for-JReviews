<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

/** Bounded HTTP image download; DNS is checked and pinned on every redirect. */
class ImageDownloader
{
    public const MAX_BYTES=20971520;
    public static function validateUrl(string $url): array
    {
        $parts=parse_url($url);
        if(strlen($url)>4096||preg_match('/[\x00-\x20\x7f]/',$url)||!filter_var($url,FILTER_VALIDATE_URL)||!is_array($parts)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||(isset($parts['port'])&&($parts['port']<1||$parts['port']>65535)))throw new \RuntimeException('Медиа: нужен прямой HTTP/HTTPS URL без авторизации и фрагмента.');
        $host=trim($parts['host'],'[]');
        if(filter_var($host,FILTER_VALIDATE_IP)&&!self::publicAddress($host))throw new \RuntimeException('Медиа: URL должен вести на публичный сервер.');
        if(strtolower($host)==='localhost'||str_ends_with(strtolower($host),'.localhost'))throw new \RuntimeException('Медиа: URL должен вести на публичный сервер.');
        return $parts;
    }
    public static function publicAddress(string $ip): bool
    {
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return false;
        $binary=@inet_pton($ip);if($binary===false)return false;
        // Accept globally routed unicast IPv6 only; mapped/transition addresses are excluded.
        if(strlen($binary)===16)return (ord($binary[0])&0xe0)===0x20 && substr($binary,0,4)!==hex2bin('20010db8')&&substr($binary,0,2)!==hex2bin('2002')&&substr($binary,0,4)!==hex2bin('20010000');
        $number=unpack('N',$binary)[1];
        foreach(['0.0.0.0/8','10.0.0.0/8','100.64.0.0/10','127.0.0.0/8','169.254.0.0/16','172.16.0.0/12','192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','192.168.0.0/16','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/4','240.0.0.0/4'] as $range){[$base,$bits]=explode('/',$range);$mask=(0xffffffff<<(32-(int)$bits))&0xffffffff;if(($number&$mask)===(unpack('N',inet_pton($base))[1]&$mask))return false;}
        return true;
    }
    public static function assertAvailable(): void
    {
        self::assertProcessingAvailable();
        if(!function_exists('curl_init'))throw new \RuntimeException('Для импорта изображений нужны PHP cURL, GD и fileinfo.');
    }
    public static function assertProcessingAvailable():void{if(!function_exists('imagecreatefromstring')||!class_exists(\finfo::class))throw new \RuntimeException('Image import requires PHP GD and fileinfo.');}
    protected function addresses(string $host): array
    {
        $host=trim($host,'[]');
        if(filter_var($host,FILTER_VALIDATE_IP))$ips=[$host];
        else $ips=$this->resolveRecords($host);
        if(!$ips)throw new \RuntimeException('Медиа: сервер изображения не найден.');
        foreach($ips as $ip)if(!self::publicAddress($ip))throw new \RuntimeException('Медиа: сервер изображения имеет непубличный адрес.');
        $ips=array_values(array_unique($ips));usort($ips,static fn($a,$b)=>(int)str_contains($a,':')<=>(int)str_contains($b,':'));return $ips;
    }
    protected function dnsRecords(string $host): array { return @dns_get_record($host,DNS_A|DNS_AAAA|DNS_CNAME) ?: []; }
    private function resolveRecords(string $host,int $depth=0): array
    {
        if($depth>5)throw new \RuntimeException('Медиа: сервер изображения не найден.');
        $records=$this->dnsRecords($host);$ips=[];foreach($records as $record)if(isset($record['ip'])||isset($record['ipv6']))$ips[]=$record['ip']??$record['ipv6'];
        if(!$ips)foreach($records as $record)if(($record['type']??'')==='CNAME'&&!empty($record['target']))$ips=array_merge($ips,$this->resolveRecords($record['target'],$depth+1));
        return $ips;
    }
    protected function request(string $url,string $ip,$file): array
    {
        $parts=self::validateUrl($url);$host=trim($parts['host'],'[]');$port=$parts['port']??(strtolower($parts['scheme'])==='https'?443:80);$bytes=0;$headers=[];$ch=curl_init($url);
        try {
            curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'ListingBridge/1.0.7',CURLOPT_RESOLVE=>filter_var($host,FILTER_VALIDATE_IP)?[]:[$host.':'.$port.':'.(str_contains($ip,':')?'['.$ip.']':$ip)],CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use($file,&$bytes){$bytes+=strlen($chunk);if($bytes>self::MAX_BYTES)return 0;return fwrite($file,$chunk);},CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers){if(str_contains($line,':')){[$key,$value]=explode(':',$line,2);$headers[strtolower(trim($key))]=trim($value);}return strlen($line);}]);
            if(curl_exec($ch)===false)throw new \RuntimeException($bytes>self::MAX_BYTES?'Медиа: изображение больше 20 МБ.':'Медиа: не удалось скачать изображение: '.curl_error($ch));
            return ['code'=>(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),'location'=>$headers['location']??''];
        }finally{curl_close($ch);}
    }
    public static function redirectUrl(string $base,string $location): string
    {
        if(preg_match('~^https?://~i',$location))return $location;
        $p=parse_url($base);if(str_starts_with($location,'//'))return $p['scheme'].':'.$location;
        $origin=$p['scheme'].'://'.$p['host'].(isset($p['port'])?':'.$p['port']:'');
        if(str_starts_with($location,'?'))return $origin.($p['path']??'/').$location;
        $path=str_starts_with($location,'/')?$location:preg_replace('~[^/]*$~','',$p['path']??'/').$location;
        return $origin.$path;
    }
    public function download(string $url): array
    {
        self::assertAvailable();$file=tmpfile();if(!$file)throw new \RuntimeException('Медиа: нет временного каталога для загрузки.');
        try {
            $complete=false;
            for($attempt=0;$attempt<4;$attempt++){
                $parts=self::validateUrl($url);$ips=$this->addresses($parts['host']);ftruncate($file,0);rewind($file);$response=$this->request($url,$ips[0],$file);
                if($response['code']===200){$complete=true;break;}
                if(!in_array($response['code'],[301,302,303,307,308],true)||!$response['location'])throw new \RuntimeException('Медиа: сервер вернул HTTP '.$response['code'].'.');
                $url=self::redirectUrl($url,$response['location']);
            }
            if(!$complete)throw new \RuntimeException('Медиа: слишком много перенаправлений.');
            return $this->process($file);
        }catch(\Throwable $e){if(is_resource($file))fclose($file);throw $e;}
    }
    public function local(string $path,string $expectedHash):array
    {
        self::assertProcessingAvailable();$input=fopen($path,'rb');$file=tmpfile();if(!$input||!$file){if(is_resource($input))fclose($input);if(is_resource($file))fclose($file);throw new \RuntimeException('Could not read local image.');}
        try{$copied=stream_copy_to_stream($input,$file,self::MAX_BYTES+1);if(!$copied||$copied>self::MAX_BYTES)throw new \RuntimeException('Local image must be non-empty and at most 20 MiB.');$temporary=stream_get_meta_data($file)['uri'];if(!hash_equals($expectedHash,hash_file('sha256',$temporary)))throw new \RuntimeException('Local image changed after validation. Revalidate the job.');return $this->process($file);}catch(\Throwable $error){if(is_resource($file))fclose($file);throw $error;}finally{fclose($input);}
    }
    public function fromStream($input):array
    {
        $file=tmpfile();if(!$file)throw new \RuntimeException('Could not create an image snapshot.');try{$copied=stream_copy_to_stream($input,$file,self::MAX_BYTES+1);if(!$copied||$copied>self::MAX_BYTES)throw new \RuntimeException('Image snapshot exceeds 20 MiB.');return $this->process($file);}catch(\Throwable $error){if(is_resource($file))fclose($file);throw $error;}
    }
    private function process($file):array
    {
        self::assertProcessingAvailable();try{
            if(fstat($file)['size']>self::MAX_BYTES)throw new \RuntimeException('Медиа: изображение больше 20 МБ.');
            $path=stream_get_meta_data($file)['uri'];$info=@getimagesize($path);$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            if(!$info||!isset($extensions[$mime])||($info['mime']??'')!==$mime)throw new \RuntimeException('Медиа: URL не содержит изображение JPEG, PNG или WebP.');
            if($info[0]<1||$info[1]<1||$info[0]>8000||$info[1]>8000||$info[0]*$info[1]>16000000)throw new \RuntimeException('Медиа: изображение превышает 16 мегапикселей или 8000 пикселей по стороне.');
            $memory=trim((string)ini_get('memory_limit'));$limit=(int)$memory*match(strtolower(substr($memory,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1};
            if($limit>0&&memory_get_usage(true)+$info[0]*$info[1]*10+fstat($file)['size']*2+16777216>$limit)throw new \RuntimeException('Медиа: недостаточно памяти PHP для обработки изображения. Уменьшите его размер.');
            rewind($file);$image=@imagecreatefromstring(stream_get_contents($file));if(!$image)throw new \RuntimeException('Медиа: изображение повреждено.');
            $clean=tmpfile();if(!$clean){imagedestroy($image);throw new \RuntimeException('Медиа: не удалось подготовить изображение.');}
            try{imagesavealpha($image,true);$ok=match($mime){'image/jpeg'=>imagejpeg($image,$clean,90),'image/png'=>imagepng($image,$clean,6),'image/webp'=>function_exists('imagewebp')&&imagewebp($image,$clean,90)};if(!$ok||fstat($clean)['size']>self::MAX_BYTES)throw new \RuntimeException('Медиа: не удалось сохранить обработанное изображение.');}catch(\Throwable $e){fclose($clean);throw $e;}finally{imagedestroy($image);}
            fclose($file);$file=$clean;rewind($file);
            return ['handle'=>$file,'path'=>stream_get_meta_data($file)['uri'],'extension'=>$extensions[$mime],'mime'=>$mime,'width'=>$info[0],'height'=>$info[1],'size'=>fstat($file)['size']];
        }catch(\Throwable $error){if(is_resource($file))fclose($file);throw $error;}
    }

}
