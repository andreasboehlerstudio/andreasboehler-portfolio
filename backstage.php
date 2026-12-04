<?php
declare(strict_types=1);
define('STUDIO_BACKSTAGE', true);
$root = __DIR__;
$private = $root . '/backstage-private';
$config = require $private . '/config.php';
$manifest = json_decode(file_get_contents($private . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
header('Cache-Control: private, no-store, max-age=0, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Vary: Cookie');
$path = strtolower(rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/'));
$path = preg_replace('#^/andreasboehlerportfolio(?=/|$)#', '', $path);
if ($path === '' || $path === '/') $path = '/index.html';
$directMedia = $path === '/backstage.php' && isset($_GET['media']) && is_string($_GET['media']);
if ($directMedia) $path = strtolower($_GET['media']);
if (str_contains($path, '..') || str_contains($path, '\\') || str_contains($path, "\0")) { http_response_code(404); exit; }
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('studio_backstage');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
session_start();
// Reassert private cache policy after PHP's session cache limiter.
header('Cache-Control: private, no-store, max-age=0, must-revalidate');
header('CDN-Cache-Control: no-store');
header('Surrogate-Control: no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
$unlocked = ($_SESSION['backstage_until'] ?? 0) > time();
$method = $_SERVER['REQUEST_METHOD'];
$pages = $manifest['pages'];
$media = $manifest['media'];
$isPage = in_array($path, $pages, true);
$isMedia = in_array($path, $media, true);
$json = static function(int $status, array $data): void {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit;
};
if (str_starts_with($path, '/api/backstage/')) {
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    if ($method !== 'POST') { header('Allow: POST'); $json(405,['message'=>'POST erforderlich.']); }
    $origin = ($secure ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
    if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin) $json(403,['message'=>'Bitte öffne den Zugang direkt auf dieser Website.']);
    if ($path === '/api/backstage/logout') {
        $_SESSION=[];session_destroy();
        setcookie(session_name(), '', ['expires'=>time()-3600,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
        $json(200,['next'=>'/backstage.html']);
    }
    if ($path !== '/api/backstage/login') $json(404,['message'=>'Nicht gefunden.']);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2048) $json(413,['message'=>'Die Eingabe ist zu lang.']);
    $body=file_get_contents('php://input',false,null,0,2049);
    if (strlen($body)>2048) $json(413,['message'=>'Die Eingabe ist zu lang.']);
    $data=json_decode($body,true);
    if (!is_array($data) || !is_string($data['password'] ?? null)) $json(400,['message'=>'Bitte gib dein Magic Word ein.']);
    // A server-side IP bucket also applies to browsers without a session cookie.
    $ratePath=sys_get_temp_dir().'/studio-backstage-'.hash('sha256',__DIR__.'|'.($_SERVER['REMOTE_ADDR'] ?? '')).'.json';
    $lock=fopen($ratePath,'c+');
    if (!$lock || !flock($lock,LOCK_EX)) $json(503,['message'=>'Der Zugang ist gerade nicht erreichbar. Bitte versuch es noch einmal.']);
    $attempt=json_decode(stream_get_contents($lock),true) ?: [];
    if (($attempt['until'] ?? 0)<time()) $attempt=['until'=>time()+60,'count'=>0];
    if (($attempt['count'] ?? 0)>=6) {flock($lock,LOCK_UN);fclose($lock);header('Retry-After: 60');$json(429,['message'=>'Ein kleiner Szenenwechsel: Bitte warte eine Minute und versuch es erneut.']);}
    $valid=hash_equals($config['hash'],hash_pbkdf2('sha256',$data['password'],$config['salt'],$config['iterations'],64));
    if ($valid) $attempt=['until'=>time()+60,'count'=>0]; else $attempt['count']++;
    ftruncate($lock,0);rewind($lock);fwrite($lock,json_encode($attempt));fflush($lock);flock($lock,LOCK_UN);fclose($lock);
    if (!$valid) $json(401,['message'=>'Der Vorhang bleibt noch zu. Versuch’s noch einmal.']);
    session_regenerate_id(true);
    $_SESSION['backstage_until']=time()+8*3600;
    $next=$data['next'] ?? '/works.html';
    $json(200,['next'=>is_string($next) && in_array($next,$pages,true) ? $next : '/works.html']);
}
if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);exit;}
if ($isPage || $isMedia || $path==='/backstage.html') header('X-Robots-Tag: noindex, nofollow, noarchive');
if ($isMedia) {
    // Static-looking URLs never serve private bytes, even after authentication.
    // The .php endpoint bypasses image-extension caching at the edge.
    if (!$directMedia || !$unlocked) {http_response_code(401);exit;}
    $file=$private.$path;
    if (!is_file($file)) {http_response_code(404);exit;}
    session_write_close();
    $types=['webp'=>'image/webp','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','mp4'=>'video/mp4'];
    header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    $size=filesize($file);$start=0;$end=$size-1;
    header('Accept-Ranges: bytes');
    if (isset($_SERVER['HTTP_RANGE'])) {
        if (!preg_match('/^bytes=(\d*)-(\d*)$/',$_SERVER['HTTP_RANGE'],$m) || ($m[1]==='' && $m[2]==='')) {header("Content-Range: bytes */$size");http_response_code(416);exit;}
        if ($m[1]==='') $start=max(0,$size-(int)$m[2]);
        else {$start=(int)$m[1];if($m[2]!=='')$end=min($end,(int)$m[2]);}
        if ($start>$end || $start>=$size) {header("Content-Range: bytes */$size");http_response_code(416);exit;}
        http_response_code(206);header("Content-Range: bytes $start-$end/$size");
    }
    $remaining=$end-$start+1;header('Content-Length: '.$remaining);
    if ($method==='HEAD')exit;
    $handle=fopen($file,'rb');fseek($handle,$start);
    while ($remaining>0 && !feof($handle)) {$chunk=fread($handle,min(65536,$remaining));echo $chunk;$remaining-=strlen($chunk);}
    fclose($handle);exit;
}
if (str_starts_with($path,'/assets/') || str_starts_with($path,'/backstage-private/')) {http_response_code(404);exit;}
if ($path==='/backstage.html' || ($isPage && !$unlocked)) $file=$root.'/backstage.html';
else $file=($isPage ? $private : $root).$path;
if (!is_file($file) || !in_array(pathinfo($file,PATHINFO_EXTENSION),['html','txt'],true)) {http_response_code(404);exit;}
$html=file_get_contents($file);
if (!$unlocked && $path!=='/backstage.html') {
    $html=preg_replace('#<section\b[^>]*class="alien-works"[^>]*>.*?</section>#s', '<section class="alien-works" style="padding:90px 6vw"><span style="color:#ff782f">PRIVATE SCREENING / ZUGANG AUF ANFRAGE</span><h2 style="font-size:clamp(36px,6vw,80px);margin:24px 0">Not every story is public.</h2><p>Streng vertraulich. Ein persönlicher Einblick in meine Projekte.</p><a href="works.html" style="display:inline-block;margin-top:24px;border-bottom:1px solid;padding-bottom:8px">Say the magic word ↗</a></section>',$html);
    foreach($media as $image) $html=str_replace(["https://andreasboehler.com$image",ltrim($image,'/')],'assets/videos/hero-cinematic-scroll-poster.jpg',$html);
    $names=implode('|',array_map(static fn($p)=>preg_quote(ltrim($p,'/'),'#'),array_filter($pages,static fn($p)=>$p!=='/works.html')));
    $html=preg_replace('#<a\b[^>]*href="(?:'.$names.')"[^>]*>.*?</a>#s','<a href="works.html">Portfolio · Zugang anfragen ↗</a>',$html);
}
if ($unlocked) {
    foreach($media as $image) {
        $url='/backstage.php?media='.rawurlencode($image);
        $html=str_replace(["https://andreasboehler.com$image",ltrim($image,'/')],$url,$html);
    }
}
if($unlocked && $isPage) $html=str_replace('</body>','<form method="post" id="backstage-exit" style="position:fixed;right:20px;bottom:20px;z-index:1000"><button type="submit" style="border:1px solid #ff782f80;border-radius:30px;background:#151513;color:#f1eee8;padding:12px 18px;font:12px Arial;cursor:pointer">↗ Backstage verlassen</button></form><script src="/backstage-exit.js?v=1"></script></body>',$html);
session_write_close();
header('Content-Type: '.(str_ends_with($path,'.txt')?'text/plain':'text/html').'; charset=utf-8');
if ($method!=='HEAD')echo $html;
