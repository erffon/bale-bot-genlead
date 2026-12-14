<?php
declare(strict_types=1);
if(PHP_VERSION_ID<80100) throw new RuntimeException('PHP 8.1 or newer is required.');
if(PHP_SAPI!=='cli') ini_set('display_errors','0');
require_once __DIR__.'/core/Support/Exceptions.php';
spl_autoload_register(static function(string $class): void {
    if(!str_starts_with($class,'App\\')) return;
    $relative=str_replace('\\','/',substr($class,4)).'.php';
    foreach(['core','src'] as $base) {
        $path=__DIR__.'/'.$base.'/'.$relative;
        if(is_file($path)) { require_once $path; return; }
    }
});
$config=require __DIR__.'/config.php';
$logger=new App\Support\Logger($config['logging']['file'],$config['logging']['level'],$config['logging']['max_bytes'],$config['logging']['max_rotated_files']);
set_exception_handler(static function(Throwable $e) use($logger): void { $logger->error('Unhandled exception',['exception'=>get_class($e)]); if(PHP_SAPI!=='cli' && !headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); echo '{"ok":false,"error":"internal_error"}'; } });
$pdo=App\Database\Connection::fromConfig($config);
$api=new App\Bale\ApiClient($config['api']['base_url'],$config['api']['token'],$logger,$config['api']['connect_timeout'],$config['api']['timeout'],$config['api']['max_retries'],$config['api']['retry_delay_ms'],$config['api']['requests_per_second'],$config['api']['max_upload_bytes'],$config['api']['max_download_bytes']);
$bot=new App\Bale\Bot($api); $updates=new App\Database\UpdateRepository($pdo); $states=new App\Database\StateRepository($pdo,$logger); $profiles=new App\Database\ProfileRepository($pdo); $leads=new App\Database\LeadRepository($pdo);
$runtime=new App\Bot\BotRuntime($bot,$states,$profiles,$leads,$logger);
$features=require __DIR__.'/src/core.php'; $core=new App\Bot\Core($features,$runtime);
$handler=new App\Bot\UpdateHandler($bot,$states,$profiles,$logger,$core);
