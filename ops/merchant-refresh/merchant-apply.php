<?php
require 'wp-load.php';
global $wpdb;
$held=getenv('CHIDEMOON_HELD')==='1';
$batch=json_decode(base64_decode('__DATA__'),true,512,JSON_THROW_ON_ERROR);
$lock='chidemoon_source_'.hash('sha256',$wpdb->prefix);
if(get_woocommerce_currency()!=='IRT'||!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,30)',$lock)))exit(2);
$stats=[];
foreach($batch as $r){
 $id=(int)$r['id'];$i=$r['i'];$p=wc_get_product($id);
 if(!$p||!$p->is_type('external')||$p->get_meta('_chidemoon_source_withdrawn')==='1')continue;
 $status=$p->get_status();
 if($held ? !($status==='draft'||($status==='private'&&$p->get_meta('_ch_stock_hold')==='stock')) : $status!=='publish')continue;
 $identity=merchant_identity($id);
 if($identity!=$i||empty($r['time']))continue;
 $stamp=$r['time'];$ts=strtotime($stamp);$o=Chidemoon_Core_Commercial::observations($p);
 if(abs(time()-$ts)>3600||max(strtotime($o['price']['observedAt']??''),strtotime($o['availability']['observedAt']??''))>$ts)continue;
 if(!empty($r['missing'])&&!empty($i['variant'])&&!empty($r['candidates'])){
  if(!in_array((string)$i['variant'],array_map('strval',array_column($r['candidates'],'id')),true)){
   update_post_meta($id,'_ch_variant_review',['identity'=>$i,'checked'=>$stamp,'candidates'=>$r['candidates']]);
   Chidemoon_Core_Page_Cache::invalidate();
  }
  continue;
 }
 if(isset($r['error'])||!is_bool($r['stock']??null))continue;
 $price=$r['price']??0;$old=$p->get_price();$av=$r['stock']?'in_stock':'out_of_stock';
 if($r['stock']&&(!is_int($price)||$price<=0))continue;
 $change=false;
 if(is_int($price)&&$price>0){
  $amt=Chidemoon_Core_Source_Importer::convert_price((string)$price,'IRR','IRT');
  if(empty($r['verified'])&&$old>0&&($amt>3*$old||$amt<0.33*$old)){echo "review $id $old $amt\n";continue;}
  if($r['stock']&&isset($r['selected'])&&$i['provider']==='digikala'){
   if(!ctype_digit($r['selected'])||!ctype_digit((string)$i['product'])||empty($r['seller']))continue;
   if(!empty($r['dimensions']))$p->update_meta_data('_ch_offer_dimensions',sanitize_text_field($r['dimensions']));
   $url='https://www.digikala.com/product/dkp-'.$i['product'].'/?product_id='.$i['product'].'&variant_id='.$r['selected'];
   if($url!==$p->get_meta('_chidemoon_affiliate_url')||$r['seller']!==$p->get_meta('_chidemoon_merchant_name')){
    $p->update_meta_data('_chidemoon_affiliate_url',$url);
    $p->update_meta_data('_chidemoon_merchant_name',sanitize_text_field($r['seller']));
    $change=true;
   }
  }
  if($old!=$amt){
   $p->set_regular_price($amt);$p->set_sale_price('');$p->set_date_on_sale_from(null);$p->set_date_on_sale_to(null);$p->set_price($amt);$change=true;
  }
  $o['price']=['current'=>(string)$price,'currency'=>'IRR','observedAt'=>$stamp,'previous'=>$change?null:($o['price']['previous']??null)];
  $p->update_meta_data('_chidemoon_price_observed_unix',$ts);
  $p->update_meta_data(Chidemoon_Core_Affiliate::META_SOURCE_CHECKED,$stamp);
 }
 $o['availability']=['status'=>$av,'observedAt'=>$stamp];
 $p->update_meta_data('_chidemoon_availability_status',$av);
 $p->update_meta_data('_chidemoon_availability_observed_unix',$ts);
 $p->update_meta_data('_chidemoon_source_observations',wp_json_encode($o,JSON_UNESCAPED_SLASHES));
 if($change)$p->save();else $p->save_meta_data();
 if($r['stock']&&delete_post_meta($id,'_ch_variant_review'))Chidemoon_Core_Page_Cache::invalidate();
 $stats[]=[ $id,$old,$p->get_price(),$av ];
}
$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
echo json_encode($stats);
function merchant_identity($id){
 $i=json_decode(get_post_meta($id,'_chidemoon_source_identity',true),true);
 if(!$i||$i['store']==='default'){
 $url=get_post_meta($id,'_chidemoon_source_url',true);
 if(preg_match('~^https://basalam.com/([\w.-]+)/product/(\d+)(?:/|\?|$)~',$url,$m)&&(!$i||$i['product']==$m[2]))$i=['provider'=>'basalam','store'=>$m[1],'product'=>$m[2],'variant'=>$i['variant']??null];
 }
 return $i;
}
