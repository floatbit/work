<?php
function workDnsDomain($value){
    if(!is_string($value))throw new InvalidArgumentException('Enter a domain name.');
    $value=trim($value);
    if(preg_match('~^https?://~i',$value))$value=parse_url($value,PHP_URL_HOST)?:'';
    $value=strtolower(rtrim($value,'.'));
    if(function_exists('idn_to_ascii'))$value=idn_to_ascii($value,IDNA_DEFAULT,INTL_IDNA_VARIANT_UTS46)?:'';
    if(strlen($value)>253||!str_contains($value,'.')||filter_var($value,FILTER_VALIDATE_IP))throw new InvalidArgumentException('Enter a domain such as example.com.');
    foreach(explode('.',$value) as $label)if(!preg_match('/^[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?$/D',$label))throw new InvalidArgumentException('Enter a valid domain or DNS hostname.');
    return $value;
}
function workDnsJsonRequest($url,$body=null){
    $ch=curl_init($url);$headers=['Accept: application/json','User-Agent: Personal Work Dashboard DNS Tools'];
    $options=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false];
    if($body!==null){$headers[]='Content-Type: application/json';$options[CURLOPT_POST]=true;$options[CURLOPT_POSTFIELDS]=json_encode($body);}
    $options[CURLOPT_HTTPHEADER]=$headers;curl_setopt_array($ch,$options);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);curl_close($ch);
    $data=is_string($raw)?json_decode($raw,true):null;
    if($status===429)throw new RuntimeException('DNS provider rate limit reached. Please try again later.',429);
    if($raw===false||$status<200||$status>=300||!is_array($data))throw new RuntimeException('DNS provider is unavailable. Please try again.'.($status===422?' The requested probes may be unavailable.':''));
    return $data;
}
function workDnsStatus($code){return [0=>'NOERROR',1=>'FORMERR',2=>'SERVFAIL',3=>'NXDOMAIN',4=>'NOTIMP',5=>'REFUSED'][$code]??'DNS error '.$code;}
function workDnsRecords($domain){
    $types=['A'=>1,'AAAA'=>28,'CNAME'=>5,'MX'=>15,'TXT'=>16,'NS'=>2,'SOA'=>6,'CAA'=>257,'SRV'=>33,'HTTPS'=>65,'DS'=>43,'DNSKEY'=>48];
    $queries=[];foreach($types as $type=>$code)$queries[]=['name'=>$domain,'type'=>$type,'code'=>$code];
    if(!str_starts_with($domain,'_dmarc.'))$queries[]=['name'=>'_dmarc.'.$domain,'type'=>'TXT','code'=>16];
    if(!str_starts_with($domain,'www.')&&!str_starts_with($domain,'_'))foreach(['A'=>1,'AAAA'=>28] as $type=>$code)$queries[]=['name'=>'www.'.$domain,'type'=>$type,'code'=>$code];
    $multi=curl_multi_init();$handles=[];
    foreach($queries as $index=>$query){$ch=curl_init('https://dns.google/resolve?'.http_build_query(['name'=>$query['name'],'type'=>$query['code'],'do'=>'true']));curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>['Accept: application/dns-json'],CURLOPT_USERAGENT=>'Personal Work Dashboard DNS Tools']);curl_multi_add_handle($multi,$ch);$handles[$index]=$ch;}
    do{$status=curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running&&$status===CURLM_OK);
    $groups=[];$succeeded=0;
    foreach($handles as $index=>$ch){$data=json_decode(curl_multi_getcontent($ch),true);$http=curl_getinfo($ch,CURLINFO_HTTP_CODE);$query=$queries[$index];$ok=$http===200&&is_array($data)&&isset($data['Status']);if($ok)$succeeded++;
        $answers=[];foreach(($data['Answer']??[]) as $answer)$answers[]=['name'=>$answer['name']??$query['name'],'type'=>(array_flip($types)+[46=>'RRSIG',47=>'NSEC',50=>'NSEC3'])[(int)($answer['type']??0)]??'TYPE'.($answer['type']??0),'ttl'=>(int)($answer['TTL']??0),'value'=>(string)($answer['data']??'')];
        $groups[]=['name'=>$query['name'],'type'=>$query['type'],'status'=>$ok?workDnsStatus((int)$data['Status']):'UNAVAILABLE','authenticated'=>$ok&&!empty($data['AD']),'answers'=>$answers];curl_multi_remove_handle($multi,$ch);curl_close($ch);
    }curl_multi_close($multi);
    if(!$succeeded)throw new RuntimeException('The DNS resolver is unavailable. Please try again.');
    return ['domain'=>$domain,'provider'=>'Google Public DNS','checked_at'=>time(),'groups'=>$groups];
}
function workDnsPropagationResults($data){
    if(($data['type']??'')!=='dns')throw new InvalidArgumentException('This is not a DNS measurement.');
    $type=$data['measurementOptions']['query']['type']??'A';$rows=[];
    foreach(($data['results']??[]) as $entry){$probe=$entry['probe']??[];$result=$entry['result']??[];$answers=[];
        foreach(($result['answers']??[]) as $answer)if(($answer['type']??'')===$type)$answers[]=['value'=>(string)($answer['value']??''),'ttl'=>(int)($answer['ttl']??0)];
        $rows[]=['city'=>$probe['city']??'Unknown city','country'=>$probe['country']??'','network'=>$probe['network']??'','resolver'=>$result['resolver']??'','status'=>$result['status']??'in-progress','dns_status'=>$result['statusCodeName']??null,'answers'=>$answers,'elapsed_ms'=>$result['timings']['total']??null,'message'=>$result['error']??null];
    }
    return ['id'=>$data['id']??'','domain'=>$data['target']??'','type'=>$type,'status'=>$data['status']??'in-progress','created_at'=>$data['createdAt']??null,'checked_at'=>time(),'results'=>$rows];
}
