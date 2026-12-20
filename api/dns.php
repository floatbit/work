<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
require __DIR__.'/feed-functions.php';
require __DIR__.'/dns-functions.php';
$method=$_SERVER['REQUEST_METHOD'];$mode=$_GET['mode']??'records';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');feedReply(['error'=>'Method not allowed.'],405);}
try{
    if($mode==='records'){
        if($method!=='GET')feedReply(['error'=>'Use GET for DNS records.'],405);
        $domain=workDnsDomain($_GET['domain']??'');feedReply(workDnsRecords($domain));
    }
    if($mode!=='propagation')feedReply(['error'=>'Unknown DNS tool.'],422);
    if($method==='POST'){
        if(stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)feedReply(['error'=>'JSON required.'],415);
        $origin=$_SERVER['HTTP_ORIGIN']??'';if($origin&&parse_url($origin,PHP_URL_HOST)!==explode(':',$_SERVER['HTTP_HOST'])[0])feedReply(['error'=>'Origin not allowed.'],403);
        $body=json_decode(file_get_contents('php://input'),true);$domain=workDnsDomain($body['domain']??'');$type=$body['type']??'A';if(!in_array($type,['A','AAAA'],true))feedReply(['error'=>'Choose IPv4 (A) or IPv6 (AAAA).'],422);
        $locations=array_map(fn($country)=>['country'=>$country,'limit'=>1],['US','DE','BR','SG','AU','ZA']);
        $created=workDnsJsonRequest('https://api.globalping.io/v1/measurements',['type'=>'dns','target'=>$domain,'locations'=>$locations,'measurementOptions'=>['query'=>['type'=>$type]]]);
        if(!isset($created['id']))throw new RuntimeException('The DNS measurement could not be started.');
        feedReply(['id'=>$created['id'],'domain'=>$domain,'type'=>$type,'status'=>'in-progress'],202);
    }
    $id=$_GET['id']??'';if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_-]{8,100}$/D',$id))throw new InvalidArgumentException('Invalid DNS measurement.');
    feedReply(workDnsPropagationResults(workDnsJsonRequest('https://api.globalping.io/v1/measurements/'.rawurlencode($id))));
}catch(InvalidArgumentException $e){feedReply(['error'=>$e->getMessage()],422);}catch(Throwable $e){error_log('DNS tools: '.$e->getMessage());feedReply(['error'=>$e->getMessage()],$e->getCode()===429?429:503);}
