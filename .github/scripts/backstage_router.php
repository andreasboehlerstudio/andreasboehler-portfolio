<?php
// PHP development server router for CI only; never included in the live bundle.
$root = realpath(__DIR__.'/../../_production-site');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/');
if (preg_match('#^(?:/andreasboehlerportfolio)?/backstage-private(?:/|$)#i',$path)) {http_response_code(403);return true;}
$clean = preg_replace('#^/andreasboehlerportfolio(?=/|$)#','',$path);
if ($clean==='/' || preg_match('#(?:\.html$|^/api/backstage/|^/assets/cases/|^/llms\.txt$)#i',$clean)) {require $root.'/backstage.php';return true;}
if ($clean==='/backstage.php') {require $root.'/backstage.php';return true;}
$manifest=json_decode(file_get_contents($root.'/backstage-private/manifest.json'),true);
if(in_array(strtolower($clean),$manifest['media'],true)){require $root.'/backstage.php';return true;}
return false;
