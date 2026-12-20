<?php
if (is_file(__DIR__.'/../config/auth.local.php')) require __DIR__.'/../config/auth.local.php';
require __DIR__.'/feed-functions.php';
if($_SERVER['REQUEST_METHOD']!=='GET')feedReply(['error'=>'Method not allowed.'],405);
$cache=feedCacheRead('weather-11358-v1');
if($cache && time()-$cache['fetched_at']<900)feedReply($cache);
try{
    // ZIP centroid for Flushing, NY 11358 (Zippopotam.us).
    $params=['latitude'=>40.7606,'longitude'=>-73.7968,'timezone'=>'America/New_York','temperature_unit'=>'fahrenheit','forecast_days'=>8,'current'=>'temperature_2m,weather_code,is_day','hourly'=>'temperature_2m,weather_code,is_day,precipitation_probability','daily'=>'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max'];
    $forecast=feedJson('https://api.open-meteo.com/v1/forecast?'.http_build_query($params));
    if(!isset($forecast['current'],$forecast['hourly']['time'],$forecast['daily']['time']))throw new RuntimeException('Incomplete forecast.');
    $data=['location'=>'Flushing, NY','zip'=>'11358','timezone'=>'America/New_York','fetched_at'=>time(),'stale'=>false,'forecast'=>$forecast];
    feedCacheWrite('weather-11358-v1',$data);feedReply($data);
}catch(Throwable $e){error_log('Weather: '.$e->getMessage());if($cache){$cache['stale']=true;feedReply($cache);}feedReply(['error'=>'Weather is temporarily unavailable.'],503);}
