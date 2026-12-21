<?php
require 'wp-load.php';
global $wpdb;
foreach($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_type='product' AND post_status='publish'") as $id){
 $i=merchant_identity($id);
 if($i)$rows[$id]=$i;
}
echo json_encode($rows);
function merchant_identity($id){
 $i=json_decode(get_post_meta($id,'_chidemoon_source_identity',true),true);
 if(!$i||$i['store']==='default'){
 $url=get_post_meta($id,'_chidemoon_source_url',true);
 if(preg_match('~^https://basalam.com/([\w.-]+)/product/(\d+)(?:/|\?|$)~',$url,$m)&&(!$i||$i['product']==$m[2]))$i=['provider'=>'basalam','store'=>$m[1],'product'=>$m[2],'variant'=>$i['variant']??null];
 }
 return $i;
}
