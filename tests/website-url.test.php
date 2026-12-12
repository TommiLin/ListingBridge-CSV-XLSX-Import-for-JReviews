<?php
require __DIR__.'/../component/admin/src/Service/WebsiteUrl.php';
require __DIR__.'/../component/admin/src/Service/RowPlanner.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{WebsiteUrl,RowPlanner};
function websiteCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$wikipedia='https://uk.wikipedia.org/wiki/Війська_зв%27язку_та_кібербезпеки_Збройних_Сил_України';
$valid=[$wikipedia,'https://dnz_72.klasna.com','https://example.com/Сторінка?q=Київ#Розділ','https://example.com/%D0%9A%D0%B8%D1%97%D0%B2','https://dnz_149.dnepredu.com/','dnz_149.dnepredu.com','https://dnz_149.dnepredu.com/path?a=1#top','https://example.com/','example.com:8080/path','https://[2001:4860:4860::8888]/'];
foreach($valid as $url)websiteCheck(WebsiteUrl::valid($url),'Valid website rejected: '.$url);
foreach(['javascript:alert(1)','data:text/html,unsafe','ftp://example.com','https://example.com/ bad',"https://dnz_149.dnepredu.com/\n",'https://user:pass@example.com/','https://example.com\\@evil.example/','https://dnz_149.dnepredu.com:99999/','https://bad_domain.com/','https://-bad.example.com/'] as $url){websiteCheck(!WebsiteUrl::valid($url),'Unsafe/malformed website accepted: '.$url);}
$reflection=new ReflectionClass(RowPlanner::class);$planner=$reflection->newInstanceWithoutConstructor();$validator=$reflection->getMethod('regex');foreach($valid as $url)$validator->invoke($planner,$url,'FILTER_VALIDATE_URL','jr_website',true);
try{$validator->invoke($planner,'javascript:alert(1)','FILTER_VALIDATE_URL','jr_website',true);throw new LogicException('Dangerous scheme accepted by configured validator');}catch(RuntimeException $expected){}
websiteCheck(!filter_var('https://dnz_149.dnepredu.com/',FILTER_VALIDATE_URL),'Fixture must reproduce PHP rejection');
websiteCheck(!filter_var($wikipedia,FILTER_VALIDATE_URL),'Wikipedia fixture reproduces strict PHP rejection');
echo "PASS: exact Wikipedia Unicode path and dnz_72 URLs, underscore subdomains, scheme-less links, query/fragment/port, unsafe URL rejection and configured website FILTER_VALIDATE_URL consistency\n";
