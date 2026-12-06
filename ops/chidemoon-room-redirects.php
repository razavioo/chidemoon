<?php
add_action('template_redirect',static function(){
 $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
 if(!is_string($path))return;
 $target=null;
 if(preg_match('~^/chidemoon_room/(terrace|balcony)(/.*)?$~',$path,$m))$target='/chidemoon_room/outdoor'.($m[2]??'/');
 if(preg_match('~^/shopthelook/room/(terrace|balcony|trrace)/?$~',$path))$target='/shopthelook/room/outdoor/';
 if(preg_match('~^/shop-the-look/room-(terrace|balcony)/?$~',$path))$target='/shopthelook/room/outdoor/';
 if($target){if(!empty($_SERVER['QUERY_STRING']))$target.='?'.$_SERVER['QUERY_STRING'];wp_safe_redirect(home_url($target),301,'Chidemoon room consolidation');exit;}
},1);
