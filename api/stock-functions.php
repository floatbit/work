<?php
function quoteSession($asOf, $regularTime, $periods=[]) {
    if($asOf<=$regularTime)return 'regular';
    $zone=new DateTimeZone('America/New_York');$date=(new DateTimeImmutable('@'.$asOf))->setTimezone($zone);$minutes=(int)$date->format('G')*60+(int)$date->format('i');
    $regular=$periods['regular']??[];
    if(isset($regular['start'],$regular['end'])) {
        $end=(new DateTimeImmutable('@'.$regular['end']))->setTimezone($zone);
        if($end->format('Y-m-d')===$date->format('Y-m-d')) {
            if($asOf>=$regular['start']&&$asOf<$regular['end'])return 'regular';
            if($asOf>=$regular['end']&&$minutes<1200)return 'afterhours';
        }
    }
    if($minutes>=240&&$minutes<570)return 'premarket';
    if($minutes>=570&&$minutes<960)return 'regular';
    if($minutes>=960&&$minutes<1200)return 'afterhours';
    return 'overnight';
}
function quoteChanges($price,$regularPrice,$previous,$session) {
    $baseline=$session==='regular'?$previous:$regularPrice;
    return ['change'=>$baseline>0?$price-$baseline:null,'percent'=>$baseline>0?($price-$baseline)/$baseline*100:null,'regular_change'=>$previous>0?$regularPrice-$previous:null,'regular_percent'=>$previous>0?($regularPrice-$previous)/$previous*100:null];
}
