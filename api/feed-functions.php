<?php
function feedJson($url) {
    $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_USERAGENT=>'Mozilla/5.0 (Personal Work Dashboard)',CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);curl_close($ch);
    if($body===false||$status!==200)throw new RuntimeException('Feed request failed: '.$status.' '.$error);
    $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);return $data;
}
function feedCacheRead($name){$path=sys_get_temp_dir().'/personal-local-work-'.$name.'.json';$raw=@file_get_contents($path);return $raw?json_decode($raw,true):null;}
function feedCacheWrite($name,$data){$path=sys_get_temp_dir().'/personal-local-work-'.$name.'.json';file_put_contents($path,json_encode($data),LOCK_EX);}
function feedReply($data,$status=200){header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');http_response_code($status);echo json_encode($data);exit;}
