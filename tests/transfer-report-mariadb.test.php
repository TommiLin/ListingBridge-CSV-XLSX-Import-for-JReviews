<?php
// Only an explicitly configured CI connection is used; all rows live in a temporary table.
$dsn=getenv('LB_TEST_MYSQL_DSN');if(!$dsn){echo "SKIP: LB_TEST_MYSQL_DSN is not configured.\n";exit(0);}
require __DIR__.'/../tests-component/cli-bootstrap.php';
spl_autoload_register(function($class){$prefix='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require __DIR__.'/../component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,ImportService};
$pdo=new PDO($dsn,getenv('LB_TEST_MYSQL_USER')?:'root',getenv('LB_TEST_MYSQL_PASSWORD')?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$table='lb_report_'.bin2hex(random_bytes(12));
$pdo->exec('CREATE TEMPORARY TABLE `'.$table.'` (`job_id` VARCHAR(32),`row_number` INT,`status` VARCHAR(32),`message` TEXT)');
try{
 $statement=$pdo->prepare('INSERT INTO `'.$table.'` VALUES (?,?,?,?)');$statement->execute(['target',117,'error','HTTP 404']);$statement->execute(['target',2,'created','Created']);$statement->execute(['other',1,'error','Other job']);
 try{$pdo->query('SELECT row_number,status,message FROM `'.$table.'` ORDER BY row_number');throw new LogicException('The original reserved identifier query unexpectedly succeeded.');}catch(PDOException $expected){if(($expected->errorInfo[1]??0)!==1064)throw $expected;}
 $db=new class($pdo,$table) extends Database{public function __construct(private PDO $connection,private string $name){}public function table(string $name):string{return '`'.$this->name.'`';}public function q($value):string{return $this->connection->quote((string)$value);}public function rows(string $sql):array{return $this->connection->query($sql)->fetchAll(PDO::FETCH_ASSOC);}};
 $reflection=new ReflectionClass(ImportService::class);$service=$reflection->newInstanceWithoutConstructor();$reflection->getProperty('db')->setValue($service,$db);$report=$reflection->getMethod('transferReport')->invoke($service,'target');
 if(array_column($report,'row_number')!==[2,117]||$report[1]['message']!=='HTTP 404'||count($report)!==2)throw new RuntimeException('Report ordering, job isolation or errors changed.');
 echo "PASS: actual MariaDB reproduces the original 1064 and exports the corrected ordered, job-scoped transfer report.\n";
}finally{$pdo->exec('DROP TEMPORARY TABLE IF EXISTS `'.$table.'`');}
