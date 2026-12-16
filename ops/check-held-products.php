<?php require 'wp-load.php';global $wpdb;$rows=[];
foreach(get_posts(['post_type'=>'product','post_status'=>['draft','private'],'numberposts'=>-1,'fields'=>'ids']) as $id){
$p=wc_get_product($id);
if($p->get_status()==='private'&&$p->get_meta('_ch_stock_hold')!=='stock')continue;
$url=json_decode($p->get_meta('_chidemoon_source_content'),true)['sourceUrl']??$p->get_meta('_product_url');
if(!preg_match('~^https://basalam.com/[^/?]+/product/[0-9]+/?$~D',$url))continue;
$r=wp_safe_remote_get($url,['timeout'=>12]);
if(wp_remote_retrieve_response_code($r)!==200)continue;
preg_match_all('~<script[^>]*application/ld\+json[^>]*>(.*?)</script>~is',wp_remote_retrieve_body($r),$matches);
foreach($matches[1] as $json){
$d=json_decode($json,true);$offer=$d['offers']??[];
if(($d['@type']??'')!=='Product'||parse_url($offer['url']??'',PHP_URL_PATH)!==parse_url($url,PHP_URL_PATH))continue;
$status=basename($offer['availability']??'');
$price=($offer['priceCurrency']??'')==='IRR'?(int)($offer['price']??0):0;
if($status==='InStock'&&$price<=0)continue;
$rows[]=[$id,$url,$price,$status];break;
}}
if(get_woocommerce_currency()!=='IRT')exit('currency');$stats=['price'=>0,'out'=>0,'stockChanges'=>0,'checked'=>0,'bad'=>0];$stamp=gmdate('c');
foreach($rows as [$id,$url,$price,$status]){
$p=wc_get_product($id);if(!$p||!in_array(get_post_status($id),['draft','private'])||($url!==(json_decode($p->get_meta('_chidemoon_source_content'),true)['sourceUrl']??$p->get_meta('_product_url')))||!in_array($status,['InStock','OutOfStock'])){echo "skip $id ";continue;}
$obs=Chidemoon_Core_Commercial::observations($p);$av=$status==='InStock'?'in_stock':'out_of_stock';$stats['out']+=($status==='OutOfStock');$stats['stockChanges']+=($av!==$p->get_meta('_chidemoon_availability_status'));
if($price>0){$amount=wc_format_decimal($price/10);if((float)$amount!==(float)$p->get_price()){$stats['price']++;$p->set_regular_price($amount);$p->set_sale_price('');$p->set_price($amount);$p->set_date_on_sale_from(null);$p->set_date_on_sale_to(null);}
$obs['price']=['current'=>(string)$price,'previous'=>null,'currency'=>'IRR','observedAt'=>$stamp];$p->update_meta_data('_chidemoon_price_observed_unix',strtotime($stamp));}
$obs['availability']=['status'=>$av,'observedAt'=>$stamp];if(!$p->is_type('external'))$p->set_stock_status($status==='InStock'?'instock':'outofstock');
$p->update_meta_data('_chidemoon_availability_status',$av);$p->update_meta_data('_chidemoon_availability_observed_unix',strtotime($stamp));$p->update_meta_data('_chidemoon_source_checked_at',$stamp);$p->update_meta_data('_chidemoon_source_observations',wp_json_encode($obs,JSON_UNESCAPED_SLASHES));
if($p->get_status()==='private'&&$p->get_meta('_ch_stock_hold')==='stock'&&$status==='InStock'&&$p->get_meta('_chidemoon_review_state')==='reviewed'&&!Chidemoon_Core_Enrichment::readiness($id)&&$p->get_meta('_chidemoon_source_withdrawn')!=='1'){
wp_set_current_user((int)$p->get_meta('_chidemoon_first_publication_approved_by')?:1);
$p->set_status('publish');
}
if($p->get_changes())$p->save();else $p->save_meta_data();
$stats['checked']++;if(get_post_meta($id,'_chidemoon_availability_status',true)!==$av||($price&&get_post_meta($id,'_price',true)!=$amount))$stats['bad']++;}
if($stats["stockChanges"]||$stats["price"])Chidemoon_Core_Page_Cache::purge();echo json_encode($stats);
