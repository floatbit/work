<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
require __DIR__.'/feed-functions.php';
require __DIR__.'/stock-functions.php';
if($_SERVER['REQUEST_METHOD']!=='GET')feedReply(['error'=>'Method not allowed.'],405);
$cache=feedCacheRead('quotes-session-v2');
if($cache && time()-$cache['fetched_at']<15)feedReply($cache);
$symbols=['TSLA','SPCX','ANT','NVDA'];$multi=curl_multi_init();$handles=[];
foreach($symbols as $symbol){$ch=curl_init('https://query1.finance.yahoo.com/v8/finance/chart/'.$symbol.'?interval=1m&range=1d&includePrePost=true');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_USERAGENT=>'Mozilla/5.0',CURLOPT_HTTPHEADER=>['Accept: application/json']]);curl_multi_add_handle($multi,$ch);$handles[$symbol]=$ch;}
do{$status=curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,.5);}while($running&&$status===CURLM_OK);
$quotes=[];
foreach($handles as $symbol=>$ch){
    try{
        $body=curl_multi_getcontent($ch);if(curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200)throw new RuntimeException('Quote feed unavailable.');
        $result=json_decode($body,true,512,JSON_THROW_ON_ERROR)['chart']['result'][0]??null;$meta=$result['meta']??null;
        if(!$meta || !isset($meta['regularMarketPrice'],$meta['regularMarketTime']))throw new RuntimeException('Quote not available.');
        $price=(float)$meta['regularMarketPrice'];$asof=(int)$meta['regularMarketTime'];$previous=(float)($meta['chartPreviousClose']??$meta['previousClose']??0);$extended=false;
        $timestamps=$result['timestamp']??[];$closes=$result['indicators']['quote'][0]['close']??[];
        for($i=count($timestamps)-1;$i>=0;$i--){if(isset($closes[$i]) && $timestamps[$i]>$asof){$price=(float)$closes[$i];$asof=(int)$timestamps[$i];$extended=true;break;}}
        $regularPrice=(float)$meta['regularMarketPrice'];$regularTime=(int)$meta['regularMarketTime'];
        $session=quoteSession($asof,$regularTime,$meta['currentTradingPeriod']??[]);
        $quotes[]=array_merge(['symbol'=>$symbol,'name'=>$meta['shortName']??$meta['longName']??$symbol,'price'=>$price,'regular_price'=>$regularPrice,'regular_as_of'=>$regularTime,'session'=>$session,'currency'=>$meta['currency']??'USD','as_of'=>$asof,'extended'=>$session!=='regular','stale'=>false],quoteChanges($price,$regularPrice,$previous,$session));
    }catch(Throwable $e){$old=null;foreach($cache['quotes']??[] as $q)if($q['symbol']===$symbol)$old=$q;$quotes[]=$old?array_replace($old,['stale'=>true]):['symbol'=>$symbol,'price'=>null,'error'=>'Quote unavailable','stale'=>true];}
    curl_multi_remove_handle($multi,$ch);curl_close($ch);
}
curl_multi_close($multi);$data=['quotes'=>$quotes,'fetched_at'=>time(),'refresh_seconds'=>15,'source'=>'Yahoo Finance'];feedCacheWrite('quotes-session-v2',$data);feedReply($data);
